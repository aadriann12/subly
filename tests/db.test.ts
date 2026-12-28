import { test, expect } from "vitest";
import { Client } from "pg";
import { read, put, restoreBook, advanceRevision } from "./legacy-store";
import { group } from "./legacy-groups";
import { sub, initial, empty, recordPayment } from "../lib/model";
test("private ledger and group invitation, revoke and cascade", async () => {
  const host = process.env.SC_TEST_SOCKET;
  if (
    !host?.startsWith("/") &&
    !(
      host === "127.0.0.1" &&
      process.env.SC_LOCAL_DB === "1" &&
      process.env.PGPORT === "55489"
    )
  )
    throw Error("Use an isolated PostgreSQL test socket");
  const client = new Client({
    host,
    port: Number(process.env.PGPORT || 5489),
    database: "postgres",
  });
  await client.connect();
  const q = Object.assign(client, { release: () => {} });
  const a = crypto.randomUUID(),
    b = crypto.randomUUID();
  try {
    await q.query("begin;set local search_path=sc,public");
    for (const uid of [a, b])
      await q.query(
        `insert into auth.users(id,raw_app_meta_data,email) values($1,'{"provider":"google"}','test.invalid')`,
        [uid],
      );
    async function scope(uid: string) {
      await q.query("select set_config('request.jwt.claim.sub',$1,true)", [
        uid,
      ]);
      await q.query("set local role authenticated");
    }
    await scope(a);
    const item = sub.parse({
      id: crypto.randomUUID(),
      name: "Original",
      start: "2025-01-31",
      next: "2025-01-31",
      price: "12",
      currency: "EUR",
      period: "monthly",
      state: "active",
    });
    await put(q, a, "subscriptions", item);
    await put(q, a, "settings", initial);
    await put(q, a, "subscriptions", { ...item, name: "Edited" });
    expect((await read(q, a)).subscriptions[0].name).toBe("Edited");
    await scope(b);
    expect((await read(q, a)).subscriptions).toHaveLength(0);
    await q.query("reset role");
    await group(q, a, { op: "create", name: "Group" });
    const gid = (await q.query("select id from groups where uid=$1", [a]))
      .rows[0].id;
    const token = await group(q, a, { op: "invite", gid });
    await group(q, b, { op: "accept", token });
    await expect(group(q, b, { op: "accept", token })).rejects.toThrow("409");
    await expect(
      group(q, b, {
        op: "share",
        gid,
        name: "Bad",
        amount: 501,
        currency: "EUR",
      }),
    ).rejects.toThrow("403");
    await group(q, a, {
      op: "share",
      gid,
      name: "Shared",
      amount: 501,
      currency: "EUR",
    });
    await scope(b);
    const row = (await q.query("select * from shared_subscriptions")).rows[0];
    expect(row.shares[b] + row.shares[a]).toBe(501);
    expect(row).not.toHaveProperty("data");
    await q.query("reset role");
    await group(q, a, {
      op: "pay",
      gid,
      share: row.id,
      member: b,
      amount: 250,
    });
    await group(q, a, { op: "remove", gid, member: b });
    await scope(b);
    expect((await q.query("select * from contributions")).rowCount).toBe(0);
    await q.query("reset role");
    await q.query("delete from auth.users where id=$1", [a]);
    expect(
      (await q.query("select * from groups where id=$1", [gid])).rowCount,
    ).toBe(0);
  } finally {
    await client.query("rollback");
    await client.end();
  }
});

