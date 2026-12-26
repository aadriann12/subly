import { auth, configured, origin } from "@/lib/auth";
import { backend, session } from "@/lib/gateway";
export async function GET(req: Request) {
  const code = new URL(req.url).searchParams.get("code");
  if (configured && code) {
    const client = await auth();
    try {
      if (!(await client.auth.exchangeCodeForSession(code)).error) {
        const current = await session();
        if (current && (await backend("/session", current.token)).ok)
          return Response.redirect(origin + "/panel", 303);
        await client.auth.signOut({ scope: "local" });
      }
    } catch {
      /* Do not include OAuth details in redirects. */
    }
  }
  return Response.redirect(origin + "/?error=google", 303);
}
