import { authFetch, validAuthOrigin } from "./auth-transport";
import { createServerClient, isChunkLike } from "@supabase/ssr";
import { cookies } from "next/headers";
export const origin =
  process.env.APP_URL ||
  (process.env.VERCEL_URL
    ? "https://" + process.env.VERCEL_URL
    : "http://localhost:3000");
// Next can reconstruct req.url with an internal host behind its proxy.
// Never derive a redirect destination from an incoming host header.
export function matchesAppHost(req: Request) {
  return (
    (req.headers.get("host") ?? new URL(req.url).host) === new URL(origin).host
  );
}
export const configured = !!(
  validAuthOrigin(process.env.SUPABASE_URL) &&
  process.env.SUPABASE_PUBLISHABLE_KEY &&
  process.env.SUBLY_API_URL &&
  process.env.APP_URL &&
  (origin.startsWith("https://") ||
    (!process.env.VERCEL &&
      /^http:\/\/(localhost|127\.0\.0\.1)(:\d+)?$/.test(origin)))
);
const cookieOptions = {
  httpOnly: true,
  sameSite: "lax",
  secure: origin.startsWith("https:"),
  path: "/",
} as const;

// Symfony has already revoked this session. A second remote logout could
// fail and leave stale refresh-token chunks on the user's device.
export async function clearSessionCookies() {
  const jar = await cookies();
  const project = new URL(process.env.SUPABASE_URL!).hostname.split(".")[0];
  const key = `sb-${project}-auth-token`;
  const keys = [
    key,
    key + "-code-verifier",
    key + "-user",
    key + "-flows-code-verifier",
  ];
  for (const { name } of jar.getAll()) {
    const flow =
      name.startsWith(key) &&
      /^-flow-[A-Za-z0-9_-]{8,64}-code-verifier(?:\.\d+)?$/.test(
        name.slice(key.length),
      );
    if (flow || keys.some((k) => isChunkLike(name, k)))
      jar.set(name, "", { ...cookieOptions, maxAge: 0 });
  }
}
export async function auth() {
  const jar = await cookies();
  return createServerClient(
    process.env.SUPABASE_URL!,
    process.env.SUPABASE_PUBLISHABLE_KEY!,
    {
      global: { fetch: authFetch },
      cookieOptions,
      cookies: {
        getAll: () => jar.getAll(),
        setAll: (values) => {
          try {
            for (const { name, value, options } of values)
              jar.set(name, value, options);
          } catch {
            /* Server component: refresh in route */
          }
        },
      },
    },
  );
}
export async function boundedBody(req: Request, max: number) {
  if (Number(req.headers.get("content-length")) > max) throw Error("413");
  const reader = req.body?.getReader();
  if (!reader) throw Error("400");
  const chunks: Uint8Array[] = [];
  let size = 0;
  for (;;) {
    const { done, value } = await reader.read();
    if (done) break;
    size += value.length;
    if (size > max) {
      await reader.cancel();
      throw Error("413");
    }
    chunks.push(value);
  }
  return Buffer.concat(chunks, size);
}
