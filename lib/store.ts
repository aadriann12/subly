import { type Sub, today } from "./model";
export function changes(old: Sub | undefined, s: Sub, zone: string) {
  return (
    [
      "price",
      "state",
      "plan",
      "period",
      "interval",
      "currency",
      "archived",
      "next",
    ] as const
  )
    .filter((k) => old && old[k] !== s[k])
    .map((k) => ({
      id: crypto.randomUUID(),
      sub: s.id,
      date: today(zone),
      action: k,
      before: String(old![k]),
      after: String(s[k]),
    }));
}
