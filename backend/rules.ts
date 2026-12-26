import { readFileSync } from "node:fs";
import { z } from "zod";
import {
  initial,
  sub,
  id,
  type Book,
  recordPayment,
  method,
  budget,
  decision,
  settings,
  today,
  backup,
  split,
} from "../lib/model";
import { changes } from "../lib/store";
import { groupCommand } from "../lib/groups";
import { notices } from "../lib/insights";
import { parseRates } from "../lib/fx";
import { allowed, type Access } from "../lib/access";

const name = z.string().trim().min(1).max(100);
const device = z.object({
  endpoint: z
    .string()
    .regex(
      /^https:\/\/(fcm\.googleapis\.com|updates\.push\.services\.mozilla\.com|web\.push\.apple\.com)\/[\w:/=-]+$/,
    )
    .max(1000),
  keys: z.object({ auth: z.string().max(100), p256dh: z.string().max(200) }),
});
const admin = z.discriminatedUnion("action", [
  z.object({ action: z.literal("suspend"), id, value: z.boolean() }),
  z.object({ action: z.literal("resolve"), id }),
  z.object({ action: z.literal("category"), name }),
  z.object({
    action: z.literal("provider"),
    name,
    category: name,
    domain: z.string().regex(/^[a-z0-9.-]+\.[a-z]+$/),
  }),
  z.object({
    action: z.literal("flag"),
    name: z.enum(["stats", "groups", "saving", "files"]),
    value: z.boolean(),
  }),
]);

type Input = {
  book: Book;
  command: Record<string, unknown>;
  rates: Book["settings"]["manual"];
  access: Access;
  feature: string;
  members: string[];
  amount: number;
  xml: string;
};
function evaluate(
  task: string,
  { book, command: a, rates, access, feature, members, amount, xml }: Input,
) {
  switch (task) {
    case "initial":
      return initial;
    case "rates":
      return parseRates(xml);
    case "split":
      return split(amount, members);
    case "notices": {
      const p = book.settings,
        day = today(p.zone);
      return { day, items: notices(book, day, p.rateDate ? p.manual : rates) };
    }
    case "validate":
      break;
    default:
      throw Error();
  }
  if (feature && !allowed(access, feature)) throw Error("403");
  const p = book.settings;
  switch (a.op) {
    case "save": {
      const items = z.array(sub).min(1).max(500).parse(a.items);
      if (new Set(items.map((x) => x.id)).size !== items.length)
        throw Error("409");
      return {
        items,
        events: items.flatMap((s) =>
          changes(
            book.subscriptions.find((x) => x.id === s.id),
            s,
            p.zone,
          ),
        ),
        date: today(p.zone),
      };
    }
    case "delete":
      return { ids: z.array(id).parse(a.ids) };
    case "removeMethod":
      return { id: id.parse(a.id) };
    case "payment":
      return recordPayment(book, a.item);
    case "method":
      return method.parse(a.item);
    case "budget":
      return budget.parse(a.item);
    case "decision":
      return decision.parse(a.item);
    case "settings": {
      const value = settings.parse(a.item);
      return {
        value,
        items: z
          .array(sub)
          .max(10)
          .parse(a.items ?? []),
        budget:
          p.budget === value.budget
            ? null
            : budget.parse({
                id: crypto.randomUUID(),
                date: today(value.zone),
                category: "",
                amount: value.budget,
              }),
      };
    }
    case "group":
      return groupCommand.parse(a.item);
    case "manage":
      return admin.parse(a);
    case "report":
      return { body: z.string().trim().min(1).max(1500).parse(a.body) };
    case "device":
      return device.parse(a.item);
    case "restore":
      return backup.parse(a.item);
    case "clear":
      return {};
    default:
      throw Error();
  }
}
try {
  const [task, input] = JSON.parse(readFileSync(0, "utf8"));
  process.stdout.write(JSON.stringify(evaluate(task, input)));
} catch (e) {
  const code = e instanceof Error ? Number(e.message) : 400;
  process.stdout.write(
    JSON.stringify({ error: [409, 403].includes(code) ? code : 400 }),
  );
}
