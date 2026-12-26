import { expect, test } from "vitest";
import {
  backup,
  today,
  restoreImpact,
  refundable,
  recordPayment,
  sub,
  month,
  plus,
  schedule,
  gross,
  equivalent,
  convert,
  split,
  empty,
  paidValue,
  method,
  payment,
} from "../lib/model";
import { scenario, changeCurrency } from "../lib/scenario";
import { notices, insights, potentialSavings } from "../lib/insights";
import { csv, ics } from "../lib/export";
import { changes } from "../lib/store";
import { allowed, blank, local, metrics } from "../lib/client";
import catalog from "../lib/catalog.json";
const start = "2024-01-31",
  s = sub.parse({
    id: crypto.randomUUID(),
    start,
    next: start,
    name: "Test",
    price: "120",
    currency: "EUR",
    period: "monthly",
    state: "active",
  });
const p = payment.parse({
  id: crypto.randomUUID(),
  sub: s.id,
  due: start,
  date: start,
  kind: "paid",
  currency: "USD",
  rates: { EUR: "1", USD: "1.2" },
  amount: "120",
  provider: "",
  category: "",
  method: "",
});
test("31 and leap", () =>
  expect(schedule(s, start, "2024-04-30")).toEqual([
    start,
    "2024-02-29",
    "2024-03-31",
    "2024-04-30",
  ]));
test("annual leap reset", () =>
  expect(month("2024-02-29", 48)).toBe("2028-02-29"));
test("DST", () => expect(plus("2024-03-31", 1)).toBe("2024-04-01"));
test("annual cash", () => {
  const v = { ...s, period: "year" as const };
  expect(+equivalent(v, start, "EUR", {})).toBe(10);
  expect(schedule(v, start, "2024-12-31")).toHaveLength(1);
  expect(+gross(v, start)).toBe(120);
});
test("paused", () =>
  expect(schedule({ ...s, state: "paused" }, start, "2025-01-01")).toEqual([]));
test("trial", () =>
  expect(
    schedule(
      { ...s, state: "trial", trial: "2024-03-01" },
      start,
      "2024-02-29",
    ),
  ).toEqual([]));
test("end exclusive", () =>
  expect(schedule({ ...s, state: "ending", end: start }, start, start)).toEqual(
    [],
  ));
test("early payment", () =>
  expect(schedule(s, start, start, [{ ...p, date: "2024-01-01" }])).toEqual(
    [],
  ));
test("tax and discount", () =>
  expect(+gross({ ...s, discount: "20", until: start, tax: "21" }, start)).toBe(
    121,
  ));
test("partial refund and frozen FX", () =>
  expect(+paidValue({ ...p, amount: "12", kind: "refund" }, "EUR")).toBe(-10));
test("unknown FX", () =>
  expect(() => convert(1, "GBP", "EUR", {})).toThrow("FX"));
test("rounding", () =>
  expect(split(100, ["c", "a", "b"])).toEqual({ a: 34, b: 33, c: 33 }));
test("single notice", () =>
  expect(
    notices({ ...empty, subscriptions: [{ ...s, days: "0,0" }] }, start, {}),
  ).toHaveLength(1));
test("threshold", () =>
  expect(
    notices(
      {
        ...empty,
        subscriptions: [s],
        settings: { ...empty.settings, budget: "120" },
      },
      start,
      {},
    ).filter((x) => x.key.startsWith("budget")),
  ).toHaveLength(4));
test("explicit low use", () =>
  expect(
    insights(
      { ...empty, subscriptions: [{ ...s, usage: "low" }] },
      start,
      {},
    )[0].code,
  ).toBe("lowUse"));
test("price audit", () =>
  expect(changes(s, { ...s, price: "1" }, "UTC")[0].before).toBe("120"));
test("duplicate rejected", () =>
  expect(() =>
    local({ ...blank, payments: [p] }, { op: "payment", item: p }),
  ).toThrow("409"));
test("catalog", () =>
  expect(new Set(catalog.map((x) => x.name)).size).toBeGreaterThanOrEqual(100));
test("CSV formula", () => expect(csv([{ x: "=1+1" }])).toContain("'="));
test("Subly calendar preserves existing event identifiers", () => {
  const calendar = ics([{ id: "a", name: "Hosting", date: start }]);
  expect(calendar).toContain("PRODID:-//Subly//Calendar//ES\r\n");
  expect(calendar).toContain("UID:a-20240131@subcontrol\r\n");
});
test("ICS injection", () =>
  expect(
    ics([{ id: "a", name: "X\nEND:VEVENT", date: start }]).match(
      /\r\nEND:VEVENT/g,
    ),
  ).toHaveLength(1));
