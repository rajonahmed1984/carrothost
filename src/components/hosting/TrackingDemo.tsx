import { useEffect, useRef, useState } from "react";
import { Link } from "@tanstack/react-router";
import { ArrowRight, Check, ShoppingBag, X } from "lucide-react";
import { num, type Lang } from "./content";

const COPY = {
  bn: {
    title: "১০টা অর্ডার হলো। Facebook কয়টা দেখল?",
    text: "অ্যাড-ব্লকার বা iPhone থাকলে Facebook অনেক অর্ডারের খবর পায় না। আমাদের সার্ভার খবরটা সরাসরি পাঠায়, তাই অ্যাড ভালো ক্রেতা খুঁজে নিতে পারে।",
    normal: "সাধারণ হোস্টিং",
    ours: "CarrotHost",
    compare: "কোন হোস্টিং",
    orders: "আপনার দোকানের অর্ডার",
    seen: "Facebook দেখেছে",
    lost: (n: string) => `${n}টা অর্ডারের খবর হারিয়ে গেছে`,
    few: "প্রায় সব অর্ডারের খবর পৌঁছেছে",
    note: "এটা একটা উদাহরণ। আসল সংখ্যা সাইট ও ক্রেতার ফোনভেদে আলাদা হয়।",
    facts: ["বাড়তি ফি ০ টাকা", "WordPress প্লাগইন ফ্রি", "সেটআপ আমরা করে দিই"],
    guide: "প্লাগইন ও সেটআপ গাইড",
  },
  en: {
    title: "You got 10 orders. How many did Facebook see?",
    text: "Ad-blockers and iPhones stop many orders from being reported to Facebook. Our server reports them directly, so your ads can find better buyers.",
    normal: "Ordinary hosting",
    ours: "CarrotHost",
    compare: "Hosting type",
    orders: "Orders in your shop",
    seen: "Facebook saw",
    lost: (n: string) => `${n} orders went unreported`,
    few: "Almost every order was reported",
    note: "This is an example. Real numbers depend on your site and your buyers' phones.",
    facts: ["৳0 extra fee", "Free WordPress plugin", "We set it up for you"],
    guide: "Plugin and setup guide",
  },
};

/** Orders lost in the example, by position. */
const LOST = { normal: [1, 4, 6, 9], ours: [6] };

