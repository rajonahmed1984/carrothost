import { orderHostingUrl } from "@/lib/portal";

export type Lang = "bn" | "en";
export type SiteType = "store" | "content";
export type PlanName = "Starter" | "Standard" | "Advanced";

const BN_DIGITS = "০১২৩৪৫৬৭৮৯";

/** Shows a number in the page's language: 4,200 becomes ৪,২০০ in Bangla. */
export const num = (value: string | number, lang: Lang) =>
  lang === "bn" ? String(value).replace(/\d/g, (d) => BN_DIGITS[Number(d)]) : String(value);

/**
 * Prices, storage and resource limits per plan. The limits are what the server enforces (cgroups and
 * PHP-FPM workers): per-account caps, not reserved capacity. Keep in step with /var/webuzo/cgroups and
 * /etc/webuzo-plan-limits.json on the hosting server.
 *
 * Visitor numbers are estimates worked out from CPU, RAM and PHP workers (~0.3-0.5 s of CPU per
 * uncached request, one page view per visitor every 10-15 s), not load-test results.
 */
export const PLANS: Array<{
  name: PlanName;
  yearly: string;
  monthly: string;
  storage: string;
  bandwidth: string;
  cpu: string;
  ram: string;
  workers: string;
  processes: string;
  io: string;
  visitors: Record<SiteType, { cached: string; uncached: string }>;
  checkouts: string;
  link: string;
}> = [
  {
    name: "Starter",
    yearly: "4,200",
    monthly: "350",
    storage: "5",
    bandwidth: "250",
    cpu: "1",
    ram: "1.5",
    workers: "10",
    processes: "75",
    io: "10 / 5",
    visitors: {
      store: { cached: "60–100", uncached: "20–30" },
      content: { cached: "300–500", uncached: "30–50" },
    },
    checkouts: "3–5",
    link: orderHostingUrl("starter"),
  },
  {
    name: "Standard",
    yearly: "8,400",
    monthly: "700",
    storage: "10",
    bandwidth: "500",
    cpu: "2",
    ram: "3",
    workers: "20",
    processes: "150",
    io: "25 / 12",
    visitors: {
      store: { cached: "120–200", uncached: "40–60" },
      content: { cached: "600–1,000", uncached: "70–100" },
    },
    checkouts: "6–10",
    link: orderHostingUrl("standard"),
  },
  {
    name: "Advanced",
    yearly: "12,000",
    monthly: "1,000",
    storage: "20",
    bandwidth: "1,000",
    cpu: "3",
    ram: "6",
    workers: "30",
    processes: "250",
    io: "50 / 25",
    visitors: {
      store: { cached: "200–300", uncached: "60–100" },
      content: { cached: "1,000–1,500", uncached: "120–180" },
    },
    checkouts: "10–15",
    link: orderHostingUrl("advanced"),
  },
];

export const FAQS: Record<Lang, Array<{ q: string; a: string }>> = {
  bn: [
    {
      q: "আমার জন্য কোন প্ল্যান ঠিক হবে?",
      a: "একটা সাধারণ দোকান বা নতুন সাইটের জন্য Starter যথেষ্ট। নিয়মিত Facebook অ্যাড চালালে Standard নিন। অনেক প্রোডাক্ট বা অনেক ভিজিটর থাকলে Advanced। পরে যেকোনো সময় বড় প্ল্যানে যেতে পারবেন, সাইটের কিছু সরাতে হবে না।",
    },
    {
      q: "bKash বা Nagad-এ পেমেন্ট করা যায়?",
      a: "হ্যাঁ। bKash, Nagad, Rocket, Upay আর বাংলাদেশি ডেবিট বা ক্রেডিট কার্ড, সব চলে। ডলার কার্ড বা পাসপোর্ট এনডোর্সমেন্ট লাগে না।",
    },
    {
      q: "অন্য জায়গা থেকে সাইট আনতে টাকা লাগবে?",
      a: "না, একদম ফ্রি। WhatsApp-এ শুধু সাইটের ঠিকানা দিন। বেশির ভাগ সাইট ২৪ ঘণ্টার মধ্যে চলে আসে, আর সাইট যেন বন্ধ না থাকে সেভাবেই কাজটা করা হয়।",
    },
    {
      q: "সাইট হ্যাক বা নষ্ট হলে কী হবে?",
      a: "প্রতি রাতে পুরো সাইটের ব্যাকআপ হয়, সার্ভারের বাইরে ক্লাউডে থাকে ৭ দিন। WhatsApp-এ বা ফোনে জানালেই আমরা ভালো দিনের ব্যাকআপ ফিরিয়ে দিই, আপনাকে কিছু করতে হয় না।",
    },
    {
      q: "আমি টেকনিক্যাল কিছু বুঝি না। পারব?",
      a: "পারবেন। WordPress কয়েক ক্লিকে বসে যায়। আর Facebook ট্র্যাকিং প্লাগইন আমাদের টিম ফ্রি সেটআপ করে দেয়। আটকে গেলে বাংলায় ফোন বা WhatsApp করুন, ২৪ ঘণ্টা।",
    },
    {
      q: "পছন্দ না হলে টাকা ফেরত পাব?",
      a: "হ্যাঁ, সব হোস্টিং প্ল্যানে ৩০ দিনের মানি-ব্যাক গ্যারান্টি আছে।",
    },
  ],
  en: [
    {
      q: "Which plan is right for me?",
      a: "Starter is enough for a simple store or a new site. Take Standard if you run Facebook ads regularly, and Advanced for a large catalogue or heavy traffic. You can move to a bigger plan any time without moving your files.",
    },
    {
      q: "Can I pay with bKash or Nagad?",
      a: "Yes. We accept bKash, Nagad, Rocket, Upay and Bangladeshi debit or credit cards. You don't need a dollar card or passport endorsement.",
    },
    {
      q: "Does it cost anything to move my site?",
      a: "No, it's free. Send us your website address on WhatsApp. Most sites are moved within 24 hours, and the move is planned to avoid downtime.",
    },
    {
      q: "What if my site gets hacked or breaks?",
      a: "Every night the whole site is backed up to off-site cloud storage, and the last 7 days are kept. Tell us on WhatsApp or by phone and we restore a good day's backup for you. You don't have to do anything.",
    },
    {
      q: "I'm not technical. Can I manage this?",
      a: "Yes. WordPress installs in a few clicks, and our team sets up the Facebook tracking plugin for free. If you get stuck, call or WhatsApp us in Bangla, 24 hours a day.",
    },
    {
      q: "Can I get my money back?",
      a: "Yes, every hosting plan has a 30-day money-back guarantee.",
    },
  ],
};
