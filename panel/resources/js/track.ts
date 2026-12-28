import { basePath } from './api';

type Tracker = (...args: unknown[]) => void;
type TrackedWindow = Window & { gtag?: Tracker; fbq?: Tracker; dataLayer?: unknown[]; analyticsIds?: { ga4: string; meta: string } };
type TrackedInvoice = {
    number: string;
    status: string;
    currency: string;
    paid_at: string | null;
    items: { description: string; amount: string; kind: string }[];
};

const RECENT_MS = 7 * 24 * 60 * 60 * 1000;

/** True the first time this browser reports the event for the invoice; reloads and later visits are not counted again. */
function firstTime(key: string): boolean {
    try {
        if (localStorage.getItem(key)) return false;
        localStorage.setItem(key, '1');
    } catch {
        // Storage is blocked. GA4 and Meta still drop repeats by transaction and event id.
    }

    return true;
}

/** The same rule as App\Support\Analytics: the admin area, and any address that holds a secret. */
function isPrivate(url: URL): boolean {
    const path = url.pathname.slice(basePath.length);
    let address = path + url.search;
    try {
        for (let i = 0; i < 4; i++) address = decodeURIComponent(address);
    } catch {
        // Nothing left to decode.
    }

    return /^\/admin(\/|$)/i.test(path) || /reset-password\/|token=|[?&]email=|\/pay\/[A-Za-z0-9]{40}/i.test(address);
}

/**
 * Once loaded, both tags report every address the app moves to. A private page is therefore opened
 * with a full page load, which comes back from the server without them.
 */
export function guardPrivatePages() {
    if (!(window as TrackedWindow).gtag) return;

    for (const method of ['pushState', 'replaceState'] as const) {
        const original = window.history[method];
        window.history[method] = function (state, title, url) {
            const target = new URL(url ?? '', window.location.href);
            if (target.href !== window.location.href && isPrivate(target)) {
                window.location[method === 'pushState' ? 'assign' : 'replace'](target.href);
                return;
            }
            original.call(window.history, state, title, url);
        };
    }
}

const isLocal = () => ['localhost', '127.0.0.1'].includes(window.location.hostname);

/**
 * A pay link's address is a secret, so its page loads neither tag (App\Support\Analytics). GA4 is started
 * here with a cleaned address. The Meta Pixel always reports the real one, so its event goes as a plain image request.
 */
function startForPayLink(w: TrackedWindow, ids: { ga4: string; meta: string }) {
    const address = `${window.location.origin}/pay/invoice`;
    const layer = (w.dataLayer ??= []);
    // gtag.js only reads `arguments` objects from the layer, not arrays.
    w.gtag = function () { layer.push(arguments); }; // eslint-disable-line prefer-rest-params
    w.gtag('js', new Date());
    w.gtag('config', ids.ga4, { page_location: address, page_referrer: '', send_page_view: false });
    document.head.append(Object.assign(document.createElement('script'), { async: true, src: `https://www.googletagmanager.com/gtag/js?id=${ids.ga4}` }));

    w.fbq = (_track, event, data, options) => {
        const { value, currency } = data as { value: number; currency: string };
        const query = new URLSearchParams({
            id: ids.meta, ev: String(event), dl: address, 'cd[value]': String(value), 'cd[currency]': currency,
            eid: (options as { eventID: string }).eventID, noscript: '1',
        });
        const browserId = document.cookie.match(/(?:^|; )_fbp=([^;]+)/)?.[1];
        if (browserId) query.set('fbp', browserId);
        const image = new Image();
        image.referrerPolicy = 'no-referrer';
        image.src = `https://www.facebook.com/tr?${query}`;
    };
}

function send(ga: string, meta: string, invoice: TrackedInvoice) {
    // Only what was newly ordered: renewals and upgrades merged into the invoice are not a new sale.
    const lines = invoice.items.filter((i) => i.kind === 'new');
    if (!lines.length || !firstTime(`tracked:${ga}:${invoice.number}`)) return;

    const value = Math.round(lines.reduce((sum, i) => sum + Number(i.amount), 0) * 100) / 100;
    // "Starter (yearly) - example.com" is sent as "Starter (yearly)", "Register example.com (1 yr)" as "Domain register":
    // the customer's domain and the billing dates stay out of the analytics.
    const name = (text: string) => /^(register|transfer) /i.test(text) ? `Domain ${text.split(' ')[0].toLowerCase()}` : text.match(/^.*?\([^)]*\)/)?.[0] ?? 'Service';
    const w = window as TrackedWindow;
    if (w.analyticsIds && !w.gtag && !isLocal()) startForPayLink(w, w.analyticsIds);

    w.gtag?.('event', ga, {
        ...(ga === 'purchase' ? { transaction_id: invoice.number } : {}),
        value,
        currency: invoice.currency,
        items: lines.map((i) => ({ item_name: name(i.description), price: Number(i.amount), quantity: 1 })),
    });
    // GA4 is switched off on localhost in panel.blade.php; the Meta Pixel has no such switch.
    if (!isLocal()) {
        w.fbq?.('track', meta, { value, currency: invoice.currency }, { eventID: `${ga}-${invoice.number}` });
    }
}

/** A new order was placed; its invoice is not paid yet. */
export const trackOrderPlaced = (invoice: TrackedInvoice) => send('begin_checkout', 'InitiateCheckout', invoice);

/** A new order was paid. Only a recent payment counts, so opening an old invoice does not report a sale. */
export function trackPurchase(invoice: TrackedInvoice) {
    if (invoice.status !== 'paid' || !invoice.paid_at || Date.now() - new Date(invoice.paid_at).getTime() > RECENT_MS) return;
    send('purchase', 'Purchase', invoice);
}
