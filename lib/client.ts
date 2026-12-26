import {
  type Book,
  type Sub,
  type Rates,
  type Settings,
  backup,
  restoreImpact,
  recordPayment,
  empty,
  sub,
  today,
  month,
  plus,
  sum,
  convert,
  equivalent,
  paidValue,
  D,
} from "./model";
import { events, insights, potentialSavings } from "./insights";
import { translate } from "./i18n";
import catalog from "./catalog.json";
import { changes } from "./store";
type Group = { id: string; uid: string; name: string };
export type Data = Book & {
  revision: number;
  uid: string;
  admin: boolean;
  plan: string;
  providers: typeof catalog;
  defaults: { name: string }[];
  attachments: {
    id: string;
    sub: string;
    data: { logo: boolean; contentType: string };
  }[];
  notifications: { id: string; data: { body: string; date: string } }[];
  groups: Group[];
  group_members: (Group & { gid: string })[];
  shared_subscriptions: {
    id: string;
    gid: string;
    name: string;
    amount: string;
    shares: Record<string, number>;
    currency: Sub["currency"];
  }[];
  contributions: {
    id: string;
    gid: string;
    share: string;
    uid: string;
    amount: string;
    created: string;
  }[];
  profiles: { id: string; email: string; suspended: boolean }[];
  reports: { id: string; body: string; resolved: boolean }[];
  feature_flags: { name: string; enabled: boolean }[];
  stats: Record<string, string>;
  jobs: unknown[];
  signups: unknown[];
  audit_logs: unknown[];
  plans: { id: string; limits: Record<string, number> }[];
};
export const blank: Data = {
  ...empty,
  revision: 0,
  uid: "",
  admin: false,
  plan: "Free",
  providers: catalog,
  defaults: [],
  attachments: [],
  notifications: [],
  groups: [],
  group_members: [],
  shared_subscriptions: [],
  contributions: [],
  profiles: [],
  reports: [],
  feature_flags: [],
  stats: {},
  jobs: [],
  signups: [],
  audit_logs: [],
  plans: [],
};
export const uuid = () => crypto.randomUUID();
export const newSub = (p: Settings, name = "") =>
  sub.parse({
    name: name || "—",
    id: uuid(),
    price: "0",
    currency: p.currency,
    period: "monthly",
    state: "active",
    start: today(p.zone),
    next: today(p.zone),
  });
export type Cmd = {
  op: string;
  items?: Sub[];
  ids?: string[];
  item?: unknown;
  [key: string]: unknown;
};
export function local(b: Data, a: Cmd): Data {
  const items = a.items || [],
    ids = a.ids || [],
    keep = (v: { sub: string }) => !ids.includes(v.sub);
  switch (a.op) {
    case "save":
      return {
        ...b,
        subscriptions: [
          ...items,
          ...b.subscriptions.filter((x) => !items.some((y) => y.id === x.id)),
        ],
        subscription_events: [
          ...b.subscription_events,
          ...items.flatMap((s) =>
            changes(
              b.subscriptions.find((x) => x.id === s.id),
              s,
              b.settings.zone,
            ),
          ),
        ],
      };
    case "delete":
      return {
        ...b,
        subscriptions: b.subscriptions.filter((s) => !ids.includes(s.id)),
        payments: b.payments.filter(keep),
        subscription_events: b.subscription_events.filter(keep),
      };
    case "settings":
      return {
        ...b,
        subscriptions: [...items, ...b.subscriptions],
        settings: a.item as Settings,
      };
    case "restore": {
      const incoming = backup.parse(a.item);
      if (restoreImpact(b, incoming).blocked) throw Error("409");
      return { ...b, ...incoming };
    }
    case "removeMethod":
      return {
        ...b,
        payment_methods: b.payment_methods.filter((x) => x.id !== a.id),
      };
    case "payment":
      return { ...b, payments: [recordPayment(b, a.item), ...b.payments] };
  }
  const key = (
    {
      method: "payment_methods",
      decision: "savings_recommendations",
      budget: "budgets",
    } as const
  )[a.op as "method" | "decision" | "budget"];
  if (!key) throw Error("401");
  return {
    ...b,
    [key]: [
      a.item,
      ...b[key].filter((x) => x.id !== (a.item as { id: string }).id),
    ],
  };
}
export function metrics(b: Data, r: Rates) {
  const p = b.settings,
    t = translate(p.lang),
    d = today(p.zone),
    start = d.slice(0, 7) + "-01",
    base = p.currency;
  const money = (x: DecimalValue, c = base) =>
    new Intl.NumberFormat(p.lang === "es" ? "es-ES" : "en-GB", {
      style: "currency",
      currency: c,
    }).format(new D(x).toDecimalPlaces(2).toNumber());
  const fmt = (v: string) =>
    !v || p.format === "ISO"
      ? v
      : new Date(v).toLocaleDateString(p.lang === "es" ? "es-ES" : "en-GB", {
          timeZone: "UTC",
        });
  let missing = false;
  function safe(fn: () => InstanceType<typeof D>) {
    try {
      return fn();
    } catch {
      missing = true;
      return new D(0);
    }
  }
  const eq = (s: Sub, personal = false) =>
    safe(() => equivalent(s, d, base, r, false, personal));
  const cost = (x: DecimalValue, c: Sub["currency"]) =>
    safe(() => convert(x, c, base, r));
  const total = sum(b.subscriptions.map((s) => eq(s)));
  const cash = (from: string, to: string) =>
    sum(
      b.payments
        .filter((x) => x.date >= from && x.date <= to)
        .map((x) => safe(() => paidValue(x, base))),
    );
  const forecast = (from: string, to: string) =>
    sum(
      events(b, from, to)
        .filter((v) => v.type === "forecast")
        .map((v) => cost(v.value, v.s.currency)),
    );
  const paid = cash(start, d),
    prev = cash(month(start, -1), plus(start, -1)),
    pending = forecast(start, plus(month(start, 1), -1));
  for (const s of b.subscriptions)
    if (s.currency !== base && (!r[s.currency] || !r[base])) missing = true;
  for (const x of b.payments)
    if (x.currency !== base && (!x.rates[x.currency] || !x.rates[base]))
      missing = true;
  const tips = missing ? [] : insights(b, d, r);
  const potential = potentialSavings(b, d, tips);
  const cats = [
    ...new Set(
      [
        ...b.providers.map((x) => x.category),
        ...b.defaults.map((x) => x.name),
        ...p.categories.split(",").map((x) => x.trim()),
      ].filter(Boolean),
    ),
  ];
  return {
    b,
    p,
    t,
    d,
    start,
    money,
    fmt,
    eq,
    cost,
    total,
    cash,
    forecast,
    paid,
    prev,
    pending,
    tips,
    potential,
    cats,
    r,
    get missing() {
      return missing;
    },
  };
}
type DecimalValue = InstanceType<typeof D> | string | number;
export type Context = ReturnType<typeof metrics> & {
  fxDay: string;
  send: (a: Cmd) => Promise<boolean>;
  edit: (s?: Sub) => void;
  error: (v: string) => void;
  go: (v: string) => void;
  reload: () => Promise<void>;
  preview: boolean;
};
export { allowed } from "./access";
