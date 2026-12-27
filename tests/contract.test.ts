import { readFileSync } from "node:fs";
import { test, expect } from "vitest";
import { metrics, type Data } from "../lib/client";
import { backup, month, plus } from "../lib/model";
import { events } from "../lib/insights";

function fixture(name: string) {
  const dir = process.env.SC_TEST_OUTPUT;
  if (!dir?.startsWith("/tmp/subly-symfony.")) {
    throw Error("Run sh backend/tests/run.sh with a disposable cluster");
  }
  return JSON.parse(readFileSync(dir + "/" + name + ".json", "utf8"));
}

test("actual API Platform responses feed the browser ledger and calendar after reload", () => {
  const data: Data = fixture("ledger");
  const other: Data = fixture("other");
  expect(data.uid).not.toEqual(other.uid);
  expect(other.subscriptions).toEqual([]);
  expect(backup.parse(data).subscriptions).toHaveLength(1);
  expect(data.revision).toBe(1);
  expect(data.admin).toBe(false);
  expect(metrics(data, { EUR: "1" }).total.toFixed(2)).toBe("10.00");
  const day = data.subscriptions[0].next;
  const charges = events(data, day, plus(month(day, 12), -1));
  expect(charges).toHaveLength(1);
  expect(charges[0].value.toString()).toBe("120");
  expect(charges[0].date).toBe(day);
  const updated: Data = fixture("updated");
  expect(updated.settings.budget).toBe("100");
  expect(updated.revision).toBe(11);
  expect(updated.shared_subscriptions[0].amount).toBe("501");
  expect(updated.savings_recommendations[0].action).toBe("later");
  for (const plan of updated.plans)
    expect(Array.isArray(plan.limits)).toBe(false);
});

test("OpenAPI enumerates commands, binary download and scheduler authorization", () => {
  const { paths } = fixture("openapi");
  const command =
    paths["/data"].post.requestBody.content["application/json"].schema;
  expect(command.required).toEqual(["op", "revision"]);
  expect(command.properties.op.enum).toHaveLength(17);
  expect(
    paths["/file"].get.responses["200"].content["application/pdf"],
  ).toBeDefined();
  expect(paths["/cron"].get.security).toEqual([{ Scheduler: [] }]);
  expect(paths["/session"].get.security).toEqual([{ PasswordSession: [] }]);
});
