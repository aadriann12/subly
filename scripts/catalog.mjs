#!/usr/bin/env node
/**
 * Deterministic generator and validator for Subly's service catalog, brand icons,
 * attribution manifest, and PostgreSQL catalog migration (sql/006.sql).
 *
 * Usage:
 *   node scripts/catalog.mjs          # regenerate all 5 output files
 *   node scripts/catalog.mjs --check  # validate & verify zero byte drift (no writes)
 */
import fs from "node:fs";
import path from "node:path";
import zlib from "node:zlib";
import { fileURLToPath } from "node:url";
import * as simpleIcons from "simple-icons";

const ROOT = path.resolve(path.dirname(fileURLToPath(import.meta.url)), "..");
const CHECK_ONLY = process.argv.includes("--check");

const CATEGORIES = [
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
];
const CATEGORY_SET = new Set(CATEGORIES);
const MARKETS = new Set(["ES", "EU", "LATAM", "GLOBAL"]);
const ALLOWED_KEYS = new Set([
  "id",
  "name",
  "domain",
  "category",
  "subcategory",
  "aliases",
  "markets",
  "source",
  "verifiedAt",
  "iconSlug",
  "note",
]);
const DOMAIN_RE =
  /^[a-z0-9](?:[a-z0-9-]*[a-z0-9])?(?:\.[a-z0-9](?:[a-z0-9-]*[a-z0-9])?)+$/;
const ID_RE = /^[a-z0-9]+(?:-[a-z0-9]+)*$/;
const DATE_RE = /^\d{4}-\d{2}-\d{2}$/;
const HEX_RE = /^#[0-9A-Fa-f]{6}$/;
const PATH_CHARS_RE = /^[MmLlHhVvCcSsQqTtAaZz0-9.,+\-\s]+$/;
const FORBIDDEN_TEXT_RE =
  /(?:[€$£¥]|\b(?:EUR|USD|GBP|MXN|ARS|CLP|COP)\b|\/(?:mes|año|month|year)\b)/i;

const MAX_PATH_BYTES = 8192;
const COORD_MIN = -12;
const COORD_MAX = 36;
const MAX_ARC_RADIUS = 10000;