test("payment metadata", () =>
  expect(
    method.safeParse({
      id: s.id,
      type: "Credit",
      last: "1234",
      name: "1111 2222 3333 4444",
      bank: "",
      color: "#abcdef",
      expiry: "",
    }).success,
  ).toBe(false));
test("plan", () => expect(allowed(blank, "subs", 10000)).toBe(true));
test("missing rate flagged", () =>
  expect(
    metrics({ ...blank, subscriptions: [{ ...s, currency: "GBP" }] }, {})
      .missing,
  ).toBe(true));
import { recurring } from "../lib/import";
import { parseRates } from "../lib/fx";
test("bank recurring candidate is last only", () => {
  const rows = ["2024-01-31", "2024-02-29", "2024-03-31"].map((date) => ({
    date,
    name: "Service",
    price: "23",
  }));
  expect(recurring(rows)).toEqual([false, false, true]);
  expect(recurring([...rows, { ...rows[0], date: "2024-10-10" }])).toEqual([
    false,
    false,
    false,
    false,
  ]);
});
test("ECB XML", () =>
  expect(
    parseRates(
      "<Cube time='2024-02-01'><Cube currency='USD' rate='1.2300'/><Cube currency='GBP' rate='0.850'/></Cube>",
    )[0].rates.USD,
  ).toBe("1.2300"));
test("prepaid shows no recurring charges", () =>
  expect(
    schedule({ ...s, period: "prepaid", end: start }, start, start),
  ).toEqual([]));
test("weekly, custom and one time", () => {
  for (const [period, n] of [
    ["weekly", 5],
    ["custom", 3],
    ["once", 1],
  ] as const)
    expect(
      schedule({ ...s, period, interval: 10 }, start, "2024-02-29"),
    ).toHaveLength(n);
});
test("no FX should not suppress reminders", () =>
  expect(
    notices(
      { ...empty, subscriptions: [{ ...s, currency: "USD" }] },
      start,
      {},
    ),
  ).toHaveLength(1));
test("manual FX zero rejected", () =>
  expect(
    payment.safeParse({ ...p, rates: { EUR: "1", USD: "0" } }).success,
  ).toBe(false));
import { boundedBody } from "../lib/auth";
test("bounded input including unknown content length", async () => {
  const req = () =>
    new Request("http://localhost", { method: "POST", body: "1234" });
  await expect(boundedBody(req(), 3)).rejects.toThrow("413");
  expect((await boundedBody(req(), 4)).toString()).toBe("1234");
});
test("multiyear recurrence bounded at year 9999", () =>
  expect(
    schedule({ ...s, period: "years", interval: 3650 }, start, "9999-12-31"),
  ).toHaveLength(3));

