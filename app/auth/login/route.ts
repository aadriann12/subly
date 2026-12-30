import { auth, configured, origin } from "../../../lib/auth";
import { verifiedSession } from "../../../lib/gateway";

function redirect(location: string) {
  return new Response(null, {
    status: 303,
    headers: {
      Location: location,
      "Cache-Control": "private, no-store",
      "Referrer-Policy": "no-referrer",
    },
  });
}

function validOAuthUrl(raw: string) {
  try {
    const target = new URL(raw);
    const expected = new URL(process.env.SUPABASE_URL!);
    const localHttp =
      !process.env.VERCEL &&
      target.protocol === "http:" &&
      (target.hostname === "localhost" || target.hostname === "127.0.0.1");
    return (
      target.origin === expected.origin &&
      (target.protocol === "https:" || localHttp)
    );
  } catch {
    return false;
  }
}

export async function GET() {
  if (configured) {
    if (await verifiedSession()) return redirect(origin + "/panel");
    const { data } = await (
      await auth()
    ).auth.signInWithOAuth({
      provider: "google",
      options: {
        redirectTo: origin + "/auth/callback",
        scopes: "openid email profile",
      },
    });
    if (data.url && validOAuthUrl(data.url)) return redirect(data.url);
  }
  return redirect(origin + "/?error=google");
}
