/**
 * Pure search and alias index over `data/catalog-manifest.json`.
 *
 * NOTE: Client UI search (`app/subscriptions.tsx`) currently filters `b.providers`
 * directly and does NOT yet import this module (pending UI integration).
 * No prices, plans, or billing dates exist in the catalog index.
 */
import manifestData from "../data/catalog-manifest.json";

export type CatalogMarket = "ES" | "EU" | "LATAM" | "GLOBAL";

export interface CatalogEntry {
  readonly id: string;
  readonly name: string;
  readonly domain: string;
  readonly category: string;
  readonly subcategory: string;
  readonly aliases: readonly string[];
  readonly markets: readonly CatalogMarket[];
  readonly source: string;
  readonly verifiedAt: string;
  readonly iconSlug?: string;
  readonly note?: string;
}

const entries = manifestData as readonly CatalogEntry[];

/**
 * Normalizes a catalog name, alias, or user query for accent- and punctuation-insensitive lookup.
 * Preserves `+` so distinct products such as `Apple TV+`, `RTVE Play+`, and `iCloud+` remain distinguishable.
 */
export function normalizeCatalogKey(value: string): string {
  return String(value)
    .normalize("NFD")
    .replace(/\p{Diacritic}/gu, "")
    .toLowerCase()
    .replace(/['’`]/g, "")
    .replace(/[^\p{L}\p{N}+]+/gu, " ")
    .trim()
    .replace(/\s+/g, " ");
}

const exactByName = new Map<string, CatalogEntry>();
const byNormName = new Map<string, CatalogEntry>();
const byNormAlias = new Map<string, CatalogEntry>();

for (const entry of entries) {
  exactByName.set(entry.name, entry);
  byNormName.set(normalizeCatalogKey(entry.name), entry);
  for (const alias of entry.aliases) {
    byNormAlias.set(normalizeCatalogKey(alias), entry);
  }
}

/**
 * Resolves an exact canonical name, normalized canonical name, or registered historical alias
 * (e.g. `"Mitele"` -> `Mediaset Infinity`, `"Max"` -> `HBO Max`, `"iCloud+"` -> `iCloud`,
 * `"Game Pass"` -> `Xbox Game Pass`, `"Office 365"` -> `Microsoft 365`, `"Twitter Blue"` -> `X Premium`).
 */
export function resolveCatalogEntry(query: string): CatalogEntry | undefined {
  if (!query) return undefined;
  const direct = exactByName.get(query);
  if (direct) return direct;
  const key = normalizeCatalogKey(query);
  if (!key) return undefined;
  return byNormName.get(key) ?? byNormAlias.get(key);
}

/**
 * Searches the catalog manifest with optional category and market filters.
 * Ranks exact canonical matches first, then exact alias matches, prefixes, and substrings.
 */
export function searchCatalog(
  query: string,
  opts?: { category?: string; market?: string },
): CatalogEntry[] {
  const key = normalizeCatalogKey(query);
  const category = opts?.category;
  const market = opts?.market;

  const filtered = entries.filter((entry) => {
    if (category && entry.category !== category) return false;
    if (market && !entry.markets.includes(market as CatalogMarket)) return false;
    return true;
  });

  if (!key) {
    return [...filtered];
  }

  const ranked: { score: number; entry: CatalogEntry }[] = [];
  for (const entry of filtered) {
    const normName = normalizeCatalogKey(entry.name);
    const normAliases = entry.aliases.map(normalizeCatalogKey);
    const normSub = normalizeCatalogKey(entry.subcategory);
    const normDomain = normalizeCatalogKey(entry.domain);

    let score = 0;
    if (normName === key) {
      score = 100;
    } else if (normAliases.includes(key)) {
      score = 90;
    } else if (normName.startsWith(key)) {
      score = 70;
    } else if (normAliases.some((a) => a.startsWith(key))) {
      score = 60;
    } else if (normName.includes(key)) {
      score = 50;
    } else if (normAliases.some((a) => a.includes(key))) {
      score = 40;
    } else if (normDomain.includes(key)) {
      score = 30;
    } else if (normSub.includes(key)) {
      score = 20;
    }

    if (score > 0) {
      ranked.push({ score, entry });
    }
  }

  ranked.sort(
    (a, b) =>
      b.score - a.score ||
      (a.entry.name < b.entry.name ? -1 : a.entry.name > b.entry.name ? 1 : 0),
  );
  return ranked.map((r) => r.entry);
}
