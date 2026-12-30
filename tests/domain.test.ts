import { execFileSync } from "node:child_process";
import { resolve } from "node:path";
import Papa from "papaparse";
import { describe, expect, test } from "vitest";
import {
  D,
  active,
  backup,
  convert,
  empty,
  equivalent,
  gross,
  initial,
  money,
  month,
  paidValue,
  payment,
  plus,
  recordPayment,
  schedule,
  settings,
  split,
  sub,
  sum,
  today,
  type Book,
  type Sub,
} from "../lib/model";
import { changes } from "../lib/store";
import { groupCommand } from "../lib/groups";
import { csv, ics, stableEventId } from "../lib/export";
import {
  IMPORT_BATCH_SIZE,
  IMPORT_MAX_BYTES,
  IMPORT_MAX_ROWS,
  csvCellSafe,
  parseCsvText,
  recurring,
  validateImportRows,
} from "../lib/import";
import { insights, notices, potentialSavings } from "../lib/insights";
import { parseRates } from "../lib/fx";
import { blank, local, metrics } from "../lib/client";
import { changeCurrency, scenario } from "../lib/scenario";

const rulesPath = resolve(process.cwd(), "runtime/var/rules/runtime/rules.js");
const uid = (n: number) =>
  `00000000-0000-4000-8000-${String(n).padStart(12, "0")}`;
const hexToken = "a".repeat(64);
const baseDate = "2026-01-31";

const makeSub = (overrides: Record<string, unknown> = {}): Sub =>
  sub.parse({
    id: crypto.randomUUID(),
    name: "Servicio de prueba",
    price: "20.00",
    currency: "EUR",
    period: "monthly",
    state: "active",
    start: baseDate,
    next: baseDate,
    ...overrides,
  });

function runRules(
  task: string,
  command: Record<string, unknown> = {},
  book: Book = empty,
  extra: Record<string, unknown> = {},
) {
  const payload = {
    book,
    command,
    rates: { EUR: "1", USD: "1.2", GBP: "0.8" },
    access: { plan: "Free", plans: [], feature_flags: [] },
    feature: "",
    members: [],
    amount: 0,
    ...extra,
  };
  const stdout = execFileSync(process.execPath, [rulesPath], {
    input: JSON.stringify([task, payload]),
    encoding: "utf8",
  });
  return JSON.parse(stdout);
}

describe("settings onboarding defaults", () => {
  test("empty object parses to initial with independent mutable clones", () => {
    const first = settings.parse({});
    expect(first).toEqual(initial);
    first.modules.pop();
    first.manual.USD = "1.5";
    expect(settings.parse({})).toEqual(initial);
    expect(initial.modules).toHaveLength(5);
    expect(initial.manual.USD).toBeUndefined();
  });

  test("minimal onboarding and resume preserve explicit fields and fill defaults", () => {
    const minimal = settings.parse({
      done: true,
      currency: "USD",
      lang: "en",
      zone: "America/Los_Angeles",
    });
    expect(minimal).toEqual({
      ...initial,
      done: true,
      currency: "USD",
      lang: "en",
      zone: "America/Los_Angeles",
    });
    const started = settings.parse({ name: "Ana", done: false });
    const resumed = settings.parse({ ...started, done: true, budget: "150" });
    expect(resumed.name).toBe("Ana");
    expect(resumed.budget).toBe("150");
    expect(resumed.done).toBe(true);
  });

  test("explicit invalid values are still rejected", () => {
    for (const bad of [
      { zone: "unknown" },
      { zone: "" },
      { lang: "fr" },
      { theme: "sepia" },
      { budget: "abc" },
      { budget: "12,50" },
      { reduce: "101" },
      { thresholds: "0,50" },
      { thresholds: "101" },
      { modules: ["trend", "trend"] },
      { name: "4111 1111 1111 1111" },
    ]) {
      expect(settings.safeParse(bad).success).toBe(false);
    }
  });

  test("payment schema still requires explicit rates object", () => {
    const s = makeSub();
    expect(
      payment.safeParse({
        id: uid(2),
        sub: s.id,
        kind: "paid",
        due: baseDate,
        date: baseDate,
        amount: "10.00",
        currency: "EUR",
        rateDate: "",
        method: "",
        provider: "",
        category: "",
      }).success,
    ).toBe(false);
  });
});