/** All 118 original entries from sql/002.sql preserved verbatim. */
const ORIGINAL_118 = [
  ["Netflix", "netflix.com", "Vídeo"],
  ["Disney+", "disneyplus.com", "Vídeo"],
  ["Prime Video", "primevideo.com", "Vídeo"],
  ["HBO Max", "hbomax.com", "Vídeo"],
  ["Apple TV+", "tv.apple.com", "Vídeo"],
  ["YouTube Premium", "youtube.com", "Vídeo"],
  ["Hulu", "hulu.com", "Vídeo"],
  ["Paramount+", "paramountplus.com", "Vídeo"],
  ["Peacock", "peacocktv.com", "Vídeo"],
  ["Crunchyroll", "crunchyroll.com", "Vídeo"],
  ["Filmin", "filmin.es", "Vídeo"],
  ["DAZN", "dazn.com", "Vídeo"],
  ["MUBI", "mubi.com", "Vídeo"],
  ["Twitch", "twitch.tv", "Vídeo"],
  ["Movistar Plus+", "movistarplus.es", "Vídeo"],
  ["SkyShowtime", "skyshowtime.com", "Vídeo"],
  ["Spotify", "spotify.com", "Música"],
  ["Apple Music", "music.apple.com", "Música"],
  ["Amazon Music", "music.amazon.com", "Música"],
  ["TIDAL", "tidal.com", "Música"],
  ["Deezer", "deezer.com", "Música"],
  ["SoundCloud", "soundcloud.com", "Música"],
  ["YouTube Music", "music.youtube.com", "Música"],
  ["Qobuz", "qobuz.com", "Música"],
  ["ChatGPT", "chatgpt.com", "Productividad"],
  ["Claude", "claude.ai", "Productividad"],
  ["Gemini", "gemini.google.com", "Productividad"],
  ["GitHub Copilot", "github.com", "Productividad"],
  ["Microsoft 365", "microsoft.com", "Productividad"],
  ["Notion", "notion.com", "Productividad"],
  ["Todoist", "todoist.com", "Productividad"],
  ["Slack", "slack.com", "Productividad"],
  ["Zoom", "zoom.us", "Productividad"],
  ["Trello", "trello.com", "Productividad"],
  ["Asana", "asana.com", "Productividad"],
  ["Evernote", "evernote.com", "Productividad"],
  ["Perplexity", "perplexity.ai", "Productividad"],
  ["Cursor", "cursor.com", "Productividad"],
  ["Linear", "linear.app", "Productividad"],
  ["Grammarly", "grammarly.com", "Productividad"],
  ["Google Workspace", "workspace.google.com", "Productividad"],
  ["Calendly", "calendly.com", "Productividad"],
  ["Dropbox", "dropbox.com", "Productividad"],
  ["iCloud", "icloud.com", "Productividad"],
  ["Google One", "one.google.com", "Productividad"],
  ["Box", "box.com", "Productividad"],
  ["Proton", "proton.me", "Productividad"],
  ["Adobe", "adobe.com", "Diseño"],
  ["Canva", "canva.com", "Diseño"],
  ["Figma", "figma.com", "Diseño"],
  ["Sketch", "sketch.com", "Diseño"],
  ["Midjourney", "midjourney.com", "Diseño"],
  ["Envato", "envato.com", "Diseño"],
  ["Freepik", "freepik.com", "Diseño"],
  ["PlayStation Plus", "playstation.com", "Juegos"],
  ["Xbox Game Pass", "xbox.com", "Juegos"],
  ["Nintendo Switch Online", "nintendo.com", "Juegos"],
  ["EA Play", "ea.com", "Juegos"],
  ["Ubisoft+", "ubisoft.com", "Juegos"],
  ["Discord Nitro", "discord.com", "Juegos"],
  ["GeForce NOW", "nvidia.com", "Juegos"],
  ["Basic-Fit", "basic-fit.com", "Salud"],
  ["VivaGym", "vivagym.es", "Salud"],
  ["Anytime Fitness", "anytimefitness.com", "Salud"],
  ["Strava", "strava.com", "Salud"],
  ["Headspace", "headspace.com", "Salud"],
  ["Calm", "calm.com", "Salud"],
  ["Fitbit", "fitbit.com", "Salud"],
  ["Peloton", "onepeloton.com", "Salud"],
  ["Movistar", "movistar.es", "Telefonía"],
  ["Vodafone", "vodafone.es", "Telefonía"],
  ["Orange", "orange.es", "Telefonía"],
  ["DIGI", "digimobil.es", "Telefonía"],
  ["Yoigo", "yoigo.com", "Telefonía"],
  ["O2", "o2online.es", "Telefonía"],
  ["Lowi", "lowi.es", "Telefonía"],
  ["Pepephone", "pepephone.com", "Telefonía"],
  ["Starlink", "starlink.com", "Telefonía"],
  ["MAPFRE", "mapfre.es", "Seguros"],
  ["AXA", "axa.es", "Seguros"],
  ["Sanitas", "sanitas.es", "Seguros"],
  ["Adeslas", "segurcaixaadeslas.es", "Seguros"],
  ["Allianz", "allianz.es", "Seguros"],
  ["GoDaddy", "godaddy.com", "Tecnología"],
  ["Namecheap", "namecheap.com", "Tecnología"],
  ["Hostinger", "hostinger.com", "Tecnología"],
  ["Vercel", "vercel.com", "Tecnología"],
  ["Netlify", "netlify.com", "Tecnología"],
  ["Cloudflare", "cloudflare.com", "Tecnología"],
  ["DigitalOcean", "digitalocean.com", "Tecnología"],
  ["AWS", "aws.amazon.com", "Tecnología"],
  ["Supabase", "supabase.com", "Tecnología"],
  ["NordVPN", "nordvpn.com", "Tecnología"],
  ["ExpressVPN", "expressvpn.com", "Tecnología"],
  ["Surfshark", "surfshark.com", "Tecnología"],
  ["Mullvad", "mullvad.net", "Tecnología"],
  ["1Password", "1password.com", "Tecnología"],
  ["Bitwarden", "bitwarden.com", "Tecnología"],
  ["Coursera", "coursera.org", "Educación"],
  ["Duolingo", "duolingo.com", "Educación"],
  ["Udemy", "udemy.com", "Educación"],
  ["Skillshare", "skillshare.com", "Educación"],
  ["MasterClass", "masterclass.com", "Educación"],
  ["Babbel", "babbel.com", "Educación"],
  ["edX", "edx.org", "Educación"],
  ["LinkedIn Learning", "linkedin.com", "Educación"],
  ["Codecademy", "codecademy.com", "Educación"],
  ["Domestika", "domestika.org", "Educación"],
  ["Audible", "audible.com", "Lectura"],
  ["Kindle Unlimited", "amazon.com", "Lectura"],
  ["Scribd", "scribd.com", "Lectura"],
  ["Medium", "medium.com", "Lectura"],
  ["El País", "elpais.com", "Lectura"],
  ["The New York Times", "nytimes.com", "Lectura"],
  ["Amazon Prime", "amazon.es", "Otros"],
  ["Uber One", "uber.com", "Otros"],
  ["Glovo Prime", "glovoapp.com", "Otros"],
  ["Patreon", "patreon.com", "Otros"],
];

