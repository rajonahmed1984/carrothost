import { useEffect, useRef, useState, type ReactNode } from "react";
import {
  Bug,
  Check,
  Database,
  FolderOpen,
  Globe,
  Headphones,
  History,
  Lock,
  Mail,
  RotateCw,
  Shirt,
  ShieldCheck,
  ShoppingBag,
  TriangleAlert,
  Watch,
  type LucideIcon,
} from "lucide-react";
import { num, type Lang } from "./content";

const COPY = {
  bn: {
    steps: [
      {
        title: "সাইট খোলে দ্রুত",
        text: "ক্রেতা অপেক্ষা করে না। দ্রুত NVMe স্টোরেজ আর বিল্ট-ইন ক্যাশ আপনার পেজ তৈরি রাখে।",
      },
      {
        title: "হ্যাকার আটকে যায়",
        text: "ফায়ারওয়াল খারাপ রিকোয়েস্ট আটকায়, ভাইরাস স্ক্যান চলে সব সময়। আলাদা প্লাগইন কিনতে হয় না।",
      },
      {
        title: "ভুল হলেও ফেরা যায়",
        text: "প্রতি রাতে পুরো সাইটের ব্যাকআপ হয়। শেষ ৭ দিনের যেকোনো দিনের কথা বলুন, আমরা ফিরিয়ে দেব।",
      },
      {
        title: "নিজেই চালাতে পারবেন",
        text: "WordPress, ইমেইল, ফাইল, সব এক জায়গায়। কোনো কোড জানতে হয় না।",
      },
    ],
    shop: "আমার দোকান",
    reload: "আবার খুলুন",
    loaded: "পেজ তৈরি",
    attack: "হ্যাক করে দেখুন",
    guard: "ফায়ারওয়াল চালু আছে",
    blocked: (n: string) => `${n}টি আক্রমণ আটকানো হয়েছে`,
    breakIt: "সাইট নষ্ট করুন",
    healthy: "শেষ ৭ রাতের ব্যাকআপ আছে",
    broken: "সাইট নষ্ট! কোন দিনের সাইট ফেরত চান?",
    brokenShop: "সাইট খুলছে না",
    restored: (day: string) => `আমরা ${day}বারের সাইট ফিরিয়ে দিয়েছি`,
    days: ["শনি", "রবি", "সোম", "মঙ্গল", "বুধ", "বৃহস্পতি", "শুক্র"],
    daysShort: ["শনি", "রবি", "সোম", "মঙ্গল", "বুধ", "বৃহঃ", "শুক্র"],
    panelHint: "যেকোনো একটায় চাপ দিন",
    panel: [
      ["WordPress", "কয়েক ক্লিকে WordPress বসে যায়, সাথে আরও ৪৫০+ অ্যাপ"],
      ["ইমেইল", "নিজের নামে ইমেইল খুলুন: info@yourdomain.com"],
      ["ফাইল", "ব্রাউজার থেকেই ফাইল আপলোড আর এডিট"],
      ["ডাটাবেস", "ডাটাবেস তৈরি আর দেখাশোনা, phpMyAdmin সহ"],
      ["SSL", "ফ্রি SSL নিজে থেকেই চালু আর রিনিউ হয়"],
      ["ডোমেইন", "ডোমেইন আর DNS সেটিং এক জায়গা থেকেই"],
    ],
  },
  en: {
    steps: [
      {
        title: "Your site opens fast",
        text: "Buyers don't wait. Fast NVMe storage and a built-in cache keep your pages ready.",
      },
      {
        title: "Hackers get stopped",
        text: "A firewall blocks bad requests and virus scanning never stops. No security plugin to buy.",
      },
      {
        title: "Mistakes can be undone",
        text: "The whole site is backed up every night and kept for 7 days. Tell us the day and we'll bring it back.",
      },
      {
        title: "You can run it yourself",
        text: "WordPress, email and files in one place. No coding needed.",
      },
    ],
    shop: "My Shop",
    reload: "Open again",
    loaded: "Page ready",
    attack: "Try to hack it",
    guard: "Firewall is on",
    blocked: (n: string) => (n === "1" ? "1 attack blocked" : `${n} attacks blocked`),
    breakIt: "Break the site",
    healthy: "The last 7 nights are backed up",
    broken: "Site broken! Which day do you want back?",
    brokenShop: "Site can't open",
    restored: (day: string) => `We brought back ${day}'s site`,
    days: ["Saturday", "Sunday", "Monday", "Tuesday", "Wednesday", "Thursday", "Friday"],
    daysShort: ["Sat", "Sun", "Mon", "Tue", "Wed", "Thu", "Fri"],
    panelHint: "Tap any one",
    panel: [
      ["WordPress", "Install WordPress in a few clicks, plus 450+ other apps"],
      ["Email", "Get email on your own name: info@yourdomain.com"],
      ["Files", "Upload and edit files from your browser"],
      ["Database", "Create and manage databases, phpMyAdmin included"],
      ["SSL", "Free SSL turns on and renews by itself"],
      ["Domain", "Domain and DNS settings in one place"],
    ],
  },
};

