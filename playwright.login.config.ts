import { defineConfig } from "@playwright/test";
import base from "./playwright.config";

// Only the form is exercised. No credentials or live Supabase project.
export default defineConfig({
  ...base,
  testMatch: "login.browser.ts",
  use: { ...base.use, baseURL: "http://127.0.0.1:3199" },
  webServer: {
    env: {
      APP_URL: "http://127.0.0.1:3199",
      SUPABASE_URL: "https://fixture.supabase.invalid",
      SUPABASE_PUBLISHABLE_KEY: "fixture",
      SUBLY_API_URL: "https://api.invalid",
      CRON_SECRET: "",
    },
    command: "npm run start -- -p 3199 -H 127.0.0.1",
    url: "http://127.0.0.1:3199",
  },
});
