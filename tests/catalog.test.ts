import { describe, expect, test } from "vitest";
import { execFileSync } from "node:child_process";
import fs from "node:fs";
import path from "node:path";
import catalog from "../lib/catalog.json";
import icons from "../lib/icons.json";
import manifest from "../data/catalog-manifest.json";
import iconsManifest from "../data/icons-manifest.json";
import {
  normalizeCatalogKey,
  resolveCatalogEntry,
  searchCatalog,
} from "../lib/catalog-index";

const ROOT = path.resolve(process.cwd());

const ADMITTED_CATEGORIES = new Set([
  "Vídeo",
  "Música",
  "Productividad",
  "Diseño",
  "Juegos",
  "Salud",
  "Telefonía",
  "Seguros",
  "Tecnología",
  "Educación",
  "Lectura",
  "Otros",
]);
const ADMITTED_MARKETS = new Set(["ES", "EU", "LATAM", "GLOBAL"]);
const DOMAIN_RE =
  /^[a-z0-9](?:[a-z0-9-]*[a-z0-9])?(?:\.[a-z0-9](?:[a-z0-9-]*[a-z0-9])?)+$/;
const HEX_RE = /^#[0-9A-Fa-f]{6}$/;
const PATH_CHARS_RE = /^[MmLlHhVvCcSsQqTtAaZz0-9.,+\-\s]+$/;
const FORBIDDEN_FIELDS = new Set([
  "price",
  "prices",
  "cost",
  "amount",
  "currency",
  "plan",
  "plans",
  "tier",
  "billing",
  "cycle",
  "period",
  "renewal",
  "date",
  "next",
  "trial",
]);
const FORBIDDEN_PRICE_TEXT =
  /(?:[€$£¥]|\b(?:EUR|USD|GBP|MXN|ARS|CLP|COP)\b|\/(?:mes|año|month|year)\b)/i;

const ORIGINAL_118 = [
  "Netflix", "Disney+", "Prime Video", "HBO Max", "Apple TV+", "YouTube Premium",
  "Hulu", "Paramount+", "Peacock", "Crunchyroll", "Filmin", "DAZN", "MUBI",
  "Twitch", "Movistar Plus+", "SkyShowtime", "Spotify", "Apple Music",
  "Amazon Music", "TIDAL", "Deezer", "SoundCloud", "YouTube Music", "Qobuz",
  "ChatGPT", "Claude", "Gemini", "GitHub Copilot", "Microsoft 365", "Notion",
  "Todoist", "Slack", "Zoom", "Trello", "Asana", "Evernote", "Perplexity",
  "Cursor", "Linear", "Grammarly", "Google Workspace", "Calendly", "Dropbox",
  "iCloud", "Google One", "Box", "Proton", "Adobe", "Canva", "Figma", "Sketch",
  "Midjourney", "Envato", "Freepik", "PlayStation Plus", "Xbox Game Pass",
  "Nintendo Switch Online", "EA Play", "Ubisoft+", "Discord Nitro", "GeForce NOW",
  "Basic-Fit", "VivaGym", "Anytime Fitness", "Strava", "Headspace", "Calm",
  "Fitbit", "Peloton", "Movistar", "Vodafone", "Orange", "DIGI", "Yoigo", "O2",
  "Lowi", "Pepephone", "Starlink", "MAPFRE", "AXA", "Sanitas", "Adeslas",
  "Allianz", "GoDaddy", "Namecheap", "Hostinger", "Vercel", "Netlify",
  "Cloudflare", "DigitalOcean", "AWS", "Supabase", "NordVPN", "ExpressVPN",
  "Surfshark", "Mullvad", "1Password", "Bitwarden", "Coursera", "Duolingo",
  "Udemy", "Skillshare", "MasterClass", "Babbel", "edX", "LinkedIn Learning",
  "Codecademy", "Domestika", "Audible", "Kindle Unlimited", "Scribd", "Medium",
  "El País", "The New York Times", "Amazon Prime", "Uber One", "Glovo Prime",
  "Patreon",
];