type Copy = (typeof COPY)["bn"];

const PRODUCTS: Array<{ icon: LucideIcon; price: string; tint: string }> = [
  { icon: Shirt, price: "650", tint: "bg-brand-orange/12 text-brand-orange" },
  { icon: Watch, price: "1,250", tint: "bg-brand-green/12 text-brand-green" },
  { icon: Headphones, price: "990", tint: "bg-brand-green/12 text-brand-green" },
  { icon: ShoppingBag, price: "780", tint: "bg-brand-orange/12 text-brand-orange" },
];

const sceneButton =
  "inline-flex min-h-11 shrink-0 cursor-pointer items-center gap-2 rounded-xl bg-foreground px-4 text-sm font-bold text-background transition hover:opacity-90 active:scale-95";

/** The customer's own shop, the thing every scene acts on. */
function ShopWindow({
  t,
  lang,
  broken,
  run = 0,
}: {
  t: Copy;
  lang: Lang;
  broken?: boolean;
  run?: number;
}) {
  return (
    <div
      className={`w-full max-w-sm overflow-hidden rounded-2xl border bg-card shadow-elegant transition-colors ${
        broken ? "border-destructive" : "border-border"
      }`}
    >
      <div className="flex items-center gap-2 border-b border-border px-3 py-2 text-xs text-muted-foreground">
        {broken ? (
          <TriangleAlert className="h-3.5 w-3.5 text-destructive" />
        ) : (
          <Lock className="h-3.5 w-3.5 text-brand-green" />
        )}
        yourdomain.com
      </div>
      {broken ? (
        <div className="flex h-[196px] flex-col items-center justify-center gap-3 text-destructive">
          <TriangleAlert className="h-10 w-10" strokeWidth={1.5} />
          <span className="font-bold">{t.brokenShop}</span>
        </div>
      ) : (
        <div className="h-[196px] p-3">
          <div className="flex items-center justify-between text-sm font-bold">
            {t.shop}
            <ShoppingBag className="h-4 w-4 text-muted-foreground" />
          </div>
          <div className="mt-3 grid grid-cols-2 gap-2">
            {PRODUCTS.map((p, i) => (
              <div key={p.price} className="rounded-xl bg-secondary">
                <div
                  key={run}
                  className={`flex h-[66px] items-center justify-between rounded-xl px-3 animate-in fade-in zoom-in-90 fill-mode-both duration-300 motion-reduce:animate-none ${p.tint}`}
                  style={{ animationDelay: `${150 + i * 90}ms` }}
                >
                  <p.icon className="h-7 w-7" strokeWidth={1.5} />
                  <span className="text-sm font-bold text-foreground">৳{num(p.price, lang)}</span>
                </div>
              </div>
            ))}
          </div>
        </div>
      )}
    </div>
  );
}