export function TrackingDemo({ lang }: { lang: Lang }) {
  const t = COPY[lang];
  const [mode, setMode] = useState<"normal" | "ours">("normal");
  const outer = useRef<HTMLElement>(null);
  const inner = useRef<HTMLDivElement>(null);

  // While the section is pinned, scrolling past its middle switches the example to CarrotHost.
  // Only crossing the middle changes it, so a tap on the switch is never overridden while standing still.
  useEffect(() => {
    let side: boolean | null = null;
    const onScroll = () => {
      if (!outer.current || !inner.current) return;
      const travel = outer.current.offsetHeight - inner.current.offsetHeight;
      if (travel < 100) return;
      const passed = (112 - outer.current.getBoundingClientRect().top) / travel > 0.4;
      if (passed !== side && !(side === null && !passed)) setMode(passed ? "ours" : "normal");
      side = passed;
    };
    onScroll();
    window.addEventListener("scroll", onScroll, { passive: true });
    return () => window.removeEventListener("scroll", onScroll);
  }, []);

  const lost: number[] = LOST[mode];
  const seen = 10 - lost.length;

  return (
    <section
      id="tracking"
      ref={outer}
      className="scroll-mt-28 bg-[oklch(0.24_0.045_155)] text-white [@media(min-height:620px)]:h-[190svh]"
    >
      <div
        ref={inner}
        className="sticky top-28 mx-auto flex min-h-[calc(100svh-7rem)] max-w-6xl items-center px-6 py-5"
      >
        <div className="grid w-full items-center gap-5 lg:grid-cols-[5fr_6fr] lg:gap-16">
          <div>
            <h2 className="text-3xl font-extrabold leading-snug md:text-5xl md:leading-tight">
              {t.title}
            </h2>
            <p className="mt-3 max-w-md text-base leading-relaxed text-white/75 md:text-lg">
              {t.text}
            </p>
            <ul className="mt-6 hidden space-y-2 font-semibold lg:block">
              {t.facts.map((fact) => (
                <li key={fact} className="flex items-center gap-2">
                  <Check className="h-4 w-4 text-[oklch(0.8_0.16_150)]" /> {fact}
                </li>
              ))}
            </ul>
            <Link
              to="/wordpress-plugin"
              className="mt-6 hidden items-center gap-1.5 font-semibold underline decoration-white/40 underline-offset-4 hover:decoration-white lg:inline-flex"
            >
              {t.guide} <ArrowRight className="h-4 w-4" />
            </Link>
          </div>

          <div>
            <div
              role="group"
              aria-label={t.compare}
              className="grid grid-cols-2 rounded-2xl bg-white/10 p-1 text-sm font-bold sm:text-base"
            >
              {(["normal", "ours"] as const).map((m) => (
                <button
                  key={m}
                  type="button"
                  aria-pressed={mode === m}
                  onClick={() => setMode(m)}
                  className={`min-h-11 cursor-pointer rounded-xl px-3 transition ${
                    mode === m
                      ? "bg-white text-[oklch(0.24_0.045_155)]"
                      : "text-white/75 hover:text-white"
                  }`}
                >
                  {t[m]}
                </button>
              ))}
            </div>

            <div className="mt-4 flex items-center gap-5 border-b border-white/15 pb-4 lg:mt-6 lg:pb-5">
              <div>
                <div className="text-sm font-semibold text-white/75">{t.seen}</div>
                <p className="mt-1 text-base font-bold sm:text-lg" aria-live="polite">
                  {mode === "normal" ? t.lost(num(lost.length, lang)) : t.few}
                </p>
              </div>
              <div className="order-first shrink-0 text-6xl font-extrabold leading-none tabular-nums sm:text-7xl">
                <span
                  key={seen}
                  className="inline-block animate-in fade-in zoom-in-75 duration-300 motion-reduce:animate-none"
                >
                  {num(seen, lang)}
                </span>
                <span className="text-3xl text-white/50">/{num(10, lang)}</span>
              </div>
            </div>

            <div className="mt-4 text-sm font-semibold text-white/75 lg:mt-6">{t.orders}</div>
            <div className="mt-3 grid grid-cols-5 gap-2 sm:gap-3">
              {Array.from({ length: 10 }, (_, i) => {
                const isLost = lost.includes(i);
                return (
                  <div
                    key={i}
                    style={{ transitionDelay: `${i * 40}ms` }}
                    className={`relative flex h-12 items-center justify-center rounded-2xl border transition duration-500 sm:h-20 ${
                      isLost
                        ? "scale-90 border-dashed border-white/30 text-white/40"
                        : "border-transparent bg-[oklch(0.55_0.14_150)] text-white"
                    }`}
                  >
                    <ShoppingBag className="h-6 w-6 sm:h-7 sm:w-7" strokeWidth={1.75} />
                    {isLost && (
                      <X className="absolute right-1.5 top-1.5 h-3.5 w-3.5 text-[oklch(0.75_0.17_27)]" />
                    )}
                  </div>
                );
              })}
            </div>
            <p className="mt-3 text-xs text-white/65">{t.note}</p>

            <div className="mt-4 flex flex-wrap items-center gap-x-4 gap-y-1 text-sm font-semibold lg:hidden">
              <span>{t.facts[0]}</span>
              <Link
                to="/wordpress-plugin"
                className="inline-flex min-h-11 items-center gap-1 underline underline-offset-4"
              >
                {t.guide} <ArrowRight className="h-4 w-4" />
              </Link>
            </div>
          </div>
        </div>
      </div>
    </section>
  );
}