describe("decimal strictness and server-boundary normalization", () => {
  test("client money schema remains strictly dot-decimal", () => {
    for (const ok of ["0", "0.00", "0.01", "12.5", "12.50", "999999999.99"]) {
      expect(money.safeParse(ok).success).toBe(true);
    }
    for (const bad of [
      "12,50",
      "0,00",
      "1,234.56",
      "12,345",
      "12,5,0",
      "-1,5",
      "-1.5",
      ",",
      ".",
      "12,",
      ",50",
      " 12.50 ",
      "1000000000",
      "12.345",
    ]) {
      expect(money.safeParse(bad).success).toBe(false);
    }
  });

  test("rules.ts normalizes strict comma decimals across save, settings, payment, and budget", () => {
    const s = makeSub({ price: "12.50" });
    const saveRes = runRules("validate", {
      op: "save",
      items: [
        {
          id: uid(10),
          name: "Cloud",
          price: "12,50",
          currency: "EUR",
          period: "monthly",
          state: "active",
          start: baseDate,
          next: baseDate,
          tax: "21,5",
          discount: "2,50",
          annual: "120,00",
          individual: "6,25",
        },
        {
          id: uid(11),
          name: "Zero",
          price: "0,00",
          currency: "EUR",
          period: "monthly",
          state: "active",
          start: baseDate,
          next: baseDate,
        },
      ],
    });
    expect(saveRes.error).toBeUndefined();
    expect(saveRes.items[0]).toMatchObject({
      price: "12.50",
      tax: "21.5",
      discount: "2.50",
      annual: "120.00",
      individual: "6.25",
    });
    expect(saveRes.items[1].price).toBe("0.00");

    const settingsRes = runRules("validate", {
      op: "settings",
      item: {
        done: true,
        budget: "150,50",
        yearly: "1800,00",
        goal: "200,5",
        reduce: "15,25",
      },
      items: [
        {
          id: uid(12),
          name: "Quick",
          price: "999999999,99",
          currency: "EUR",
          period: "monthly",
          state: "active",
          start: baseDate,
          next: baseDate,
        },
      ],
    });
    expect(settingsRes.error).toBeUndefined();
    expect(settingsRes.value).toMatchObject({
      done: true,
      budget: "150.50",
      yearly: "1800.00",
      goal: "200.5",
      reduce: "15.25",
    });
    expect(settingsRes.budget.amount).toBe("150.50");
    expect(settingsRes.items[0].price).toBe("999999999.99");

    const bookWithSub: Book = { ...empty, subscriptions: [s] };
    const payRes = runRules(
      "validate",
      {
        op: "payment",
        item: {
          id: uid(13),
          sub: s.id,
          kind: "paid",
          due: "2026-01-31",
          date: "2026-01-31",
          amount: "12,50",
          currency: "EUR",
          rates: { EUR: "1" },
          rateDate: "",
          method: "",
          provider: "",
          category: "",
        },
      },
      bookWithSub,
    );
    expect(payRes.amount).toBe("12.50");

    const budgetRes = runRules("validate", {
      op: "budget",
      item: {
        id: uid(14),
        category: "Ocio",
        amount: "250,75",
        date: "2026-01-01",
      },
    });
    expect(budgetRes.amount).toBe("250.75");
  });

  test("rules.ts rejects malformed decimals, comma decimals in restore, and non-object items", () => {
    for (const bad of [
      "1,234.56",
      "12,345",
      "12,5,0",
      "-1,5",
      ",",
      ".",
      "12,",
      ",50",
      " 12,50 ",
      12.5,
    ]) {
      expect(
        runRules("validate", {
          op: "save",
          items: [
            {
              id: uid(20),
              name: "Bad",
              price: bad,
              currency: "EUR",
              period: "monthly",
              state: "active",
              start: baseDate,
              next: baseDate,
            },
          ],
        }),
      ).toEqual({ error: 400 });
      expect(
        runRules("validate", {
          op: "budget",
          item: {
            id: uid(21),
            category: "X",
            amount: bad,
            date: baseDate,
          },
        }),
      ).toEqual({ error: 400 });
    }

    expect(
      runRules("validate", {
        op: "restore",
        item: { ...empty, settings: { ...initial, budget: "10,50" } },
      }),
    ).toEqual({ error: 400 });

    expect(runRules("validate", { op: "settings", item: null })).toEqual({
      error: 400,
    });
    expect(runRules("validate", { op: "budget", item: "oops" })).toEqual({
      error: 400,
    });
    expect(runRules("validate", { op: "save", items: "oops" })).toEqual({
      error: 400,
    });
  }, 15000);

  test("rules.ts enforces duplicate IDs, 5000-subscription cap, and interval audit event", () => {
    const existing = makeSub({
      id: uid(30),
      period: "custom",
      interval: 10,
    });
    expect(
      runRules("validate", {
        op: "save",
        items: [
          { ...existing, id: uid(30) },
          { ...existing, id: uid(30).toUpperCase() },
        ],
      }),
    ).toEqual({ error: 409 });

    expect(
      runRules("validate", {
        op: "settings",
        item: { done: true },
        items: [
          { ...existing, id: uid(31) },
          { ...existing, id: uid(31).toUpperCase() },
        ],
      }),
    ).toEqual({ error: 409 });

    // Two legitimate subscriptions for the same service/provider are allowed.
    const twin = runRules("validate", {
      op: "save",
      items: [
        { ...existing, id: uid(32), name: "Same", provider: "Netflix" },
        { ...existing, id: uid(33), name: "Same", provider: "Netflix" },
      ],
    });
    expect(twin.items).toHaveLength(2);

    // Updating an existing sub emits interval event even when book ID is uppercase.
    const intervalRes = runRules(
      "validate",
      {
        op: "save",
        items: [{ ...existing, interval: 14 }],
      },
      {
        ...empty,
        subscriptions: [{ ...existing, id: existing.id.toUpperCase() }],
      },
    );
    expect(intervalRes.events).toHaveLength(1);
    expect(intervalRes.events[0]).toMatchObject({
      action: "interval",
      before: "10",
      after: "14",
    });

    // Total unique ID cap (<= 5000) across existing + incoming.
    const fullBook: Book = {
      ...empty,
      subscriptions: Array.from({ length: 5000 }, (_, i) => ({
        ...existing,
        id: uid(10000 + i),
      })),
    };
    expect(
      runRules(
        "validate",
        {
          op: "save",
          items: [{ ...existing, id: uid(99999) }],
        },
        fullBook,
      ),
    ).toEqual({ error: 400 });
    expect(
      runRules(
        "validate",
        {
          op: "settings",
          item: { done: true },
          items: [{ ...existing, id: uid(99999) }],
        },
        fullBook,
      ),
    ).toEqual({ error: 400 });
    // Updating an existing ID when already at 5000 succeeds.
    expect(
      runRules(
        "validate",
        {
          op: "save",
          items: [{ ...existing, id: uid(10000), notes: "updated" }],
        },
        fullBook,
      ).items,
    ).toHaveLength(1);
  }, 15000);

  test("rules.ts hardens admin provider domain regex", () => {
    for (const domain of ["netflix.com", "1password.com", "sub.my-app.co.uk"]) {
      expect(
        runRules("validate", {
          op: "manage",
          action: "provider",
          name: "Test",
          category: "Cat",
          domain,
        }).domain,
      ).toBe(domain);
    }
    for (const bad of [
      "-bad.com",
      "bad-.com",
      "a..b.com",
      ".a.com",
      "a.com.",
      "a.123",
      "localhost",
    ]) {
      expect(
        runRules("validate", {
          op: "manage",
          action: "provider",
          name: "Test",
          category: "Cat",
          domain: bad,
        }),
      ).toEqual({ error: 400 });
    }
  }, 15000);
});

