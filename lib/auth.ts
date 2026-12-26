import { createServerClient } from "@supabase/ssr";
import { cookies } from "next/headers";
export const origin =
  process.env.APP_URL ||
  (process.env.VERCEL_URL
    ? "https://" + process.env.VERCEL_URL
    : "http://localhost:3000");
export const configured = !!(
  process.env.SUPABASE_URL &&
  process.env.SUPABASE_PUBLISHABLE_KEY &&
  process.env.SUBLY_API_URL &&
  process.env.APP_URL &&
  (origin.startsWith("https://") ||
    (!process.env.VERCEL &&
      /^http:\/\/(localhost|127\.0\.0\.1)(:\d+)?$/.test(origin)))
);
export async function auth() {
  const jar = await cookies();
  return createServerClient(
    process.env.SUPABASE_URL!,
    process.env.SUPABASE_PUBLISHABLE_KEY!,
    {
      cookieOptions: {
        httpOnly: true,
        sameSite: "lax",
        secure: origin.startsWith("https:"),
      },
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
export async function identity() {
  if (!configured) return null;
  const {
    data: { user },
  } = await (await auth()).auth.getUser();
  return user?.app_metadata.provider === "google" && user.email_confirmed_at
    ? user
    : null;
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
