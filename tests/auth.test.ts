import { afterEach, beforeEach, expect, it, vi } from "vitest";

const key = "sb-fixture-auth-token";
const jar = new Map<string, string>();
const writes = vi.fn(
  (name: string, value: string, opts: { maxAge?: number }) => {
    if (opts.maxAge === 0) jar.delete(name);
    else jar.set(name, value);
  },
);
vi.mock("next/headers", () => ({
  cookies: async () => ({
    getAll: () => Array.from(jar, ([name, value]) => ({ name, value })),
    set: writes,
  }),
}));
const origin = "https://app.invalid";
const user = {
  id: "owner",
  app_metadata: { provider: "google" },
  email_confirmed_at: "2026-01-01T00:00:00Z",
  user_metadata: { padding: "x".repeat(4000) },
};
const remote = vi.fn(async (input: string | URL | Request) => {
  const url = new URL(input instanceof Request ? input.url : input);
  switch (url.pathname) {
    case "/auth/v1/token":
      return Response.json({
        user,
        access_token: "test",
        refresh_token: "fixture",
        expires_in: 3600,
        token_type: "bearer",
      });
    case "/auth/v1/user":
      return Response.json(user);
    case "/session":
      return Response.json({ uid: user.id });
    case "/data":
      return Response.json({});
    default:
      return Response.json({}, { status: 503 });
  }
});

beforeEach(() => {
  vi.stubEnv("SUPABASE_URL", "https://fixture.supabase.invalid");
  vi.stubEnv("SUPABASE_PUBLISHABLE_KEY", "fixture");
  vi.stubEnv("SUBLY_API_URL", "https://api.invalid");
  vi.stubEnv("APP_URL", origin);
  vi.stubGlobal("fetch", remote);
  jar.set("sb-other-auth-token", "unrelated");
});
afterEach(() => {
  jar.clear();
  vi.clearAllMocks();
  vi.unstubAllGlobals();
  vi.unstubAllEnvs();
});

async function login(query = "code=test") {
  const { GET: start } = await import("../app/auth/login/route");
  const location = new URL((await start()).headers.get("location")!);
  expect(location.searchParams.get("provider")).toBe("google");
  expect(location.searchParams.get("redirect_to")).toBe(
    origin + "/auth/callback",
  );
  expect(location.searchParams.get("code_challenge_method")).toBe("s256");
  const { GET } = await import("../app/auth/callback/route");
  return GET(new Request(origin + "/auth/callback?" + query));
}

async function command(op: string) {
  const { gateway } = await import("../lib/gateway");
  return gateway(
    new Request(origin + "/api/data", {
      method: "POST",
      headers: { origin },
      body: JSON.stringify({ op }),
    }),
    "/data",
  );
}

it("cancellation skips token exchange and never echoes OAuth details", async () => {
  const result = await login("error=cancelled&code=private");
  expect(result.headers.get("location")).toBe(origin + "/?error=google");
  expect(result.headers.get("referrer-policy")).toBe("no-referrer");
  expect(remote).not.toHaveBeenCalled();
});

it.each(["logout", "erase"])(
  "clears only project cookies after %s without a second logout",
  async (op) => {
    expect((await login()).headers.get("location")).toBe(origin + "/panel");
    expect(jar.has(key + ".1")).toBe(true);
    expect(writes).toHaveBeenCalledWith(
      key + ".0",
      expect.any(String),
      expect.objectContaining({
        httpOnly: true,
        secure: true,
        sameSite: "lax",
        path: "/",
      }),
    );
    expect((await command("others")).status).toBe(200);
    expect(jar.has(key + ".1")).toBe(true);
    expect((await command(op)).status).toBe(200);
    expect([...jar.keys()]).toEqual(["sb-other-auth-token"]);
    expect(
      remote.mock.calls.some(([url]) => String(url).includes("/logout")),
    ).toBe(false);
  },
);

it.each(["timeout", "mismatch"])(
  "discards a new session on %s even if revocation fails",
  async (reason) => {
    remote
      .mockImplementationOnce(remote.getMockImplementation()!)
      .mockImplementationOnce(async () => {
        if (reason === "timeout") throw Error("timeout");
        return Response.json({ uid: "different" });
      });
    const result = await login();
    expect(result.headers.get("location")).toBe(origin + "/?error=google");
    expect([...jar.keys()]).toEqual(["sb-other-auth-token"]);
    expect(
      remote.mock.calls.some(([url]) =>
        String(url).includes("/logout?scope=local"),
      ),
    ).toBe(true);
  },
);