describe("custom services, URLs, lifecycle, and proportional gross()", () => {
  test("custom private service without domain, zero price, precision, and URL protocol checks", () => {
    const custom = makeSub({
      name: "Gimnasio Barrio",
      provider: "",
      url: "",
      price: "0",
    });
    expect(custom.provider).toBe("");
    expect(custom.url).toBe("");
    expect(makeSub({ price: "0.01" }).price).toBe("0.01");
    expect(makeSub({ price: "999999999.99" }).price).toBe("999999999.99");
    expect(makeSub({ url: "https://subly.example/account" }).url).toBe(
      "https://subly.example/account",
    );
    for (const badUrl of [
      "http://subly.example",
      "javascript:alert(1)",
      "data:text/html,<h1>x</h1>",
      "ftp://files.example",
    ]) {
      expect(
        sub.safeParse({ ...custom, url: badUrl }).success,
      ).toBe(false);
    }
  });

  test("lifecycle transitions and changes() tracking", () => {
    const base = makeSub({ state: "active", period: "custom", interval: 10 });
    expect(
      sub.safeParse({ ...base, state: "trial", trial: "" }).success,
    ).toBe(false);
    expect(
      sub.safeParse({ ...base, state: "ending", end: "" }).success,
    ).toBe(false);
    expect(
      sub.safeParse({ ...base, period: "prepaid", end: "" }).success,
    ).toBe(false);
    expect(active({ ...base, state: "paused" }, baseDate)).toBe(false);
    expect(active({ ...base, state: "cancelled" }, baseDate)).toBe(false);
    expect(active({ ...base, archived: true }, baseDate)).toBe(false);
    expect(active({ ...base, state: "active", archived: false }, baseDate)).toBe(
      true,
    );
    expect(changes(undefined, base, "UTC")).toEqual([]);
    expect(changes(base, { ...base }, "UTC")).toEqual([]);
    const diff = changes(base, { ...base, interval: 15, archived: true }, "UTC");
    expect(diff.map((e) => e.action)).toEqual(["interval", "archived"]);
  });

  test("gross applies proportional discount on individual share when price > 0", () => {
    const shared = makeSub({
      price: "20.00",
      individual: "5.00",
      discount: "4.00",
      until: "2026-12-31",
      tax: "0",
    });
    expect(gross(shared, "2026-02-01", false).toFixed(2)).toBe("16.00");
    expect(gross(shared, "2026-02-01", true).toFixed(2)).toBe("4.00");

    const bigDiscount = { ...shared, discount: "6.00" };
    expect(gross(bigDiscount, "2026-02-01", false).toFixed(2)).toBe("14.00");
    expect(gross(bigDiscount, "2026-02-01", true).toFixed(2)).toBe("3.50");

    const taxed = makeSub({
      price: "10.00",
      individual: "3.33",
      discount: "1.00",
      until: "2026-12-31",
      tax: "21",
    });
    expect(gross(taxed, "2026-02-01", true).toFixed(2)).toBe("3.63");

    const zero = makeSub({
      price: "0.00",
      individual: "0.00",
      discount: "0.00",
      until: "2026-12-31",
    });
    expect(gross(zero, "2026-02-01", true).toFixed(2)).toBe("0.00");

    const expired = { ...shared, until: "2026-01-31" };
    expect(gross(expired, "2026-02-01", true).toFixed(2)).toBe("5.00");
    expect(
      gross({ ...shared, individual: "" }, "2026-02-01", true).toFixed(2),
    ).toBe("16.00");
  });
});

