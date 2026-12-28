import { z } from "zod";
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
