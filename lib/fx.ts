import { pool } from "./auth";
import { z } from "zod";
import { plus, iso } from "./model";
export function parseRates(xml: string) {
  const rows = [];
  for (const fragment of xml.split(/<Cube\s+time=/).slice(1)) {
    const day = z.iso.date().parse(fragment.match(/^['"]([\d-]+)['"]/)?.[1]);
    const rate = (c: string) =>
      z
        .string()
        .regex(/^\d+\.\d+$/)
        .refine((x) => +x > 0)
        .parse(
          fragment.match(new RegExp(c + "['\"] +rate=['\"]([0-9.]+)"))?.[1],
        );
    rows.push({ day, rates: { EUR: "1", USD: rate("USD"), GBP: rate("GBP") } });
  }
  return rows;
}
export async function fx(target = iso(new Date())) {
  const today = iso(new Date());
  const cached = (
    await pool.query(
      "select day::text,rates from sc.exchange_rates where day<=$1 and day>=$1::date-7 order by day desc limit 1",
      [target],
    )
  ).rows[0];
  if (cached?.day === target) return cached;
  try {
    const source = target < today ? "hist-90d" : "daily";
    const res = await fetch(
      "https://www.ecb.europa.eu/stats/eurofxref/eurofxref-" + source + ".xml",
      { next: { revalidate: 14400 }, signal: AbortSignal.timeout(5000) },
    );
    const rows = parseRates(await res.text());
    const data = rows.find((x) => x.day <= target && x.day >= plus(target, -7));
    if (data) {
      await pool.query(
        "insert into sc.exchange_rates values($1,$2) on conflict do nothing",
        [data.day, data.rates],
      );
      return data;
    }
  } catch {
    /* fall through to dated cached values */
  }
  return cached || { day: "", rates: { EUR: "1" } };
}