describe("calendar recurrences, timezones, and ICS", () => {
  test("supports all 12 periods with civil anchor preservation", () => {
    const cases: Array<[Sub["period"], number, string, string, string[]]> = [
      ["daily", 1, "2026-03-28", "2026-03-30", ["2026-03-28", "2026-03-29", "2026-03-30"]],
      ["weekly", 1, "2026-03-22", "2026-04-05", ["2026-03-22", "2026-03-29", "2026-04-05"]],
      ["fortnight", 1, "2026-10-11", "2026-11-08", ["2026-10-11", "2026-10-25", "2026-11-08"]],
      ["monthly", 1, "2025-01-31", "2025-04-30", ["2025-01-31", "2025-02-28", "2025-03-31", "2025-04-30"]],
      ["bimonthly", 1, "2024-01-31", "2024-07-31", ["2024-01-31", "2024-03-31", "2024-05-31", "2024-07-31"]],
      ["quarter", 1, "2024-01-31", "2024-10-31", ["2024-01-31", "2024-04-30", "2024-07-31", "2024-10-31"]],
      ["half", 1, "2024-01-31", "2025-01-31", ["2024-01-31", "2024-07-31", "2025-01-31"]],
      ["year", 1, "2024-02-29", "2028-02-29", ["2024-02-29", "2025-02-28", "2026-02-28", "2027-02-28", "2028-02-29"]],
      ["years", 2, "2024-02-29", "2028-02-29", ["2024-02-29", "2026-02-28", "2028-02-29"]],
      ["custom", 10, "2026-01-01", "2026-01-25", ["2026-01-01", "2026-01-11", "2026-01-21"]],
      ["once", 1, "2026-01-10", "2026-12-31", ["2026-01-10"]],
      ["prepaid", 1, "2026-01-10", "2026-12-31", []],
    ];
    for (const [period, interval, start, to, expected] of cases) {
      const s = makeSub({
        period,
        interval,
        start,
        next: start,
        end: period === "prepaid" ? to : "",
      });
      expect(schedule(s, start, to)).toEqual(expected);
    }
    expect(month("2024-02-29", 12)).toBe("2025-02-28");
    expect(month("2024-02-29", 48)).toBe("2028-02-29");
    expect(plus("2026-03-29", 1)).toBe("2026-03-30");
    expect(plus("2026-10-25", 1)).toBe("2026-10-26");
  });

  test("timezone civil dates and case-insensitive paid lookup in schedule()", () => {
    for (const zone of [
      "Pacific/Kiritimati",
      "America/Los_Angeles",
      "Europe/Madrid",
    ]) {
      expect(today(zone)).toMatch(/^\d{4}-\d{2}-\d{2}$/);
    }
    const s = makeSub({ id: uid(50), start: "2026-01-31", next: "2026-01-31" });
    const paid = {
      id: uid(51),
      sub: s.id.toUpperCase(),
      kind: "paid" as const,
      due: "2026-02-28",
      date: "2026-02-28",
      amount: "20.00",
      currency: "EUR" as const,
      rates: { EUR: "1" as const },
      rateDate: "",
      method: "",
      provider: "",
      category: "",
    };
    expect(schedule(s, "2026-01-31", "2026-03-31", [paid])).toEqual([
      "2026-01-31",
      "2026-03-31",
    ]);
  });

  test("ics deduplicates UIDs and stableEventId is deterministic", () => {
    const eid1 = stableEventId(uid(60), "forecast");
    const eid2 = stableEventId(uid(60), "paid", uid(61));
    expect(eid1).toBe(`${uid(60)}-forecast`);
    expect(eid2).toBe(`${uid(60)}-paid-${uid(61)}`);
    const out = ics([
      { id: eid1, date: "2026-01-31", name: "Hosting" },
      { id: eid1, date: "2026-01-31", name: "Hosting duplicate" },
      { id: eid2, date: "2026-01-31", name: "Hosting paid" },
    ]);
    const unfolded = out.replace(/\r\n /g, "");
    expect(out).toContain("PRODID:-//Subly//Calendar//ES\r\n");
    expect(out.match(/BEGIN:VEVENT/g)).toHaveLength(2);
    expect(unfolded).toContain(`UID:${eid1}-20260131@subcontrol\r\n`);
    expect(unfolded).toContain(`UID:${eid2}-20260131@subcontrol\r\n`);
    expect(unfolded).not.toContain("Hosting duplicate");
  });
});

