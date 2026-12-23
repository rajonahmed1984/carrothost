import type { ReactNode } from "react";
import { Link } from "@tanstack/react-router";
import { ChevronDown, Download, Phone } from "lucide-react";
import { SST_PLUGIN_VERSION } from "@/components/ServerSideTrackerMockup";
import { WhatsAppIcon } from "@/components/WhatsAppButton";
import { PHONE_DISPLAY, PHONE_TEL, waLink } from "@/lib/contact";
import { FAQS, num, PLANS, type Lang } from "./content";

const COPY = {
  bn: {
    title: "আর কিছু জানতে চান?",
    text: "বাংলায় কথা বলুন, দিনরাত ২৪ ঘণ্টা।",
    techTitle: "টেকনিক্যাল তথ্য",
    techText: "ডেভেলপার বা এজেন্সি হলে এখানে বিস্তারিত আছে।",
    resources: {
      title: "CPU, RAM ও ভিজিটর লিমিট",
      rows: [
        "CPU কোর",
        "RAM (সর্বোচ্চ)",
        "PHP workers",
        "প্রসেস লিমিট",
        "ডিস্ক read / write",
        "দোকান: ক্যাশ সহ ভিজিটর",
        "দোকান: ক্যাশ ছাড়া",
        "দোকান: একসাথে চেকআউট",
        "ব্লগ: ক্যাশ সহ ভিজিটর",
        "ব্লগ: ক্যাশ ছাড়া",
      ],
      note: "এগুলো প্রতি অ্যাকাউন্টের সর্বোচ্চ সীমা। ভিজিটরের সংখ্যা আনুমানিক: প্রতি আনক্যাশড পেজে ০.৩–০.৫ সেকেন্ড CPU আর ভিজিটর প্রতি ১০–১৫ সেকেন্ডে একটা পেজ ধরে। ভারী থিম বা অনেক প্লাগইনে ৩০–৫০% কমতে পারে।",
    },
    security: {
      title: "সিকিউরিটি ও ব্যাকআপ",
      items: [
        "OWASP নিয়মের ফায়ারওয়াল (WAF): SQL injection, XSS ও স্ক্যানার আটকায়",
        "ফাইল বদলালেই ম্যালওয়্যার স্ক্যান, প্রতি রাতে পুরো স্ক্যান",
        "প্রতি রাতে WordPress core ও WordPress.org প্লাগইন যাচাই, বদলে গেলে নিজে থেকে ঠিক হয়",
        "ইমেইল, FTP ও SSH-এ পাসওয়ার্ড অনুমান করার চেষ্টা ব্লক",
        "প্রতিটি অ্যাকাউন্ট আলাদা, অন্য গ্রাহক আপনার ফাইল দেখতে পারে না",
        "প্রতি ৫ মিনিটে সাইট চেক, সমস্যা হলে ১০ মিনিটের মধ্যে টিম খবর পায়",
        "ফাইল, ডাটাবেস ও ইমেইলের রাতের ব্যাকআপ, সার্ভারের বাইরে ৭ দিন",
      ],
      status: "সার্ভারের লাইভ স্ট্যাটাস দেখুন",
    },
    panel: {
      title: "কন্ট্রোল প্যানেল (Webuzo)",
      items: [
        "WordPress, WooCommerce, Laravel সহ ৪৫০+ অ্যাপ ইনস্টলার, ক্লোন ও স্টেজিং",
        "PHP 8.3, 8.4 ও 8.5, প্রতি ডোমেইনে আলাদা, OPcache চালু",
        "নিজের ডোমেইনে ইমেইল: IMAP, POP3, SMTP, Roundcube ওয়েবমেইল, স্প্যাম ফিল্টার",
        "MySQL, phpMyAdmin, ফাইল ম্যানেজার, php.ini সেটিং",
        "DNS ম্যানেজার, ফ্রি Let's Encrypt SSL, নিজে থেকে রিনিউ",
        "Speedy Cache ও NVMe SSD",
      ],
    },
    sst: {
      title: "Server-side tracking ও Stape.io তুলনা",
      text: "Meta CAPI ও GTM আপনার নিজের ডোমেইন থেকে চলে, সরাসরি Nginx-এর ভেতরে। আলাদা Node.js বা Docker সার্ভার লাগে না। WooCommerce-এর ViewContent, AddToCart, InitiateCheckout ও Purchase নিজে থেকেই ট্র্যাক হয়।",
      cols: ["", "CarrotHost", "Stape.io", "Google Cloud"],
      rows: [
        ["মাসিক ফি", "০ টাকা, হোস্টিংয়ের সাথে", "$20–$100+", "$120+"],
        ["পেমেন্ট", "bKash, Nagad, কার্ড", "ডলার কার্ড", "ডলার কার্ড"],
        ["সার্ভার", "Nginx-এর ভেতরে", "Docker / Node.js", "Cloud Run"],
        ["সাপোর্ট", "বাংলা, ফোন ও WhatsApp", "ইংরেজি, ইমেইল", "পেইড প্ল্যান"],
      ],
      download: "প্লাগইন ডাউনলোড",
      guide: "সেটআপ গাইড",
    },
  },
  en: {
    title: "Anything else?",
    text: "Talk to us in Bangla or English, day or night.",
    techTitle: "Technical details",
    techText: "For developers and agencies who want the specifics.",
    resources: {
      title: "CPU, RAM and visitor limits",
      rows: [
        "CPU cores",
        "RAM (max)",
        "PHP workers",
        "Process limit",
        "Disk read / write",
        "Store: visitors, cached",
        "Store: visitors, uncached",
        "Store: checkouts at once",
        "Blog: visitors, cached",
        "Blog: visitors, uncached",
      ],
      note: "These are per-account maximums. Visitor numbers are estimates, assuming 0.3–0.5 s of CPU per uncached page and one page view per visitor every 10–15 seconds. Heavy themes or many plugins can lower them by 30–50%.",
    },
    security: {
      title: "Security and backups",
      items: [
        "Web application firewall with OWASP rules: blocks SQL injection, XSS and scanners",
        "Malware scan whenever a file changes, plus a full scan every night",
        "WordPress core and WordPress.org plugins verified nightly and repaired if modified",
        "Password guessing on email, FTP and SSH is blocked",
        "Every account is isolated, so other customers can't read your files",
        "Sites checked every 5 minutes, with our team alerted within 10 minutes of a problem",
        "Nightly backup of files, database and email, kept off the server for 7 days",
      ],
      status: "See live server status",
    },
    panel: {
      title: "Control panel (Webuzo)",
      items: [
        "Installer for WordPress, WooCommerce, Laravel and 450+ apps, with cloning and staging",
        "PHP 8.3, 8.4 and 8.5 per domain, with OPcache on",
        "Email on your domain: IMAP, POP3, SMTP, Roundcube webmail, spam filter",
        "MySQL, phpMyAdmin, file manager, php.ini settings",
        "DNS manager and free Let's Encrypt SSL that renews itself",
        "Speedy Cache and NVMe SSD",
      ],
    },
    sst: {
      title: "Server-side tracking vs Stape.io",
      text: "Meta CAPI and GTM run on your own domain, inside Nginx itself, with no separate Node.js or Docker server. WooCommerce ViewContent, AddToCart, InitiateCheckout and Purchase are tracked automatically.",
      cols: ["", "CarrotHost", "Stape.io", "Google Cloud"],
      rows: [
        ["Monthly fee", "৳0, with hosting", "$20–$100+", "$120+"],
        ["Payment", "bKash, Nagad, card", "Dollar card", "Dollar card"],
        ["Server", "Inside Nginx", "Docker / Node.js", "Cloud Run"],
        ["Support", "Bangla, phone and WhatsApp", "English, email", "Paid plans"],
      ],
      download: "Download plugin",
      guide: "Setup guide",
    },
  },
};

