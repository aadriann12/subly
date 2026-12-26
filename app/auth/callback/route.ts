import { auth, configured, origin, identity } from "@/lib/auth";
export async function GET(req: Request) {
  const code = new URL(req.url).searchParams.get("code");
  if (
    configured &&
    code &&
    !(await (await auth()).auth.exchangeCodeForSession(code)).error &&
    (await identity())
  )
    return Response.redirect(origin + "/panel");
  return Response.redirect(origin + "/?error=google");
}
