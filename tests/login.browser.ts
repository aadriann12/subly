import { test, expect } from "@playwright/test";
for (const width of [320, 1440])
  test("email sign-in and confirmation fields " + width, async ({ page }) => {
    const sent: Record<string, string>[] = [];
    await page.setViewportSize({ width, height: 840 });
    await page.route("**/auth/password", async (route) => {
      const data = route.request().postDataJSON();
      sent.push(data);
      await route.fulfill({
        status: data.mode === "login" ? 401 : 202,
        json: {},
      });
    });
    await page.goto("/");
    await page.getByRole("link", { name: "Entrar en Subly" }).click();
    const email = page.locator("input[name=email]");
    const password = page.locator("input[name=password]");
    const confirm = page.locator("input[name=confirmPassword]");
    const submit = page.locator(
      'form[action="/auth/password"] button[type=submit]',
    );
    await email.fill("fixture@example.invalid");
    await password.fill("only-a-test-fixture");
    await submit.click();
    await expect(page.locator("form").getByRole("alert")).toContainText(
      "Comprueba tu correo",
    );
    expect(sent).toEqual([
      {
        mode: "login",
        email: "fixture@example.invalid",
        password: "only-a-test-fixture",
      },
    ]);
    await page.getByRole("button", { name: "Crear cuenta" }).click();
    await expect(email).toHaveValue("fixture@example.invalid");
    await expect(password).toHaveValue("");
    await password.fill("only-a-test-fixture");
    await confirm.fill("second-test-fixture");
    await submit.click();
    await expect(page.locator("form").getByRole("alert")).toContainText(
      "no coinciden",
    );
    await expect(confirm).toBeFocused();
    expect(sent).toHaveLength(1);
    await confirm.fill("only-a-test-fixture");
    await submit.click();
    await expect(
      page.getByRole("heading", { name: "Confirmar correo" }),
    ).toBeVisible();
    expect(sent[1]).toEqual({ ...sent[0], mode: "register" });
    await expect(password).toHaveCount(0);
    expect(
      await page.evaluate(() => document.documentElement.scrollWidth),
    ).toBe(width);
  });

test("Google starts PKCE from login and handles cancellation", async ({
  page,
  context,
}) => {
  await page.route(
    "https://fixture.supabase.invalid/auth/v1/authorize**",
    (route) =>
      route.fulfill({ contentType: "text/html", body: "OAuth fixture" }),
  );
  await page.goto("/auth/login");
  await page.getByRole("button", { name: "Continuar con Google" }).click();
  await page.waitForURL(
    "https://fixture.supabase.invalid/auth/v1/authorize**",
    { timeout: 8000 },
  );
  const params = new URL(page.url()).searchParams;
  expect(params.get("provider")).toBe("google");
  expect(params.get("redirect_to")).toBe("http://127.0.0.1:3199/auth/callback");
  expect(params.get("code_challenge_method")?.toLowerCase()).toBe("s256");
  expect(
    (await context.cookies()).some(
      (c) =>
        c.name.includes("code-verifier") && c.httpOnly && c.sameSite === "Lax",
    ),
  ).toBe(true);
  await page.goto("/auth/callback?error=access_denied");
  await expect(
    page.getByText("No se pudo completar", { exact: false }),
  ).toBeVisible();
});
