import {
  auth,
  clearSessionCookies,
  configured,
  origin,
} from "../../../lib/auth";
import { backend } from "../../../lib/gateway";

function redirect(path: string) {
  return new Response(null, {
    status: 303,
    headers: {
      Location: origin + path,
      "Cache-Control": "private, no-store",
      "Referrer-Policy": "no-referrer",
    },
  });
}

export async function GET(req: Request) {
  const params = new URL(req.url).searchParams;
  const code = params.get("code");
  if (configured && code && !params.has("error")) {
    const client = await auth();
    try {
      const { data, error } = await client.auth.exchangeCodeForSession(code);
      if (!error && data.session) {
        try {
          const response = await backend("/session", data.session.access_token);
          if (
            response.ok &&
            (await response.json()).uid === data.session.user.id
          )
            return redirect("/panel");
        } catch {
          // A timeout or invalid response must also invalidate the new session.
        }
        try {
          await client.auth.signOut({ scope: "local" });
        } finally {
          await clearSessionCookies();
        }
      }
    } catch {
      // Keep OAuth details out of redirects and logs.
    }
  }
  return redirect("/?error=google");
}
