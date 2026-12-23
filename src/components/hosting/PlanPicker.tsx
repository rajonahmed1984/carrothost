import { ArrowRight, Check, Newspaper, Store } from "lucide-react";
import { WhatsAppIcon } from "@/components/WhatsAppButton";
import { waLink } from "@/lib/contact";
import { num, PLANS, type Lang, type SiteType } from "./content";

const COPY = {
  bn: {
    title: "আপনার প্ল্যান বেছে নিন",
    text: "দুটো প্রশ্নের উত্তর দিন, আমরা দেখিয়ে দিচ্ছি।",
    siteQ: "কেমন সাইট?",
    sites: { store: "অনলাইন দোকান", content: "খবর, ব্লগ বা কোম্পানি" },
    sizeQ: "এখন কী অবস্থা?",
    sizes: {
      store: ["নতুন শুরু করছি", "নিয়মিত অ্যাড চালাই", "অনেক প্রোডাক্ট ও ভিড়"],
      content: ["নতুন সাইট", "নিয়মিত ভিজিটর আসে", "অনেক ভিজিটর আসে"],
    },
    match: "আপনার জন্য এটাই",
    popular: "সবচেয়ে জনপ্রিয়",
    currency: "",
    year: "টাকা / বছর",
    month: (n: string) => `মাসে পড়ে ${n} টাকা`,
    visitors: (n: string) => `একসাথে ${n} ভিজিটর*`,
    storage: (n: string) => `${n} GB জায়গা`,
    bandwidth: (n: string) => `মাসে ${n} GB ডাটা`,
    site: "১টি ওয়েবসাইট",
    order: (p: string) => `${p} নিন`,
    allTitle: "সব প্ল্যানেই আছে",
    all: [
      "ফ্রি SSL",
      "প্রতি রাতে ব্যাকআপ",
      "হ্যাক ও ভাইরাস সুরক্ষা",
      "Facebook ট্র্যাকিং",
      "ফ্রি সাইট ট্রান্সফার",
      "২৪/৭ বাংলা সাপোর্ট",
    ],
    pay: "বছরে একবার পেমেন্ট, bKash, Nagad, Rocket বা কার্ডে। ৩০ দিনের মধ্যে টাকা ফেরত।",
    note: "* ক্যাশ চালু থাকলে আনুমানিক হিসাব, গ্যারান্টি নয়। থিম ও প্লাগইনভেদে কমবেশি হয়।",
    unsure: "এখনও নিশ্চিত নন? জিজ্ঞেস করুন",
  },
  en: {
    title: "Find your plan",
    text: "Answer two questions and we'll point to the right one.",
    siteQ: "What kind of site?",
    sites: { store: "Online store", content: "News, blog or company" },
    sizeQ: "Where are you now?",
    sizes: {
      store: ["Just starting", "Running ads regularly", "Many products, big crowds"],
      content: ["New site", "Regular visitors", "Lots of visitors"],
    },
    match: "This one fits you",
    popular: "Most popular",
    currency: "৳",
    year: "/ year",
    month: (n: string) => `Works out to ৳${n} a month`,
    visitors: (n: string) => `${n} visitors at once*`,
    storage: (n: string) => `${n} GB storage`,
    bandwidth: (n: string) => `${n} GB data a month`,
    site: "1 website",
    order: (p: string) => `Get ${p}`,
    allTitle: "Included in every plan",
    all: [
      "Free SSL",
      "Nightly backup",
      "Hack and virus protection",
      "Facebook tracking",
      "Free site transfer",
      "24/7 Bangla support",
    ],
    pay: "Pay once a year with bKash, Nagad, Rocket or card. Money back within 30 days.",
    note: "* Estimate with caching on, not a guarantee. Themes and plugins change it.",
    unsure: "Still not sure? Ask us",
  },
};

export type PlanAnswers = { site: SiteType; size: number; answered: boolean };

function Choice({
  selected,
  onClick,
  children,
}: {
  selected: boolean;
  onClick: () => void;
  children: React.ReactNode;
}) {
  return (
    <button
      type="button"
      aria-pressed={selected}
      onClick={onClick}
      className={`inline-flex min-h-12 cursor-pointer items-center gap-2 rounded-2xl border px-4 text-left text-sm font-bold transition active:scale-[0.98] sm:text-base ${
        selected
          ? "border-brand-green bg-brand-green text-white"
          : "border-border bg-card hover:border-brand-green"
      }`}
    >
      {children}
    </button>
  );
}

