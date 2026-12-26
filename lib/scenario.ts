import {
  type Sub,
  type Rates,
  active,
  convert,
  equivalent,
  settings,
  sub,
  sum,
  date,
  money,
  D,
} from "./model";

export type ScenarioRow = {
  original?: Sub;
  draft: Sub;
  source?: Sub;
  error?: "fx" | "invalid";
};
const same = (left: Sub, right: Sub) =>
  (Object.keys(left) as (keyof Sub)[]).every((key) => left[key] === right[key]);

function canConvert(
  from: Sub["currency"],
  to: Sub["currency"],
  rates: Rates,
  rateDate: string,
  day: string,
) {
  return (
    from === to ||
    (date.safeParse(rateDate).success &&
      rateDate <= day &&
      settings.shape.manual.safeParse(rates).success &&
      !!rates[from] &&
      !!rates[to])
  );
}

export function changeCurrency(
  row: ScenarioRow,
  target: Sub["currency"],
  rates: Rates,
  rateDate: string,
  day: string,
): ScenarioRow {
  // Always convert from the last manually entered amounts to avoid cumulative rounding.
  const source = row.source ?? row.draft;
  if (!canConvert(source.currency, target, rates, rateDate, day))
    return { ...row, error: "fx" };
  const draft = { ...row.draft, currency: target };
  for (const key of ["price", "discount", "individual", "annual"] as const) {
    const value = source[key];
    if (value === "" && key !== "price") continue;
    if (!money.safeParse(value).success) return { ...row, error: "invalid" };
    const converted =
      source.currency === target
        ? value
        : convert(value, source.currency, target, rates).toFixed(2);
    if (
      !money.safeParse(converted).success ||
      (new D(value).gt(0) && new D(converted).isZero())
    )
      return { ...row, error: "invalid" };
    draft[key] = converted;
  }
  return { original: row.original, draft, source };
}

export function scenario(
  live: Sub[],
  edits: ScenarioRow[],
  day: string,
  base: Sub["currency"],
  rates: Rates,
  rateDate: string,
) {
  const current = new Map(live.map((s) => [s.id, s]));
  const pending = new Map(
    edits
      .filter((x) => x.error || !x.original || !same(x.original, x.draft))
      .map((x) => [x.draft.id, x]),
  );
  const rows: ScenarioRow[] = live
    .filter((s) => active(s, day) || pending.has(s.id))
    .map((s) => pending.get(s.id) ?? { original: s, draft: s });
  rows.push(
    ...[...pending.values()].filter((row) => !current.has(row.draft.id)),
  );
  const items: Sub[] = [];
  let error: "conflict" | "fx" | "invalid" | undefined;
  for (const row of pending.values()) {
    const existing = current.get(row.draft.id);
    if (row.original ? !existing || !same(row.original, existing) : existing) {
      error = "conflict";
      break;
    }
    const parsed = sub.safeParse(row.draft);
    if (row.error || !parsed.success) {
      error = row.error ?? "invalid";
      break;
    }
    items.push(parsed.data);
  }
  if (!error && items.length > 500) error = "invalid";
  const drafts = rows.map((x) => x.draft);
  if (
    !error &&
    [...live.filter((s) => active(s, day)), ...drafts].some(
      (s) => !canConvert(s.currency, base, rates, rateDate, day),
    )
  )
    error = "fx";
  const total = (list: Sub[]) =>
    sum(list.map((s) => equivalent(s, day, base, rates)));
  if (error) return { rows, items: [], error };
  const before = total(live),
    after = total(drafts);
  return { rows, items, before, after, diff: before.minus(after) };
}
