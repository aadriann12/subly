import { authFetch, validAuthOrigin } from "./lib/auth-transport";
import { NextRequest, NextResponse } from "next/server";
import { createServerClient } from "@supabase/ssr";
export async function proxy(req: NextRequest) {
  const nonce = Buffer.from(crypto.randomUUID()).toString("base64");
  const policy = [
    "default-src 'self'",
    "script-src 'self' 'nonce-" +
      nonce +
      "' 'strict-dynamic'" +
      (process.env.NODE_ENV === "development" ? " 'unsafe-eval'" : ""),
    "style-src 'self' 'unsafe-inline'",
    "img-src 'self' blob: data: https://lh3.googleusercontent.com",
    "object-src 'none'",
    "frame-ancestors 'none'",
    "base-uri 'none'",
    "form-action 'self'",
  ].join("; ");
  const response = () => {
    const headers = new Headers(req.headers);
    headers.set("Content-Security-Policy", policy);
    const res = NextResponse.next({ request: { headers } });
    res.headers.set("Content-Security-Policy", policy);
    res.headers.set("Cache-Control", "private,no-store");
    return res;
  };
  let res = response();
  const url = process.env.SUPABASE_URL,
    key = process.env.SUPABASE_PUBLISHABLE_KEY;
  if (
    ["/panel", "/admin"].includes(req.nextUrl.pathname) &&
    url &&
    validAuthOrigin(url) &&
    key &&
    process.env.APP_URL &&
    (!process.env.VERCEL || process.env.APP_URL.startsWith("https://"))
  ) {
    const client = createServerClient(url, key, {
      global: { fetch: authFetch },
      cookieOptions: {
        httpOnly: true,
        sameSite: "lax",
        secure: process.env.APP_URL?.startsWith("https:"),
      },
      cookies: {
        getAll: () => req.cookies.getAll(),
        setAll: (values) => {
          for (const x of values) req.cookies.set(x.name, x.value);
          res = response();
          for (const x of values) res.cookies.set(x.name, x.value, x.options);
        },
      },
    });
    await client.auth.getClaims();
  }
  return res;
}
export const config = {
  matcher: [
    "/",
    "/admin",
    "/panel",
    "/auth/login",
    "/preview",
    "/invite",
    "/privacidad",
    "/terminos",
    "/contacto",
  ],
};
