import { z } from "zod";
import type { PoolClient } from "pg";
import { id, currency, split } from "../lib/model";
import { createHash, randomBytes } from "node:crypto";
const hash = (v: string) => createHash("sha256").update(v).digest("hex");
const amount = z.number().int().positive().max(99999999999);
export const groupCommand = z.object({
  op: z.enum([
    "create",
    "invite",
    "accept",
    "reject",
    "remove",
    "share",
    "pay",
    "notify",
    "delete",
  ]),
  gid: id.optional(),
  member: id.optional(),
  token: z.string().length(64).optional(),
  name: z.string().trim().min(1).max(100).optional(),
  share: id.optional(),
  currency: currency.optional(),
  amount: amount.optional(),
  shares: z.record(id, amount).optional(),
});
export async function group(
  q: PoolClient,
  u: string,
  a: z.infer<typeof groupCommand>,
) {
  let g = a.gid;
  if (a.op === "create") {
    g = crypto.randomUUID();
    await q.query("insert into groups values($1,$2,$3)", [g, u, a.name]);
  } else if (a.op === "accept" || a.op === "reject") {
    g = (
      await q.query(
        "delete from group_invitations where token=$1 and expires>now() returning gid",
        [hash(a.token || "")],
      )
    ).rows[0]?.gid;
    if (!g) throw Error("409");
    if (a.op === "reject") return;
  }
  const owner = (
    await q.query("select uid from groups where id=$1 for update", [g])
  ).rows[0]?.uid;
  if (!owner) throw Error("403");
  if (["create", "accept"].includes(a.op)) {
    await q.query(
      "insert into group_members select $1,id,name from profiles where id=$2 on conflict do nothing",
      [g, u],
    );
    return;
  }
  const members = (
    await q.query("select uid from group_members where gid=$1", [g])
  ).rows.map((r) => String(r.uid));
  if (
    !members.includes(u) ||
    (owner !== u && !(a.op === "remove" && a.member === u))
  )
    throw Error("403");
  switch (a.op) {
    case "invite": {
      const token = randomBytes(32).toString("hex");
      await q.query("insert into group_invitations(token,gid) values($1,$2)", [
        hash(token),
        g,
      ]);
      return token;
    }
    case "remove":
      if (a.member === owner) throw Error("409");
      await q.query("delete from group_members where gid=$1 and uid=$2", [
        g,
        a.member,
      ]);
      break;
    case "delete":
      await q.query("delete from groups where id=$1", [g]);
      break;
    case "share": {
      const shares = a.shares || split(amount.parse(a.amount), members);
      if (
        Object.keys(shares).some((k) => !members.includes(k)) ||
        Object.values(shares).reduce((x, y) => x + y, 0) !== a.amount
      )
        throw Error("409");
      await q.query(
        "insert into shared_subscriptions values(gen_random_uuid(),$1,$2,$3,$4,$5)",
        [g, a.name, a.amount, a.currency, shares],
      );
      break;
    }
    case "pay":
      if (!members.includes(a.member!)) throw Error("403");
      await q.query(
        "insert into contributions(id,gid,share,uid,amount) values(gen_random_uuid(),$1,$2,$3,$4)",
        [g, a.share, a.member, a.amount],
      );
      break;
    case "notify":
      if (!members.includes(a.member!)) throw Error("403");
      await q.query(
        "insert into notifications values($1,gen_random_uuid(),jsonb_build_object('body','Revisa tus aportaciones / Check your contributions','date',current_date))",
        [a.member],
      );
  }
}
