import { authFetch } from "../../../lib/auth-transport";
import { createClient } from "@supabase/supabase-js";
import { z } from "zod";
import {
  auth,
  boundedBody,
  clearSessionCookies,
  configured,
  origin,
} from "../../../lib/auth";
import { backend } from "../../../lib/gateway";

const email = z.email().max(254);
const password = z.string().min(1).max(256);
const token = z.string().regex(/^\d{6,10}$/);
const input = z.discriminatedUnion("mode", [
  z.object({ mode: z.literal("login"), email, password }),
  z.object({ mode: z.literal("register"), email, password: password.min(12) }),
  z.object({ mode: z.literal("confirm"), email, token }),
  z.object({ mode: z.literal("forgot"), email }),
  z.object({
    mode: z.literal("reset"),
    email,
    token,
    password: password.min(12),
  }),
]);
function reply(status: number) {
  return Response.json(
    { status },
    { status, headers: { "Cache-Control": "private, no-store" } },
  );
}
export async function POST(req: Request) {
  if (req.headers.get("origin") !== origin) return reply(403);
  if (req.headers.get("content-type")?.split(";")[0] !== "application/json")
    return reply(415);
  if (!configured) return reply(503);
  try {
    const parsed = input.safeParse(
      JSON.parse((await boundedBody(req, 4096)).toString("utf8")),
    );
    if (!parsed.success) return reply(400);
    const v = parsed.data;
    if (v.mode === "login") {
      const client = await auth();
      const { data, error } = await client.auth.signInWithPassword({
        email: v.email,
        password: v.password,
      });
      if (error || !data.session)
        return reply(error?.status === 429 ? 429 : 401);
      let accepted = false;
      try {
        const response = await backend("/session", data.session.access_token);
        accepted =
          !!data.user?.email_confirmed_at &&
          response.ok &&
          (await response.json()).uid === data.user.id;
        return reply(accepted ? 200 : response.status === 503 ? 503 : 401);
      } finally {
        if (!accepted) {
          try {
            await client.auth.signOut({ scope: "local" });
          } finally {
            await clearSessionCookies();
          }
        }
      }
    }
    // Confirmation and recovery never create browser sessions or grant ledger access.
    const isolated = createClient(
      process.env.SUPABASE_URL!,
      process.env.SUPABASE_PUBLISHABLE_KEY!,
      {
        global: { fetch: authFetch },
        auth: {
          persistSession: false,
          autoRefreshToken: false,
          detectSessionInUrl: false,
        },
      },
    ).auth;
    if (v.mode === "forgot" || v.mode === "register") {
      const { error } =
        v.mode === "forgot"
          ? await isolated.resetPasswordForEmail(v.email)
          : await isolated.signUp({ email: v.email, password: v.password });
      if (error?.status === 429) return reply(429);
      if (error && (!error.status || error.status >= 500)) return reply(503);
      if (
        error &&
        v.mode === "register" &&
        error.code !== "user_already_exists"
      )
        return reply(400);
      return reply(202);
    }
    const { error, data } = await isolated.verifyOtp({
      email: v.email,
      token: v.token,
      type: v.mode === "confirm" ? "signup" : "recovery",
    });
    if (error || !data.session) return reply(error?.status === 429 ? 429 : 400);
    let signedOut = false;
    try {
      if (
        v.mode === "reset" &&
        (await isolated.updateUser({ password: v.password })).error
      )
        return reply(400);
    } finally {
      const revoked = await isolated
        .signOut({
          scope: v.mode === "reset" ? "global" : "local",
        })
        .catch(() => null);
      signedOut = !!revoked && !revoked.error;
    }
    return reply(v.mode === "reset" && !signedOut ? 409 : 200);
  } catch (e) {
    return reply(
      e instanceof SyntaxError
        ? 400
        : e instanceof Error && e.message === "413"
          ? 413
          : 503,
    );
  }
}