function Fold({
  title,
  anchor,
  children,
}: {
  title: string;
  anchor?: string;
  children: ReactNode;
}) {
  return (
    <details className="group border-b border-border">
      <summary className="flex min-h-14 cursor-pointer list-none items-center justify-between gap-4 py-4 text-lg font-bold transition hover:text-brand-orange [&::-webkit-details-marker]:hidden">
        {title}
        <ChevronDown className="h-5 w-5 shrink-0 text-brand-green transition-transform group-open:rotate-180" />
      </summary>
      {/* The anchor sits inside, so a link to it opens the fold in browsers that support that. */}
      <div id={anchor} className="scroll-mt-44 pb-6 leading-relaxed text-muted-foreground">
        {children}
      </div>
    </details>
  );
}

function Table({ head, rows }: { head: string[]; rows: string[][] }) {
  return (
    <div className="overflow-x-auto rounded-2xl border border-border">
      <table className="w-full min-w-[560px] text-left text-sm">
        <thead className="bg-secondary text-foreground">
          <tr>
            {head.map((h, i) => (
              <th key={i} scope="col" className="px-4 py-3 font-bold">
                {h}
              </th>
            ))}
          </tr>
        </thead>
        <tbody className="divide-y divide-border">
          {rows.map((row) => (
            <tr key={row[0]}>
              {row.map((cell, i) =>
                i === 0 ? (
                  <th key={i} scope="row" className="px-4 py-2.5 font-normal">
                    {cell}
                  </th>
                ) : (
                  <td
                    key={i}
                    className={`px-4 py-2.5 tabular-nums ${i === 1 ? "font-bold text-foreground" : ""}`}
                  >
                    {cell}
                  </td>
                ),
              )}
            </tr>
          ))}
        </tbody>
      </table>
    </div>
  );
}

