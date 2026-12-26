import { date } from "./model";
export function recurring(
  rows: { name: string; price: string; date: string }[],
) {
  const groups = new Map<string, string[]>();
  for (const x of rows) {
    if (!date.safeParse(x.date).success) continue;
    const key = JSON.stringify([x.name.toLowerCase(), x.price]);
    const values = groups.get(key) || [];
    values.push(x.date);
    groups.set(key, values);
  }
  const found = new Set<string>();
  for (const [k, dates] of groups) {
    dates.sort();
    const last = dates.length - 1;
    if (last < 1) continue;
    const gap =
      (Date.parse(dates[last]) - Date.parse(dates[last - 1])) / 86400000;
    if (gap >= 26 && gap <= 33) found.add(k + dates[last]);
  }
  return rows.map((x) =>
    found.has(JSON.stringify([x.name.toLowerCase(), x.price]) + x.date),
  );
}