/**
 * All 26 legacy icons from original lib/icons.json (all byte-identical to simple-icons@16.41.0).
 * Legacy key "GitHub" maps to new catalog entry "GitHub"; legacy key "Discord" maps to "Discord Nitro".
 */
const LEGACY_ICON_MAP = new Map([
  ["Spotify", { slug: "spotify", legacyKey: "Spotify" }],
  ["Netflix", { slug: "netflix", legacyKey: "Netflix" }],
  ["Notion", { slug: "notion", legacyKey: "Notion" }],
  ["YouTube Premium", { slug: "youtube", legacyKey: "YouTube Premium" }],
  ["Figma", { slug: "figma", legacyKey: "Figma" }],
  ["Dropbox", { slug: "dropbox", legacyKey: "Dropbox" }],
  ["GitHub", { slug: "github", legacyKey: "GitHub" }],
  ["Twitch", { slug: "twitch", legacyKey: "Twitch" }],
  ["Claude", { slug: "claude", legacyKey: "Claude" }],
  ["Apple Music", { slug: "applemusic", legacyKey: "Apple Music" }],
  ["Apple TV+", { slug: "appletv", legacyKey: "Apple TV+" }],
  ["Google One", { slug: "google", legacyKey: "Google One" }],
  ["Gemini", { slug: "googlegemini", legacyKey: "Gemini" }],
  ["PlayStation Plus", { slug: "playstation", legacyKey: "PlayStation Plus" }],
  ["GitHub Copilot", { slug: "githubcopilot", legacyKey: "GitHub Copilot" }],
  ["Vercel", { slug: "vercel", legacyKey: "Vercel" }],
  ["Supabase", { slug: "supabase", legacyKey: "Supabase" }],
  ["Zoom", { slug: "zoom", legacyKey: "Zoom" }],
  ["Discord Nitro", { slug: "discord", legacyKey: "Discord" }],
  ["Todoist", { slug: "todoist", legacyKey: "Todoist" }],
  ["Duolingo", { slug: "duolingo", legacyKey: "Duolingo" }],
  ["Strava", { slug: "strava", legacyKey: "Strava" }],
  ["Coursera", { slug: "coursera", legacyKey: "Coursera" }],
  ["Proton", { slug: "proton", legacyKey: "Proton" }],
  ["Patreon", { slug: "patreon", legacyKey: "Patreon" }],
  ["Trello", { slug: "trello", legacyKey: "Trello" }],
]);

const KNOWN_TRADEMARK_REMOVALS = new Set([
  "Adobe",
  "Amazon Music",
  "Amazon Prime",
  "AWS",
  "Azure",
  "Canva",
  "ChatGPT",
  "Disney+",
  "EA Play",
  "ESPN+",
  "Kindle Unlimited",
  "LinkedIn Learning",
  "LinkedIn Premium",
  "Microsoft 365",
  "Nintendo Switch Online",
  "Oracle Cloud",
  "Prime Video",
  "Slack",
  "Twitter",
  "Xbox Game Pass",
]);

const INCOMPATIBLE_ICONS = new Set(["TryHackMe"]);

function cmpCodePoint(a, b) {
  return a < b ? -1 : a > b ? 1 : 0;
}

