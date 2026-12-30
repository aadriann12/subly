import { z } from "zod";
import Decimal from "decimal.js";
export const D = Decimal;
export const money = z.string().regex(/^\d{1,9}(\.\d{1,2})?$/);
export const currency = z.enum(["EUR", "USD", "GBP"]);
export const date = z.iso
  .date()
  .refine((x) => x >= "1900-01-01" && x <= "9999-12-31");
export const id = z.uuid().toLowerCase();
const safeText = (size: number) =>
  z
    .string()
    .trim()
    .max(size)
    .refine((v) => !/(?:^|[^0-9])(?:[0-9][ -]?){13,19}(?:$|[^0-9])/.test(v));
const short = safeText(100),
  text = safeText(2000),
  optionalDate = z.union([date, z.literal("")]).default("");
export const periods = [
  "daily",
  "weekly",
  "fortnight",
  "monthly",
  "bimonthly",
  "quarter",
  "half",
  "year",
  "years",
  "custom",
  "once",
  "prepaid",
] as const;
export const states = [
  "active",
  "paused",
  "cancelled",
  "ending",
  "trial",
  "expired",
  "pending",
] as const;
export const offsets = z.string().regex(/^\d{1,3}(,\s*\d{1,3}){0,15}$/);
export const sub = z
  .object({
    id,
    name: short.refine((v) => v.length > 0),
    price: money,
    currency,
    period: z.enum(periods),
    state: z.enum(states),
    start: date,
    next: date,
    end: optionalDate,
    deadline: optionalDate,
    trial: optionalDate,
    category: short.default("Otros"),
    provider: short.default(""),
    tax: money.refine((v) => +v <= 100).default("0"),
    discount: money.default("0"),
    until: optionalDate,
    interval: z.coerce.number().int().min(1).max(3650).default(1),
    auto: z.boolean().default(true),
    archived: z.boolean().default(false),
    method: short.default(""),
    account: short.default(""),
    plan: short.default(""),
    notes: text.default(""),
    description: text.default(""),
    tags: text.default(""),
    people: text.default(""),
    usage: z.enum(["unknown", "low", "medium", "high"]).default("unknown"),
    rating: z.coerce.number().int().min(0).max(5).default(0),
    url: z
      .union([z.literal(""), z.url({ protocol: /^https$/ }).max(500)])
      .default(""),
    days: z.union([z.literal(""), offsets]).default(""),
    annual: money.or(z.literal("")).default(""),
    shareable: z.boolean().default(false),
    individual: money.or(z.literal("")).default(""),
  })
  .refine(
    (s) =>
      s.next >= s.start &&
      (!s.end || s.end >= s.start) &&
      (!s.discount || +s.discount <= +s.price) &&
      (!s.individual || +s.individual <= +s.price) &&
      (s.state !== "trial" || !!s.trial) &&
      (s.state !== "ending" || !!s.end) &&
      (s.period !== "prepaid" || !!s.end),
  );
