import Papa from "papaparse";
import { date, sub, today, type Sub } from "./model";

export const IMPORT_MAX_BYTES = 4_000_000;
export const IMPORT_MAX_ROWS = 5000;
export const IMPORT_BATCH_SIZE = 500;

export function csvCellSafe(value: unknown): string {
  if (value === null || value === undefined) return "";
  if (typeof value !== "string") return String(value);
  return /^\s*[=+\-@\t\r]/.test(value) ? "'" + value : value;
}

export function parseCsvText(text: string): {
  rows: Record<string, string>[];
  errors: Papa.ParseError[];
} {
  if (new TextEncoder().encode(text).byteLength > IMPORT_MAX_BYTES) {
    throw Error("413");
  }
  const parsed = Papa.parse<Record<string, string>>(text, {
    header: true,
    skipEmptyLines: "greedy",
  });
  if (parsed.data.length > IMPORT_MAX_ROWS) {
    throw Error("400");
  }
  return { rows: parsed.data, errors: parsed.errors };
}

function normalizeImportDecimal(value: unknown): string {
  const raw = String(value ?? "");
  return /^\d{1,9},\d{1,2}$/.test(raw) ? raw.replace(",", ".") : raw;
}

function parseOptionalBool(value: unknown): boolean | undefined {
  if (typeof value === "boolean") return value;
  if (value === "true") return true;
  if (value === "false") return false;
  return undefined;
}

export function validateImportRows(
  rows: Record<string, unknown>[],
  existing: { name: string }[],
  defaults: { currency: Sub["currency"]; zone: string },
) {
  if (rows.length > IMPORT_MAX_ROWS) throw Error("400");
  const seen = new Set(existing.map((s) => s.name.trim().toLowerCase()));
  const fallbackDay = today(defaults.zone);
  const valid: Sub[] = [];
  const duplicates: { index: number; name: string }[] = [];
  const errors: { index: number; name: string; issues: string[] }[] = [];

  for (let i = 0; i < rows.length; i++) {
    const row = rows[i];
    const name = String(row.name ?? "").trim();
    const key = name.toLowerCase();
    const next = String(row.next || fallbackDay);
    const candidate: Record<string, unknown> = {
      id:
        typeof row.id === "string" && row.id.trim()
          ? row.id.trim()
          : crypto.randomUUID(),
      name,
      price: normalizeImportDecimal(row.price),
      currency: row.currency || defaults.currency,
      period: row.period || "monthly",
      state: row.state || "active",
      start: row.start || next,
      next,
    };
    for (const k of [
      "end",
      "deadline",
      "trial",
      "category",
      "provider",
      "until",
      "method",
      "account",
      "plan",
      "notes",
      "description",
      "tags",
      "people",
      "usage",
      "url",
      "days",
    ] as const) {
      if (row[k] !== undefined && row[k] !== "") candidate[k] = row[k];
    }
    for (const k of ["tax", "discount", "annual", "individual"] as const) {
      if (row[k] !== undefined && row[k] !== "") {
        candidate[k] = normalizeImportDecimal(row[k]);
      }
    }
    for (const k of ["interval", "rating"] as const) {
      if (row[k] !== undefined && row[k] !== "") candidate[k] = row[k];
    }
    for (const k of ["auto", "archived", "shareable"] as const) {
      const b = parseOptionalBool(row[k]);
      if (b !== undefined) candidate[k] = b;
    }

    const parsed = sub.safeParse(candidate);
    if (!parsed.success) {
      errors.push({
        index: i,
        name,
        issues: parsed.error.issues.map(
          (issue) => `${issue.path.join(".") || "row"}:${issue.code}`,
        ),
      });
      continue;
    }
    if (seen.has(key)) {
      duplicates.push({ index: i, name: parsed.data.name });
      continue;
    }
    seen.add(key);
    valid.push(parsed.data);
  }

  const batches: Sub[][] = [];
  for (let i = 0; i < valid.length; i += IMPORT_BATCH_SIZE) {
    batches.push(valid.slice(i, i + IMPORT_BATCH_SIZE));
  }
  return { valid, duplicates, errors, batches };
}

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