describe("budgets, FX, statistics, and interval insight regression", () => {
  test("missing FX flagged, historical rates frozen, and ECB XML parsed", () => {
    const usdSub = makeSub({ price: "12.00", currency: "USD" });
    expect(() => convert("12.00", "USD", "EUR", {})).toThrow("FX");
    expect(metrics({ ...blank, subscriptions: [usdSub] }, {}).missing).toBe(
      true,
    );
    const frozen = payment.parse({
      id: uid(70),
      sub: usdSub.id,
      kind: "paid",
      due: "2026-01-31",
      date: "2026-01-31",
      amount: "12.00",
      currency: "USD",
      rates: { EUR: "1", USD: "1.2" },
      rateDate: "2026-01-30",
      method: "",
      provider: "",
      category: "",
    });
    expect(paidValue(frozen, "EUR").toFixed(2)).toBe("10.00");
    expect(paidValue({ ...frozen, kind: "refund", amount: "3.00" }, "EUR").toFixed(2)).toBe("-2.50");
    expect(paidValue({ ...frozen, kind: "failed" }, "EUR").toFixed(2)).toBe("0.00");
    expect(paidValue({ ...frozen, kind: "discount" }, "EUR").toFixed(2)).toBe("0.00");

    const parsed = parseRates(
      `<gesmes:Envelope><Cube><Cube time="2026-01-30"><Cube currency="USD" rate="1.1000"/><Cube currency="GBP" rate="0.8500"/></Cube><Cube time="2026-01-29"><Cube currency="USD" rate="1.0900"/><Cube currency="GBP" rate="0.8400"/></Cube></Cube></gesmes:Envelope>`,
    );
    expect(parsed).toEqual([
      { day: "2026-01-30", rates: { EUR: "1", USD: "1.1000", GBP: "0.8500" } },
      { day: "2026-01-29", rates: { EUR: "1", USD: "1.0900", GBP: "0.8400" } },
    ]);
    expect(() =>
      parseRates(
        `<Cube time="2026-01-30"><Cube currency="USD" rate="0"/><Cube currency="GBP" rate="0.85"/></Cube>`,
      ),
    ).toThrow();
  });

  test("budgets compare equivalent spend vs limits without inventing parity", () => {
    const s1 = makeSub({ price: "50.00", category: "Trabajo" });
    const s2 = makeSub({ price: "50.00", category: "Ocio" });
    const book = {
      ...blank,
      settings: { ...initial, budget: "100.00", yearly: "1200.00" },
      subscriptions: [s1, s2],
      budgets: [
        { id: uid(71), category: "Trabajo", amount: "40.00", date: baseDate },
      ],
    };
    const m = metrics(book, {});
    expect(m.total.toFixed(2)).toBe("100.00");
    expect(new D(book.settings.budget).minus(m.total).toFixed(2)).toBe("0.00");
    expect(
      sum(
        book.subscriptions
          .filter((x) => x.category === "Trabajo")
          .map((x) => m.eq(x)),
      )
        .minus("40.00")
        .toFixed(2),
    ).toBe("10.00");
    expect(equivalent(makeSub({ price: "0.00" }), baseDate, "EUR", {}).toFixed(2)).toBe("0.00");
  });

  test("interval change event invalidates false increase alert in insights()", () => {
    const oldSub = makeSub({
      id: uid(75),
      price: "10.00",
      period: "custom",
      interval: 30,
    });
    const newSub = { ...oldSub, price: "20.00", interval: 60 };
    const evts = changes(oldSub, newSub, "UTC");
    expect(evts.map((e) => e.action)).toEqual(["price", "interval"]);
    const d = evts[0].date;
    const withoutInterval = {
      ...empty,
      subscriptions: [newSub],
      subscription_events: evts.filter((e) => e.action === "price"),
    };
    expect(insights(withoutInterval, d, {}).some((x) => x.code === "increase")).toBe(
      true,
    );
    const withInterval = {
      ...empty,
      subscriptions: [newSub],
      subscription_events: evts,
    };
    const tips = insights(withInterval, d, {});
    expect(tips.some((x) => x.code === "increase")).toBe(false);
    expect(potentialSavings(withInterval, d, tips).toFixed(2)).toBe("0.00");

    const sc = scenario(
      [oldSub],
      [changeCurrency({ original: oldSub, draft: oldSub }, "USD", { EUR: "1", USD: "1.2" }, d, d)],
      d,
      "EUR",
      { EUR: "1", USD: "1.2" },
      d,
    );
    expect(sc.error).toBeUndefined();
    expect(sc.items).toHaveLength(1);
    expect(sc.items[0].price).toBe("12.00");
  });
});