describe("catalog manifest and generated lib/catalog.json", () => {
  test("stays in 550–650 unique active recurring services range", () => {
    expect(manifest.length).toBeGreaterThanOrEqual(550);
    expect(manifest.length).toBeLessThanOrEqual(650);
    expect(catalog.length).toBe(manifest.length);
  });

  test("has zero duplicate ids, canonical names, or normalized names", () => {
    const ids = new Set<string>();
    const names = new Set<string>();
    const norms = new Set<string>();
    for (const entry of manifest) {
      expect(ids.has(entry.id)).toBe(false);
      ids.add(entry.id);
      expect(names.has(entry.name)).toBe(false);
      names.add(entry.name);
      const nk = normalizeCatalogKey(entry.name);
      expect(nk.length).toBeGreaterThan(0);
      expect(norms.has(nk)).toBe(false);
      norms.add(nk);
    }
  });

  test("has zero alias collisions across distinct services or canonical names", () => {
    const normNames = new Map<string, string>();
    for (const entry of manifest) {
      normNames.set(normalizeCatalogKey(entry.name), entry.name);
    }
    const seenAliases = new Map<string, string>();
    for (const entry of manifest) {
      for (const alias of entry.aliases) {
        const na = normalizeCatalogKey(alias);
        expect(na.length).toBeGreaterThan(0);
        const nameOwner = normNames.get(na);
        if (nameOwner) expect(nameOwner).toBe(entry.name);
        const aliasOwner = seenAliases.get(na);
        if (aliasOwner) expect(aliasOwner).toBe(entry.name);
        seenAliases.set(na, entry.name);
      }
    }
  });

  test("enforces valid domains, https sources, categories, markets, and forbids price/plan/date fields", () => {
    for (const entry of manifest) {
      expect(DOMAIN_RE.test(entry.domain)).toBe(true);
      expect(ADMITTED_CATEGORIES.has(entry.category)).toBe(true);
      expect(entry.markets.length).toBeGreaterThan(0);
      for (const m of entry.markets) expect(ADMITTED_MARKETS.has(m)).toBe(true);
      expect(new URL(entry.source).protocol).toBe("https:");
      expect(entry.verifiedAt).toBe("2026-12-30");
      for (const key of Object.keys(entry)) {
        expect(FORBIDDEN_FIELDS.has(key)).toBe(false);
      }
      expect(FORBIDDEN_PRICE_TEXT.test(entry.name)).toBe(false);
      if ("note" in entry && typeof entry.note === "string") {
        expect(FORBIDDEN_PRICE_TEXT.test(entry.note)).toBe(false);
      }
    }
  });

  test("preserves exact lib/catalog.json schema sorted by JS code-point order", () => {
    for (let i = 0; i < catalog.length; i++) {
      const row = catalog[i];
      expect(Object.keys(row).sort()).toEqual(["category", "domain", "name"]);
      if (i > 0) {
        expect(catalog[i - 1].name < row.name).toBe(true);
      }
    }
  });

  test("preserves all 118 original entries and required Spanish/EU/global brands", () => {
    const names = new Set(catalog.map((x) => x.name));
    for (const orig of ORIGINAL_118) {
      expect(names.has(orig)).toBe(true);
    }
    const required = [
      "Atresplayer",
      "Mediaset Infinity",
      "LaLiga+",
      "RTVE Play+",
      "Podimo",
      "Storytel",
      "elDiario.es",
      "HBO Max",
      "iCloud",
      "Xbox Game Pass",
      "Filmin",
      "Movistar Plus+",
      "DAZN",
      "SkyShowtime",
      "Crunchyroll",
      "Amazon Prime",
      "Audible",
      "Nintendo Switch Online",
      "Canva",
      "Adobe",
      "Microsoft 365",
      "Gemini",
      "Perplexity",
      "El País",
      "GitHub",
      "Discord Nitro",
    ];
    for (const name of required) {
      expect(names.has(name)).toBe(true);
    }
    expect(resolveCatalogEntry("AnimeBox")?.domain).toBe("anime-box.com");
    expect(resolveCatalogEntry("LaLiga+")?.domain).toBe("laligaplus.laliga.com");
    expect(resolveCatalogEntry("Mediaset Infinity")?.domain).toBe("mediasetinfinity.es");
    expect(resolveCatalogEntry("RTVE Play+")?.domain).toBe("rtve.es");
  });
});

