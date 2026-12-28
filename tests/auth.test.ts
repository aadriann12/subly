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
  app_metadata: { provider: "email" },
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

async function login(mode = "login", source = origin) {
  const { POST } = await import("../app/auth/password/route");
  return POST(
    new Request(origin + "/auth/password", {
      method: "POST",
      headers: { origin: source, "content-type": "application/json" },
      body: JSON.stringify({
        mode,
        email: "qa@example.invalid",
        password: "only-a-test-fixture",
        token: "123456",
      }),
    }),
  );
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

it("rejects foreign forms and unknown modes before contacting Auth", async () => {
  expect((await login("login", "https://other.invalid")).status).toBe(403);
  expect((await login("oauth")).status).toBe(400);
  expect(remote).not.toHaveBeenCalled();
});
it("requests a recovery code without setting session cookies", async () => {
  remote.mockImplementationOnce(async () => Response.json({}));
  expect((await login("forgot")).status).toBe(202);
  expect(String(remote.mock.calls[0][0])).toContain("/recover");
  expect(writes).not.toHaveBeenCalled();
});
it("denies invalid credentials without forwarding tokens", async () => {
  remote.mockImplementationOnce(async () =>
    Response.json({ message: "invalid" }, { status: 400 }),
  );
  expect((await login()).status).toBe(401);
  expect(remote).toHaveBeenCalledTimes(1);
  expect(writes).not.toHaveBeenCalled();
});
it.each(["logout", "erase"])(
  "clears only project cookies after %s without a second logout",
  async (op) => {
    expect((await login()).status).toBe(200);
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
    expect(result.ok).toBe(false);
    expect([...jar.keys()]).toEqual(["sb-other-auth-token"]);
    expect(
      remote.mock.calls.some(([url]) =>
        String(url).includes("/logout?scope=local"),
      ),
    ).toBe(true);
  },
);

it("registers without creating a ledger session", async () => {
  remote.mockImplementationOnce(async () => Response.json(user));
  expect((await login("register")).status).toBe(202);
  expect(String(remote.mock.calls[0][0])).toContain("/signup");
  expect(writes).not.toHaveBeenCalled();
});

it.each(["reset", "confirm"])("verifies %s in isolation", async (mode) => {
  remote.mockImplementationOnce(async () =>
    Response.json({
      access_token: "test",
      refresh_token: "fixture",
      expires_in: 3600,
      token_type: "bearer",
      user,
    }),
  );
  if (mode === "reset")
    remote.mockImplementationOnce(async () => Response.json(user));
  remote.mockImplementationOnce(
    async () => new Response(null, { status: 204 }),
  );
  expect((await login(mode)).status).toBe(200);
  expect(String(remote.mock.calls[0][0])).toContain("/verify");
  expect(
    remote.mock.calls.some(([url]) => String(url).endsWith("/session")),
  ).toBe(false);
  expect(writes).not.toHaveBeenCalled();
});

it("requires a secure Supabase origin without credentials or paths", async () => {
  const { validAuthOrigin } = await import("../lib/auth-transport");
  expect(validAuthOrigin("https://fixture.supabase.invalid/")).toBe(true);
  for (const value of [
    "http://fixture.invalid",
    "https://user@fixture.invalid",
    "https://fixture.invalid/api",
    "invalid",
    undefined,
  ])
    expect(validAuthOrigin(value)).toBe(false);
});

it("prevents caching and following redirects for Auth requests", async () => {
  await login("forgot");
  expect(remote).toHaveBeenCalledWith(
    expect.anything(),
    expect.objectContaining({
      cache: "no-store",
      redirect: "error",
      signal: expect.any(AbortSignal),
    }),
  );
});

it("warns when password changed but other sessions could not be revoked", async () => {
  remote
    .mockImplementationOnce(async () =>
      Response.json({
        access_token: "test",
        refresh_token: "fixture",
        expires_in: 3600,
        token_type: "bearer",
        user,
      }),
    )
    .mockImplementationOnce(async () => Response.json(user))
    .mockImplementationOnce(async () =>
      Response.json({ message: "unavailable" }, { status: 500 }),
    );
  const response = await login("reset");
  expect(response.status).toBe(409);
  expect(String(remote.mock.calls[2][0])).toContain("/logout?scope=global");
  expect(writes).not.toHaveBeenCalled();
});

async function googleLogin(query = "code=test") {
  const { POST } = await import("../app/auth/google/route");
  const response = await POST(
    new Request(origin + "/auth/google", {
      method: "POST",
      headers: { origin },
    }),
  );
  const url = new URL((await response.json()).url);
  expect(url.searchParams.get("provider")).toBe("google");
  expect(url.searchParams.get("redirect_to")).toBe(origin + "/auth/callback");
  expect(url.searchParams.get("code_challenge_method")).toBe("s256");
  const { GET } = await import("../app/auth/callback/route");
  return GET(new Request(origin + "/auth/callback?" + query));
}
it("rejects foreign OAuth starts", async () => {
  const { POST } = await import("../app/auth/google/route");
  expect(
    (
      await POST(
        new Request(origin + "/auth/google", {
          method: "POST",
          headers: { origin: "https://other.invalid" },
        }),
      )
    ).status,
  ).toBe(403);
  expect(writes).not.toHaveBeenCalled();
});
it.each([
  "error=cancelled&code=private",
  "code=a&code=b",
  "error_description=private&code=a",
])("does not exchange invalid callbacks %s", async (query) => {
  const result = await googleLogin(query);
  expect(result.headers.get("location")).toBe(
    origin + "/auth/login?error=google",
  );
  expect(result.headers.get("referrer-policy")).toBe("no-referrer");
  expect(remote).not.toHaveBeenCalled();
});
it("verifies the Google session before redirecting to the fixed dashboard", async () => {
  const result = await googleLogin("code=test&next=https://other.invalid");
  expect(result.headers.get("location")).toBe(origin + "/panel");
  expect(
    remote.mock.calls.some(([url]) => String(url).endsWith("/session")),
  ).toBe(true);
  expect(jar.has(key + ".1")).toBe(true);
});
it("removes Google session cookies if Symfony rejects the owner", async () => {
  remote
    .mockImplementationOnce(remote.getMockImplementation()!)
    .mockImplementationOnce(async () => Response.json({ uid: "different" }));
  const result = await googleLogin();
  expect(result.headers.get("location")).toBe(
    origin + "/auth/login?error=google",
  );
  expect([...jar.keys()]).toEqual(["sb-other-auth-token"]);
});

it("validates the public host even when Next uses a private address", async () => {
  const { POST } = await import("../app/auth/google/route");
  const request = (host: string) =>
    new Request("http://localhost:3000/auth/google", {
      method: "POST",
      headers: { origin, host },
    });
  expect((await POST(request("wrong.invalid"))).status).toBe(403);
  expect((await POST(request("app.invalid"))).status).toBe(200);
});
