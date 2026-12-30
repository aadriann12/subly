import { useState } from "react";
import { type Context } from "@/lib/client";
import { D, money, split } from "@/lib/model";
import { UsersRound, Link2, UserPlus, Split } from "lucide-react";
import { Field, Modal } from "./ui";
export default function Groups({ c }: { c: Context }) {
  const { t, b, send } = c;
  const [token, set] = useState(() => location.hash.split("=")[1] || ""),
    [name, change] = useState(""),
    [splitGroup, selectGroup] = useState("");
  const act = (op: string, gid?: string, extra = {}) =>
    send({ op: "group", item: { op, gid, ...extra } });
  const introduction = (
    <section className="card group-intro">
      <span className="avatar">
        <UsersRound />
      </span>
      <div>
        <h2>
          {t(
            "Comparte gastos con familia y amigos|Share costs with family and friends",
          )}
        </h2>
        <p>
          {t(
            "Crea un grupo, invita a tu gente y repartid los gastos. Cada persona ve solo lo que compartes con el grupo.|Create a group, invite people and split expenses. Members see only what you share with the group.",
          )}
        </p>
        <small>
          {t(
            "Las aportaciones se anotan en Subly. No se mueve dinero.|Contributions are records only. No money changes hands.",
          )}
        </small>
      </div>
    </section>
  );
  if (c.preview)
    return (
      <div className="stack">
        {introduction}
        <a className="btn primary" href="/auth/login">
          {t("Inicia sesión para compartir|Sign in to share")}
        </a>
      </div>
    );
  return (
    <div className="stack">
      {!b.groups.length && introduction}
      <div className="grid2 group-forms">
        <div className="card stack">
          <h3>
            <UserPlus />
            {t("Nuevo grupo|New group")}
          </h3>
          <Field
            label={t("Nombre del grupo|Group name")}
            value={name}
            on={change}
          />
          <button
            className="primary"
            disabled={!name.trim()}
            onClick={async () => {
              if (await act("create", undefined, { name: name.trim() }))
                change("");
            }}
          >
            {t("Crear grupo|Create group")}
          </button>
        </div>
        <div className="card stack">
          <h3>
            <Link2 />
            {t("Tengo una invitación|I have an invitation")}
          </h3>
          <Field
            label={t("Enlace de invitación|Invitation link")}
            value={token}
            on={(v) => set(v.split("=").at(-1) || "")}
          />
          <div className="row">
            {["accept", "reject"].map((op) => (
              <button
                key={op}
                disabled={!token}
                onClick={async () => {
                  if (await act(op, undefined, { token })) {
                    set("");
                    history.replaceState(null, "", "#groups");
                  }
                }}
              >
                {t(op === "reject" ? "Rechazar|Reject" : op)}
              </button>
            ))}
          </div>
        </div>
      </div>
      {splitGroup && (
        <Share c={c} gid={splitGroup} close={() => selectGroup("")} />
      )}
      {b.groups.map((g) => {
        const owner = g.uid === b.uid,
          members = b.group_members.filter((x) => x.gid === g.id);
        return (
          <section className="card stack" key={g.id}>
            <div className="line">
              <h2>{g.name}</h2>
              <small>
                <UsersRound />
                {members.length} {t("miembros|members")}
              </small>
            </div>
            {members.map((x) => (
              <div key={x.uid} className="row">
                <span className="avatar">{x.name?.[0] || "?"}</span>
                {x.name}
                {x.uid === g.uid
                  ? " · " + t("Propietario|Owner")
                  : owner && (
                      <>
                        <button
                          onClick={() =>
                            confirm(t("¿Revocar?|Revoke?")) &&
                            act("remove", g.id, { member: x.uid })
                          }
                        >
                          {t("Revocar|Revoke")}
                        </button>
                        <button
                          onClick={() => act("notify", g.id, { member: x.uid })}
                        >
                          {t("Recordar|Remind")}
                        </button>
                      </>
                    )}
              </div>
            ))}
            {owner && (
              <div className="row">
                <button onClick={() => act("invite", g.id)}>
                  {t("Invitar con enlace|Invite by link")}
                </button>
                <button className="primary" onClick={() => selectGroup(g.id)}>
                  <Split />
                  {t("Dividir gasto|Split expense")}
                </button>
              </div>
            )}
            {b.shared_subscriptions
              .filter((x) => x.gid === g.id)
              .map((x) => (
                <article key={x.id}>
                  <h3>
                    <span className="avatar">{x.name?.[0] || "?"}</span>
                    {x.name} · {c.money(new D(x.amount).div(100), x.currency)}
                  </h3>
                  {Object.entries(x.shares).map(([member, amount]) => {
                    const contributions = b.contributions.filter(
                      (y) => y.share === x.id && y.uid === member,
                    );
                    const fmt = (n: number | string) =>
                      c.money(new D(n).div(100), x.currency);
                    return (
                      <details key={member}>
                        <summary>
                          {members.find((v) => v.uid === member)?.name || "—"} ·{" "}
                          {fmt(amount)} · {t("pending")}{" "}
                          {fmt(
                            amount -
                              contributions.reduce(
                                (a, v) => a + Number(v.amount),
                                0,
                              ),
                          )}
                        </summary>
                        {contributions.map((y) => (
                          <p key={y.id}>
                            {y.created.slice(0, 10)} · {fmt(y.amount)}
                          </p>
                        ))}
                        {owner && members.some((m) => m.uid === member) && (
                          <form
                            className="contribute"
                            onSubmit={async (e) => {
                              e.preventDefault();
                              const form = e.currentTarget;
                              const value = String(
                                new FormData(form).get("amount"),
                              ).replace(",", ".");
                              if (
                                !money.safeParse(value).success ||
                                Number(value) <= 0
                              )
                                return c.error(
                                  t("Revisa el importe|Check amount"),
                                );
                              if (
                                await act("pay", g.id, {
                                  member,
                                  share: x.id,
                                  amount: new D(value).mul(100).toNumber(),
                                })
                              )
                                form.reset();
                            }}
                          >
                            <label>
                              {t("Aportación|Contribution")} · {x.currency}
                              <input
                                name="amount"
                                required
                                inputMode="decimal"
                                placeholder="0,00"
                              />
                            </label>
                            <button>
                              {t("Registrar aportación|Record contribution")}
                            </button>
                          </form>
                        )}
                      </details>
                    );
                  })}
                </article>
              ))}
            <button
              className="danger"
              onClick={() =>
                confirm(t("¿Continuar?|Continue?")) &&
                act(owner ? "delete" : "remove", g.id, { member: b.uid })
              }
            >
              {t(
                owner
                  ? "Eliminar grupo|Delete group"
                  : "Salir del grupo|Leave group",
              )}
            </button>
          </section>
        );
      })}
    </div>
  );
}

