import { allowed } from "@/lib/access";
import { boundedBody, api, scope, tx, service, auth, pool } from "@/lib/auth";
import { read, put, changes, restoreBook, advanceRevision } from "@/lib/store";
import {
  sub,
  id,
  settings,
  budget,
  method,
  decision,
  recordPayment,
  today,
} from "@/lib/model";
import { group, groupCommand } from "@/lib/groups";
import { z } from "zod";
export function GET(req: Request) {
  return api(req, (uid, admin) =>
    tx(async (q) => {
      await q.query(
        "set transaction isolation level repeatable read, read only",
      );
      const { revision, plan } = (
        await q.query("select revision,plan from profiles where id=$1", [uid])
      ).rows[0];
      await scope(q, uid);
      const extra: Record<string, unknown> = {};
      for (const t of [
        "groups",
        "group_members",
        "shared_subscriptions",
        "contributions",
        "providers",
        "defaults",
        "feature_flags",
        "notifications",
        "attachments",
        "plans",
      ])
        extra[t] = (await q.query("select * from " + t)).rows;
      if (admin && new URL(req.url).searchParams.has("admin")) {
        for (const t of ["profiles", "jobs", "reports", "audit_logs"])
          extra[t] = (
            await q.query("select * from " + t + " order by 1 desc limit 500")
          ).rows;
        await q.query("reset role");
        extra.stats = (
          await q.query(
            "select count(*) users,count(*) filter(where seen>now()-interval '30 days') active,(select count(*) from subscriptions) services,(select count(*) from notification_deliveries where attempts>0 and sent is null) errors from profiles",
          )
        ).rows[0];
        extra.signups = (
          await q.query(
            "select to_char(created,'YYYY-MM') as month,count(*) n from profiles group by 1 order by 1",
          )
        ).rows;
        await scope(q, uid);
      }
      return { ...(await read(q, uid)), ...extra, revision, admin, uid, plan };
    }),
  );
}
export function POST(req: Request) {
  return api(req, async (uid, admin) => {
    const raw = (await boundedBody(req, 4000000)).toString("utf8");
    const a = JSON.parse(raw);
    if (a.op === "logout" || a.op === "others") {
      const { error } = await (
        await auth()
      ).auth.signOut({ scope: a.op === "others" ? "others" : "local" });
      if (error) throw Error("503");
      return {};
    }
    if (a.op === "erase" && a.confirm === "DELETE") {
      await pool.query(
        "insert into sc.audit_logs(actor,action) values($1,'erase')",
        [uid],
      );
      const s = service(),
        bucket = s.storage.from("receipts");
      for (;;) {
        const { data, error } = await bucket.list(uid, { limit: 100 });
        if (error) throw Error("503");
        if (!data.length) break;
        if ((await bucket.remove(data.map((x) => uid + "/" + x.name))).error)
          throw Error("503");
      }
      if ((await s.auth.admin.deleteUser(uid)).error) throw Error("503");
      await (await auth()).auth.signOut({ scope: "local" });
      return {};
    }
    return tx(async (q) => {
      const p = await advanceRevision(
        q,
        uid,
        z.number().int().parse(a.revision),
      );
      const op = z
        .enum([
          "save",
          "delete",
          "payment",
          "settings",
          "method",
          "budget",
          "decision",
          "restore",
          "group",
          "manage",
          "report",
          "device",
          "clear",
          "removeMethod",
        ])
        .parse(a.op);
      await q.query("insert into audit_logs(actor,action) values($1,$2)", [
        uid,
        op === "manage" ? op + "." + z.string().max(20).parse(a.action) : op,
      ]);
      const feature =
        op === "group"
          ? "groups"
          : op === "decision"
            ? "saving"
            : op === "restore" || a.imported
              ? "files"
              : op === "save"
                ? "subs"
                : "";
      if (feature) {
        const access = {
          plan: p.plan,
          plans: (await q.query("select * from plans where id=$1", [p.plan]))
            .rows,
          feature_flags: (
            await q.query("select * from feature_flags where name=$1", [
              feature,
            ])
          ).rows,
        };
        if (!allowed(access, feature)) throw Error("403");
      }
      if (op === "group")
        return { token: await group(q, uid, groupCommand.parse(a.item)) };
      if (op === "report") {
        await q.query("insert into reports(uid,body) values($1,$2)", [
          uid,
          z.string().trim().min(1).max(1500).parse(a.body),
        ]);
        return {};
      }
      await scope(q, uid);
      switch (op) {
        case "manage": {
          if (!admin || !(await q.query("select admin() ok")).rows[0].ok)
            throw Error("403");
          const name = z.string().trim().min(1).max(100);
          switch (a.action) {
            case "suspend":
              await q.query("update profiles set suspended=$1 where id=$2", [
                z.boolean().parse(a.value),
                id.parse(a.id),
              ]);
              break;
            case "resolve":
              await q.query("update reports set resolved=true where id=$1", [
                id.parse(a.id),
              ]);
              break;
            case "category":
              await q.query("insert into defaults values($1)", [
                name.parse(a.name),
              ]);
              break;
            case "provider":
              await q.query(
                "insert into providers values($1,$2,$3) on conflict(name) do update set domain=excluded.domain,category=excluded.category",
                [
                  name.parse(a.name),
                  z
                    .string()
                    .regex(/^[a-z0-9.-]+\.[a-z]+$/)
                    .parse(a.domain),
                  name.parse(a.category),
                ],
              );
              break;
            case "flag":
              z.enum(["stats", "groups", "saving", "files"]).parse(a.name);
              await q.query(
                "insert into feature_flags values($1,$2) on conflict(name) do update set enabled=excluded.enabled",
                [name.parse(a.name), z.boolean().parse(a.value)],
              );
              break;
            default:
              throw Error("403");
          }
          break;
        }
        case "save": {
          const items = z.array(sub).min(1).max(500).parse(a.items);
          const book = await read(q, uid);
          for (const s of items) {
            const old = book.subscriptions.find((x) => x.id === s.id);
            await put(q, uid, "subscriptions", s);
            for (const event of changes(old, s, book.settings.zone))
              await put(q, uid, "subscription_events", event);
          }
          if (a.imported)
            await q.query(
              "insert into imports values($1,gen_random_uuid(),$2)",
              [uid, { n: items.length, date: today(book.settings.zone) }],
            );
          break;
        }
        case "delete":
          await q.query(
            "delete from subscriptions where uid=$1 and id=any($2::uuid[])",
            [uid, z.array(id).parse(a.ids)],
          );
          break;
        case "payment":
          await put(
            q,
            uid,
            "payments",
            recordPayment(await read(q, uid), a.item),
          );
          break;
        case "method":
          await put(q, uid, "payment_methods", method.parse(a.item));
          break;
        case "removeMethod":
          await q.query("delete from payment_methods where uid=$1 and id=$2", [
            uid,
            id.parse(a.id),
          ]);
          break;
        case "budget":
          await put(q, uid, "budgets", budget.parse(a.item));
          break;
        case "decision":
          await put(q, uid, "savings_recommendations", decision.parse(a.item));
          break;
        case "settings": {
          const v = settings.parse(a.item);
          const old = (await read(q, uid)).settings;
          if (old.budget !== v.budget)
            await put(
              q,
              uid,
              "budgets",
              budget.parse({
                id: crypto.randomUUID(),
                date: today(v.zone),
                category: "",
                amount: v.budget,
              }),
            );
          for (const s of z
            .array(sub)
            .max(10)
            .parse(a.items || []))
            await put(q, uid, "subscriptions", s);
          await put(q, uid, "settings", v);
          break;
        }
        case "restore":
          await restoreBook(q, uid, a.item);
          break;
        case "clear":
          await q.query("delete from notifications where uid=$1", [uid]);
          break;
        case "device": {
          const v = z
            .object({
              endpoint: z
                .string()
                .regex(
                  /^https:\/\/(fcm\.googleapis\.com|updates\.push\.services\.mozilla\.com|web\.push\.apple\.com)\/[\w:/=-]+$/,
                )
                .max(1000),
              keys: z.object({
                auth: z.string().max(100),
                p256dh: z.string().max(200),
              }),
            })
            .parse(a.item);
          await q.query(
            "delete from push_devices where uid=$1 and data->>'endpoint'=$2",
            [uid, v.endpoint],
          );
          await q.query(
            "insert into push_devices values($1,gen_random_uuid(),$2)",
            [uid, v],
          );
          break;
        }
      }
      return {};
    });
  });
}
