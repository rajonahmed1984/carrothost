type Tracker = (...args: unknown[]) => void;
type TrackedWindow = Window & { gtag?: Tracker; fbq?: Tracker };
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

function send(ga: string, meta: string, invoice: TrackedInvoice) {
    // Only what was newly ordered: renewals and upgrades merged into the invoice are not a new sale.
    const lines = invoice.items.filter((i) => i.kind === 'new');
    if (!lines.length || !firstTime(`tracked:${ga}:${invoice.number}`)) return;

    const value = Math.round(lines.reduce((sum, i) => sum + Number(i.amount), 0) * 100) / 100;
    // "Starter (yearly) - example.com" is sent as "Starter (yearly)", "Register example.com (1 yr)" as "Domain register":
    // the customer's domain and the billing dates stay out of the analytics.
    const name = (text: string) => /^(register|transfer) /i.test(text) ? `Domain ${text.split(' ')[0].toLowerCase()}` : text.match(/^.*?\([^)]*\)/)?.[0] ?? 'Service';
    const w = window as TrackedWindow;

    w.gtag?.('event', ga, {
        ...(ga === 'purchase' ? { transaction_id: invoice.number } : {}),
        value,
        currency: invoice.currency,
        items: lines.map((i) => ({ item_name: name(i.description), price: Number(i.amount), quantity: 1 })),
    });
    // GA4 is switched off on localhost in panel.blade.php; the Meta Pixel has no such switch.
    if (!['localhost', '127.0.0.1'].includes(window.location.hostname)) {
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
