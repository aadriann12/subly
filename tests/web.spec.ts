import { test, expect } from "@playwright/test";
import { readFile } from "node:fs/promises";
import { empty, sub, today, plus } from "../lib/model";
test("Subly branding and legacy domain redirect", async ({ page, request }) => {
  await page.goto("/");
  await expect(page).toHaveTitle("Subly · Tus suscripciones");
  await expect(page.locator("header .brand")).toHaveText("Subly");
  const manifest = await request.get("/manifest.webmanifest");
  expect(await manifest.json()).toMatchObject({
    name: "Subly",
    short_name: "Subly",
  });

  const path = "/preview?lang=en&tab=calendar";
  const legacy = await request.get(path, {
    headers: { Host: "subcontrol-blush.vercel.app" },
    maxRedirects: 0,
  });
  expect(legacy.status()).toBe(308);
  expect(legacy.headers().location).toBe("https://subly-es.vercel.app" + path);
  const current = await request.get(path, {
    headers: { Host: "subly-es.vercel.app" },
    maxRedirects: 0,
  });
  expect(current.status()).toBe(200);
});
for (const width of [1440, 390, 320])
  test("UI " + width, async ({ page }) => {
    await page.setViewportSize({ width, height: 900 });
    const errors: string[] = [];
    page.on("pageerror", (e) => errors.push(e.message));
    await page.goto("/");
    await page.waitForLoadState("networkidle");
    await page.screenshot({ path: "test-results/landing" + width + ".png" });
    await expect(page.getByRole("heading", { level: 1 })).toContainText(
      "suscripciones",
    );
    expect(
      await page.evaluate(() => document.documentElement.scrollWidth),
    ).toBe(width);
    await page.getByLabel("EUR", { exact: true }).fill("120");
    await page.locator("select").first().selectOption("1");
    await expect(page.locator(".calc strong").first()).toContainText("10,00");
    await page.getByText("Probar el panel").click();
    await page.getByRole("heading", { name: "Resumen" }).waitFor();
    await expect(
      page.getByRole("button", { name: "Añadir suscripción" }),
    ).toHaveCount(0);
    await page.getByRole("button", { name: "Ir a suscripciones" }).click();
    await page.getByRole("button", { name: "Netflix", exact: true }).click();
    const form = page.getByRole("dialog");
    await expect(form.getByLabel("Servicio", { exact: true })).toHaveValue(
      "Netflix",
    );
    await form.getByLabel("Precio", { exact: true }).fill("120");
    await form.getByLabel("Frecuencia").selectOption("year");
    await form.getByText("Guardar", { exact: true }).click();
    await page.getByRole("button", { name: "Resumen", exact: true }).click();
    await expect(page.locator(".tiles strong").first()).toContainText("10,00");
    await page.screenshot({ path: "test-results/dashboard" + width + ".png" });
    await page
      .getByRole("button", { name: "Suscripciones", exact: true })
      .click();
    await page.getByRole("button", { name: "Netflix", exact: true }).click();
    await form.getByLabel("Precio", { exact: true }).fill("240");
    await form.getByText("Guardar", { exact: true }).click();
    await expect(page.locator(".service")).toContainText("240,00");
    await page.getByRole("button", { name: "Calendario", exact: true }).click();
    await expect(page.locator(".calendar")).toContainText("Netflix");
    expect(
      await page.evaluate(() => document.documentElement.scrollWidth),
    ).toBe(width);
    if (width === 1440)
      for (const name of [
        "Estadísticas",
        "Ahorro",
        "Presupuesto",
        "Métodos de pago",
        "Grupos",

        "Configuración",
      ]) {
        await page.getByRole("button", { name, exact: true }).first().click();
        await expect(page.locator("h1")).toHaveText(name);
      }
    expect(errors).toEqual([]);
  });
