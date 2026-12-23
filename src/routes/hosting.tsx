import { createFileRoute } from "@tanstack/react-router";
import {
  ArrowDown,
  ArrowRight,
  Megaphone,
  PackageOpen,
  Sprout,
  type LucideIcon,
} from "lucide-react";
import { useState } from "react";
import { Header } from "@/components/Header";
import { Footer } from "@/components/Footer";
import { FAQS, num, PLANS, type Lang } from "@/components/hosting/content";
import { FeatureStory } from "@/components/hosting/FeatureStory";
import { HelpSection } from "@/components/hosting/HelpSection";
import { MoveSite } from "@/components/hosting/MoveSite";
import { PlanPicker, type PlanAnswers } from "@/components/hosting/PlanPicker";
import { SectionNav } from "@/components/hosting/SectionNav";
import { TrackingDemo } from "@/components/hosting/TrackingDemo";
import {
  breadcrumbSchema,
  createSeoMeta,
  faqSchema,
  jsonLdScript,
  webHostingServiceSchema,
  SITE_URL,
} from "@/lib/seo";

export const Route = createFileRoute("/hosting")({
  head: () => {
    const seo = createSeoMeta({
      title: "High-Performance Cloud Hosting with Node-Free Server-Side Tracking | CarrotHost",
      description:
        "WordPress & WooCommerce hosting in Bangladesh with free server-side tracking (Meta CAPI & GTM). Stape.io alternative from ৳350/month: free plugin, NVMe SSD, free migration, bKash/Nagad and Bangla support.",
      path: "/hosting",
    });

    const sstSoftwareSchema = {
      "@context": "https://schema.org",
      "@type": "SoftwareApplication",
      name: "Carrothost Server-Side Tracker",
      operatingSystem: "WordPress 5.8+, WooCommerce",
      applicationCategory: "BusinessApplication",
      offers: {
        "@type": "Offer",
        price: "0",
        priceCurrency: "BDT",
        description: "Included 100% free with all CarrotHost Cloud Hosting plans.",
      },
      description:
        "High-speed, 100% Node-Free Server-Side Tracking plugin for WordPress, Google Tag Manager & Meta Conversions API (CAPI) powered by CarrotHost Nginx Core.",
      downloadUrl: `${SITE_URL}/carrothost-server-side-tracker-1.5.4.zip`,
      softwareVersion: "1.5.4",
      publisher: {
        "@type": "Organization",
        name: "CarrotHost",
        url: SITE_URL,
      },
    };

    return {
      ...seo,
      links: [
        ...(seo.links ?? []),
        {
          rel: "stylesheet",
          href: "https://fonts.googleapis.com/css2?family=Anek+Bangla:wght@400;500;600;700;800&display=swap",
        },
      ],
      scripts: [
        jsonLdScript(
          "ld-hosting-breadcrumbs",
          breadcrumbSchema([
            { name: "Home", path: "/" },
            { name: "Hosting", path: "/hosting" },
          ]),
        ),
        jsonLdScript(
          "ld-hosting-service",
          webHostingServiceSchema({
            name: "High-Performance Cloud Hosting with Server-Side Tracking",
            description:
              "Fast shared & cloud hosting in Bangladesh with 100% Node-Free Server-Side Tracking (Meta CAPI & GTM), Speedy Cache, NVMe SSD, Webuzo control panel, and 24/7 Bangla support.",
            path: "/hosting",
            serviceType: "Shared & Cloud Web Hosting",
            priceFrom: "4200",
          }),
        ),
        jsonLdScript("ld-sst-software", sstSoftwareSchema),
        jsonLdScript(
          "ld-hosting-faq",
          faqSchema(FAQS.bn.map((item) => ({ question: item.q, answer: item.a }))),
        ),
      ],
    };
  },
  component: HostingPage,
});

const HERO = {
  bn: {
    title: ["ওয়েবসাইট হোস্টিং,", "মাসে ", "", " টাকা থেকে"],
    text: "সাইট দ্রুত খুলবে, নিরাপদ থাকবে, আর সমস্যা হলে বাংলায় সাপোর্ট পাবেন। পেমেন্ট bKash বা Nagad-এ।",
    billing: (yearly: string) => `বছরে একবার ${yearly} টাকা · ৩০ দিনে টাকা ফেরত`,
    ask: "আপনি কী করতে চান?",
    choices: [
      ["নতুন ওয়েবসাইট খুলব", "প্ল্যান ও দাম দেখুন"],
      ["আমার সাইট এখানে আনব", "ফ্রি ট্রান্সফার, আমরাই করে দিই"],
      ["Facebook অ্যাড ভালো করব", "ফ্রি ট্র্যাকিং কীভাবে কাজ করে দেখুন"],
    ],
    scroll: "স্ক্রল করে দেখুন কী কী পাবেন",
  },
  en: {
    title: ["Website hosting", "from ", "৳", " a month"],
    text: "Your site opens fast, stays safe, and support speaks Bangla. Pay with bKash or Nagad.",
    billing: (yearly: string) => `৳${yearly} billed once a year · 30-day money back`,
    ask: "What do you want to do?",
    choices: [
      ["Start a new website", "See plans and prices"],
      ["Bring my site here", "Free transfer, we do the work"],
      ["Get better Facebook ads", "See how free tracking works"],
    ],
    scroll: "Scroll to see what you get",
  },
};

