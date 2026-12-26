import type { Context } from "@/lib/client";
export default function Admin({ c }: { c: Context }) {
  const { t, b, send } = c;
  if (!b.admin) return null;
  const manage = (action: string, data: object) =>
    send({ op: "manage", action, ...data });
  return (
    <div className="stack">
      <section className="card">
        <h2>{t("Resumen agregado|Aggregated overview")}</h2>
        {Object.entries(b.stats).map(([k, v]) => (
          <p key={k}>
            {k} · {v}
          </p>
        ))}
        <pre>{JSON.stringify(b.signups, null, 2)}</pre>
      </section>
      <section className="card">
        <h2>{t("Acceso|Access")}</h2>
        {b.profiles.map((x) => (
          <div key={x.id} className="line">
            {x.email}
            <button
              disabled={x.id === b.uid}
              onClick={() =>
                confirm(t("¿Continuar?|Continue?")) &&
                manage("suspend", { id: x.id, value: !x.suspended })
              }
            >
              {t(x.suspended ? "Reactivar|Enable" : "Suspender|Suspend")}
            </button>
          </div>
        ))}
      </section>
      <section className="card">
        <h2>{t("Incidencias|Reports")}</h2>
        {b.reports.map((x) => (
          <p key={x.id}>
            {x.body}{" "}
            <button
              disabled={x.resolved}
              onClick={() => manage("resolve", { id: x.id })}
            >
              {t("Resolver|Resolve")}
            </button>
          </p>
        ))}
      </section>
      <div className="row">
        <button
          onClick={() =>
            manage("provider", {
              name: prompt("Name"),
              domain: prompt("Domain"),
              category: prompt("Category"),
            })
          }
        >
          {t("Guardar proveedor|Save provider")}
        </button>
        <button
          onClick={() => manage("category", { name: prompt("Category") })}
        >
          {t("Nueva categoría|New category")}
        </button>
      </div>
      <section className="card">
        <h2>{t("Módulos|Modules")}</h2>
        {["stats", "groups", "saving", "files"].map((name) => {
          const on = !b.feature_flags.some(
            (x) => x.name === name && !x.enabled,
          );
          return (
            <button
              key={name}
              onClick={() => manage("flag", { name, value: !on })}
            >
              {t(name)} · {on ? "ON" : "OFF"}
            </button>
          );
        })}
      </section>
      {[b.jobs, b.audit_logs].map((x, i) => (
        <details key={i}>
          <summary>{i ? "Audit" : "Cron"}</summary>
          <pre>{JSON.stringify(x, null, 2)}</pre>
        </details>
      ))}
    </div>
  );
}
