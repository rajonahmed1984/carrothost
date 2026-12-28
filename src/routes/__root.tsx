import { QueryClient, QueryClientProvider } from "@tanstack/react-query";
import {
  Outlet,
  Link,
  createRootRouteWithContext,
  useRouter,
  HeadContent,
  Scripts,
} from "@tanstack/react-router";
import { useEffect, type ReactNode } from "react";

import appCss from "../styles.css?url";
import { ScrollToTop } from "../components/ScrollToTop";
import { ThemeProvider } from "../components/theme-provider";
import { AIChatbot } from "../components/AIChatbot";
import { WhatsAppButton } from "../components/WhatsAppButton";
import { jsonLdScript, organizationSchema, websiteSchema } from "../lib/seo";
import { trackLinkClicks } from "../lib/track";
import { NotFound } from "../components/NotFound";

function NotFoundComponent() {
  return <NotFound />;
}

function ErrorComponent({ error, reset }: { error: Error; reset: () => void }) {
  console.error(error);
  const router = useRouter();

  return (
    <div className="flex min-h-screen items-center justify-center bg-background px-4">
      <div className="max-w-md text-center">
        <h1 className="text-xl font-semibold tracking-tight text-foreground">
          This page didn't load
        </h1>
        <p className="mt-2 text-sm text-muted-foreground">
          Something went wrong on our end. You can try refreshing or head back home.
        </p>
        <div className="mt-6 flex flex-wrap justify-center gap-2">
          <button
            onClick={() => {
              router.invalidate();
              reset();
            }}
            className="inline-flex items-center justify-center rounded-md bg-primary px-4 py-2 text-sm font-medium text-primary-foreground transition-colors hover:bg-primary/90"
          >
            Try again
          </button>
          <a
            href="/"
            className="inline-flex items-center justify-center rounded-md border border-input bg-background px-4 py-2 text-sm font-medium text-foreground transition-colors hover:bg-accent"
          >
            Go home
          </a>
        </div>
      </div>
    </div>
  );
}

// GA4 data stream for carrothost.com
const GA_MEASUREMENT_ID = "G-7XG87P2EWR";
// Meta Pixel for carrothost.com
const META_PIXEL_ID = "495352291510857";

export const Route = createRootRouteWithContext<{ queryClient: QueryClient }>()({
  head: () => ({
    meta: [
      { charSet: "utf-8" },
      { name: "viewport", content: "width=device-width, initial-scale=1" },
    ],
    links: [
      { rel: "preconnect", href: "https://fonts.googleapis.com" },
      { rel: "preconnect", href: "https://fonts.gstatic.com", crossOrigin: "anonymous" },
      { rel: "stylesheet", href: appCss },
      { rel: "icon", href: "/favicon.ico", type: "image/x-icon" },
      { rel: "icon", type: "image/png", href: "/favicon.png" },
      { rel: "apple-touch-icon", href: "/apple-touch-icon.png" },
      {
        rel: "stylesheet",
        href: "https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap",
      },
    ],
    scripts: [
      { src: `https://www.googletagmanager.com/gtag/js?id=${GA_MEASUREMENT_ID}`, async: true },
      {
        id: "ga4-init",
        children: [
          "window.dataLayer = window.dataLayer || [];",
          "function gtag(){dataLayer.push(arguments);}",
          "gtag('js', new Date());",
          // Official opt-out switch: keeps local development out of the live GA4 stream.
          `window['ga-disable-${GA_MEASUREMENT_ID}'] = ['localhost', '127.0.0.1'].includes(location.hostname);`,
          `gtag('config', '${GA_MEASUREMENT_ID}');`,
        ].join("\n"),
      },
      {
        id: "meta-pixel-init",
        children: [
          "!function(f,b,e,v,n,t,s)",
          "{if(f.fbq)return;n=f.fbq=function(){n.callMethod?",
          "n.callMethod.apply(n,arguments):n.queue.push(arguments)};",
          "if(!f._fbq)f._fbq=n;n.push=n;n.loaded=!0;n.version='2.0';",
          "n.queue=[];t=b.createElement(e);t.async=!0;",
          "t.src=v;s=b.getElementsByTagName(e)[0];",
          "s.parentNode.insertBefore(t,s)}(window, document,'script',",
          "'https://connect.facebook.net/en_US/fbevents.js');",
          `fbq('init', '${META_PIXEL_ID}');`,
          "fbq('track', 'PageView');",
        ].join("\n"),
      },
      jsonLdScript("ld-organization", organizationSchema),
      jsonLdScript("ld-website", websiteSchema),
    ],
  }),
  shellComponent: RootShell,
  component: RootComponent,
  notFoundComponent: NotFoundComponent,
  errorComponent: ErrorComponent,
});

function RootShell({ children }: { children: ReactNode }) {
  return (
    <html lang="en">
      <head>
        <HeadContent />
      </head>
      <body>
        <noscript>
          <img
            height={1}
            width={1}
            style={{ display: "none" }}
            src={`https://www.facebook.com/tr?id=${META_PIXEL_ID}&ev=PageView&noscript=1`}
            alt=""
          />
        </noscript>
        {children}
        <Scripts />
      </body>
    </html>
  );
}

function RootComponent() {
  const { queryClient } = Route.useRouteContext();
  useEffect(() => trackLinkClicks(), []);

  return (
    <QueryClientProvider client={queryClient}>
      <ThemeProvider>
        {/* Required: nested routes render here. Removing <Outlet /> breaks all child routes. */}
        <Outlet />
        <ScrollToTop />
        <AIChatbot />
        <WhatsAppButton />
      </ThemeProvider>
    </QueryClientProvider>
  );
}