describe("groups pure validation and deterministic cent splitting", () => {
  test("splits cents deterministically including fewer cents than participants", () => {
    expect(split(1000, [uid(3), uid(1), uid(2)])).toEqual({
      [uid(1)]: 334,
      [uid(2)]: 333,
      [uid(3)]: 333,
    });
    const twoCents = split(2, [uid(3), uid(1), uid(2)]);
    expect(twoCents).toEqual({
      [uid(1)]: 1,
      [uid(2)]: 1,
      [uid(3)]: 0,
    });
    expect(
      groupCommand.safeParse({
        op: "share",
        gid: uid(10),
        name: "Micro",
        currency: "EUR",
        amount: 2,
        shares: twoCents,
        id: uid(11),
        sub: uid(12),
      }).success,
    ).toBe(true);
  });

  test("validates required fields, tokens, shares sums, and non-negative shares per op", () => {
    const a = uid(1),
      b = uid(2),
      g = uid(10),
      sh = uid(20);
    expect(
      groupCommand.safeParse({ op: "create", gid: undefined, name: "Casa" })
        .success,
    ).toBe(true);
    expect(groupCommand.safeParse({ op: "create" }).success).toBe(false);
    expect(groupCommand.safeParse({ op: "invite", gid: g }).success).toBe(true);
    expect(groupCommand.safeParse({ op: "invite" }).success).toBe(false);
    expect(groupCommand.safeParse({ op: "revoke", gid: g }).success).toBe(true);
    expect(
      groupCommand.safeParse({ op: "revoke", gid: g, token: hexToken }).success,
    ).toBe(true);
    expect(groupCommand.safeParse({ op: "revoke" }).success).toBe(false);
    expect(
      groupCommand.safeParse({ op: "accept", gid: undefined, token: hexToken })
        .success,
    ).toBe(true);
    expect(groupCommand.safeParse({ op: "reject", token: hexToken }).success).toBe(
      true,
    );
    for (const badToken of [
      "z".repeat(64),
      "A".repeat(64),
      "a".repeat(63),
      "a".repeat(65),
      "",
    ]) {
      expect(
        groupCommand.safeParse({ op: "accept", token: badToken }).success,
      ).toBe(false);
      expect(
        groupCommand.safeParse({ op: "revoke", gid: g, token: badToken }).success,
      ).toBe(false);
    }
    expect(
      groupCommand.safeParse({ op: "remove", gid: g, member: b }).success,
    ).toBe(true);
    expect(groupCommand.safeParse({ op: "remove", gid: g }).success).toBe(false);
    expect(
      groupCommand.safeParse({ op: "notify", gid: g, member: b }).success,
    ).toBe(true);
    expect(groupCommand.safeParse({ op: "notify", gid: g }).success).toBe(false);
    expect(groupCommand.safeParse({ op: "delete", gid: g }).success).toBe(true);
    expect(groupCommand.safeParse({ op: "delete" }).success).toBe(false);
    expect(
      groupCommand.safeParse({
        op: "pay",
        gid: g,
        share: sh,
        member: b,
        amount: 500,
        id: uid(30),
      }).success,
    ).toBe(true);
    expect(
      groupCommand.safeParse({ op: "pay", gid: g, share: sh, member: b, amount: 0 })
        .success,
    ).toBe(false);
    expect(
      groupCommand.safeParse({
        op: "share",
        gid: g,
        name: "Plan",
        currency: "EUR",
        amount: 1000,
        shares: { [a]: 1000, [b]: 0 },
      }).success,
    ).toBe(true);
    expect(
      groupCommand.safeParse({
        op: "share",
        gid: g,
        name: "Plan",
        currency: "EUR",
        amount: 1000,
        shares: {},
      }).success,
    ).toBe(false);
    expect(
      groupCommand.safeParse({
        op: "share",
        gid: g,
        name: "Plan",
        currency: "EUR",
        amount: 1000,
        shares: { [a]: 600, [b]: 300 },
      }).success,
    ).toBe(false);
    expect(
      groupCommand.safeParse({
        op: "share",
        gid: g,
        name: "Plan",
        currency: "EUR",
        amount: -10,
      }).success,
    ).toBe(false);
    expect(
      groupCommand.safeParse({
        op: "share",
        gid: g,
        name: "Plan",
        currency: "EUR",
        amount: 0,
      }).success,
    ).toBe(false);
    expect(
      groupCommand.safeParse({
        op: "share",
        gid: g,
        name: "Plan",
        currency: "EUR",
        amount: 100,
        sub: "not-a-uuid",
      }).success,
    ).toBe(false);
    expect(
      runRules("validate", {
        op: "group",
        item: { op: "revoke", gid: g, token: hexToken },
      }),
    ).toEqual({ op: "revoke", gid: g, token: hexToken });
    expect(
      runRules("validate", {
        op: "group",
        item: {
          op: "share",
          gid: g,
          name: "Micro",
          currency: "EUR",
          amount: 2,
          shares: { [a]: 1, [b]: 1, [uid(3)]: 0 },
          id: uid(40),
          sub: uid(41),
        },
      }).shares,
    ).toEqual({ [a]: 1, [b]: 1, [uid(3)]: 0 });
    expect(
      runRules("validate", {
        op: "group",
        item: { op: "accept", token: "bad" },
      }),
    ).toEqual({ error: 400 });
  });
});

