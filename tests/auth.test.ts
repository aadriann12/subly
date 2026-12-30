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
const remote = vi.fn<typeof fetch>(async (input) => {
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
    case "/file":
      return new Response("%PDF-1.4\n%%EOF", {
        headers: {
          "Content-Type": "application/pdf",
          "Content-Disposition": 'attachment; filename="receipt.pdf"',
        },
      });
    case "/cron":
      return Response.json({ ok: true });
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
  vi.doUnmock("@supabase/ssr");
  vi.resetModules();
  vi.unstubAllGlobals();
  vi.unstubAllEnvs();
});

async function login(query = "code=test") {
  const { GET: start } = await import("../app/auth/login/route");
  const startRes = await start();
  expect(startRes.status).toBe(303);
  expect(startRes.headers.get("cache-control")).toBe("private, no-store");
  expect(startRes.headers.get("referrer-policy")).toBe("no-referrer");
  const location = new URL(startRes.headers.get("location")!);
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
        maxAge: 400 * 24 * 60 * 60,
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

it("GET /api/file enforces fallback CSP and forwards backend CSP and security headers", async () => {
  expect((await login()).headers.get("location")).toBe(origin + "/panel");
  const { gateway } = await import("../lib/gateway");

  const fallback = await gateway(
    new Request(origin + "/api/file?id=1"),
    "/file",
  );
  expect(fallback.status).toBe(200);
  expect(fallback.headers.get("content-security-policy")).toBe(
    "default-src 'none'; sandbox",
  );
  expect(fallback.headers.get("content-disposition")).toBe(
    'attachment; filename="receipt.pdf"',
  );
  expect(fallback.headers.get("x-content-type-options")).toBe("nosniff");
  expect(fallback.headers.get("x-frame-options")).toBe("DENY");
  expect(fallback.headers.get("referrer-policy")).toBe("no-referrer");
  expect(fallback.headers.get("permissions-policy")).toBe(
    "camera=(), microphone=(), geolocation=()",
  );
  expect(fallback.headers.get("cache-control")).toBe("private,no-store");

  const customPolicy = "default-src 'none'; frame-ancestors 'none'; sandbox";
  remote.mockImplementationOnce(async () => Response.json(user));
  remote.mockImplementationOnce(
    async () =>
      new Response("%PDF-1.4\n%%EOF", {
        headers: {
          "Content-Type": "application/pdf",
          "Content-Disposition": 'attachment; filename="custom.pdf"',
          "Content-Security-Policy": customPolicy,
        },
      }),
  );
  const forwarded = await gateway(
    new Request(origin + "/api/file?id=2"),
    "/file",
  );
  expect(forwarded.status).toBe(200);
  expect(forwarded.headers.get("content-security-policy")).toBe(customPolicy);
  expect(forwarded.headers.get("content-disposition")).toBe(
    'attachment; filename="custom.pdf"',
  );
  expect(forwarded.headers.get("x-content-type-options")).toBe("nosniff");
  expect(forwarded.headers.get("x-frame-options")).toBe("DENY");
  expect(forwarded.headers.get("cache-control")).toBe("private,no-store");
});

it("GET /api/cron rejects missing, wrong, and mismatched-length secrets and accepts the exact secret", async () => {
  const { gateway } = await import("../lib/gateway");
  const secret = "s".repeat(32);

  const withoutConfig = await gateway(
    new Request(origin + "/api/cron", {
      headers: { authorization: "Bearer " + secret },
    }),
    "/cron",
  );
  expect(withoutConfig.status).toBe(403);

  vi.stubEnv("CRON_SECRET", secret);
  for (const authHeader of [
    null,
    "Bearer " + "x".repeat(32),
    "Bearer short",
    "Bearer " + secret + "extra",
    secret,
  ]) {
    const headers = new Headers();
    if (authHeader !== null) headers.set("authorization", authHeader);
    const res = await gateway(
      new Request(origin + "/api/cron", { headers }),
      "/cron",
    );
    expect(res.status).toBe(403);
  }
  expect(remote).not.toHaveBeenCalled();

  const ok = await gateway(
    new Request(origin + "/api/cron", {
      headers: { authorization: "Bearer " + secret },
    }),
    "/cron",
  );
  expect(ok.status).toBe(200);
  expect(await ok.json()).toEqual({ ok: true });
});

it("GET /auth/login returns 303 with hardened headers and rejects OAuth URLs outside SUPABASE_URL", async () => {
  const { GET: start } = await import("../app/auth/login/route");
  const ok = await start();
  expect(ok.status).toBe(303);
  expect(ok.headers.get("cache-control")).toBe("private, no-store");
  expect(ok.headers.get("referrer-policy")).toBe("no-referrer");
  expect(new URL(ok.headers.get("location")!).origin).toBe(
    "https://fixture.supabase.invalid",
  );

  for (const badUrl of [
    "https://evil.invalid/auth/v1/authorize",
    "http://fixture.supabase.invalid/auth/v1/authorize",
    "http://localhost:54321/auth/v1/authorize",
    "not-a-url",
  ]) {
    vi.resetModules();
    vi.doMock("@supabase/ssr", async () => {
      const actual =
        await vi.importActual<typeof import("@supabase/ssr")>("@supabase/ssr");
      return {
        ...actual,
        createServerClient: () => ({
          auth: {
            getSession: async () => ({ data: { session: null } }),
            signInWithOAuth: async () => ({ data: { url: badUrl } }),
          },
        }),
      };
    });
    const { GET: startMocked } = await import("../app/auth/login/route");
    const res = await startMocked();
    expect(res.status).toBe(303);
    expect(res.headers.get("location")).toBe(origin + "/?error=google");
    expect(res.headers.get("cache-control")).toBe("private, no-store");
    expect(res.headers.get("referrer-policy")).toBe("no-referrer");
  }
});

it("normalizes trailing slash in APP_URL for Origin validation and OAuth redirect_to", async () => {
  vi.resetModules();
  vi.stubEnv("APP_URL", origin + "/");

  const authModule = await import("../lib/auth");
  expect(authModule.origin).toBe(origin);

  const { GET: start } = await import("../app/auth/login/route");
  const startRes = await start();
  expect(startRes.status).toBe(303);
  expect(
    new URL(startRes.headers.get("location")!).searchParams.get("redirect_to"),
  ).toBe(origin + "/auth/callback");

  const { GET: callback } = await import("../app/auth/callback/route");
  expect(
    (await callback(new Request(origin + "/auth/callback?code=test"))).headers.get(
      "location",
    ),
  ).toBe(origin + "/panel");

  const { gateway } = await import("../lib/gateway");
  const allowed = await gateway(
    new Request(origin + "/api/data", {
      method: "POST",
      headers: { origin },
      body: JSON.stringify({ op: "others" }),
    }),
    "/data",
  );
  expect(allowed.status).toBe(200);
  const dataCall = remote.mock.calls.find(([url]) =>
    String(url).endsWith("/data"),
  );
  expect(new Headers(dataCall?.[1]?.headers).get("origin")).toBe(origin);

  const rejected = await gateway(
    new Request(origin + "/api/data", {
      method: "POST",
      headers: { origin: origin + "/" },
      body: JSON.stringify({ op: "others" }),
    }),
    "/data",
  );
  expect(rejected.status).toBe(403);
});

it("keeps session across tab reopen on / and /auth/login without repeating Google OAuth", async () => {
  expect((await login()).headers.get("location")).toBe(origin + "/panel");
  remote.mockClear();

  const { GET: startAgain } = await import("../app/auth/login/route");
  const reused = await startAgain();
  expect(reused.status).toBe(303);
  expect(reused.headers.get("location")).toBe(origin + "/panel");
  expect(
    remote.mock.calls.some(([url]) => String(url).includes("/authorize")),
  ).toBe(false);

  const redirectMock = vi.fn((path: string) => {
    throw new Error("NEXT_REDIRECT:" + path);
  });
  vi.doMock("next/navigation", () => ({ redirect: redirectMock }));
  vi.doMock("../app/landing", () => ({
    default: ({ failed }: { failed: boolean }) => ({ failed }),
  }));
  try {
    const { default: Page } = await import("../app/page");
    await expect(Page({ searchParams: Promise.resolve({}) })).rejects.toThrow(
      "NEXT_REDIRECT:/panel",
    );
    expect(redirectMock).toHaveBeenCalledWith("/panel");

    redirectMock.mockClear();
    const errored = await Page({
      searchParams: Promise.resolve({ error: "google" }),
    });
    expect(redirectMock).not.toHaveBeenCalled();
    expect(errored).toBeTruthy();

    expect((await command("logout")).status).toBe(200);
    const loggedOut = await Page({ searchParams: Promise.resolve({}) });
    expect(redirectMock).not.toHaveBeenCalled();
    expect(loggedOut).toBeTruthy();
  } finally {
    vi.doUnmock("next/navigation");
    vi.doUnmock("../app/landing");
  }
});
