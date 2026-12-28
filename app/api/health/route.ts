// A successful probe proves that Vercel routed a server-side request to the
// private Symfony service and that the API refused an anonymous session.
export async function GET() {
  const start = performance.now();
  let ok = false;
  const base = process.env.SUBLY_API_URL;
  if (base) {
    try {
      const result = await fetch(new URL("/session", base), {
        cache: "no-store",
        redirect: "error",
        signal: AbortSignal.timeout(15000),
        headers: { Accept: "application/json" },
      });
      ok = result.status === 401 && (await result.json()).status === 401;
    } catch {
      /* Do not leak infrastructure details. */
    }
  }
  return Response.json(
    { ok },
    {
      status: ok ? 200 : 503,
      headers: {
        "Cache-Control": "no-store",
        "Server-Timing": "api;dur=" + (performance.now() - start).toFixed(1),
      },
    },
  );
}
