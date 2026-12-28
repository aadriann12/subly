import { auth, configured, origin } from "../../../lib/auth";
export async function GET() {
  if (configured) {
    const { data } = await (
      await auth()
    ).auth.signInWithOAuth({
      provider: "google",
      options: {
        redirectTo: origin + "/auth/callback",
        scopes: "openid email profile",
      },
    });
    if (data.url) return Response.redirect(data.url);
  }
  return Response.redirect(origin + "/?error=google");
}