function Bullets({ items }: { items: string[] }) {
  return (
    <ul className="list-disc space-y-2 pl-5 marker:text-brand-green">
      {items.map((item) => (
        <li key={item}>{item}</li>
      ))}
    </ul>
  );
}

export function HelpSection({ lang }: { lang: Lang }) {
  const t = COPY[lang];
  const zip = `/carrothost-server-side-tracker-${SST_PLUGIN_VERSION}.zip`;
  const values: Array<(p: (typeof PLANS)[number]) => string> = [
    (p) => p.cpu,
    (p) => `${p.ram} GB`,
    (p) => p.workers,
    (p) => p.processes,
    (p) => `${p.io} MB/s`,
    (p) => p.visitors.store.cached,
    (p) => p.visitors.store.uncached,
    (p) => p.checkouts,
    (p) => p.visitors.content.cached,
    (p) => p.visitors.content.uncached,
  ];

  return (
    <section id="help" className="scroll-mt-28 bg-background py-16 md:py-24">
      <div className="mx-auto grid max-w-6xl gap-12 px-6 lg:grid-cols-[4fr_7fr] lg:gap-16">
        <div>
          <div className="lg:sticky lg:top-40">
            <h2 className="text-3xl font-extrabold leading-snug md:text-5xl md:leading-tight">
              {t.title}
            </h2>
            <p className="mt-3 text-lg text-muted-foreground">{t.text}</p>
            <div className="mt-6 flex flex-col gap-3 sm:flex-row lg:max-w-xs lg:flex-col">
              <a
                href={waLink()}
                target="_blank"
                rel="noopener noreferrer"
                className="inline-flex min-h-12 items-center justify-center gap-2 rounded-2xl bg-[#25D366] px-5 font-bold text-[oklch(0.22_0.05_155)] transition hover:opacity-90"
              >
                <WhatsAppIcon className="h-5 w-5" /> WhatsApp
              </a>
              <a
                href={PHONE_TEL}
                className="inline-flex min-h-12 items-center justify-center gap-2 rounded-2xl border border-border bg-card px-5 font-bold transition hover:border-brand-orange"
              >
                <Phone className="h-5 w-5" /> {PHONE_DISPLAY}
              </a>
            </div>
          </div>
        </div>

        <div className="min-w-0">
          <div className="border-t border-border">
            {FAQS[lang].map((faq) => (
              <Fold key={faq.q} title={faq.q}>
                <p className="max-w-prose">{faq.a}</p>
              </Fold>
            ))}
          </div>

          <h3 className="mt-14 text-2xl font-extrabold">{t.techTitle}</h3>
          <p className="mt-1 text-muted-foreground">{t.techText}</p>
          <div className="mt-4 border-t border-border">
            <Fold title={t.resources.title} anchor="plan-capacity">
              <Table
                head={["", ...PLANS.map((p) => p.name)]}
                rows={t.resources.rows.map((label, i) => [
                  label,
                  ...PLANS.map((p) => num(values[i](p), lang)),
                ])}
              />
              <p className="mt-3 text-sm">{t.resources.note}</p>
            </Fold>
            <Fold title={t.security.title}>
              <Bullets items={t.security.items} />
              <Link
                to="/system-status"
                className="mt-4 inline-block font-bold text-brand-orange hover:underline"
              >
                {t.security.status}
              </Link>
            </Fold>
            <Fold title={t.panel.title}>
              <Bullets items={t.panel.items} />
            </Fold>
            <Fold title={t.sst.title} anchor="wordpress-plugin">
              <p className="mb-4">{t.sst.text}</p>
              <Table head={t.sst.cols} rows={t.sst.rows} />
              <div className="mt-4 flex flex-wrap items-center gap-x-6 gap-y-2 font-bold">
                <a
                  href={zip}
                  download
                  className="inline-flex min-h-11 items-center gap-2 text-brand-orange hover:underline"
                >
                  <Download className="h-4 w-4" /> {t.sst.download} (v{SST_PLUGIN_VERSION})
                </a>
                <Link
                  to="/wordpress-plugin"
                  className="inline-flex min-h-11 items-center text-brand-orange hover:underline"
                >
                  {t.sst.guide}
                </Link>
              </div>
            </Fold>
          </div>
        </div>
      </div>
    </section>
  );
}