function SceneFrame({
  status,
  action,
  children,
}: {
  status: ReactNode;
  action?: ReactNode;
  children: ReactNode;
}) {
  return (
    <div className="flex h-[440px] w-full flex-col overflow-clip rounded-3xl border border-border bg-secondary p-4 sm:h-[470px] sm:p-6">
      <div className="relative flex min-h-0 flex-1 flex-col items-center justify-center">
        {children}
      </div>
      <div className="flex min-h-11 items-center justify-between gap-3 border-t border-border pt-4">
        <p className="text-sm font-semibold" aria-live="polite">
          {status}
        </p>
        {action}
      </div>
    </div>
  );
}

function FastScene({ t, lang }: { t: Copy; lang: Lang }) {
  const [run, setRun] = useState(0);
  return (
    <SceneFrame
      status={
        <span className="flex items-center gap-1.5 text-brand-green">
          <Check className="h-4 w-4" /> {t.loaded}
        </span>
      }
      action={
        <button type="button" className={sceneButton} onClick={() => setRun((r) => r + 1)}>
          <RotateCw className="h-4 w-4" /> {t.reload}
        </button>
      }
    >
      <ShopWindow t={t} lang={lang} run={run} />
    </SceneFrame>
  );
}

function SafeScene({ t, lang }: { t: Copy; lang: Lang }) {
  const [hits, setHits] = useState(0);
  return (
    <SceneFrame
      status={hits === 0 ? t.guard : t.blocked(num(hits, lang))}
      action={
        <button type="button" className={sceneButton} onClick={() => setHits((h) => h + 1)}>
          <Bug className="h-4 w-4" /> {t.attack}
        </button>
      }
    >
      <div className="relative flex w-full max-w-sm justify-center rounded-[1.4rem] outline-2 outline-offset-8 outline-brand-green/50">
        <ShopWindow t={t} lang={lang} />
        <span
          key={hits}
          className="ch-shield absolute -right-2 -top-6 sm:-right-4 flex h-14 w-14 items-center justify-center rounded-full bg-brand-green text-white shadow-elegant"
        >
          <ShieldCheck className="h-7 w-7" />
        </span>
        {hits > 0 && (
          <span
            key={`bug-${hits}`}
            aria-hidden="true"
            className="ch-attack absolute -right-2 -top-12 sm:-right-6 flex h-10 w-10 items-center justify-center rounded-full bg-destructive text-white"
          >
            <Bug className="h-5 w-5" />
          </span>
        )}
      </div>
    </SceneFrame>
  );
}

function BackupScene({ t, lang }: { t: Copy; lang: Lang }) {
  const [broken, setBroken] = useState(false);
  const [restored, setRestored] = useState<number | null>(null);
  return (
    <SceneFrame
      status={broken ? t.broken : restored !== null ? t.restored(t.days[restored]) : t.healthy}
      action={
        !broken && (
          <button type="button" className={sceneButton} onClick={() => setBroken(true)}>
            <TriangleAlert className="h-4 w-4" /> {t.breakIt}
          </button>
        )
      }
    >
      <ShopWindow t={t} lang={lang} broken={broken} run={restored ?? 0} />
      <div className="mt-4 grid w-full max-w-sm grid-cols-7 gap-1.5">
        {t.daysShort.map((day, i) => (
          <button
            key={day}
            type="button"
            disabled={!broken}
            aria-label={t.days[i]}
            onClick={() => {
              setRestored(i);
              setBroken(false);
            }}
            className={`flex h-14 flex-col items-center justify-center gap-1 rounded-xl border text-[11px] font-semibold transition ${
              broken
                ? "cursor-pointer border-brand-green bg-card text-foreground hover:bg-brand-green hover:text-white"
                : restored === i
                  ? "border-brand-green bg-brand-green text-white"
                  : "border-border bg-card text-muted-foreground"
            }`}
          >
            <History className="h-4 w-4" />
            {day}
          </button>
        ))}
      </div>
    </SceneFrame>
  );
}

