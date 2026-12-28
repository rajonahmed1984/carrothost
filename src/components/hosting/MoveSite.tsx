import { useState } from "react";
import { Lock, Server, ShoppingBag } from "lucide-react";
import { WhatsAppIcon } from "@/components/WhatsAppButton";
import { waLink } from "@/lib/contact";
import { trackWhatsApp } from "@/lib/track";
import type { Lang } from "./content";

const COPY = {
  bn: {
    title: "সাইট আছে? আমরাই নিয়ে আসব, ফ্রি",
    label: "আপনার সাইটের ঠিকানা",
    button: "WhatsApp-এ পাঠান",
    from: "পুরোনো হোস্টিং",
    steps: [
      ["ঠিকানা দিন", "WhatsApp-এ শুধু সাইটের নাম পাঠান।"],
      ["আমরা সরাই", "ফাইল, ডাটাবেস, ইমেইল, সব।"],
      ["সাইট চালু", "সাধারণত ২৪ ঘণ্টার মধ্যে।"],
    ],
  },
  en: {
    title: "Already have a site? We'll move it, free",
    label: "Your website address",
    button: "Send on WhatsApp",
    from: "Old hosting",
    steps: [
      ["Send the address", "Just your site's name on WhatsApp."],
      ["We move it", "Files, database, email, everything."],
      ["Your site is live", "Usually within 24 hours."],
    ],
  },
};

export function MoveSite({ lang }: { lang: Lang }) {
  const t = COPY[lang];
  const [site, setSite] = useState("");

  return (
    <section id="move" className="scroll-mt-28 border-b border-border bg-card py-16 md:py-24">
      <div className="mx-auto max-w-6xl px-6">
        <div className="grid items-center gap-10 lg:grid-cols-[5fr_6fr] lg:gap-16">
          <div className="ch-rise">
            <h2 className="text-3xl font-extrabold leading-snug md:text-5xl md:leading-tight">
              {t.title}
            </h2>
            <form
              className="mt-8 max-w-md"
              onSubmit={(e) => {
                e.preventDefault();
                trackWhatsApp("Move my site form");
                window.open(
                  waLink(
                    `Hello CarrotHost, I want to move my website to your hosting for free. My website: ${site.trim()}`,
                  ),
                  "_blank",
                  "noopener",
                );
              }}
            >
              <label htmlFor="move-site" className="font-bold">
                {t.label}
              </label>
              <div className="mt-2 flex flex-col gap-3 sm:flex-row">
                <input
                  id="move-site"
                  required
                  value={site}
                  onChange={(e) => setSite(e.target.value)}
                  placeholder="yourdomain.com"
                  autoCapitalize="none"
                  autoComplete="url"
                  inputMode="url"
                  className="min-h-12 w-full min-w-0 rounded-2xl border border-border bg-background px-4 text-base outline-none focus-visible:border-brand-green focus-visible:ring-2 focus-visible:ring-brand-green/30"
                />
                <button
                  type="submit"
                  className="inline-flex min-h-12 shrink-0 cursor-pointer items-center justify-center gap-2 rounded-2xl bg-[#25D366] px-5 font-bold text-[oklch(0.22_0.05_155)] transition hover:opacity-90 active:scale-[0.98]"
                >
                  <WhatsAppIcon className="h-5 w-5" /> {t.button}
                </button>
              </div>
            </form>
          </div>

          <div
            aria-hidden="true"
            className="rounded-3xl border border-border bg-secondary px-5 py-10 sm:px-8"
          >
            <div className="relative h-28" style={{ ["--travel-size" as string]: "7rem" }}>
              <div className="absolute inset-x-14 top-1/2 border-t-2 border-dashed border-brand-green/50" />
              <div className="absolute left-0 h-28 w-28 rounded-2xl border-2 border-dashed border-border" />
              <div className="absolute right-0 h-28 w-28 rounded-2xl border-2 border-brand-green bg-brand-green/10" />
              <div className="ch-travel absolute flex h-28 w-28 items-center justify-center">
                <div className="w-22 overflow-hidden rounded-xl border border-border bg-card shadow-elegant">
                  <div className="flex items-center gap-1 border-b border-border px-2 py-1.5">
                    <Lock className="h-3 w-3 text-brand-green" />
                    <span className="h-1.5 flex-1 rounded-full bg-secondary" />
                  </div>
                  <div className="flex h-12 items-center justify-center">
                    <ShoppingBag className="h-6 w-6 text-brand-orange" strokeWidth={1.75} />
                  </div>
                </div>
              </div>
            </div>
            <div className="mt-3 flex justify-between text-sm font-bold">
              <span className="flex w-28 items-center justify-center gap-1 text-center text-muted-foreground">
                <Server className="h-4 w-4 shrink-0" /> {t.from}
              </span>
              <span className="w-28 text-center text-brand-green">CarrotHost</span>
            </div>
          </div>
        </div>

        <ol className="mt-14 grid gap-8 md:grid-cols-3">
          {t.steps.map(([title, text], i) => (
            <li key={title} className="ch-rise border-t-2 border-brand-green pt-4">
              <h3 className="text-xl font-extrabold">
                {lang === "bn" ? "১২৩"[i] : i + 1}. {title}
              </h3>
              <p className="mt-1 text-muted-foreground">{text}</p>
            </li>
          ))}
        </ol>
      </div>
    </section>
  );
}
