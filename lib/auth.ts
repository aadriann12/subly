import { createServerClient } from "@supabase/ssr";
import { createClient } from "@supabase/supabase-js";
import { cookies } from "next/headers";
import { Pool, type PoolClient } from "pg";
import { z } from "zod";
export const origin = process.env.APP_URL || "http://localhost:3000";
export const configured = !!(
  process.env.SUPABASE_URL &&
  process.env.SUPABASE_PUBLISHABLE_KEY &&
  process.env.DATABASE_URL
);
export const service = () =>
  createClient(
    process.env.SUPABASE_URL!,
    process.env.SUPABASE_SERVICE_ROLE_KEY!,
    { auth: { persistSession: false, autoRefreshToken: false } },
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
export const pool = new Pool({
  connectionString: process.env.DATABASE_URL,
  max: 3,
  connectionTimeoutMillis: 5000,
  statement_timeout: 15000,
});
export async function tx<T>(fn: (q: PoolClient) => Promise<T>) {
  const q = await pool.connect();
  try {
    await q.query("begin;set local search_path=sc,public");
    const result = await fn(q);
    await q.query("commit");
    return result;
  } catch (e) {
    await q.query("rollback");
    throw e;
  } finally {
    q.release();
  }
}
export async function scope(q: PoolClient, uid: string) {
  await q.query("select set_config('request.jwt.claim.sub',$1,true)", [uid]);
  await q.query("set local role authenticated");
  if (!(await q.query("select active() ok")).rows[0].ok) throw Error("403");
}
export async function api(
  req: Request,
  fn: (uid: string, admin: boolean) => Promise<unknown>,
) {
  try {
    if (req.method !== "GET" && req.headers.get("origin") !== origin)
      return new Response(null, { status: 403 });
    const u = await identity();
    if (!u) return new Response(null, { status: 401 });
    const p = (
      await pool.query(
        `insert into sc.profiles(id,name,email) values($1,$2,$3) on conflict(id) do update set seen=now(),email=excluded.email returning suspended,exists(select from sc.user_roles where uid=$1 and role='admin') as admin`,
        [u.id, String(u.user_metadata.full_name || "").slice(0, 100), u.email],
      )
    ).rows[0];
    if (p.suspended) throw Error("403");
    if (
      req.method !== "GET" &&
      (
        await pool.query(
          "insert into sc.throttle values($1,date_trunc('minute',now()),1) on conflict(uid,minute) do update set n=sc.throttle.n+1 returning n",
          [u.id],
        )
      ).rows[0].n > 60
    )
      throw Error("429");
    const value = await fn(u.id, p.admin);
    return value instanceof Response
      ? value
      : Response.json(value, {
          headers: { "Cache-Control": "private,no-store" },
        });
  } catch (e) {
    const code = e instanceof Error ? e.message : "";
    const status = ["400", "403", "409", "413", "429", "503"].includes(code)
      ? +code
      : e instanceof z.ZodError || e instanceof SyntaxError
        ? 400
        : (e as { code?: string }).code === "23505"
          ? 409
          : 500;
    return Response.json({ status }, { status });
  }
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