export type Sub = z.infer<typeof sub>;
const manualRates = z.object({
  EUR: z.literal("1"),
  USD: z
    .string()
    .regex(/^\d{1,5}(\.\d{1,8})?$/)
    .refine((v) => +v > 0)
    .optional(),
  GBP: z
    .string()
    .regex(/^\d{1,5}(\.\d{1,8})?$/)
    .refine((v) => +v > 0)
    .optional(),
});
export const settings = z.object({
  name: short.default(""),
  country: short.default("España"),
  lang: z.enum(["es", "en"]).default("es"),
  currency: currency.default("EUR"),
  zone: short
    .refine((v) => {
      try {
        new Intl.DateTimeFormat("es", { timeZone: v });
        return !!v;
      } catch {
        return false;
      }
    })
    .default("Europe/Madrid"),
  theme: z.enum(["system", "light", "dark"]).default("system"),
  first: z.enum(["0", "1"]).default("1"),
  format: z.enum(["local", "ISO"]).default("local"),
  budget: money.default("0"),
  yearly: money.default("0"),
  goal: money.default("0"),
  reduce: money.refine((v) => +v <= 100).default("0"),
  categories: text.default(""),
  tags: text.default(""),
  done: z.boolean().default(false),
  email: z.boolean().default(false),
  push: z.boolean().default(false),
  weekly: z.boolean().default(false),
  monthly: z.boolean().default(false),
  days: offsets.default("0,1,3"),
  thresholds: offsets
    .refine((x) => x.split(",").every((n) => +n > 0 && +n <= 100))
    .default("50,75,90,100"),
  modules: z
    .array(z.enum(["trend", "categories", "upcoming", "expensive", "alerts"]))
    .max(5)
    .refine((v) => new Set(v).size === v.length)
    .default(() => [
      "trend" as const,
      "categories" as const,
      "upcoming" as const,
      "expensive" as const,
      "alerts" as const,
    ]),
  manual: manualRates.default(() => ({ EUR: "1" as const })),
  rateDate: optionalDate,
});
export type Settings = z.infer<typeof settings>;
export const initial: Settings = {
  name: "",
  country: "España",
  lang: "es",
  currency: "EUR",
  zone: "Europe/Madrid",
  theme: "system",
  first: "1",
  format: "local",
  budget: "0",
  yearly: "0",
  goal: "0",
  reduce: "0",
  categories: "",
  tags: "",
  done: false,
  email: false,
  push: false,
  weekly: false,
  monthly: false,
  days: "0,1,3",
  thresholds: "50,75,90,100",
  modules: ["trend", "categories", "upcoming", "expensive", "alerts"],
  manual: { EUR: "1" },
  rateDate: "",
};
export const payment = z.object({
  id,
  sub: id,
  kind: z.enum(["paid", "refund", "failed", "discount"]),
  due: date,
  date,
  amount: money,
  currency,
  rates: manualRates,
  rateDate: optionalDate,
  method: short,
  provider: short,
  category: short,
});
export type Payment = z.infer<typeof payment>;
export const method = z
  .object({
    id,
    name: short.refine((v) => v.length > 0),
    type: short,
    bank: short,
    last: z.string().regex(/^(\d{4})?$/),
    expiry: z.string().regex(/^(?:[0-9]{4}-(?:0[1-9]|1[0-2]))?$/),
    color: z.string().regex(/^#[a-f0-9]{6}$/i),
  })
  .refine(
    (x) =>
      !/[0-9](?:[ -]*[0-9]){11}/.test(
        [x.name, x.bank, x.type, x.expiry].join(" "),
      ),
  );
export const budget = z.object({ id, category: short, amount: money, date });
export const decision = z.object({
  id,
  key: short,
  until: date,
  action: z.enum(["accept", "dismiss", "later"]),
});
export const event = z.object({
  id,
  sub: id,
  date,
  action: short,
  before: short,
  after: short,
});
export const privateBook = z.object({
  subscriptions: z.array(sub).max(5000),
  payments: z.array(payment),
  subscription_events: z.array(event),
  payment_methods: z.array(method),
  budgets: z.array(budget),
  savings_recommendations: z.array(decision),
  settings,
});
export type Book = z.infer<typeof privateBook>;
export const backupVersion = 1;

type Balance = { charge: Payment; remaining: Decimal };
const paymentKey = (v: Payment) => v.sub.toLowerCase() + "/" + v.due;
function balances(payments: Payment[]) {
  const charges = new Map<string, Balance>();
  for (const charge of payments) {
    if (charge.kind !== "paid") continue;
    const key = paymentKey(charge);
    if (charges.has(key)) throw Error("409");
    charges.set(key, { charge, remaining: new D(charge.amount) });
  }
  for (const v of payments) {
    if (v.kind !== "refund") continue;
    const match = charges.get(paymentKey(v));
    if (!match || !validRefund(match, v)) throw Error("409");
    match.remaining = match.remaining.minus(v.amount);
  }
  return charges;
}
export function validRefund({ charge, remaining }: Balance, v: Payment) {
  return (
    v.currency === charge.currency &&
    v.date >= charge.date &&
    new D(v.amount).gt(0) &&
    remaining.gte(v.amount)
  );
}
export function refundable(payments: Payment[], subId: string) {
  const related = payments.filter(
    (x) => x.sub.toLowerCase() === subId.toLowerCase(),
  );
  // An inconsistent legacy entry must not prevent opening the service.
  try {
    return [...balances(related).values()]
      .filter((x) => x.remaining.gt(0))
      .sort((a, b) => b.charge.due.localeCompare(a.charge.due));
  } catch {
    return null;
  }
}
export function recordPayment(book: Book, item: unknown): Payment {
  const v = payment.parse(item);
  const s = book.subscriptions.find((x) => x.id.toLowerCase() === v.sub);
  const base = book.settings.currency;
  if (
    !s ||
    book.payments.some((x) => x.id.toLowerCase() === v.id) ||
    v.date > today(book.settings.zone) ||
    (v.currency !== base &&
      (!v.rates[v.currency] ||
        !v.rates[base] ||
        !v.rateDate ||
        v.rateDate > v.date))
  )
    throw Error("409");
  let source: Sub | Payment = s;
  if (v.kind === "refund" || v.kind === "paid") {
    const key = paymentKey(v);
    const match = balances(
      book.payments.filter((x) => paymentKey(x) === key),
    ).get(key);
    if (v.kind === "paid" && match) throw Error("409");
    if (v.kind === "refund") {
      if (!match || !validRefund(match, v)) throw Error("409");
      source = match.charge;
    }
  }
  if (source.currency !== v.currency) throw Error("409");
  return {
    ...v,
    provider: source.provider,
    category: source.category,
    method: source.method,
  };
}

export const backup = privateBook
  .extend({
    version: z.literal(backupVersion).default(backupVersion),
  })
  .superRefine((b, ctx) => {
    if (ctx.issues.length) return;
    const day = today(b.settings.zone);
    if (b.payments.some((x) => x.date > day)) {
      ctx.addIssue({ code: "custom", message: "future" });
      return;
    }
    for (const rows of [
      b.subscriptions,
      b.payments,
      b.subscription_events,
      b.payment_methods,
      b.budgets,
      b.savings_recommendations,
    ]) {
      if (new Set(rows.map((x) => x.id)).size !== rows.length) {
        ctx.addIssue({ code: "custom", message: "duplicate" });
        return;
      }
    }
    const ids = new Set(b.subscriptions.map((x) => x.id));
    if (
      [...b.payments, ...b.subscription_events].some((x) => !ids.has(x.sub))
    ) {
      ctx.addIssue({ code: "custom", message: "orphan" });
      return;
    }
    try {
      balances(b.payments);
    } catch {
      ctx.addIssue({ code: "custom", message: "ledger" });
    }
  });
export type Backup = z.infer<typeof backup>;
export function restoreImpact(
  current: Book & { attachments: { sub: string }[] },
  incoming: Book,
) {
  const before = new Set(current.subscriptions.map((x) => x.id.toLowerCase()));
  const after = new Set(incoming.subscriptions.map((x) => x.id));
  const kept = incoming.subscriptions.filter((x) => before.has(x.id)).length;
  return {
    added: after.size - kept,
    kept,
    removed: before.size - kept,
    blocked: current.attachments.filter((x) => !after.has(x.sub.toLowerCase()))
      .length,
  };
}
export type Rates = Partial<Record<Sub["currency"], string>>;
export const empty: Book = {
  subscriptions: [],
  payments: [],
  subscription_events: [],
  payment_methods: [],
  budgets: [],
  savings_recommendations: [],
  settings: initial,
};
export const today = (zone: string) =>
  new Intl.DateTimeFormat("sv-SE", { timeZone: zone }).format(new Date());
export const iso = (v: Date) => v.toISOString().slice(0, 10);
export const plus = (d: string, n: number) =>
  iso(new Date(Date.parse(d) + 86400000 * n));
export function month(d: string, n: number) {
  const v = new Date(d),
    anchor = v.getUTCDate();
  v.setUTCDate(1);
  v.setUTCMonth(v.getUTCMonth() + n + 1, 0);
  v.setUTCDate(Math.min(anchor, v.getUTCDate()));
  return iso(v);
}
export function step(s: Sub) {
  const months = (
    {
      monthly: 1,
      bimonthly: 2,
      quarter: 3,
      half: 6,
      year: 12,
      years: s.interval * 12,
    } as Record<string, number>
  )[s.period];
  const days = (
    { daily: 1, weekly: 7, fortnight: 14, custom: s.interval } as Record<
      string,
      number
    >
  )[s.period];
  return { months, days };
}
export const active = (s: Sub, d: string) =>
  !s.archived &&
  ["active", "trial", "pending", "ending"].includes(s.state) &&
  (!s.end || s.end >= d);
export function gross(s: Sub, d: string, personal = false) {
  const base = new D((personal && s.individual) || s.price);
  const discount =
    s.until >= d
      ? D.min(
          base,
          personal && s.individual && new D(s.price).gt(0)
            ? new D(s.discount).mul(base).div(s.price)
            : s.discount,
        )
      : 0;
  return base
    .minus(discount)
    .times(new D(s.tax).div(100).plus(1))
    .toDecimalPlaces(2);
}
export function convert(
  x: Decimal.Value,
  from: Sub["currency"],
  to: Sub["currency"],
  rates: Rates,
) {
  if (from === to) return new D(x);
  if (!rates[from] || !rates[to]) throw Error("FX");
  return new D(x).mul(rates[to]!).div(rates[from]!);
}
export function equivalent(
  s: Sub,
  d: string,
  base: Sub["currency"],
  rates: Rates,
  annual = false,
  personal = false,
) {
  const { days, months } = step(s);
  if (!active(s, d) || s.start > d || !s.auto || (!days && !months))
    return new D(0);
  const price = convert(gross(s, d, personal), s.currency, base, rates);
  const year = months ? price.mul(12).div(months) : price.mul(365).div(days);
  return annual ? year : year.div(12);
}
export function schedule(
  s: Sub,
  from: string,
  to: string,
  payments: Payment[] = [],
) {
  const result: string[] = [];
  if (!active(s, from) || s.period === "prepaid" || from > to) return result;
  const { days, months } = step(s),
    start = s.trial > s.next ? s.trial : s.next;
  const paid = new Set(
    payments
      .filter(
        (x) => x.sub.toLowerCase() === s.id.toLowerCase() && x.kind === "paid",
      )
      .map((x) => x.due),
  );
  let i = days
    ? Math.max(
        0,
        Math.floor((Date.parse(from) - Date.parse(start)) / 86400000 / days),
      )
    : 0;
  if (months) {
    const a = new Date(start),
      b = new Date(from);
    i = Math.max(
      0,
      Math.floor(
        ((b.getUTCFullYear() - a.getUTCFullYear()) * 12 +
          b.getUTCMonth() -
          a.getUTCMonth()) /
          months,
      ),
    );
  }
  if (!s.auto) i = 0;
  for (; i < 100000; i++) {
    if (
      months &&
      new Date(start).getUTCFullYear() +
        Math.floor((new Date(start).getUTCMonth() + i * months) / 12) >
        Number(to.slice(0, 4))
    )
      break;
    const d = months
      ? month(start, i * months)
      : days
        ? plus(start, i * days)
        : start;
    if (d > to || (s.end && d > s.end) || (s.state === "ending" && d === s.end))
      break;
    if (d >= from && !paid.has(d)) result.push(d);
    if (!s.auto || (!months && !days)) break;
  }
  return result;
}
export const sum = (arr: Decimal.Value[]) =>
  arr.reduce<Decimal>((a, b) => a.plus(b), new D(0));
export const paidValue = (p: Payment, base: Sub["currency"]) =>
  convert(p.amount, p.currency, base, p.rates).mul(
    p.kind === "paid" ? 1 : p.kind === "refund" ? -1 : 0,
  );
export function split(total: number, people: string[]) {
  const ids = [...new Set(people)].sort();
  return Object.fromEntries(
    ids.map((x, i) => [
      x,
      Math.floor(total / ids.length) + Number(i < total % ids.length),
    ]),
  ) as Record<string, number>;
}