const PANEL_ICONS: LucideIcon[] = [ShoppingBag, Mail, FolderOpen, Database, Lock, Globe];

function PanelScene({ t }: { t: Copy }) {
  const [picked, setPicked] = useState<number | null>(null);
  return (
    <SceneFrame status={picked === null ? t.panelHint : t.panel[picked][1]}>
      <div className="grid w-full max-w-md grid-cols-2 gap-3 sm:grid-cols-3">
        {t.panel.map(([name], i) => {
          const Icon = PANEL_ICONS[i];
          return (
            <button
              key={name}
              type="button"
              aria-pressed={picked === i}
              onClick={() => setPicked(i)}
              className={`flex h-24 cursor-pointer flex-col items-center justify-center gap-2 rounded-2xl border text-sm font-bold transition active:scale-95 sm:h-32 ${
                picked === i
                  ? "border-brand-orange bg-brand-orange text-white"
                  : "border-border bg-card hover:border-brand-orange"
              }`}
            >
              {i === 0 ? (
                <span className="flex h-7 w-7 items-center justify-center rounded-full border-2 border-current font-serif text-base leading-none">
                  W
                </span>
              ) : (
                <Icon className="h-7 w-7" strokeWidth={1.5} />
              )}
              {name}
            </button>
          );
        })}
      </div>
    </SceneFrame>
  );
}

const SCENES = [FastScene, SafeScene, BackupScene, PanelScene];

/** On wide screens the scene stays put and changes as the text scrolls; on phones each step has its own. */
export function FeatureStory({ lang }: { lang: Lang }) {
  const t = COPY[lang];
  const [active, setActive] = useState(0);
  const steps = useRef<Array<HTMLLIElement | null>>([]);

  useEffect(() => {
    const observer = new IntersectionObserver(
      (entries) => {
        for (const entry of entries) {
          if (entry.isIntersecting) setActive(steps.current.indexOf(entry.target as HTMLLIElement));
        }
      },
      { rootMargin: "-50% 0px -50% 0px" },
    );
    steps.current.forEach((el) => el && observer.observe(el));
    return () => observer.disconnect();
  }, []);

  const ActiveScene = SCENES[active];

  return (
    <section id="features" className="scroll-mt-28 border-b border-border bg-card">
      <div className="mx-auto grid max-w-6xl gap-x-16 px-6 lg:grid-cols-[5fr_6fr]">
        <ol>
          {t.steps.map((step, i) => {
            const Scene = SCENES[i];
            return (
              <li
                key={i}
                ref={(el) => {
                  steps.current[i] = el;
                }}
                className="flex flex-col justify-center py-14 lg:min-h-[80svh] lg:py-0"
              >
                <div
                  className={`transition-opacity duration-500 ${active === i ? "" : "lg:opacity-30"}`}
                >
                  <h2 className="text-3xl font-extrabold leading-snug md:text-5xl md:leading-tight">
                    {step.title}
                  </h2>
                  <p className="mt-4 max-w-md text-lg leading-relaxed text-muted-foreground">
                    {step.text}
                  </p>
                </div>
                <div className="ch-rise mt-8 lg:hidden">
                  <Scene t={t} lang={lang} />
                </div>
              </li>
            );
          })}
        </ol>
        <div className="hidden lg:block">
          <div className="sticky top-28 flex h-[calc(100svh-7rem)] items-center">
            <div
              key={active}
              className="w-full animate-in fade-in slide-in-from-bottom-4 duration-500 motion-reduce:animate-none"
            >
              <ActiveScene t={t} lang={lang} />
            </div>
          </div>
        </div>
      </div>
    </section>
  );
}