const HERO_CHOICES: Array<{ href: string; icon: LucideIcon; tint: string }> = [
  { href: "#pricing", icon: Sprout, tint: "bg-brand-green text-white" },
  { href: "#move", icon: PackageOpen, tint: "bg-primary text-primary-foreground" },
  { href: "#tracking", icon: Megaphone, tint: "bg-[oklch(0.24_0.045_155)] text-white" },
];

function Hero({ lang, onNewSite }: { lang: Lang; onNewSite: () => void }) {
  const t = HERO[lang];
  const starter = PLANS[0];

  return (
    <section className="flex min-h-[calc(100svh-7rem)] flex-col border-b border-border bg-gradient-soft">
      <div className="mx-auto grid w-full max-w-6xl flex-1 items-center gap-10 px-6 py-12 lg:grid-cols-[6fr_5fr] lg:gap-16">
        <div>
          <h1 className="text-4xl font-extrabold leading-[1.25] sm:text-5xl sm:leading-[1.25] lg:text-6xl lg:leading-[1.2]">
            {t.title[0]}
            <br />
            {t.title[1]}
            <span className="text-brand-orange">
              {t.title[2]}
              {num(starter.monthly, lang)}
            </span>
            {t.title[3]}
          </h1>
          <p className="mt-5 max-w-lg text-lg leading-relaxed text-muted-foreground">{t.text}</p>
          <p className="mt-4 font-semibold text-brand-green">
            {t.billing(num(starter.yearly, lang))}
          </p>
        </div>

        <div>
          <h2 className="text-lg font-bold">{t.ask}</h2>
          <ul className="mt-4 space-y-3">
            {t.choices.map(([title, text], i) => {
              const { href, icon: Icon, tint } = HERO_CHOICES[i];
              return (
                <li key={href}>
                  <a
                    href={href}
                    onClick={i === 0 ? onNewSite : undefined}
                    className="group flex items-center gap-4 rounded-3xl border border-border bg-card p-4 shadow-soft transition hover:border-brand-orange hover:shadow-elegant active:scale-[0.99] sm:p-5"
                  >
                    <span
                      className={`flex h-14 w-14 shrink-0 items-center justify-center rounded-2xl ${tint}`}
                    >
                      <Icon className="h-7 w-7" strokeWidth={1.75} />
                    </span>
                    <span className="min-w-0 flex-1">
                      <span className="block text-lg font-bold leading-snug sm:text-xl">
                        {title}
                      </span>
                      <span className="mt-0.5 block text-sm text-muted-foreground sm:text-base">
                        {text}
                      </span>
                    </span>
                    <ArrowRight className="h-5 w-5 shrink-0 text-muted-foreground transition group-hover:translate-x-1 group-hover:text-brand-orange" />
                  </a>
                </li>
              );
            })}
          </ul>
        </div>
      </div>
      <a
        href="#features"
        className="mx-auto mb-6 inline-flex min-h-11 items-center gap-2 px-4 text-sm font-semibold text-muted-foreground transition hover:text-foreground"
      >
        {t.scroll} <ArrowDown className="h-4 w-4 animate-bounce motion-reduce:animate-none" />
      </a>
    </section>
  );
}

function HostingPage() {
  const [lang, setLang] = useState<Lang>("bn");
  const [answers, setAnswers] = useState<PlanAnswers>({ site: "store", size: 1, answered: false });

  return (
    <div>
      <Header />
      <main lang={lang} className="hosting-page">
        <SectionNav lang={lang} onLang={setLang} />
        <Hero lang={lang} onNewSite={() => setAnswers({ ...answers, size: 0, answered: true })} />
        <FeatureStory lang={lang} />
        <TrackingDemo lang={lang} />
        <PlanPicker lang={lang} answers={answers} onChange={setAnswers} />
        <MoveSite lang={lang} />
        <HelpSection lang={lang} />
      </main>
      <Footer />
    </div>
  );
}