const charge = { ...p, rateDate: start, amount: "0.30", category: "Original" };
const refund = {
  ...charge,
  id: crypto.randomUUID(),
  kind: "refund" as const,
  amount: "0.10",
};
const ledger = { ...blank, subscriptions: [s], payments: [charge] };
test("backup accepts legacy private books, strips unrelated fields and rejects future versions", () => {
  const parsed = backup.parse(ledger);
  expect(parsed.version).toBe(1);
  expect(parsed).not.toHaveProperty("uid");
  expect(backup.parse(parsed)).toEqual(parsed);
  expect(backup.safeParse({ ...parsed, version: 2 }).success).toBe(false);
  expect(backup.safeParse({ ...parsed, version: null }).success).toBe(false);
});
test("duplicate IDs (including UUID casing), charges, orphan payments and events", () => {
  const event = changes(s, { ...s, price: "5" }, "UTC")[0];
  for (const data of [
    { subscriptions: [s, { ...s, id: s.id.toUpperCase() }] },
    { payments: [charge, { ...charge, kind: "failed" }] },
    { payments: [charge, { ...charge, id: crypto.randomUUID() }] },
    { subscriptions: [] },
    { subscription_events: [{ ...event, sub: crypto.randomUUID() }] },
    { subscription_events: [event, event] },
  ])
    expect(backup.safeParse({ ...ledger, ...data }).success).toBe(false);
});
test("preview prevents attachment loss and ignores untrusted identity", () => {
  const b = {
    ...ledger,
    attachments: [
      {
        id: crypto.randomUUID(),
        sub: s.id,
        data: { logo: false, contentType: "application/pdf" },
      },
    ],
  };
  expect(restoreImpact(b, empty)).toEqual({
    added: 0,
    kept: 0,
    removed: 1,
    blocked: 1,
  });
  expect(() => local(b, { op: "restore", item: empty })).toThrow("409");
  expect(
    local(b, { op: "restore", item: { ...ledger, admin: true } }),
  ).toMatchObject({ admin: false, attachments: b.attachments });
});
test("refund uses original currency and metadata despite edits, exact partial amounts and independent rates", () => {
  const first = local(ledger, {
    op: "payment",
    item: { ...refund, category: "Edited", rates: { EUR: "1", USD: "2" } },
  });
  expect(first.payments[0].category).toBe("Original");
  expect(first.payments[1]).toEqual(charge);
  expect(metrics(first, {}).cash(start, start).toString()).toBe("0.2");
  expect(refundable(first.payments, s.id)?.[0].remaining.toFixed(2)).toBe(
    "0.20",
  );
  const second = { ...refund, id: crypto.randomUUID(), amount: "0.20" };
  expect(() => recordPayment(first, { ...second, amount: "0.21" })).toThrow(
    "409",
  );
  const full = local(first, { op: "payment", item: second });
  expect(refundable(full.payments, s.id)).toEqual([]);
  expect(backup.parse(full).payments).toEqual(full.payments);
  expect(() =>
    recordPayment(full, { ...refund, id: crypto.randomUUID() }),
  ).toThrow("409");
});
test("refund rejects invalid references, currencies, dates and amounts in preview and backup", () => {
  const other = { ...s, id: crypto.randomUUID() };
  const b = { ...ledger, subscriptions: [s, other] };
  for (const data of [
    { amount: "0" },
    { amount: "0.31" },
    { currency: "EUR" },
    { date: "2024-01-30", rateDate: "2024-01-30" },
    { sub: other.id },
    { due: "2024-02-29" },
    { id: charge.id },
  ]) {
    const item = { ...refund, ...data };
    expect(() => local(b, { op: "payment", item })).toThrow("409");
    expect(backup.safeParse({ ...b, payments: [charge, item] }).success).toBe(
      false,
    );
  }
  expect(() => recordPayment(b, { ...refund, rateDate: "" })).toThrow("409");
  expect(
    backup.safeParse({
      ...b,
      payments: [{ ...charge, kind: "failed" }, refund],
    }).success,
  ).toBe(false);
  expect(
    backup.safeParse({
      ...b,
      payments: [
        refund,
        charge,
        { ...refund, id: crypto.randomUUID(), amount: "0.21" },
      ],
    }).success,
  ).toBe(false);
});

test("backup uses civil operation date in its own zone, with future due dates allowed", () => {
  expect(
    backup.safeParse({
      ...ledger,
      settings: { ...ledger.settings, zone: "unknown" },
    }).success,
  ).toBe(false);
  for (const zone of ["Pacific/Kiritimati", "Pacific/Pago_Pago"]) {
    const day = today(zone),
      tomorrow = plus(day, 1);
    const paid = { ...charge, date: day, due: tomorrow };
    const b = {
      ...ledger,
      settings: { ...ledger.settings, zone },
      payments: [paid],
    };
    expect(backup.safeParse(b).success).toBe(true);
    for (const payments of [
      [{ ...paid, date: tomorrow }],
      [paid, { ...refund, date: tomorrow, due: tomorrow }],
    ]) {
      const input = { ...b, payments };
      expect(backup.safeParse(input).success).toBe(false);
      expect(() => local(blank, { op: "restore", item: input })).toThrow();
    }
  }
});

