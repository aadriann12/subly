import { useState } from "react";
import { type Context } from "@/lib/client";
import { D, money, split } from "@/lib/model";
import { Field } from "./ui";
export default function Groups({ c }: { c: Context }) {
  const { t, b, send } = c;
  const [token, set] = useState(() => location.hash.split("=")[1] || ""),
    [name, change] = useState("");
  const act = (op: string, gid?: string, extra = {}) =>
    send({ op: "group", item: { op, gid, ...extra } });
  if (c.preview)
    return (
      <a className="btn" href="/auth/login">
        {t("Inicia sesión para compartir|Sign in to share")}
      </a>
    );
  return (
    <div className="stack">
      <div className="card row">
        <Field
          label={t("Nombre del grupo|Group name")}
          value={name}
          on={change}
        />
        <button
          disabled={!name}
          onClick={() => act("create", undefined, { name })}
        >
          {t("Crear grupo|Create group")}
        </button>
      </div>
      <div className="card row">
        <Field
          label={t("Enlace de invitación|Invitation link")}
          value={token}
          on={(v) => set(v.split("=").at(-1) || "")}
        />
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
      {b.groups.map((g) => {
        const owner = g.uid === b.uid,
          members = b.group_members.filter((x) => x.gid === g.id);
        function share() {
          const name = prompt(
              t(
                "Nombre visible para todo el grupo|Name visible to all members",
              ),
            ),
            v = prompt(
              t("Importe de este reparto|Amount to split") + " " + c.p.currency,
            );
          if (!name || !money.safeParse(v).success) return;
          const amount = new D(v!).mul(100).toNumber(),
            shares = split(
              amount,
              members.map((x) => x.uid),
            );
          if (
            !confirm(
              t(
                "¿Dividir a partes iguales? Cancelar para personalizar.|Split equally? Cancel to customize.",
              ),
            )
          )
            for (const x of members) {
              const input = prompt(x.name);
              if (!money.safeParse(input).success) return;
              shares[x.uid] = new D(input!).mul(100).toNumber();
            }
          if (Object.values(shares).reduce((a, b) => a + b, 0) !== amount)
            return c.error(t("La suma no coincide|Total mismatch"));
          act("share", g.id, { name, amount, shares, currency: c.p.currency });
        }
        return (
          <section className="card stack" key={g.id}>
            <h2>{g.name}</h2>
            {members.map((x) => (
              <div key={x.uid} className="row">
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
                <button onClick={share}>
                  {t("Dividir gasto|Split expense")}
                </button>
              </div>
            )}
            {b.shared_subscriptions
              .filter((x) => x.gid === g.id)
              .map((x) => (
                <article key={x.id}>
                  <h3>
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
                        {owner && (
                          <button
                            onClick={() => {
                              const v = prompt(t("Aportación|Contribution"));
                              if (money.safeParse(v).success)
                                act("pay", g.id, {
                                  member,
                                  share: x.id,
                                  amount: new D(v!).mul(100).toNumber(),
                                });
                            }}
                          >
                            {t("Registrar aportación|Record contribution")}
                          </button>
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
