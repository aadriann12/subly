import { defineConfig } from "@playwright/test";
export default defineConfig({
  testDir: "tests",
  testMatch: "*.spec.ts",
  workers: 1,
  timeout: 18000,
  use: {
    baseURL: "http://127.0.0.1:3198",
    ...(process.env.CHROMIUM_PATH
      ? { launchOptions: { executablePath: process.env.CHROMIUM_PATH } }
      : { channel: "chrome" }),
    headless: true,
  },
  webServer: {
    command: "npm run start -- -p 3198 -H 127.0.0.1",
    url: "http://127.0.0.1:3198",
  },
});