test("one compatible alternative per service, one retained per duplicate group", () => {
  const recurring = {
    ...s,
    name: "Test",
    usage: "low" as const,
    individual: "10",
    shareable: true,
  };
  const rows = [
    recurring,
    { ...recurring, id: crypto.randomUUID(), name: " test ", individual: "20" },
    { ...recurring, id: crypto.randomUUID(), name: "TEST", individual: "30" },
  ];
  for (const subscriptions of [rows, [...rows].reverse()]) {
    const m = metrics({ ...blank, subscriptions }, {});
    expect(m.tips.filter((x) => x.code === "duplicate")).toHaveLength(3);
    expect(+m.potential).toBe(50);
  }
  const b = { ...empty, subscriptions: rows.slice(0, 2) };
  expect(
    +potentialSavings(
      b,
      start,
      insights(b, start, {}).filter((x) => x.s.id === recurring.id),
    ),
  ).toBe(10);
});
test("same category and unknown usage only prompt review, one-off names do not inflate totals", () => {
  const item = { ...s, category: "Tools" };
  const book = {
    ...empty,
    subscriptions: [
      item,
      { ...item, id: crypto.randomUUID(), name: "Other" },
      { ...s, id: crypto.randomUUID(), period: "once" as const },
    ],
  };
  const day = month(start, 8);
  const tips = insights(book, day, {});
  expect(tips.some((x) => x.code === "similar")).toBe(true);
  expect(tips.some((x) => x.code === "review")).toBe(true);
  expect(tips.some((x) => x.code === "duplicate")).toBe(false);
  expect(+potentialSavings(book, day, tips)).toBe(0);
});
test("scenario saves only edits and detects concurrent update, deletion and new ID collision", () => {
  const second = { ...s, id: crypto.randomUUID(), price: "99" };
  const changed = { ...s, price: "5" };
  const edit = { original: s, draft: changed };
  const run = (live: (typeof s)[]) =>
    scenario(live, [edit], start, "EUR", {}, "");
  expect(run([s, second]).items).toEqual([changed]);
  expect(run([s, second]).after?.toNumber()).toBe(104);
  expect(run([second]).error).toBe("conflict");
  expect(run([{ ...s, notes: "other tab" }]).error).toBe("conflict");
  expect(scenario([s], [{ draft: s }], start, "EUR", {}, "").error).toBe(
    "conflict",
  );
  expect(
    scenario([s], [{ original: s, draft: { ...s } }], start, "EUR", {}, "")
      .items,
  ).toEqual([]);
});
test("scenario frequency and interval validation does not mutate live data", () => {
  const run = (interval: number) =>
    scenario(
      [s],
      [{ original: s, draft: { ...s, period: "years", interval } }],
      start,
      "EUR",
      {},
      "",
    );
  expect(run(2).after?.toNumber()).toBe(5);
  for (const n of [0, 0.5, 3651]) {
    expect(run(n).error).toBe("invalid");
    expect(run(n).items).toEqual([]);
  }
  expect(s.period).toBe("monthly");
});
test("scenario FX converts all money fields with one rounding and preserves tax", () => {
  const original = {
    ...s,
    price: "120.01",
    annual: "1200",
    discount: "5",
    individual: "50",
    tax: "21",
  };
  const rates = { EUR: "1", USD: "1.2", GBP: "0.8" };
  const usd = changeCurrency(
    { original, draft: original },
    "USD",
    rates,
    start,
    start,
  );
  expect(usd.draft).toMatchObject({
    currency: "USD",
    price: "144.01",
    annual: "1440.00",
    discount: "6.00",
    individual: "60.00",
    tax: "21",
  });
  const gbp = changeCurrency(usd, "GBP", rates, start, start);
  expect(changeCurrency(gbp, "EUR", rates, start, start).draft).toEqual(
    original,
  );
  expect(original.price).toBe("120.01");
});
test("scenario rejects missing, future, zero, overflowing or rounded-away FX", () => {
  const row = { original: s, draft: s };
  for (const [rate, day] of [
    ["1.2", ""],
    ["0", start],
    ["1.2", plus(start, 1)],
    ["", start],
  ]) {
    const rates = { EUR: "1", USD: rate };
    const change = changeCurrency(row, "USD", rates, day, start);
    expect(change.error).toBe("fx");
    expect(change.draft).toEqual(s);
    const result = scenario([s], [change], start, "EUR", rates, day);
    expect(result.items).toEqual([]);
    expect(result.diff).toBeUndefined();
  }
  for (const [price, USD] of [
    ["999999999", "2"],
    ["0.01", "0.1"],
  ]) {
    expect(
      changeCurrency(
        { draft: { ...s, price } },
        "USD",
        { EUR: "1", USD },
        start,
        start,
      ).error,
    ).toBe("invalid");
  }
  expect(
    scenario([{ ...s, currency: "GBP" }], [], start, "EUR", {}, "").error,
  ).toBe("fx");
});
