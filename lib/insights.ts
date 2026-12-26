import {
  D,
  Book,
  Sub,
  Rates,
  active,
  plus,
  month,
  schedule,
  equivalent,
  sum,
  convert,
  gross,
} from "./model";
const nameKey = (s: Sub) => s.name.trim().toLowerCase();
function recurringServices(b: Book, d: string) {
  return b.subscriptions.filter(
    (s) =>
      active(s, d) &&
      s.start <= d &&
      s.auto &&
      !["once", "prepaid"].includes(s.period),
  );
}

export function insights(b: Book, d: string, r: Rates) {
  const { settings: p } = b,
    items = b.subscriptions.filter((s) => active(s, d)),
    recurring = recurringServices(b, d);
  const result: {
    s: Sub;
    key: string;
    code: string;
    amount: InstanceType<typeof D>;
    data: string;
  }[] = [];
  for (const s of items) {
    const cost = equivalent(s, d, p.currency, r, true, true).div(12);
    const add = (code: string, data: string, amount = cost) => {
      const key = code + s.id;
      if (!b.savings_recommendations.some((v) => v.key === key && v.until >= d))
        result.push({ s, key, code, amount: D.max(amount, 0), data });
    };
    const same =
      recurring.includes(s) &&
      recurring.find((v) => v.id !== s.id && nameKey(v) === nameKey(s));
    if (same) add("duplicate", same.name);
    const similar = items.find(
      (v) =>
        v.id !== s.id && v.category === s.category && v.category !== "Otros",
    );
    if (similar && !same)
      add("similar", similar.name + " · " + s.category, new D(0));
    if (s.usage === "low") add("lowUse", s.usage);
    if (+p.budget && cost.gte(new D(p.budget).div(5)))
      add("large", p.budget + " " + p.currency);
    if (s.state === "trial" && s.trial <= plus(d, 7)) add("trialEnd", s.trial);
    const increase = b.subscription_events
      .filter(
        (v) =>
          v.sub === s.id &&
          v.action === "price" &&
          +v.before < +v.after &&
          v.after === s.price,
      )
      .at(-1);
    // Older price events have no currency or frequency snapshot.
    if (
      increase &&
      !b.subscription_events.some(
        (v) =>
          v.sub === s.id &&
          ["currency", "period", "interval"].includes(v.action) &&
          v.date >= increase.date,
      )
    )
      add(
        "increase",
        increase.before + " → " + increase.after,
        cost.minus(
          equivalent(
            { ...s, price: increase.before },
            d,
            p.currency,
            r,
            false,
            true,
          ),
        ),
      );
    if (s.usage === "unknown" && s.start < month(d, -6))
      add("review", s.start, new D(0));
    if (s.annual) {
      const saving = cost.minus(
        convert(s.annual, s.currency, p.currency, r).div(12),
      );
      if (saving.gt(0)) add("annualOffer", s.annual + " " + s.currency, saving);
    }
    if (s.shareable && !s.people) add("shareOffer", "50 / 50", cost.div(2));
  }
  return result;
}
export function potentialSavings(
  b: Book,
  d: string,
  tips: ReturnType<typeof insights>,
) {
  const best = new Map<string, InstanceType<typeof D>>();
  for (const { s, amount } of tips)
    best.set(s.id, D.max(best.get(s.id) ?? 0, amount));
  const groups = new Map<string, InstanceType<typeof D>[]>();
  for (const s of recurringServices(b, d)) {
    const key = nameKey(s);
    const values = groups.get(key) ?? [];
    values.push(best.get(s.id) ?? new D(0));
    groups.set(key, values);
  }
  // Keep one service unchanged in each group, even when tips were dismissed.
  return sum(
    [...groups.values()].map((values) =>
      values.length > 1 ? sum(values).minus(D.min(...values)) : values[0],
    ),
  );
}
export function events(b: Book, from: string, to: string) {
  return b.subscriptions
    .flatMap((s) => {
      const out = schedule(s, from, to, b.payments).map((date) => ({
        s,
        date,
        type: "forecast",
        value: gross(s, date),
      }));
      if (active(s, from))
        for (const [type, date] of [
          ["deadline", s.deadline],
          ["trial", s.trial],
          ["expired", s.end],
        ])
          if (date >= from && date <= to)
            out.push({ s, date, type, value: new D(0) });
      return out;
    })
    .sort((a, b) => a.date.localeCompare(b.date));
}
export function notices(b: Book, d: string, r: Rates) {
  const p = b.settings,
    en = p.lang === "en",
    out: { key: string; body: string }[] = [];
  const add = (key: string, body: string) =>
    out.push({ key: key + "-" + d, body });
  for (const s of b.subscriptions.filter((x) => active(x, d))) {
    for (const n of new Set((s.days || p.days).split(",").map(Number))) {
      const day = plus(d, n);
      for (const e of events({ ...b, subscriptions: [s] }, day, day)) {
        const label = (
          {
            forecast:
              s.period === "year"
                ? ["Renovación anual", "Annual renewal"]
                : ["Cobro previsto", "Expected charge"],
            deadline: ["Límite de cancelación", "Cancellation deadline"],
            trial: ["Fin de prueba", "Trial ends"],
            expired: ["Vencimiento", "Expiry"],
          } as Record<string, string[]>
        )[e.type];
        add(s.id + e.type + day, label[+en] + " · " + s.name + " · " + day);
      }
    }
    if (s.state === "pending")
      add("pending" + s.id, (en ? "Pending" : "Pendiente") + " · " + s.name);
  }
  for (const v of b.subscription_events)
    if (v.date === d && v.action === "price")
      add(
        v.id,
        (en ? "Price change" : "Cambio de precio") +
          " · " +
          (b.subscriptions.find((s) => s.id === v.sub)?.name || ""),
      );
  if (
    b.subscriptions.some(
      (s) =>
        active(s, d) &&
        s.currency !== p.currency &&
        (!r[s.currency] || !r[p.currency]),
    )
  )
    return out;
  const total = sum(
    b.subscriptions.map((s) => equivalent(s, d, p.currency, r)),
  );
  if (+p.budget)
    for (const n of new Set(p.thresholds.split(",").map(Number)))
      if (total.gte(new D(p.budget).mul(n).div(100)))
        out.push({
          key: "budget" + n + d.slice(0, 7),
          body: (en ? "Budget" : "Presupuesto") + " ≥ " + n + "%",
        });
  if (
    (p.weekly && new Date(d).getUTCDay() === +p.first) ||
    (p.monthly && d.endsWith("-01"))
  )
    add(
      "summary",
      (en ? "Monthly equivalent" : "Equivalente mensual") +
        " · " +
        total.toFixed(2) +
        " " +
        p.currency,
    );
  return out;
}
