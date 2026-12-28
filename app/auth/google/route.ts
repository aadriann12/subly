import { matchesAppHost, auth, configured, origin } from "../../../lib/auth";
export async function POST(req: Request) {
  const headers = {
    "Cache-Control": "private, no-store",
    "Referrer-Policy": "no-referrer",
  };
  if (req.headers.get("origin") !== origin || !matchesAppHost(req))
    return new Response(null, { status: 403, headers });

  if (configured) {
    try {
      const client = await auth();
      const { data, error } = await client.auth.signInWithOAuth({
        provider: "google",
        options: {
          redirectTo: origin + "/auth/callback",
          skipBrowserRedirect: true,
        },
      });
      if (!error && data.url) {
        const url = new URL(data.url);
        if (
          url.origin === new URL(process.env.SUPABASE_URL!).origin &&
          url.pathname === "/auth/v1/authorize" &&
          url.searchParams.get("provider") === "google" &&
          url.searchParams.has("code_challenge")
        )
          return Response.json({ url: url.href }, { headers });
      }
    } catch {
      /* Do not forward provider errors. */
    }
  }
  return new Response(null, { status: 503, headers });
}