describe("import, export, CSV safety, and backup boundaries", () => {
  test("CSV round-trip preserves Spanish accents, quotes, commas, semicolons, decimals, dates, and custom services", () => {
    const row = makeSub({
      name: 'España "Vídeo"; Música, Año',
      category: "Ocio",
      provider: "",
      notes: "Pago anual, con IVA; revisión en España",
      price: "19.99",
      start: "2026-01-31",
      next: "2026-02-28",
      auto: false,
      archived: false,
      shareable: true,
      individual: "9.99",
    });
    const text = csv([row]);
    const parsed = parseCsvText(text);
    expect(parsed.errors).toEqual([]);
    const result = validateImportRows(parsed.rows, [], {
      currency: "EUR",
      zone: "Europe/Madrid",
    });
    expect(result.errors).toEqual([]);
    expect(result.duplicates).toEqual([]);
    expect(result.valid).toEqual([row]);
  });

  test("CSV neutralizes formula injection including leading whitespace and newlines without double prefixing", () => {
    const vectors = [
      "=1+1",
      "+1+1",
      "-1+1",
      "-12.50",
      "@SUM(1)",
      "\t=1+1",
      "\r=1+1",
      " =1+1",
      "  +2",
      "\n=1+1",
      "\uFEFF=1+1",
    ];
    for (const v of vectors) {
      const out = csv([{ x: v }]);
      const cell = Papa.parse<{ x: string }>(out, { header: true }).data[0].x;
      expect(cell).toBe(`'${v}`);
      expect(cell.startsWith("''")).toBe(false);
      expect(csvCellSafe(v)).toBe(`'${v}`);
    }
    expect(csv([{ "=cmd": "ok" }]).startsWith("\"'=cmd\"")).toBe(true);
    expect(csv([{ n: -12.5 }])).toBe("n\r\n-12.5");
    expect(csvCellSafe(-12.5)).toBe("-12.5");
  });

  test("import limits, per-row errors, duplicates, batching, and recurring() gaps", () => {
    expect(() => parseCsvText("x".repeat(IMPORT_MAX_BYTES + 1))).toThrow("413");
    const overRows = ["name,price,next"]
      .concat(Array.from({ length: IMPORT_MAX_ROWS + 1 }, () => "A,1,2026-01-01"))
      .join("\n");
    expect(() => parseCsvText(overRows)).toThrow("400");

    const rows = [
      { name: "Existente", price: "10,00", next: "2026-01-01" },
      { name: "Nuevo", price: "12,50", next: "2026-01-01" },
      { name: "nuevo", price: "12.50", next: "2026-01-01" },
      { name: "Invalido", price: "1,234.56", next: "2026-01-01" },
    ];
    const validated = validateImportRows(rows, [{ name: "existente" }], {
      currency: "EUR",
      zone: "Europe/Madrid",
    });
    expect(validated.valid).toHaveLength(1);
    expect(validated.valid[0].price).toBe("12.50");
    expect(validated.duplicates.map((d) => d.index)).toEqual([0, 2]);
    expect(validated.errors.map((e) => e.index)).toEqual([3]);

    const many = Array.from({ length: IMPORT_BATCH_SIZE + 5 }, (_, i) => ({
      name: `Svc ${i}`,
      price: "5.00",
      next: "2026-01-01",
    }));
    const batched = validateImportRows(many, [], {
      currency: "EUR",
      zone: "Europe/Madrid",
    });
    expect(batched.batches.map((b) => b.length)).toEqual([500, 5]);

    expect(
      recurring([
        { name: "Bad", price: "10", date: "not-a-date" },
        { name: "Gap25", price: "10", date: "2026-01-01" },
        { name: "Gap25", price: "10", date: "2026-01-26" },
        { name: "Gap26", price: "10", date: "2026-01-01" },
        { name: "gap26", price: "10", date: "2026-01-27" },
        { name: "Gap33", price: "10", date: "2026-01-01" },
        { name: "Gap33", price: "10", date: "2026-02-03" },
        { name: "Gap34", price: "10", date: "2026-01-01" },
        { name: "Gap34", price: "10", date: "2026-02-04" },
      ]),
    ).toEqual([false, false, false, false, true, false, true, false, false]);
  });

  test("backup JSON v1 strips unrelated fields and keeps local recordPayment retry conflict", () => {
    const s = makeSub({ id: uid(80) });
    const pay = payment.parse({
      id: uid(81),
      sub: s.id,
      kind: "paid",
      due: baseDate,
      date: baseDate,
      amount: "20.00",
      currency: "EUR",
      rates: { EUR: "1" },
      rateDate: "",
      method: "",
      provider: "",
      category: "",
    });
    const parsed = backup.parse({
      ...empty,
      subscriptions: [s],
      payments: [pay],
      uid: uid(99),
      admin: true,
      groups: [],
    });
    expect(parsed.version).toBe(1);
    expect(parsed).not.toHaveProperty("uid");
    expect(parsed).not.toHaveProperty("admin");
    expect(parsed).not.toHaveProperty("groups");
    expect(() =>
      recordPayment({ ...empty, subscriptions: [s], payments: [pay] }, pay),
    ).toThrow("409");
    expect(() =>
      local({ ...blank, subscriptions: [s], payments: [pay] }, { op: "payment", item: pay }),
    ).toThrow("409");
  });
});

