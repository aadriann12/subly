import { useState } from "react";
import { recurring } from "@/lib/import";
import Papa from "papaparse";
import { type Context, newSub, uuid } from "@/lib/client";
import {
  backup,
  type Backup,
  privateBook,
  backupVersion,
  restoreImpact,
  sub,
  type Sub,
  month,
} from "@/lib/model";
import { csv, download } from "@/lib/export";
import { Field, Check } from "./ui";
export default function Files({ c }: { c: Context }) {
  const { t, b, p, send } = c;
  const [rows, set] = useState<Record<string, string>[]>([]),
    [map, assign] = useState({
      name: "name",
      price: "price",
      next: "next",
      currency: "currency",
      period: "period",
    }),
    [bank, toggle] = useState(false),
    [selected, choose] = useState<number[]>([]),
    [restore, hold] = useState<Backup | null>(null),
    [error, fail] = useState("");
  const impact = restore && restoreImpact(b, restore);
  function saveBackup(name: string) {
    const current = privateBook.safeParse(b);
    if (!current.success)
      return fail(
        t(
          "No se pudo crear la copia. Descarga los datos personales para revisarlos.|Backup failed. Download personal data for review.",
        ),
      );
    const data = { version: backupVersion, ...current.data };
    const json = JSON.stringify(data);
    download(name, json, "application/json");
    if (
      !backup.safeParse(data).success ||
      new Blob([
        JSON.stringify({ op: "restore", item: data, revision: b.revision }),
      ]).size > 4000000
    )
      fail(
        t(
          "Copia descargada para revisión. No se puede restaurar directamente por inconsistencias o tamaño.|Downloaded for review. Inconsistencies or size prevent direct restoration.",
        ),
      );
  }
  const keys = Object.keys(rows[0] || {});
  async function load(file?: File) {
    set([]);
    hold(null);
    choose([]);
    fail("");
    if (!file) return;
    try {
      if (file.size > 4000000) throw Error();
      const text = await file.text();
      if (file.name.endsWith(".json")) {
        const data = JSON.parse(text);
        if (!Array.isArray(data)) {
          if (bank) throw Error();
          const parsed = backup.safeParse(data);
          if (!parsed.success) {
            const issue = parsed.error.issues[0];
            return fail(
              t(
                issue.path[0] === "version"
                  ? "Versión de copia incompatible.|Unsupported backup version."
                  : issue.message === "future"
                    ? "Hay movimientos con fecha de operación futura en la zona horaria de la copia.|Some transactions are dated in the future in the backup time zone."
                    : issue.message === "duplicate"
                      ? "Hay identificadores duplicados.|Duplicate IDs."
                      : issue.message === "orphan"
                        ? "Hay pagos o cambios sin servicio.|Payments or events reference a missing service."
                        : issue.message === "ledger"
                          ? "Revisa cobros duplicados o reembolsos sin conciliar.|Check duplicate charges or unreconciled refunds."
                          : "Copia inválida.|Invalid backup.",
              ),
            );
          }
          if (
            new Blob([
              JSON.stringify({
                op: "restore",
                item: parsed.data,
                revision: b.revision,
              }),
            ]).size > 4000000
          )
            throw Error();
          hold(parsed.data);
          return;
        }
        if (data.length > 5000 || data.some((x) => !x || typeof x !== "object"))
          throw Error();
        set(data);
      } else {
        const data = Papa.parse<Record<string, string>>(text, {
          header: true,
          skipEmptyLines: "greedy",
        });
        if (data.data.length > 5000 || data.errors.length) throw Error();
        set(data.data);
      }
    } catch {
      fail(t("Archivo inválido o mayor de 4 MB|Invalid file or over 4 MB"));
    }
  }
  const mapped = rows.map((x) => ({
    name: String(x[map.name] || "").trim(),
    price: String(x[map.price] ?? "")
      .replace(",", ".")
      .replace(bank ? /^-/ : /$^/, ""),
    date: String(x[map.next] || ""),
  }));
  const seen = new Set(b.subscriptions.map((s) => s.name.toLowerCase()));
  const matches = bank ? recurring(mapped) : [];
  const candidates = rows
    .map((x, i) => {
      const { name, price, date } = mapped[i],
        k = name.toLowerCase();
      if (bank) {
        if (!matches[i]) return null;
      }
      const next =
        bank && Number.isFinite(Date.parse(date))
          ? month(date, 1)
          : date || c.d;
      const v = sub.safeParse({
        ...newSub(p),
        ...(!bank && typeof x.auto === "boolean" ? x : {}),
        id: uuid(),
        name,
        price,
        start: bank ? date : x.start || next,
        next,
        currency: x[map.currency] || p.currency,
        period: bank ? "monthly" : x[map.period] || "monthly",
      });
      const dup = seen.has(k);
      if (v.success) seen.add(k);
      return { s: v.data, dup, name, i };
    })
    .filter((x) => x !== null);
  const valid = candidates.filter((x) => x.s && !x.dup);
  return (
    <div className="stack">
      <div className="card row">
        <button
          onClick={() =>
            download("subscriptions.csv", csv(b.subscriptions), "text/csv")
          }
        >
          CSV
        </button>
        <button onClick={() => saveBackup("backup.json")}>
          JSON · {t("Copia privada|Private backup")}
        </button>
        <button
          onClick={() =>
            download(
              "export.json",
              JSON.stringify({
                ...b,
                profiles: undefined,
                reports: undefined,
                audit_logs: undefined,
                jobs: undefined,
                providers: undefined,
                signups: undefined,
              }),
              "application/json",
            )
          }
        >
          {t("Datos personales|Personal data")}
        </button>
        <button onClick={() => c.go("stats")}>PDF</button>
      </div>
      <section className="card stack">
        <h2>{t("Importar CSV o JSON|Import CSV or JSON")}</h2>
        <p>
          {t(
            "Análisis local. Usa fechas AAAA-MM-DD. La detección bancaria busca el mismo nombre e importe con 26–33 días de diferencia.|Local processing. Use YYYY-MM-DD. Bank detection matches name and amount 26–33 days apart.",
          )}
        </p>
        <Check
          label={t("Extracto bancario CSV|Bank statement CSV")}
          value={bank}
          on={(v) => {
            toggle(v);
            choose([]);
            hold(null);
          }}
        />
        <input
          aria-label="CSV / JSON"
          type="file"
          accept=".csv,.json"
          onChange={(e) => load(e.target.files?.[0])}
        />
        {error && <p role="alert">{error}</p>}
        {restore && impact && (
          <>
            <h3>{t("Revisar restauración|Review restore")}</h3>
            <p>
              {t("Servicios nuevos|New services")} {impact.added} ·{" "}
              {t("Se actualizan|Updated")} {impact.kept} ·{" "}
              {t("Se eliminan|Removed")} {impact.removed}
            </p>
            <p>
              {t("Movimientos|Transactions")} {b.payments.length} →{" "}
              {restore.payments.length} · {t("Cambios|Events")}{" "}
              {b.subscription_events.length} →{" "}
              {restore.subscription_events.length}
            </p>
            <p>
              {t(
                "Se sustituyen también los ajustes, presupuestos, métodos de pago y decisiones de ahorro. Los archivos adjuntos permanecen en sus servicios y no forman parte del JSON.|Settings, budgets, payment methods and savings decisions will also be replaced. Attachments stay with their services and are excluded from JSON.",
              )}
            </p>
            {impact.blocked > 0 && (
              <p role="alert">
                {t(
                  "Restauración bloqueada. La copia omite servicios con archivos adjuntos. Archivos afectados|Restore blocked. This backup omits services with attachments. Affected files",
                )}{" "}
                {impact.blocked}
              </p>
            )}
            <button onClick={() => saveBackup("before-restore.json")}>
              {t("Descargar copia previa|Download current backup")}
            </button>
            <button
              disabled={impact.blocked > 0}
              onClick={async () => {
                if (
                  confirm(
                    t(
                      "¿Sustituir los datos actuales y el historial por los de la copia?|Replace current records and history with the backup?",
                    ),
                  ) &&
                  (await send({ op: "restore", item: restore }))
                )
                  hold(null);
              }}
            >
              {t("Restaurar|Restore")}
            </button>
          </>
        )}
        {!!rows.length && (
          <>
            <div className="grid3">
              {Object.entries(map).map(([k, v]) => (
                <Field
                  key={k}
                  label={t(k === "name" ? "Servicio|Service" : k)}
                  value={keys.includes(v) ? v : ""}
                  options={["", ...keys].map((x) => [x, x || "—"])}
                  on={(x) => {
                    assign({ ...map, [k]: x });
                    choose([]);
                  }}
                />
              ))}
            </div>
            <button onClick={() => choose(valid.map((x) => x.i))}>
              {t("Seleccionar válidas|Select valid")} ({valid.length})
            </button>
            {candidates.map((x) => (
              <div key={x.i}>
                {!x.s || x.dup ? (
                  <small>
                    {x.name} ·{" "}
                    {t(
                      x.dup
                        ? "Duplicada|Duplicate"
                        : "Fila inválida|Invalid row",
                    )}
                  </small>
                ) : (
                  <Check
                    label={
                      x.name +
                      " · " +
                      x.s.price +
                      " " +
                      x.s.currency +
                      " · " +
                      x.s.next
                    }
                    value={selected.includes(x.i)}
                    on={(v) =>
                      choose(
                        v
                          ? [...selected, x.i]
                          : selected.filter((i) => i !== x.i),
                      )
                    }
                  />
                )}
              </div>
            ))}
            <button
              disabled={!selected.length || selected.length > 500}
              onClick={async () => {
                if (
                  confirm(t("¿Importar selección?|Import selection?")) &&
                  (await send({
                    op: "save",
                    imported: true,
                    items: valid
                      .filter((x) => selected.includes(x.i))
                      .map((x) => x.s as Sub),
                  }))
                ) {
                  set([]);
                  choose([]);
                }
              }}
            >
              {t("Importar|Import")} ({selected.length})
            </button>
          </>
        )}
      </section>
    </div>
  );
}