test("restore preserves attachments, rolls back failures and serializes uploads and stale writes", async () => {
  const host = process.env.SC_TEST_SOCKET;
  if (
    !host?.startsWith("/") &&
    !(
      host === "127.0.0.1" &&
      process.env.SC_LOCAL_DB === "1" &&
      process.env.PGPORT === "55489"
    )
  )
    throw Error("Use an isolated PostgreSQL test socket");
  async function connect() {
    const c = new Client({
      host,
      port: Number(process.env.PGPORT || 5489),
      database: "postgres",
    });
    await c.connect();
    return Object.assign(c, { release: () => {} });
  }
  const q = await connect(),
    other = await connect(),
    uid = crypto.randomUUID(),
    file = crypto.randomUUID();
  const day = "2025-01-01";
  const service = sub.parse({
    id: crypto.randomUUID(),
    name: "Before",
    price: "10",
    currency: "EUR",
    period: "monthly",
    state: "active",
    start: day,
    next: day,
  });
  const restored = {
    ...empty,
    subscriptions: [{ ...service, name: "After", currency: "GBP" as const }],
  };
  async function begin(c: typeof q) {
    await c.query(
      "begin;set local search_path=sc,public;set local lock_timeout='3s'",
    );
    await c.query("select set_config('request.jwt.claim.sub',$1,true)", [uid]);
  }
  async function waitForLock(c: typeof q, blockedPid: number) {
    for (let i = 0; i < 100; i++) {
      if (
        (
          await c.query(
            "select pg_backend_pid()=any(pg_blocking_pids($1)) blocked",
            [blockedPid],
          )
        ).rows[0].blocked
      )
        return;
      await new Promise((resolve) => setTimeout(resolve, 10));
    }
    throw Error("Expected concurrent lock wait");
  }
  try {
    // A committed synthetic fixture is necessary for two sessions. Remove it in finally.
    await begin(q);
    await q.query(
      "insert into auth.users(id,raw_app_meta_data,email) values($1,'{\"provider\":\"google\"}','test.invalid')",
      [uid],
    );
    await q.query("set local role authenticated");
    await put(q, uid, "subscriptions", service);
    await put(q, uid, "subscriptions", { ...service, id: crypto.randomUUID() });
    await q.query("commit");
    await begin(q);
    await begin(other);
    const pid = (await q.query("select pg_backend_pid() pid")).rows[0].pid;
    await other.query("set local role authenticated");
    await other.query(
      "insert into attachments(uid,id,sub,data) values($1,$2,$3,'{}')",
      [uid, file, service.id],
    );
    await advanceRevision(q, uid, 0);
    await q.query("set local role authenticated");
    const blocked = expect(restoreBook(q, uid, empty)).rejects.toThrow("409");
    await waitForLock(other, pid);
    await other.query("commit");
    await blocked;
    await q.query("rollback");
    await begin(other);
    await advanceRevision(other, uid, 0);
    await begin(q);
    const stale = expect(advanceRevision(q, uid, 0)).rejects.toThrow("409");
    await waitForLock(other, pid);
    await other.query("commit");
    await stale;
    await q.query("rollback");
    await begin(q);
    await advanceRevision(q, uid, 1);
    await q.query("set local role authenticated");
    const before = await read(q, uid);
    expect(before.subscriptions).toHaveLength(2);
    await q.query("savepoint attempt");
    // Valid Zod input containing NUL fails in PostgreSQL JSONB after removals.
    await expect(
      restoreBook(q, uid, {
        ...restored,
        settings: { ...initial, name: "a\u0000b" },
      }),
    ).rejects.toMatchObject({ code: "22P05" });
    await q.query("rollback to attempt");
    expect(await read(q, uid)).toEqual(before);
    const paid = recordPayment(before, {
      id: crypto.randomUUID(),
      sub: service.id,
      kind: "paid",
      due: day,
      date: day,
      amount: "10",
      currency: "EUR",
      rates: { EUR: "1" },
      category: "",
      method: "",
      provider: "",
    });
    await restoreBook(q, uid, { ...restored, payments: [paid] });
    const book = await read(q, uid);
    expect(book.subscriptions).toEqual(restored.subscriptions);
    const refund = {
      ...paid,
      kind: "refund",
      id: crypto.randomUUID(),
      amount: "6.01",
    };
    await put(q, uid, "payments", recordPayment(book, refund));
    const updated = await read(q, uid);
    expect(() =>
      recordPayment(updated, {
        ...refund,
        id: crypto.randomUUID(),
        amount: "4",
      }),
    ).toThrow("409");
    expect(updated.payments).toContainEqual(paid);
    expect(
      (await q.query("select sub from attachments where id=$1", [file])).rows,
    ).toEqual([{ sub: service.id }]);
    await q.query("reset role");
    expect(
      (
        await q.query("select path from storage_cleanup where path=$1", [
          uid + "/" + file,
        ])
      ).rowCount,
    ).toBe(0);
  } finally {
    await Promise.all([q.query("rollback"), other.query("rollback")]);
    await q.query("delete from auth.users where id=$1", [uid]);
    await q.query("delete from sc.storage_cleanup where path=$1", [
      uid + "/" + file,
    ]);
    await Promise.all([q.end(), other.end()]);
  }
});
