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
    const submit = page.locator("button[type=submit]");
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
