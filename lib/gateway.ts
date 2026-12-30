import { timingSafeEqual } from "node:crypto";
import {
  auth,
  configured,
  origin,
  boundedBody,
  clearSessionCookies,
} from "./auth";

function equalSecret(actual: string | null, expected: string) {
  if (!actual || !expected) return false;
  const a = Buffer.from(actual, "utf8");
  const b = Buffer.from(expected, "utf8");
  return a.length === b.length && timingSafeEqual(a, b);
}

export async function session() {
  if (!configured) return null;
  const client = await auth();
  const { data } = await client.auth.getSession();
  const token = data.session?.access_token;
  if (!token) return null;
  // Never derive identity from the unverified user embedded in the cookie.
  const {
    data: { user },
  } = await client.auth.getUser(token);
  return user?.app_metadata.provider === "google" && user.email_confirmed_at
    ? { user, token }
    : null;
}

export async function verifiedSession() {
  const current = await session();
  if (!current) return null;
  const response = await backend("/session", current.token).catch(() => null);
  if (!response?.ok) return null;
  const profile = await response.json().catch(() => null);
  if (profile?.uid !== current.user.id) return null;
  return { ...current, admin: !!profile.admin };
}

export async function backend(
  path: string,
  token: string,
  init: RequestInit = {},
) {
  const base = process.env.SUBLY_API_URL;
  if (!base) throw Error("503");
  const headers = new Headers(init.headers);
  headers.set("Authorization", "Bearer " + token);
  headers.set("Accept", "application/json");
  return fetch(new URL(path, base), {
    ...init,
    headers,
    cache: "no-store",
    redirect: "error",
    signal: AbortSignal.timeout(path === "/cron" ? 290000 : 30000),
  });
}
function failure(status: number) {
  return Response.json(
    { status },
    { status, headers: { "Cache-Control": "private,no-store" } },
  );
}
export async function gateway(
  req: Request,
  path: "/data" | "/file" | "/fx" | "/cron",
) {
  try {
    const write = req.method !== "GET";
    if (write && req.headers.get("origin") !== origin) return failure(403);
    const cron = path === "/cron";
    const cronSecret = process.env.CRON_SECRET;
    if (
      cron &&
      (!cronSecret ||
        !equalSecret(req.headers.get("authorization"), "Bearer " + cronSecret))
    )
      return failure(403);
    const token = cron
      ? cronSecret
      : configured
        ? (await session())?.token
        : undefined;
    if (!token) return failure(401);
    const headers = new Headers();
    if (write) headers.set("Origin", origin);
    let body: Uint8Array<ArrayBuffer> | undefined;
    if (req.method === "POST") {
      const raw = await boundedBody(req, path === "/file" ? 2097152 : 4000000);
      body = new Uint8Array(raw);
      headers.set(
        "Content-Type",
        path === "/file" ? "application/octet-stream" : "application/json",
      );
    }
    const result = await backend(path + new URL(req.url).search, token, {
      method: req.method,
      headers,
      body,
    });
    if (!result.ok) return failure(result.status);
    if (path === "/data" && body) {
      let op: unknown;
      try {
        op = JSON.parse(new TextDecoder().decode(body))?.op;
      } catch {
        op = undefined;
      }
      if (op === "logout" || op === "erase") await clearSessionCookies();
    }
    const out = new Headers({
      "Cache-Control": "private,no-store",
      "X-Content-Type-Options": "nosniff",
      "X-Frame-Options": "DENY",
      "Referrer-Policy": "no-referrer",
      "Permissions-Policy": "camera=(), microphone=(), geolocation=()",
    });
    for (const key of [
      "content-type",
      "content-disposition",
      "content-security-policy",
    ]) {
      const value = result.headers.get(key);
      if (value) out.set(key, value);
    }
    if (
      path === "/file" &&
      req.method === "GET" &&
      !out.has("content-security-policy")
    )
      out.set("Content-Security-Policy", "default-src 'none'; sandbox");
    return new Response(result.body, { headers: out, status: result.status });
  } catch (e) {
    return failure(
      e instanceof Error && ["413", "400"].includes(e.message)
        ? Number(e.message)
        : 503,
    );
  }
}