function normalizeCatalogKey(value) {
  return String(value)
    .normalize("NFD")
    .replace(/\p{Diacritic}/gu, "")
    .toLowerCase()
    .replace(/['’`]/g, "")
    .replace(/[^\p{L}\p{N}+]+/gu, " ")
    .trim()
    .replace(/\s+/g, " ");
}

function sqlStr(value) {
  return `'${String(value).replace(/'/g, "''")}'`;
}

function gzipSize(buf) {
  return zlib.gzipSync(buf, { level: 9 }).length;
}

/**
 * Strict SVG path validator ensuring syntax safety, finite numeric arguments,
 * safe 24×24 bounding box (with Bézier margin [-12, 36]), and non-zero extent.
 */
function validateIconEntry(name, pathData, hexColor) {
  if (typeof hexColor !== "string" || !HEX_RE.test(hexColor)) {
    throw new Error(`Icon "${name}": invalid hex color "${hexColor}"`);
  }
  if (typeof pathData !== "string" || pathData.length === 0) {
    throw new Error(`Icon "${name}": empty SVG path`);
  }
  const pathBytes = Buffer.byteLength(pathData, "utf8");
  if (pathBytes > MAX_PATH_BYTES) {
    throw new Error(
      `Icon "${name}": SVG path exceeds ${MAX_PATH_BYTES} bytes (${pathBytes})`,
    );
  }
  if (!PATH_CHARS_RE.test(pathData)) {
    throw new Error(`Icon "${name}": SVG path contains disallowed characters`);
  }
  const trimmed = pathData.trim();
  if (!trimmed.startsWith("M") && !trimmed.startsWith("m")) {
    throw new Error(`Icon "${name}": SVG path must start with M or m`);
  }

  let i = 0;
  const len = trimmed.length;
  let cmd = "";
  let cx = 0;
  let cy = 0;
  let sx = 0;
  let sy = 0;
  let minX = Infinity;
  let maxX = -Infinity;
  let minY = Infinity;
  let maxY = -Infinity;
  let hasPoint = false;

  const skipSep = () => {
    while (i < len && /[\s,]/.test(trimmed[i])) i++;
  };

  const readNumber = () => {
    skipSep();
    const start = i;
    if (i < len && (trimmed[i] === "+" || trimmed[i] === "-")) i++;
    let digits = 0;
    while (i < len && trimmed[i] >= "0" && trimmed[i] <= "9") {
      i++;
      digits++;
    }
    if (i < len && trimmed[i] === ".") {
      i++;
      while (i < len && trimmed[i] >= "0" && trimmed[i] <= "9") {
        i++;
        digits++;
      }
    }
    if (digits === 0) {
      throw new Error(
        `Icon "${name}": expected number at offset ${start} in path`,
      );
    }
    const raw = trimmed.slice(start, i);
    const n = Number(raw);
    if (!Number.isFinite(n)) {
      throw new Error(`Icon "${name}": non-finite number "${raw}"`);
    }
    return n;
  };

  const readFlag = () => {
    skipSep();
    if (i >= len || (trimmed[i] !== "0" && trimmed[i] !== "1")) {
      throw new Error(`Icon "${name}": invalid arc flag at offset ${i}`);
    }
    return Number(trimmed[i++]);
  };

  const record = (x, y) => {
    if (
      !Number.isFinite(x) ||
      !Number.isFinite(y) ||
      x < COORD_MIN ||
      x > COORD_MAX ||
      y < COORD_MIN ||
      y > COORD_MAX
    ) {
      throw new Error(
        `Icon "${name}": coordinate (${x.toFixed(3)}, ${y.toFixed(3)}) outside [${COORD_MIN}, ${COORD_MAX}]`,
      );
    }
    hasPoint = true;
    if (x < minX) minX = x;
    if (x > maxX) maxX = x;
    if (y < minY) minY = y;
    if (y > maxY) maxY = y;
  };

  while (true) {
    skipSep();
    if (i >= len) break;
    const ch = trimmed[i];
    if (/[MmLlHhVvCcSsQqTtAaZz]/.test(ch)) {
      cmd = ch;
      i++;
    } else if (!cmd) {
      throw new Error(`Icon "${name}": missing command at offset ${i}`);
    } else if (cmd === "M") {
      cmd = "L";
    } else if (cmd === "m") {
      cmd = "l";
    } else if (cmd === "Z" || cmd === "z") {
      throw new Error(
        `Icon "${name}": unexpected parameter after ${cmd} at offset ${i}`,
      );
    }

    switch (cmd) {
      case "M":
      case "L":
      case "T": {
        const x = readNumber();
        const y = readNumber();
        cx = x;
        cy = y;
        if (cmd === "M") {
          sx = cx;
          sy = cy;
        }
        record(cx, cy);
        break;
      }
      case "m":
      case "l":
      case "t": {
        const dx = readNumber();
        const dy = readNumber();
        cx += dx;
        cy += dy;
        if (cmd === "m") {
          sx = cx;
          sy = cy;
        }
        record(cx, cy);
        break;
      }
      case "H": {
        cx = readNumber();
        record(cx, cy);
        break;
      }
      case "h": {
        cx += readNumber();
        record(cx, cy);
        break;
      }
      case "V": {
        cy = readNumber();
        record(cx, cy);
        break;
      }
      case "v": {
        cy += readNumber();
        record(cx, cy);
        break;
      }
      case "C": {
        const x1 = readNumber();
        const y1 = readNumber();
        const x2 = readNumber();
        const y2 = readNumber();
        const x = readNumber();
        const y = readNumber();
        record(x1, y1);
        record(x2, y2);
        cx = x;
        cy = y;
        record(cx, cy);
        break;
      }
      case "c": {
        const x1 = cx + readNumber();
        const y1 = cy + readNumber();
        const x2 = cx + readNumber();
        const y2 = cy + readNumber();
        const x = cx + readNumber();
        const y = cy + readNumber();
        record(x1, y1);
        record(x2, y2);
        cx = x;
        cy = y;
        record(cx, cy);
        break;
      }
      case "S":
      case "Q": {
        const x1 = readNumber();
        const y1 = readNumber();
        const x = readNumber();
        const y = readNumber();
        record(x1, y1);
        cx = x;
        cy = y;
        record(cx, cy);
        break;
      }
      case "s":
      case "q": {
        const x1 = cx + readNumber();
        const y1 = cy + readNumber();
        const x = cx + readNumber();
        const y = cy + readNumber();
        record(x1, y1);
        cx = x;
        cy = y;
        record(cx, cy);
        break;
      }
      case "A":
      case "a": {
        const rx = readNumber();
        const ry = readNumber();
        const rot = readNumber();
        readFlag();
        readFlag();
        const xRaw = readNumber();
        const yRaw = readNumber();
        if (rx < 0 || ry < 0 || rx > MAX_ARC_RADIUS || ry > MAX_ARC_RADIUS) {
          throw new Error(
            `Icon "${name}": arc radii (${rx}, ${ry}) out of [0, ${MAX_ARC_RADIUS}]`,
          );
        }
        if (rot < -360 || rot > 360) {
          throw new Error(`Icon "${name}": arc rotation ${rot} out of range`);
        }
        cx = cmd === "A" ? xRaw : cx + xRaw;
        cy = cmd === "A" ? yRaw : cy + yRaw;
        record(cx, cy);
        break;
      }
      case "Z":
      case "z": {
        cx = sx;
        cy = sy;
        cmd = "";
        break;
      }
      default:
        throw new Error(`Icon "${name}": unsupported command "${cmd}"`);
    }
  }

  if (!hasPoint || maxX - minX <= 0 || maxY - minY <= 0) {
    throw new Error(`Icon "${name}": degenerate SVG path extent`);
  }
  return pathBytes;
}

function loadSimpleIconsMap() {
  const map = new Map();
  for (const val of Object.values(simpleIcons)) {
    if (val && typeof val === "object" && "slug" in val && "path" in val) {
      map.set(val.slug, val);
    }
  }
  return map;
}

function main() {
  const manifestPath = path.join(ROOT, "data/catalog-manifest.json");
  const siPkg = JSON.parse(
    fs.readFileSync(
      path.join(ROOT, "node_modules/simple-icons/package.json"),
      "utf8",
    ),
  );
  const siVersion = siPkg.version;
  const siLicense = siPkg.license || "CC0-1.0";
  const siBySlug = loadSimpleIconsMap();

  const manifest = JSON.parse(fs.readFileSync(manifestPath, "utf8"));
  if (!Array.isArray(manifest)) {
    throw new Error("data/catalog-manifest.json must be a JSON array");
  }
  if (manifest.length < 550 || manifest.length > 650) {
    console.warn(
      `Warning: catalog count ${manifest.length} is outside recommended target 550–650`,
    );
  }

  const seenIds = new Set();
  const seenNames = new Set();
  const seenNormNames = new Map();
  const byName = new Map();

  for (const entry of manifest) {
    if (!entry || typeof entry !== "object" || Array.isArray(entry)) {
      throw new Error("Manifest entry must be a plain object");
    }
    for (const k of Object.keys(entry)) {
      if (!ALLOWED_KEYS.has(k)) {
        throw new Error(
          `Entry "${entry.name ?? entry.id}": disallowed field "${k}"`,
        );
      }
    }
    const {
      id,
      name,
      domain,
      category,
      subcategory,
      aliases,
      markets,
      source,
      verifiedAt,
      iconSlug,
      note,
    } = entry;

    if (typeof id !== "string" || !ID_RE.test(id)) {
      throw new Error(`Invalid id "${id}"`);
    }
    if (seenIds.has(id)) {
      throw new Error(`Duplicate id "${id}"`);
    }
    seenIds.add(id);

    if (typeof name !== "string" || name.trim() !== name || name.length === 0 || name.length > 100) {
      throw new Error(`Invalid name "${name}"`);
    }
    if (FORBIDDEN_TEXT_RE.test(name)) {
      throw new Error(`Price/currency pattern forbidden in name "${name}"`);
    }
    if (seenNames.has(name)) {
      throw new Error(`Duplicate canonical name "${name}"`);
    }
    seenNames.add(name);
    byName.set(name, entry);

    const norm = normalizeCatalogKey(name);
    if (!norm) {
      throw new Error(`Name "${name}" normalizes to empty key`);
    }
    if (seenNormNames.has(norm)) {
      throw new Error(
        `Duplicate normalized name "${norm}": "${seenNormNames.get(norm)}" vs "${name}"`,
      );
    }
    seenNormNames.set(norm, name);

    if (typeof domain !== "string" || !DOMAIN_RE.test(domain)) {
      throw new Error(`Entry "${name}": invalid domain "${domain}"`);
    }
    if (typeof category !== "string" || !CATEGORY_SET.has(category)) {
      throw new Error(`Entry "${name}": unknown category "${category}"`);
    }
    if (
      typeof subcategory !== "string" ||
      subcategory.trim().length === 0 ||
      subcategory.length > 80
    ) {
      throw new Error(`Entry "${name}": invalid subcategory`);
    }
    if (!Array.isArray(aliases) || aliases.some((a) => typeof a !== "string" || a.trim() === "")) {
      throw new Error(`Entry "${name}": aliases must be an array of non-empty strings`);
    }
    if (!Array.isArray(markets) || markets.length === 0 || markets.some((m) => !MARKETS.has(m))) {
      throw new Error(`Entry "${name}": invalid markets`);
    }
    if (new Set(markets).size !== markets.length) {
      throw new Error(`Entry "${name}": duplicate market`);
    }
    if (typeof source !== "string") {
      throw new Error(`Entry "${name}": source must be a string`);
    }
    let parsedUrl;
    try {
      parsedUrl = new URL(source);
    } catch {
      throw new Error(`Entry "${name}": invalid source URL "${source}"`);
    }
    if (parsedUrl.protocol !== "https:") {
      throw new Error(`Entry "${name}": source URL must use https: "${source}"`);
    }
    if (typeof verifiedAt !== "string" || !DATE_RE.test(verifiedAt)) {
      throw new Error(`Entry "${name}": invalid verifiedAt "${verifiedAt}"`);
    }
    if (iconSlug !== undefined && (typeof iconSlug !== "string" || iconSlug.trim() === "")) {
      throw new Error(`Entry "${name}": invalid iconSlug "${iconSlug}"`);
    }
    if (note !== undefined) {
      if (typeof note !== "string" || note.trim().length === 0) {
        throw new Error(`Entry "${name}": invalid note`);
      }
      if (FORBIDDEN_TEXT_RE.test(note)) {
        throw new Error(`Entry "${name}": price/currency forbidden in note`);
      }
    }
  }

  // Check alias collisions against canonical names and across distinct services.
  const seenAliases = new Map();
  for (const entry of manifest) {
    const localNorms = new Set();
    for (const alias of entry.aliases) {
      const na = normalizeCatalogKey(alias);
      if (!na) {
        throw new Error(`Entry "${entry.name}": empty normalized alias "${alias}"`);
      }
      if (FORBIDDEN_TEXT_RE.test(alias)) {
        throw new Error(`Entry "${entry.name}": price/currency forbidden in alias "${alias}"`);
      }
      if (localNorms.has(na)) {
        throw new Error(`Entry "${entry.name}": duplicate alias "${alias}"`);
      }
      localNorms.add(na);
      const ownerOfName = seenNormNames.get(na);
      if (ownerOfName && ownerOfName !== entry.name) {
        throw new Error(
          `Alias collision: "${alias}" on "${entry.name}" collides with canonical name "${ownerOfName}"`,
        );
      }
      const ownerOfAlias = seenAliases.get(na);
      if (ownerOfAlias && ownerOfAlias !== entry.name) {
        throw new Error(
          `Alias collision: "${alias}" shared between "${ownerOfAlias}" and "${entry.name}"`,
        );
      }
      seenAliases.set(na, entry.name);
    }
  }

  // Verify all 118 original entries preserved verbatim.
  for (const [name, domain, category] of ORIGINAL_118) {
    const found = byName.get(name);
    if (!found) {
      throw new Error(`Missing original 002.sql service "${name}"`);
    }
    if (found.domain !== domain || found.category !== category) {
      throw new Error(
        `Original service "${name}" altered: expected (${domain}, ${category}), got (${found.domain}, ${found.category})`,
      );
    }
  }

  // Verify all 26 legacy icons preserved and mapped.
  for (const [name, meta] of LEGACY_ICON_MAP.entries()) {
    const found = byName.get(name);
    if (!found) {
      throw new Error(`Legacy icon target service "${name}" missing from manifest`);
    }
    if (found.iconSlug !== meta.slug) {
      throw new Error(
        `Legacy icon target "${name}" expected iconSlug "${meta.slug}", got "${found.iconSlug}"`,
      );
    }
  }

  const sortedManifest = [...manifest].sort((a, b) => cmpCodePoint(a.name, b.name));

  // Build lib/catalog.json (exact legacy schema).
  const catalogRows = sortedManifest.map((e) => ({
    name: e.name,
    domain: e.domain,
    category: e.category,
  }));
  const catalogContent = JSON.stringify(catalogRows) + "\n";

  // Build lib/icons.json and data/icons-manifest.json.
  const iconsOut = {};
  const iconsMeta = {};
  const missing = [];
  const byCategory = {};
  for (const cat of CATEGORIES) {
    byCategory[cat] = { total: 0, withIcon: 0, coveragePercent: 0 };
  }

  let legacyPreserved = 0;

  for (const entry of sortedManifest) {
    byCategory[entry.category].total += 1;
    if (!entry.iconSlug) {
      const reason = INCOMPATIBLE_ICONS.has(entry.name)
        ? "no-compatible-single-path-source"
        : KNOWN_TRADEMARK_REMOVALS.has(entry.name)
          ? "trademark-removed-from-simple-icons"
          : "not-in-simple-icons-v16.41.0";
      missing.push({ name: entry.name, reason });
      continue;
    }

    const si = siBySlug.get(entry.iconSlug);
    if (!si) {
      throw new Error(
        `Entry "${entry.name}": iconSlug "${entry.iconSlug}" not found in simple-icons@${siVersion}`,
      );
    }
    const color = `#${si.hex.toUpperCase()}`;
    const pathBytes = validateIconEntry(entry.name, si.path, color);
    iconsOut[entry.name] = [si.path, color];
    byCategory[entry.category].withIcon += 1;

    const legacyMeta = LEGACY_ICON_MAP.get(entry.name);
    if (legacyMeta) legacyPreserved += 1;

    const meta = {
      source: "simple-icons",
      slug: si.slug,
      version: siVersion,
      color,
      pathBytes,
    };
    if (si.guidelines) meta.guidelines = si.guidelines;
    if (si.license) meta.license = si.license.type;
    if (legacyMeta) {
      meta.legacyPreserved = true;
      if (legacyMeta.legacyKey !== entry.name) {
        meta.legacyKey = legacyMeta.legacyKey;
      }
    }
    iconsMeta[entry.name] = meta;
  }

  // Zero orphan icon keys check.
  for (const k of Object.keys(iconsOut)) {
    if (!seenNames.has(k)) {
      throw new Error(`Orphan icon key "${k}" not present in catalog`);
    }
  }

  for (const cat of CATEGORIES) {
    const c = byCategory[cat];
    c.coveragePercent = c.total
      ? Math.round((c.withIcon / c.total) * 1000) / 10
      : 0;
  }

  const iconsContent = JSON.stringify(iconsOut) + "\n";
  const catalogBuf = Buffer.from(catalogContent, "utf8");
  const iconsBuf = Buffer.from(iconsContent, "utf8");

  const totalServices = sortedManifest.length;
  const realIcons = Object.keys(iconsOut).length;
  const missingIcons = missing.length;

  const iconsManifest = {
    generator: "scripts/catalog.mjs",
    simpleIconsVersion: siVersion,
    license: siLicense,
    trademarkNotice:
      "Simple Icons metadata and SVG paths are distributed under CC0-1.0 where noted. All brand names, logos, and trademarks remain the property of their respective owners; inclusion implies no endorsement, sponsorship, or commercial affiliation.",
    localOverrides: [
      {
        name: "Figma",
        inCatalog: true,
        location: "app/ui.tsx",
        kind: "inline-svg",
        note: "Rendered inline as a multi-color mark in app/ui.tsx; also kept in lib/icons.json and counted only once in summary.realIcons.",
      },
      {
        name: "Subly",
        inCatalog: false,
        location: "public/mark.svg",
        kind: "brand-asset",
        note: "Application mark; excluded from catalog coverage counts.",
      },
      {
        name: "Google",
        inCatalog: false,
        location: "app/landing.tsx",
        kind: "inline-svg",
        note: "OAuth sign-in button mark; excluded from catalog coverage counts.",
      },
    ],
    summary: {
      totalServices,
      realIcons,
      coveragePercent: Math.round((realIcons / totalServices) * 1000) / 10,
      missingIcons,
      legacyPreserved,
      catalogBytes: catalogBuf.length,
      catalogGzipBytes: gzipSize(catalogBuf),
      iconsBytes: iconsBuf.length,
      iconsGzipBytes: gzipSize(iconsBuf),
      byCategory,
    },
    icons: iconsMeta,
    missing,
  };
  const iconsManifestContent = JSON.stringify(iconsManifest, null, 2) + "\n";

  // Build sql/006.sql (no ALTER on sc.providers, no reference to subly_runtime).
  const valuesLines = sortedManifest.map(
    (e, idx) =>
      `    (${sqlStr(e.name)}, ${sqlStr(e.domain)}, ${sqlStr(e.category)})${idx === sortedManifest.length - 1 ? "" : ","}`,
  );
  const sql006Content = `-- Generated by scripts/catalog.mjs from data/catalog-manifest.json. Do not edit by hand.
-- Safe to run after sql/001.sql + sql/002.sql (+ optional 004/005). Does not reference subly_runtime.
begin;

create table if not exists sc.catalog_seed(
  name text primary key,
  batch text not null,
  domain text not null,
  category text not null,
  seeded_at timestamptz not null default now()
);

alter table sc.catalog_seed enable row level security;

revoke all on sc.catalog_seed from public, authenticated;
do $$
begin
  if exists (select 1 from pg_roles where rolname = 'anon') then
    execute 'revoke all on sc.catalog_seed from anon';
  end if;
end $$;
grant select on sc.catalog_seed to authenticated;

do $$
begin
  if not exists (
    select 1 from pg_policies
    where schemaname = 'sc' and tablename = 'catalog_seed' and policyname = 'management'
  ) then
    create policy management on sc.catalog_seed for select using (sc.admin());
  end if;
end $$;

with seed(name, domain, category) as (
  values
${valuesLines.join("\n")}
),
inserted as (
  insert into sc.providers(name, domain, category)
  select s.name, s.domain, s.category
  from seed s
  where not exists (select 1 from sc.providers p where p.name = s.name)
    and not exists (select 1 from sc.catalog_seed c where c.name = s.name)
  on conflict (name) do nothing
  returning name, domain, category
)
insert into sc.catalog_seed(name, batch, domain, category)
select name, '006', domain, category from inserted
on conflict (name) do nothing;

insert into sc.defaults(name)
select distinct category from sc.providers
on conflict do nothing;

commit;
`;

  // Build sql/006_rollback.sql (removes only unmodified, unreferenced batch '006' rows).
  const sql006RollbackContent = `-- Generated by scripts/catalog.mjs. Do not edit by hand.
-- Safely rolls back only unmodified, unreferenced rows inserted by sql/006.sql.
-- Preserves sql/002.sql rows, admin edits, custom providers, subscriptions, payments, attachments, and history.
begin;

with removed as (
  delete from sc.providers p
  using sc.catalog_seed c
  where p.name = c.name
    and c.batch = '006'
    and p.domain = c.domain
    and p.category = c.category
    and not exists (
      select 1 from sc.subscriptions s
      where lower(coalesce(s.data->>'provider', '')) = lower(p.name)
         or lower(coalesce(s.data->>'name', '')) = lower(p.name)
    )
  returning p.name
)
delete from sc.catalog_seed c
using removed r
where c.name = r.name;

commit;
`;

  const outputs = [
    ["lib/catalog.json", catalogContent],
    ["lib/icons.json", iconsContent],
    ["data/icons-manifest.json", iconsManifestContent],
    ["sql/006.sql", sql006Content],
    ["sql/006_rollback.sql", sql006RollbackContent],
  ];

  if (CHECK_ONLY) {
    let drifted = false;
    for (const [rel, expected] of outputs) {
      const full = path.join(ROOT, rel);
      if (!fs.existsSync(full)) {
        console.error(`MISSING: ${rel}`);
        drifted = true;
        continue;
      }
      const actual = fs.readFileSync(full, "utf8");
      if (actual !== expected) {
        console.error(`DRIFT: ${rel} does not match generated output`);
        drifted = true;
      }
    }
    if (drifted) {
      process.exit(1);
    }
    console.log(
      `OK: ${totalServices} services, ${realIcons} real icons (${iconsManifest.summary.coveragePercent}%), ${legacyPreserved} legacy preserved, 0 drift.`,
    );
    return;
  }

  for (const [rel, content] of outputs) {
    const full = path.join(ROOT, rel);
    fs.mkdirSync(path.dirname(full), { recursive: true });
    fs.writeFileSync(full, content, "utf8");
  }
  console.log(
    `Generated ${outputs.length} files: ${totalServices} services, ${realIcons} real icons (${iconsManifest.summary.coveragePercent}%), ${missingIcons} missing, ${legacyPreserved} legacy preserved.`,
  );
  console.log(
    `Sizes: catalog.json=${catalogBuf.length}B (${iconsManifest.summary.catalogGzipBytes}B gzip), icons.json=${iconsBuf.length}B (${iconsManifest.summary.iconsGzipBytes}B gzip)`,
  );
}

main();
