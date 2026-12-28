import type { PoolClient } from "pg";
import {
  initial,
  backup,
  type Book,
  type Sub,
  type Payment,
  type Settings,
  today,
} from "../lib/model";
export const tables = [
  "subscriptions",
  "payments",
  "subscription_events",
  "payment_methods",
  "budgets",
  "savings_recommendations",
] as const;
export async function read(q: PoolClient, uid: string): Promise<Book> {
  const result: Book = {
    settings:
      (await q.query("select data from user_settings where uid=$1", [uid]))
        .rows[0]?.data || initial,
    subscriptions: [],
    subscription_events: [],
    payments: [],
    budgets: [],
    payment_methods: [],
    savings_recommendations: [],
  };
  for (const t of tables)
    result[t] = (
      await q.query("select data from " + t + " where uid=$1", [uid])
    ).rows.map((x) => x.data);
  return result;
}
export async function put(
  q: PoolClient,
  uid: string,
  t: (typeof tables)[number] | "settings",
  item: Sub | Payment | Settings | { id: string; sub?: string },
) {
  if (t === "settings")
    return q.query(
      "insert into user_settings values($1,$2) on conflict(uid) do update set data=excluded.data",
      [uid, item],
    );
  if (!("id" in item)) throw Error("409");
  if ("sub" in item)
    return q.query(
      "insert into " + t + "(uid,id,sub,data) values($1,$2,$3,$4)",
      [uid, item.id, item.sub, item],
    );
  return q.query(
    "insert into " +
      t +
      " values($1,$2,$3) on conflict(uid,id) do update set data=excluded.data",
    [uid, item.id, item],
  );
}
export function changes(old: Sub | undefined, s: Sub, zone: string) {
  return (
    [
      "price",
      "state",
      "plan",
      "period",
      "currency",
      "archived",
      "next",
    ] as const
  )
    .filter((k) => old && old[k] !== s[k])
    .map((k) => ({
      id: crypto.randomUUID(),
      sub: s.id,
      date: today(zone),
      action: k,
      before: String(old![k]),
      after: String(s[k]),
    }));
}

// Called inside the revision-checked transaction, with authenticated RLS.
export async function restoreBook(q: PoolClient, uid: string, input: unknown) {
  const b = backup.parse(input);
  const keep = b.subscriptions.map((x) => x.id);
  // A concurrent FK insert holds KEY SHARE on the parent. Wait for it,
  // then read attachments in a fresh READ COMMITTED statement snapshot.
  await q.query(
    "select id from subscriptions where uid=$1 and id <> all($2::uuid[]) for update",
    [uid, keep],
  );
  if (
    (
      await q.query(
        "select 1 from attachments where uid=$1 and sub <> all($2::uuid[]) limit 1",
        [uid, keep],
      )
    ).rowCount
  )
    throw Error("409");
  for (const t of tables)
    if (t !== "subscriptions")
      await q.query("delete from " + t + " where uid=$1", [uid]);
  await q.query(
    "delete from subscriptions where uid=$1 and id <> all($2::uuid[])",
    [uid, keep],
  );
  for (const t of tables) for (const x of b[t]) await put(q, uid, t, x);
  await put(q, uid, "settings", b.settings);
}

export async function advanceRevision(
  q: PoolClient,
  uid: string,
  revision: number,
) {
  const p = (
    await q.query(
      "update profiles set revision=revision+1 where id=$1 and revision=$2 and not suspended returning revision,plan",
      [uid, revision],
    )
  ).rows[0];
  if (!p) throw Error("409");
  return p;
}