export function PlanPicker({
  lang,
  answers,
  onChange,
}: {
  lang: Lang;
  answers: PlanAnswers;
  onChange: (next: PlanAnswers) => void;
}) {
  const t = COPY[lang];
  const { site, size, answered } = answers;

  return (
    <section
      id="pricing"
      className="scroll-mt-28 border-b border-border bg-gradient-soft py-16 md:py-24"
    >
      <div className="mx-auto max-w-6xl px-6">
        <div className="ch-rise">
          <h2 className="text-3xl font-extrabold leading-snug md:text-5xl md:leading-tight">
            {t.title}
          </h2>
          <p className="mt-3 text-lg text-muted-foreground">{t.text}</p>
        </div>

        <div className="mt-8 grid gap-6 lg:grid-cols-[auto_1fr] lg:gap-12">
          <div role="group" aria-labelledby="q-site">
            <h3 id="q-site" className="font-bold">
              {t.siteQ}
            </h3>
            <div className="mt-3 flex flex-wrap gap-2">
              {(["store", "content"] as const).map((s) => {
                const Icon = s === "store" ? Store : Newspaper;
                return (
                  <Choice
                    key={s}
                    selected={site === s}
                    onClick={() => onChange({ ...answers, site: s })}
                  >
                    <Icon className="h-5 w-5 shrink-0" strokeWidth={1.75} /> {t.sites[s]}
                  </Choice>
                );
              })}
            </div>
          </div>
          <div role="group" aria-labelledby="q-size">
            <h3 id="q-size" className="font-bold">
              {t.sizeQ}
            </h3>
            <div className="mt-3 flex flex-wrap gap-2">
              {t.sizes[site].map((label, i) => (
                <Choice
                  key={label}
                  selected={answered && size === i}
                  onClick={() => onChange({ site, size: i, answered: true })}
                >
                  {label}
                </Choice>
              ))}
            </div>
          </div>
        </div>

        <div className="mt-12 grid gap-6 md:grid-cols-3">
          {PLANS.map((p, i) => {
            const picked = size === i;
            return (
              <div
                key={p.name}
                className={`relative flex flex-col rounded-3xl border-2 bg-card p-6 transition duration-300 lg:p-8 ${
                  picked
                    ? "order-first border-primary shadow-elegant md:order-none md:-translate-y-2"
                    : "border-border"
                }`}
              >
                {picked && (
                  <span className="absolute -top-4 left-6 rounded-full bg-primary px-4 py-1 text-sm font-bold text-primary-foreground">
                    {answered ? t.match : t.popular}
                  </span>
                )}
                <h3 className="text-xl font-extrabold">{p.name}</h3>
                <div className="mt-3 flex items-baseline gap-1">
                  <span className="text-4xl font-extrabold lg:text-5xl">
                    {t.currency}
                    {num(p.yearly, lang)}
                  </span>
                  <span className="font-semibold text-muted-foreground">{t.year}</span>
                </div>
                <p className="mt-1 font-semibold text-brand-green">
                  {t.month(num(p.monthly, lang))}
                </p>

                <ul className="mt-6 flex-1 space-y-2.5 border-t border-border pt-6">
                  {[
                    t.visitors(num(p.visitors[site].cached, lang)),
                    t.storage(num(p.storage, lang)),
                    t.bandwidth(num(p.bandwidth, lang)),
                    t.site,
                  ].map((line, n) => (
                    <li key={n} className={`flex items-start gap-2 ${n === 0 ? "font-bold" : ""}`}>
                      <Check className="mt-1 h-4 w-4 shrink-0 text-brand-green" /> {line}
                    </li>
                  ))}
                </ul>

                <a
                  href={p.link}
                  target="_blank"
                  rel="noopener noreferrer"
                  className={`mt-7 inline-flex min-h-12 items-center justify-center gap-2 rounded-2xl px-4 font-bold transition active:scale-[0.98] ${
                    picked
                      ? "bg-primary text-primary-foreground hover:opacity-90"
                      : "border border-border hover:border-brand-orange"
                  }`}
                >
                  {t.order(p.name)} <ArrowRight className="h-4 w-4" />
                </a>
              </div>
            );
          })}
        </div>

        <div className="mt-10 flex flex-col gap-x-8 gap-y-3 border-t border-border pt-6 lg:flex-row lg:items-baseline">
          <h3 className="shrink-0 font-bold">{t.allTitle}</h3>
          <ul className="flex flex-wrap gap-x-6 gap-y-2">
            {t.all.map((item) => (
              <li key={item} className="flex items-center gap-1.5">
                <Check className="h-4 w-4 shrink-0 text-brand-green" /> {item}
              </li>
            ))}
          </ul>
        </div>

        <div className="mt-6 flex flex-col items-start justify-between gap-4 md:flex-row md:items-center">
          <div>
            <p className="font-semibold">{t.pay}</p>
            <p className="mt-1 text-sm text-muted-foreground">{t.note}</p>
          </div>
          <a
            href={waLink(
              "Hello CarrotHost, can you help me choose a hosting plan? My website is: ",
            )}
            target="_blank"
            rel="noopener noreferrer"
            className="inline-flex min-h-12 shrink-0 items-center gap-2 rounded-2xl border border-border bg-card px-5 font-bold transition hover:border-[#25D366]"
          >
            <WhatsAppIcon className="h-5 w-5 text-[#25D366]" /> {t.unsure}
          </a>
        </div>
      </div>
    </section>
  );
}