describe("brand icons and attribution manifest", () => {
  test("has zero orphan keys and validates every icon tuple strictly", () => {
    const names = new Set(catalog.map((x) => x.name));
    const iconEntries = Object.entries(icons as Record<string, string[]>);
    expect(iconEntries.length).toBeGreaterThan(200);

    for (let i = 0; i < iconEntries.length; i++) {
      const [name, pair] = iconEntries[i];
      expect(names.has(name)).toBe(true);
      expect(Array.isArray(pair)).toBe(true);
      expect(pair.length).toBe(2);
      const [svgPath, hex] = pair;
      expect(HEX_RE.test(hex)).toBe(true);
      expect(typeof svgPath).toBe("string");
      expect(svgPath.length).toBeGreaterThan(0);
      expect(Buffer.byteLength(svgPath, "utf8")).toBeLessThanOrEqual(8192);
      expect(PATH_CHARS_RE.test(svgPath)).toBe(true);
      expect(svgPath.trim().startsWith("M") || svgPath.trim().startsWith("m")).toBe(true);
      expect(svgPath).not.toMatch(/NaN|Infinity|[eE]/);
      if (i > 0) {
        expect(iconEntries[i - 1][0] < name).toBe(true);
      }
    }
  });

  test("records Figma local override and non-catalog marks without double counting", () => {
    expect(iconsManifest.simpleIconsVersion).toBe("16.41.0");
    expect(iconsManifest.license).toBe("CC0-1.0");
    expect(iconsManifest.summary.realIcons).toBe(Object.keys(icons).length);
    expect(
      iconsManifest.summary.realIcons + iconsManifest.summary.missingIcons,
    ).toBe(iconsManifest.summary.totalServices);
    expect(iconsManifest.summary.legacyPreserved).toBe(26);

    const overrides = new Map(
      iconsManifest.localOverrides.map((x) => [x.name, x]),
    );
    expect(overrides.get("Figma")?.inCatalog).toBe(true);
    expect(overrides.get("Figma")?.location).toBe("app/ui.tsx");
    expect(overrides.get("Subly")?.inCatalog).toBe(false);
    expect(overrides.get("Google")?.inCatalog).toBe(false);
  });
});

describe("catalog-index search and alias helpers", () => {
  test("normalizes diacritics and punctuation while preserving +", () => {
    expect(normalizeCatalogKey("El País")).toBe("el pais");
    expect(normalizeCatalogKey("el pais")).toBe("el pais");
    expect(normalizeCatalogKey("iCloud+")).toBe("icloud+");
    expect(normalizeCatalogKey("RTVE Play+")).toBe("rtve play+");
    expect(normalizeCatalogKey("  LaLiga+  ")).toBe("laliga+");
  });

  test("resolves canonical names and historical aliases accurately", () => {
    expect(resolveCatalogEntry("Mitele")?.name).toBe("Mediaset Infinity");
    expect(resolveCatalogEntry("Mitele PLUS")?.name).toBe("Mediaset Infinity");
    expect(resolveCatalogEntry("Max")?.name).toBe("HBO Max");
    expect(resolveCatalogEntry("iCloud+")?.name).toBe("iCloud");
    expect(resolveCatalogEntry("Game Pass")?.name).toBe("Xbox Game Pass");
    expect(resolveCatalogEntry("Office 365")?.name).toBe("Microsoft 365");
    expect(resolveCatalogEntry("Twitter Blue")?.name).toBe("X Premium");
    expect(resolveCatalogEntry("LaLigaSportsTV")?.name).toBe("LaLiga+");
    expect(resolveCatalogEntry("el pais")?.name).toBe("El País");
    expect(resolveCatalogEntry("nonexistent-service-xyz")).toBeUndefined();
  });

  test("supports accent-insensitive substring search with category and market filters", () => {
    const pressHits = searchCatalog("el pais", {
      category: "Lectura",
      market: "ES",
    });
    expect(pressHits[0]?.name).toBe("El País");

    const tvHits = searchCatalog("mitele", { category: "Vídeo", market: "ES" });
    expect(tvHits[0]?.name).toBe("Mediaset Infinity");

    const wrongCat = searchCatalog("Mitele", { category: "Música" });
    expect(wrongCat.length).toBe(0);

    const esOnly = searchCatalog("", { market: "ES" });
    expect(esOnly.length).toBeGreaterThan(100);
    expect(esOnly.every((x) => x.markets.includes("ES"))).toBe(true);
  });
});

describe("reproducible generator drift check", () => {
  test("node scripts/catalog.mjs --check exits 0 with zero drift", () => {
    const out = execFileSync("node", ["scripts/catalog.mjs", "--check"], {
      cwd: ROOT,
      encoding: "utf8",
    });
    expect(out).toContain("0 drift");
  });
});