test("anonymous denied", async ({ request }) => {
  for (const url of ["/api/data", "/api/file", "/api/fx"])
    expect((await request.get(url)).status()).toBe(401);
  expect(
    (
      await request.post("/api/data", {
        headers: { Origin: "https://invalid.example" },
      })
    ).status(),
  ).toBe(403);
  expect((await request.get("/api/cron")).status()).toBe(403);
  for (const url of ["/panel", "/admin"])
    expect((await request.get(url, { maxRedirects: 0 })).status()).toBe(307);
});
test("payment, export, backup, savings and errors", async ({ page }) => {
  await page.goto("/preview#subs");
  await page
    .getByRole("button", { name: "Añadir suscripción" })
    .first()
    .click();
  const form = page.getByRole("dialog");
  await form.getByRole("button", { name: "Servicio personalizado" }).click();
  await form.getByLabel("Servicio", { exact: true }).fill("Curso");
  await form.getByLabel("Precio", { exact: true }).fill("-12");
  await form.getByText("Guardar", { exact: true }).click();
  await expect(form.getByRole("alert")).toContainText("Revisa");
  await form.getByLabel("Precio", { exact: true }).fill("12");
  await form.getByText("Guardar", { exact: true }).click();
  await page.getByRole("button", { name: "Curso", exact: true }).click();
  await form.getByText("Registrar un pago", { exact: true }).click();
  await form.getByRole("button", { name: "Registrar", exact: true }).click();
  await page.getByRole("button", { name: "Resumen", exact: true }).click();
  await expect(page.locator(".tiles strong").nth(1)).toContainText("12,00");
  await expect(page.locator(".tiles strong").nth(2)).toContainText("0,00");
  await page.getByRole("button", { name: "Ahorro", exact: true }).click();
  await page.getByLabel("Cancelar", { exact: true }).check();
  await expect(page.locator(".tiles strong").nth(1)).toContainText("0,00");
  await page
    .getByRole("button", { name: "Suscripciones", exact: true })
    .click();
  await page.getByRole("button", { name: "Importar y exportar" }).click();
  const pending = page.waitForEvent("download");
  await page.getByRole("button", { name: /^JSON/ }).click();
  const backup = await pending;
  await page.locator("input[type=file]").setInputFiles({
    name: "data.csv",
    mimeType: "text/csv",
    buffer: Buffer.from("name,price\nHosting,25\nCurso,12"),
  });
  await expect(page.getByText("Curso · Duplicada")).toBeVisible();
  await page.getByText("Seleccionar válidas", { exact: false }).click();
  page.on("dialog", (x) => x.accept());
  await page.getByRole("button", { name: "Importar (1)" }).click();
  await page.locator("input[type=file]").setInputFiles({
    name: "backup.json",
    mimeType: "application/json",
    buffer: await (
      await import("node:fs/promises")
    ).readFile(await backup.path()),
  });
  await expect(page.getByText(/Se eliminan 1/)).toBeVisible();
  const prior = page.waitForEvent("download");
  await page.getByRole("button", { name: "Descargar copia previa" }).click();
  const priorData = JSON.parse(
    await readFile(await (await prior).path(), "utf8"),
  );
  expect(priorData.version).toBe(1);
  expect(priorData.subscriptions).toHaveLength(2);
  expect(priorData).not.toHaveProperty("uid");
  await page.getByRole("button", { name: "Restaurar" }).click();
  await page.keyboard.press("Escape");
  await page
    .getByRole("button", { name: "Suscripciones", exact: true })
    .click();
  await expect(page.locator(".service")).toHaveCount(1);
});
test("PWA, privacy headers, language and offline", async ({
  page,
  context,
  request,
}) => {
  const response = await page.goto("/preview?lang=en");
  expect(response?.headers()["content-security-policy"]).toContain("'nonce-");
  await expect(page.getByRole("heading", { name: "Overview" })).toBeVisible();
  await page.evaluate(async () => {
    await navigator.serviceWorker.ready;
  });
  await page.reload();
  await page.waitForLoadState("networkidle");
  expect(
    await page.evaluate(() => navigator.serviceWorker.controller !== null),
  ).toBe(true);
  const keys = await page.evaluate(async () => {
    const cache = await caches.open("sc-static-1");
    return (await cache.keys()).map((x) => new URL(x.url).pathname);
  });
  expect(keys.sort()).toEqual([
    "/192.png",
    "/512.png",
    "/mark.svg",
    "/offline.html",
  ]);
  await context.setOffline(true);
  await page.goto("/panel");
  await expect(page).toHaveTitle("Subly");
  await expect(page.locator("h1")).toContainText("Offline");
  await context.setOffline(false);
  expect((await request.get("/api/data")).headers()["cache-control"]).toContain(
    "no-store",
  );
});