function Share({
  c,
  gid,
  close,
}: {
  c: Context;
  gid: string;
  close: () => void;
}) {
  const { t, b, p } = c;
  const members = b.group_members.filter((x) => x.gid === gid);
  const [name, label] = useState(""),
    [value, price] = useState(""),
    [custom, set] = useState<Record<string, string> | null>(null),
    [failed, fail] = useState(false);
  const cents = (v: string) =>
    money.safeParse(v).success ? new D(v).mul(100).toNumber() : -1;
  const amount = cents(value);
  const equal = split(
    Math.max(0, amount),
    members.map((x) => x.uid),
  );
  const shares = custom
    ? Object.fromEntries(
        members.map((x) => [x.uid, cents(custom[x.uid] ?? "")]),
      )
    : equal;
  const remaining = amount - Object.values(shares).reduce((a, v) => a + v, 0);
  const fmt = (v: number) => c.money(new D(v).div(100));
  return (
    <Modal title={t("Dividir gasto|Split expense")} close={close}>
      <form
        onSubmit={async (e) => {
          e.preventDefault();
          if (
            await c.send({
              op: "group",
              item: {
                op: "share",
                gid,
                name: name.trim(),
                amount,
                shares,
                currency: p.currency,
              },
            })
          )
            close();
          else fail(true);
        }}
      >
        <small>
          {t(
            "El grupo verá el nombre, el importe y el reparto.|The group will see the name, amount and shares.",
          )}
        </small>
        <Field
          label={t("Nombre del gasto|Expense name")}
          value={name}
          on={label}
          required
        />
        <Field
          label={t("Importe total|Total amount") + " · " + p.currency}
          value={value}
          on={(x) => price(x.replace(",", "."))}
          required
        />
        <div className="switcher">
          <button
            type="button"
            aria-pressed={!custom}
            onClick={() => set(null)}
          >
            {t("A partes iguales|Equally")}
          </button>
          <button
            type="button"
            aria-pressed={!!custom}
            onClick={() =>
              set(
                custom ??
                  Object.fromEntries(
                    members.map((x) => [
                      x.uid,
                      new D(equal[x.uid]).div(100).toFixed(2),
                    ]),
                  ),
              )
            }
          >
            {t("Personalizar|Customize")}
          </button>
        </div>
        {members.map((m) =>
          custom ? (
            <Field
              key={m.uid}
              label={m.name}
              value={custom[m.uid] ?? ""}
              on={(x) => set({ ...custom, [m.uid]: x.replace(",", ".") })}
            />
          ) : (
            <div key={m.uid} className="line">
              {m.name}
              <b>{fmt(equal[m.uid])}</b>
            </div>
          ),
        )}
        {custom && remaining !== 0 && (
          <small role="alert">
            {t("Diferencia|Difference")} · {fmt(remaining)}
          </small>
        )}
        {failed && (
          <p role="alert">
            {t(
              "No se pudo guardar. Revisa el reparto.|Could not save. Check the split.",
            )}
          </p>
        )}
        <button
          className="primary"
          disabled={
            !name.trim() ||
            amount <= 0 ||
            remaining !== 0 ||
            Object.values(shares).some((v) => v <= 0)
          }
        >
          {t("Guardar reparto|Save split")}
        </button>
      </form>
    </Modal>
  );
}
