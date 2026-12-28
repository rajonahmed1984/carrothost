import { PORTAL_URL } from "@/lib/portal";

type Tracker = (...args: unknown[]) => void;
type TrackedWindow = Window & { gtag?: Tracker; fbq?: Tracker };

// GA4 is already switched off on localhost (see __root.tsx); the Meta Pixel has no such switch.
const isLocal = () => ["localhost", "127.0.0.1"].includes(window.location.hostname);

/** GA4 `whatsapp_click` and Meta `Contact`. */
export function trackWhatsApp(linkText: string) {
  const w = window as TrackedWindow;
  w.gtag?.("event", "whatsapp_click", { link_text: linkText });
  if (!isLocal()) w.fbq?.("track", "Contact", { method: "WhatsApp" });
}

/** GA4 `order_click` and Meta `OrderClick`: an order link was opened, nothing is ordered yet. */
function trackOrderClick(item: string, linkText: string) {
  const w = window as TrackedWindow;
  w.gtag?.("event", "order_click", { item, link_text: linkText });
  if (!isLocal()) w.fbq?.("trackCustom", "OrderClick", { item });
}

/** The product an order link is for, e.g. "webuzo-hosting/starter", or null for any other link. */
export function orderItem(url: URL): string | null {
  const isPortal =
    url.origin === new URL(PORTAL_URL).origin || url.hostname === "portal.carrothost.com";
  if (!isPortal) return null;
  if (/^\/order-domain\/?$/.test(url.pathname)) return "domain";

  return url.pathname.match(/^\/store\/(.+?)\/?$/)?.[1] ?? null;
}

/** One listener for every WhatsApp and order link on the site, so new links are counted too. */
export function trackLinkClicks() {
  const onClick = (event: MouseEvent) => {
    // auxclick also fires for the right button; only the middle one opens the link.
    if (event.type === "auxclick" && event.button !== 1) return;
    const link = (event.target as Element | null)?.closest?.<HTMLAnchorElement>("a[href]");
    if (!link || !/^https?:$/.test(link.protocol)) return;

    const url = new URL(link.href);
    const text = (link.getAttribute("aria-label") || link.textContent || "").trim().slice(0, 80);
    if (url.hostname === "wa.me") return trackWhatsApp(text);

    const item = orderItem(url);
    if (item) trackOrderClick(item, text);
  };

  document.addEventListener("click", onClick, true);
  document.addEventListener("auxclick", onClick, true);

  return () => {
    document.removeEventListener("click", onClick, true);
    document.removeEventListener("auxclick", onClick, true);
  };
}