for (const lang of ["es", "en"] as const)
  test("legacy restore and partial refund " + lang, async ({ page }) => {
    const es = lang === "es";
    const day = today(empty.settings.zone);
    const service = sub.parse({
      id: crypto.randomUUID(),
      name: "Hosting",
      price: "25",
      currency: "USD",
      period: "monthly",
      state: "active",
      start: day,
      next: day,
    });
    const charge = {
      id: crypto.randomUUID(),
      sub: service.id,
      kind: "paid",
      due: day,
      date: day,
      amount: "10",
      currency: "EUR",
      rates: { EUR: "1" },
      category: "Original",
      provider: "",
      method: "",
    };
    const book = {
      ...empty,
      settings: { ...empty.settings, lang },
      subscriptions: [service],
      payments: [
        charge,
        { ...charge, id: crypto.randomUUID(), due: plus(day, 1), amount: "20" },
      ],
    };
    await page.goto("/preview?lang=" + lang + "#files");
    page.on("dialog", (x) => x.accept());
    const upload = (data: unknown) =>
      page.getByLabel("CSV / JSON").setInputFiles({
        name: "backup.json",
        mimeType: "application/json",
        buffer: Buffer.from(JSON.stringify(data)),
      });
    await upload({ ...book, version: 99 });
    await expect(page.locator("main").getByRole("alert")).toContainText(
      es ? "incompatible" : "Unsupported",
    );
    await upload({ ...book, payments: [{ ...charge, date: plus(day, 1) }] });
    await expect(page.locator("main").getByRole("alert")).toContainText(
      es ? "fecha de operación futura" : "in the future",
    );
    await upload(book);
    await page
      .getByRole("button", { name: es ? "Restaurar" : "Restore", exact: true })
      .click();
    await page.keyboard.press("Escape");
    await page
      .getByRole("button", {
        name: es ? "Suscripciones" : "Subscriptions",
        exact: true,
      })
      .click();
    await page.setViewportSize({ width: 320, height: 900 });
    const dialog = page.getByRole("dialog");
    async function open() {
      await page.getByRole("button", { name: "Hosting", exact: true }).click();
      await dialog
        .getByText(es ? "Registrar un pago" : "Record payment", { exact: true })
        .click();
      await dialog
        .getByRole("combobox", { name: es ? "Tipo" : "Type", exact: true })
        .selectOption("refund");
      await dialog
        .getByRole("combobox", {
          name: es ? "Cobro confirmado" : "Confirmed charge",
          exact: true,
        })
        .selectOption(day);
    }
    await open();
    const amount = dialog.getByLabel("EUR", { exact: true });
    await expect(amount).toHaveValue("10.00");
    await amount.fill("10.01");
    const record = dialog.getByRole("button", {
      name: es ? "Registrar" : "Record",
      exact: true,
    });
    await record.click();
    await expect(dialog.getByRole("alert")).toContainText(
      es ? "no superar" : "within",
    );
    await amount.fill("3.45");
    await record.click();
    await open();
    await expect(amount).toHaveValue("6.55");
    await expect(dialog.getByRole("status")).toContainText(
      es ? "Saldo reembolsable" : "Refundable balance",
    );
    expect(
      await dialog.evaluate((el) => el.scrollWidth - el.clientWidth),
    ).toBeLessThanOrEqual(1);
    await record.scrollIntoViewIfNeeded();
    await page.screenshot({ path: "test-results/refund-" + lang + ".png" });
  });

