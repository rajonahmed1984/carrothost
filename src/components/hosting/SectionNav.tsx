import { useEffect, useRef, useState } from "react";
import type { Lang } from "./content";

const SECTIONS: Array<{ id: string } & Record<Lang, string>> = [
  { id: "features", bn: "সুবিধা", en: "Benefits" },
  { id: "tracking", bn: "Facebook অ্যাড", en: "Facebook ads" },
  { id: "pricing", bn: "দাম", en: "Pricing" },
  { id: "move", bn: "সাইট ট্রান্সফার", en: "Move your site" },
  { id: "help", bn: "প্রশ্ন", en: "Questions" },
];

/** Sticks under the header: shows where you are, jumps between sections and switches the language. */
export function SectionNav({ lang, onLang }: { lang: Lang; onLang: (lang: Lang) => void }) {
  const [active, setActive] = useState("");
  const list = useRef<HTMLDivElement>(null);

  useEffect(() => {
    const observer = new IntersectionObserver(
      (entries) => {
        for (const entry of entries) {
          if (entry.isIntersecting) setActive(entry.target.id);
          else setActive((current) => (current === entry.target.id ? "" : current));
        }
      },
      { rootMargin: "-50% 0px -50% 0px" },
    );
    SECTIONS.forEach(({ id }) => {
      const el = document.getElementById(id);
      if (el) observer.observe(el);
    });
    return () => observer.disconnect();
  }, []);

  // Keep the current section's name visible when the row itself scrolls on a phone.
  useEffect(() => {
    const row = list.current;
    const link = row?.querySelector<HTMLElement>("[aria-current]");
    if (row) row.scrollTo({ left: link ? link.offsetLeft - 24 : 0, behavior: "smooth" });
  }, [active]);

  return (
    <nav
      aria-label={lang === "bn" ? "এই পেজের অংশ" : "Sections on this page"}
      className="sticky top-16 z-40 border-b border-border bg-background/90 backdrop-blur-md"
    >
      <div className="mx-auto flex h-12 max-w-6xl items-center gap-3 px-6">
        <div
          ref={list}
          className="relative -ml-3 flex min-w-0 flex-1 gap-1 overflow-x-auto [scrollbar-width:none]"
        >
          {SECTIONS.map((s) => (
            <a
              key={s.id}
              href={`#${s.id}`}
              aria-current={active === s.id ? "true" : undefined}
              className={`inline-flex h-10 shrink-0 items-center rounded-lg px-3 text-sm font-semibold transition ${
                active === s.id
                  ? "bg-secondary text-foreground"
                  : "text-muted-foreground hover:text-foreground"
              }`}
            >
              {s[lang]}
            </a>
          ))}
        </div>
        <button
          type="button"
          lang={lang === "bn" ? "en" : "bn"}
          onClick={() => onLang(lang === "bn" ? "en" : "bn")}
          className="h-9 shrink-0 cursor-pointer rounded-lg border border-border bg-card px-3 text-sm font-bold transition hover:border-brand-orange"
        >
          {lang === "bn" ? "English" : "বাংলা"}
        </button>
      </div>
      <div
        aria-hidden="true"
        className="ch-progress absolute inset-x-0 -bottom-px h-0.5 bg-primary"
      />
    </nav>
  );
}
