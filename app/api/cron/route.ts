import { pool, tx, service } from "@/lib/auth";
import { fx } from "@/lib/fx";
import { read } from "@/lib/store";
import { today } from "@/lib/model";
import { notices } from "@/lib/insights";
import * as push from "web-push";
import { createHash } from "node:crypto";
export const maxDuration = 300;
export async function GET(req: Request) {
  const env = process.env;
  if (
    !env.CRON_SECRET ||
    req.headers.get("authorization") !== "Bearer " + env.CRON_SECRET
  )
    return new Response(null, { status: 403 });
  const job = (
    await pool.query("insert into sc.jobs default values returning id")
  ).rows[0].id;
  let errors = 0;
  const stale = (
    await pool.query(
      "select path from sc.storage_cleanup order by queued limit 100",
    )
  ).rows.map((x) => x.path);
  if (stale.length) {
    const result = await service().storage.from("receipts").remove(stale);
    if (result.error) errors++;
    else
      await pool.query(
        "delete from sc.storage_cleanup where path=any($1::text[])",
        [stale],
      );
  }
  const { rates } = await fx();
  await pool.query(
    "delete from sc.throttle where minute<now()-interval '1 day';delete from sc.group_invitations where expires<now()",
  );
  for (const { id } of (
    await pool.query("select id from sc.profiles where not suspended")
  ).rows) {
    try {
      await tx(async (q) => {
        const b = await read(q, id),
          p = b.settings,
          d = today(p.zone);
        for (const n of notices(b, d, p.rateDate ? p.manual : rates)) {
          for (const channel of [
            "app",
            ...(p.email ? ["email"] : []),
            ...(p.push
              ? (
                  await q.query("select id from push_devices where uid=$1", [
                    id,
                  ])
                ).rows.map((x) => "push" + x.id)
              : []),
          ]) {
            const inserted = await q.query(
              "insert into notification_deliveries(uid,key,channel,body) values($1,$2,$3,$4) on conflict do nothing",
              [id, n.key, channel, n.body],
            );
            if (inserted.rowCount && channel === "app") {
              await q.query(
                "insert into notifications values($1,gen_random_uuid(),$2)",
                [id, { body: n.body, date: d }],
              );
              await q.query(
                "update notification_deliveries set sent=now() where uid=$1 and key=$2 and channel='app'",
                [id, n.key],
              );
            }
          }
        }
      });
    } catch {
      errors++;
    }
  }
  const pending = await pool.query(
    `update sc.notification_deliveries set attempts=attempts+1,retry=now()+interval '10 minutes'*(attempts+1) where (uid,key,channel) in (select uid,key,channel from sc.notification_deliveries where sent is null and attempts<5 and retry<=now() limit 100 for update skip locked) returning *`,
  );
  for (const row of pending.rows) {
    const { uid, key, channel, body } = row;
    try {
      const u = (
        await pool.query(
          "select email,data from sc.profiles join sc.user_settings on uid=id where id=$1 and not suspended",
          [uid],
        )
      ).rows[0];
      if (u && channel === "email" && u.data.email) {
        const res = await fetch("https://api.resend.com/emails", {
          method: "POST",
          headers: {
            Authorization: "Bearer " + env.RESEND_API_KEY,
            "Content-Type": "application/json",
            "Idempotency-Key": createHash("sha256")
              .update(uid + key)
              .digest("hex"),
          },
          body: JSON.stringify({
            from: env.MAIL_FROM,
            to: u.email,
            subject: "Subly",
            text: body,
          }),
          signal: AbortSignal.timeout(8000),
        });
        if (!res.ok) throw Error();
      } else if (u && channel.startsWith("push") && u.data.push) {
        const device = (
          await pool.query(
            "select data from sc.push_devices where uid=$1 and id=$2",
            [uid, channel.slice(4)],
          )
        ).rows[0];
        if (device)
          await push.sendNotification(
            device.data,
            JSON.stringify({ tag: key }),
            {
              timeout: 8000,
              vapidDetails: {
                subject: env.VAPID_CONTACT!,
                publicKey: env.NEXT_PUBLIC_VAPID_KEY!,
                privateKey: env.VAPID_PRIVATE_KEY!,
              },
            },
          );
      }
      await pool.query(
        "update sc.notification_deliveries set sent=now() where uid=$1 and key=$2 and channel=$3",
        [uid, key, channel],
      );
    } catch {
      errors++;
    }
  }
  await pool.query("update sc.jobs set finished=now(),errors=$2 where id=$1", [
    job,
    errors,
  ]);
  return Response.json({ errors });
}