test("scenario preview, rates, selective save and recommendation conflicts", async ({
  page,
}) => {
  const day = today(empty.settings.zone);
  const a = sub.parse({
    id: crypto.randomUUID(),
    name: "A",
    price: "120",
    currency: "EUR",
    period: "monthly",
    state: "active",
    start: day,
    next: day,
    usage: "low",
  });
  const book = {
    ...empty,
    settings: {
      ...empty.settings,
      manual: { EUR: "1", USD: "1.2" },
      rateDate: day,
    },
    subscriptions: [
      a,
      { ...a, id: crypto.randomUUID(), name: "B", usage: "high" },
    ],
  };
  await page.goto("/preview#files");
  const button = (name: string) =>
    page.getByRole("button", { name, exact: true });
  await page.getByLabel("CSV / JSON").setInputFiles({
    name: "backup.json",
    mimeType: "application/json",
    buffer: Buffer.from(JSON.stringify(book)),
  });
  page.once("dialog", (x) => x.accept());
  await button("Restaurar").click();
  await page.keyboard.press("Escape");
  await button("Ahorro").click();
  const apply = button("Aplicar cambios");
  await expect(apply).toBeDisabled();
  await button("Simular alta").click();
  await button("Quitar alta").click();
  const row = page
    .locator("main .card")
    .filter({ has: page.locator('input[value="A"]') });
  const select = (name: string) =>
    row.getByRole("combobox", { name, exact: true });
  await select("Moneda").selectOption("GBP");
  await expect(page.getByText(/Falta un cambio válido/)).toBeVisible();
  await expect(apply).toBeDisabled();
  await button("Restablecer").click();
  await select("Moneda").selectOption("USD");
  await expect(row.getByLabel("USD", { exact: true })).toHaveValue("144.00");
  await select("Frecuencia").selectOption("years");
  await row.getByLabel("Intervalo en años").fill("0");
  await expect(apply).toBeDisabled();
  await row.getByLabel("Intervalo en años").fill("2");
  await expect(page.locator(".tiles strong").nth(1)).toContainText("125,00");
  page.once("dialog", (x) => x.dismiss());
  await apply.click();
  await expect(page.locator(".tiles strong").first()).toContainText("240,00");
  await button("Aceptar").click();
  const dialog = page.getByRole("dialog");
  await dialog.getByLabel("Precio", { exact: true }).fill("75");
  await dialog.getByRole("button", { name: "Guardar", exact: true }).click();
  await expect(page.getByText(/ha cambiado o se ha eliminado/)).toBeVisible();
  await expect(apply).toBeDisabled();
  await button("Restablecer").click();
  await expect(row.getByLabel("EUR", { exact: true })).toHaveValue("75");
  await select("Frecuencia").selectOption("year");
  let message = "";
  page.once("dialog", async (x) => {
    message = x.message();
    await x.accept();
  });
  await apply.click();
  await expect(apply).toBeDisabled();
  expect(message).toContain("(1)");
  await expect(page.locator(".tiles strong").first()).toContainText("126,25");
  await page.setViewportSize({ width: 320, height: 900 });
  expect(await page.evaluate(() => document.documentElement.scrollWidth)).toBe(
    320,
  );
  await row.scrollIntoViewIfNeeded();
  await page.screenshot({ path: "test-results/scenario320.png" });
});

test("Google only, missing configuration returns to the same origin", async ({
  page,
  request,
}) => {
  await page.goto("/");
  await page.getByRole("link", { name: "Continuar con Google" }).click();
  await expect(page.getByRole("alert")).toContainText(
    "Google no está disponible",
  );
  expect(new URL(page.url()).origin).toBe("http://127.0.0.1:3198");
  const callback = await request.get(
    "/auth/callback?next=https://invalid.example",
    { maxRedirects: 0 },
  );
  expect(callback.headers().location).toBe(
    "http://127.0.0.1:3198/?error=google",
  );
});
for (const width of [320, 390, 1440])
  test("panel workflows " + width, async ({ page }) => {
    await page.setViewportSize({ width, height: 900 });
    const button = (name: string) =>
      page.getByRole("button", { name, exact: true });
    const capture = async (name: string) => {
      await page.screenshot({ path: "test-results/" + name + width + ".png" });
      expect(
        await page.evaluate(() => document.documentElement.scrollWidth),
      ).toBe(width);
    };
    await page.goto("/preview#subs");
    await button("Netflix").waitFor();
    await capture("catalog");
    await page.getByLabel("Buscar plataforma").fill("spotify");
    await button("Spotify").click();
    await capture("form");
    await page.getByLabel("Precio", { exact: true }).fill("9,99");
    await button("Cambiar plataforma").click();
    await page
      .getByRole("dialog")
      .getByRole("button", { name: "Netflix" })
      .click();
    await expect(page.getByLabel("Precio", { exact: true })).toHaveValue(
      "9,99",
    );
    await button("Guardar").click();
    await expect(page.locator(".service")).toContainText("9,99");
    await button("Filtros").click();
    await page
      .getByRole("combobox", { name: "Estado", exact: true })
      .selectOption("paused");
    await button("Quitar filtros").click();
    await expect(page.locator(".service")).toHaveCount(1);
    await capture("filters");
    await button("Calendario").click();
    await capture("month");
    await button("Agenda").click();
    await expect(page.locator(".agenda-days")).toContainText("Netflix");
    await button("Notificaciones").click();
    await expect(page.getByRole("dialog")).toBeVisible();
    await page.keyboard.press("Escape");
    await button("Perfil").click();
    await page.locator(".pop button").first().click();
    await capture("settings");
    await button("Cuenta y seguridad").click();
    await button("Retomar introducción").click();
    await capture("welcome");
    await button("Continuar").click();
    await expect(page.getByRole("dialog")).toHaveCount(0);
    if (width < 961) await button("Más").click();
    await button("Presupuesto").click();
    await capture("budget");
  });