describe("notices evaluation", () => {
  test("covers renewals, annual renewal, trial end, cancellation deadline, budget thresholds, missing FX, and dedup", () => {
    const d = "2026-03-01";
    const annual = makeSub({
      id: uid(90),
      name: "Dominio",
      period: "year",
      price: "120.00",
      start: "2026-03-01",
      next: "2026-03-02",
      deadline: "2026-03-01",
      days: "0,1,1",
    });
    const trial = makeSub({
      id: uid(91),
      name: "Editor",
      state: "trial",
      start: "2026-02-20",
      next: "2026-02-20",
      trial: "2026-03-04",
      price: "10.00",
      days: "3",
    });
    const usd = makeSub({
      id: uid(92),
      name: "CloudUS",
      currency: "USD",
      start: "2026-03-01",
      next: "2026-03-01",
      price: "10.00",
      days: "0",
    });
    const book: Book = {
      ...empty,
      settings: {
        ...initial,
        lang: "en",
        budget: "10.00",
        monthly: true,
        weekly: true,
      },
      subscriptions: [annual, trial],
    };
    const items = notices(book, d, {});
    expect(items.filter((x) => x.body.startsWith("Annual renewal"))).toHaveLength(1);
    expect(items.filter((x) => x.body.startsWith("Cancellation deadline"))).toHaveLength(1);
    expect(items.filter((x) => x.body.startsWith("Trial ends"))).toHaveLength(1);
    expect(items.filter((x) => x.key.startsWith("budget"))).toHaveLength(4);
    expect(items.some((x) => x.body.startsWith("Monthly equivalent"))).toBe(true);

    // Missing FX suppresses budget & summary totals while keeping event notices.
    const partial = notices({ ...book, subscriptions: [annual, trial, usd] }, d, {});
    expect(partial.some((x) => x.body.includes("CloudUS"))).toBe(true);
    expect(partial.some((x) => x.key.startsWith("budget"))).toBe(false);
    expect(partial.some((x) => x.body.startsWith("Monthly equivalent"))).toBe(false);

    const viaRules = runRules("notices", {}, book);
    expect(viaRules.day).toMatch(/^\d{4}-\d{2}-\d{2}$/);
    expect(Array.isArray(viaRules.items)).toBe(true);
  });
});
