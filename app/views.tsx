import { useState } from "react";
import dynamic from "next/dynamic";
import { type Context, uuid, newSub } from "@/lib/client";
import {
  active,
  plus,
  month,
  sum,
  D,
  periods,
  currency,
  money as amount,
  type Sub,
  budget,
} from "@/lib/model";
import { type ScenarioRow, scenario, changeCurrency } from "@/lib/scenario";
import { events } from "@/lib/insights";
import { download, csv, ics } from "@/lib/export";
import { Field, Check } from "./ui";
import { Badge } from "./subscriptions";
import {
  ArrowRight,
  ChevronLeft,
  ChevronRight,
  Plus,
  Wallet,
  CalendarDays,
  Layers3,
  PiggyBank,
} from "lucide-react";
const Trend = dynamic(() => import("./chart"), { ssr: false });
function Tiles({ values }: { values: string[][] }) {
  return (
    <div className="tiles">
      {values.map(([k, v, detail], i) => {
        const Icon = [Wallet, CalendarDays, Layers3, PiggyBank][i % 4];
        return (
          <div className="card" key={k}>
            <small>
              <Icon />
              {k}
            </small>
            <strong>{v}</strong>
            {detail && <small>{detail}</small>}
          </div>
        );
      })}
    </div>
  );
}
function distribution(c: Context, by: (s: Sub) => string) {
  const map = new Map<string, InstanceType<typeof D>>();
  for (const s of c.b.subscriptions) {
    const key = by(s) || "—";
    map.set(key, (map.get(key) || new D(0)).plus(c.eq(s)));
  }
  return [...map.entries()]
    .sort((a, b) => b[1].cmp(a[1]))
    .map(([k, v]) => (
      <details key={k}>
        <summary>
          {k}
          <b>{c.money(v)}</b>
        </summary>
        <progress max={+c.total || 1} value={+v} />
        {c.b.subscriptions
          .filter((s) => (by(s) || "—") === k)
          .map((s) => (
            <p key={s.id}>
              {s.name} · {c.money(c.eq(s))}
            </p>
          ))}
      </details>
    ));
}
export function Dashboard({
  c,
  stats = false,
}: {
  c: Context;
  stats?: boolean;
}) {
  const {
    d,
    b,
    p,
    t,
    money,
    fmt,
    eq,
    paid,
    total,
    prev,
    pending,
    potential,
    start,
    cash,
    forecast,
  } = c;
  const [range, set] = useState("6"),
    [period, change] = useState("month");
  const list = b.subscriptions.filter((s) => active(s, d));
  const soon = events(b, d, month(d, 24))
    .filter((x) => x.type === "forecast")
    .slice(0, 5);
  const diff = prev.isZero()
    ? "—"
    : paid.minus(prev).div(prev).mul(100).toFixed(1) + "%";
  const values = [
    [
      t("Gasto mensual equivalente|Monthly equivalent"),
      money(total),
      t("year") + " · " + money(total.mul(12)),
    ],
    [
      t("Pagado este mes|Paid this month"),
      money(paid),
      diff + " · " + t("vs. mes anterior|vs. last month"),
    ],
    [
      t("Pendiente este mes|Expected this month"),
      money(pending),
      t("next") + " · " + (soon[0] ? fmt(soon[0].date) : "—"),
    ],
    [
      t("Ahorro potencial|Potential savings"),
      c.missing ? "—" : money(potential),
      t("Disponible|Remaining") +
        " · " +
        (+p.budget ? money(new D(p.budget).minus(total)) : "—"),
    ],
  ];
  const annual = period === "annual",
    first = annual ? start.slice(0, 4) + "-01-01" : start;
  const rows = Array.from({ length: +range }, (_, i) => {
    const from = month(first, (i + 1 - Number(range)) * (annual ? 12 : 1));
    return {
      key: from.slice(0, annual ? 4 : 7),
      value: cash(from, plus(month(from, annual ? 12 : 1), -1))
        .toDecimalPlaces(2)
        .toNumber(),
    };
  });
  const accumulated = cash("0001-01-01", d);
  const rangeStart = rows[0].key + (annual ? "-01-01" : "-01"),
    days = 1 + (Date.parse(d) - Date.parse(rangeStart)) / 86400000;
  const daily = cash(rangeStart, d).div(days);
  const modules: Record<string, React.ReactNode> = {
    trend: (
      <>
        <div className="line">
          <select
            aria-label={t("period")}
            value={period}
            onChange={(e) => change(e.target.value)}
          >
            <option value="month">{t("monthly")}</option>
            <option value="annual">{t("year")}</option>
          </select>
          <select
            aria-label={t("Periodos|Periods")}
            value={range}
            onChange={(e) => set(e.target.value)}
          >
            {[3, 6, 12, 24].map((x) => (
              <option key={x}>{x}</option>
            ))}
          </select>
        </div>
        {b.payments.length ? (
          <Trend rows={rows} label={t("paid") + " " + p.currency} />
        ) : (
          <p>
            {t(
              "Registra pagos confirmados desde cada servicio para ver la evolución.|Log confirmed payments on a service to see trends.",
            )}
          </p>
        )}
      </>
    ),
    categories: distribution(c, (s) => s.category),
    upcoming: soon.length
      ? soon.map((x) => (
          <button
            key={x.s.id + x.date}
            className="entry"
            onClick={() => c.edit(x.s)}
          >
            <Badge s={x.s} c={c} />
            {x.s.name}
            <small>{fmt(x.date)}</small>
            <b>{money(x.value, x.s.currency)}</b>
          </button>
        ))
      : "—",
    expensive: list
      .sort((a, b) => eq(b).cmp(eq(a)))
      .slice(0, 5)
      .map((s) => (
        <button className="entry" key={s.id} onClick={() => c.edit(s)}>
          <Badge s={s} c={c} />
          {s.name}
          <b>{money(eq(s))}</b>
        </button>
      )),
    alerts: (
      <>
        {c.tips.slice(0, 3).map((x) => (
          <p key={x.key}>
            {x.s.name} · {t(x.code)}
          </p>
        ))}
        <button onClick={() => c.go("alerts")}>
          {t("alerts")} <ArrowRight />
        </button>
      </>
    ),
  };
  const saved = sum(
    list.map((s) =>
      s.until >= d ? D.max(0, eq({ ...s, discount: "0" }).minus(eq(s))) : 0,
    ),
  );
  const projections = [3, 6, 12, 24].map((n) => ({
    months: n,
    forecast: stats ? forecast(d, plus(month(d, n), -1)).toFixed(2) : "0",
  }));
  return (
    <div className="stack">
      {!b.subscriptions.length && (
        <div className="card line">
          <h2>
            {t("Empieza con tu primer servicio|Start with your first service")}
          </h2>
          <button className="primary" onClick={() => c.edit()}>
            <Plus />
            {t("Añadir|Add")}
          </button>
        </div>
      )}
      <Tiles values={values} />
      <div className="row">
        <b>
          {t("Activas|Active")} ·{" "}
          {list.filter((s) => s.state === "active").length}
        </b>{" "}
        · {list.filter((s) => s.state === "trial").length} {t("Pruebas|Trials")}{" "}
        · {t("Coste individual mensual|Personal monthly cost")}{" "}
        {money(sum(list.map((s) => eq(s, true))))}
      </div>
      <div className="grid2">
        {(stats ? ["trend", "categories", "expensive"] : p.modules)
          .filter((k) => Object.hasOwn(modules, k))
          .map((k) => (
            <section className="card" key={k}>
              <h2>{t(k)}</h2>
              {modules[k]}
            </section>
          ))}
      </div>
      {stats && (
        <>
          <Tiles
            values={[
              [t("Acumulado neto|Net cumulative"), money(accumulated)],
              [t("Media diaria|Daily average"), money(daily)],
              [t("Media semanal|Weekly average"), money(daily.mul(7))],
              [
                t("Media por periodo|Period average"),
                money(cash(rangeStart, d).div(range)),
              ],
              [
                t("Descuento mensual vigente|Current monthly discount"),
                money(saved),
              ],
              [
                t(
                  "Canceladas · equivalente anterior|Cancelled · former equivalent",
                ),
                money(
                  sum(
                    b.subscriptions
                      .filter((s) => s.state === "cancelled")
                      .map((s) =>
                        eq({ ...s, state: "active", archived: false, end: "" }),
                      ),
                  ),
                ),
              ],
            ]}
          />
          <div className="grid2">
            <section className="card">
              <h2>{t("methods")}</h2>
              {distribution(
                c,
                (s) =>
                  b.payment_methods.find((x) => x.id === s.method)?.name || "",
              )}
            </section>
            <section className="card">
              <h2>{t("Proveedor|Provider")}</h2>
              {distribution(c, (s) => s.provider)}
            </section>
            <section className="card">
              <h2>{t("forecast")}</h2>
              {projections.map((x) => (
                <p key={x.months}>
                  {x.months} {t("meses|months")} · {money(x.forecast)}
                </p>
              ))}
            </section>
            <section className="card">
              <h2>{t("Incrementos registrados|Recorded increases")}</h2>
              {b.subscription_events
                .filter((x) => x.action === "price" && +x.after > +x.before)
                .map((x) => (
                  <p key={x.id}>
                    {fmt(x.date)} ·{" "}
                    {b.subscriptions.find((s) => s.id === x.sub)?.name} ·{" "}
                    {x.before} → {x.after}
                  </p>
                ))}
            </section>
          </div>
          <div className="row">
            <button
              onClick={() =>
                download(
                  "report.csv",
                  csv([
                    ...values.map(([key, value]) => ({ key, value })),
                    ...rows,
                    ...projections.map((x) => ({
                      key: "+" + x.months,
                      value: x.forecast,
                    })),
                  ]),
                  "text/csv",
                )
              }
            >
              CSV
            </button>
            <button onClick={() => window.print()}>
              PDF · {t("Imprimir|Print")}
            </button>
          </div>
        </>
      )}
    </div>
  );
}
export function Calendar({ c }: { c: Context }) {
  const { b, p, t, d, money, fmt, cost } = c;
  const [view, set] = useState("month"),
    [cursor, move] = useState(d),
    [cat, filter] = useState("");
  const m = cursor.slice(0, 7) + "-01",
    week = view === "week",
    year = view === "annual";
  const from = week
    ? plus(cursor, -((new Date(cursor).getUTCDay() - Number(p.first) + 7) % 7))
    : year
      ? cursor.slice(0, 4) + "-01-01"
      : m;
  const until = week ? plus(from, 7) : month(from, year ? 12 : 1);
  const items = b.subscriptions.filter((s) => !cat || s.category === cat);
  const all = [
    ...events({ ...b, subscriptions: items }, from, plus(until, -1)),
    ...b.payments.flatMap((x) => {
      const s = items.find((y) => y.id === x.sub);
      return s && x.date >= from && x.date < until
        ? [
            {
              s,
              date: x.date,
              type: x.kind,
              value: new D(x.amount),
              currency: x.currency,
            },
          ]
        : [];
    }),
  ].sort((a, b) => a.date.localeCompare(b.date));
  function total(prefix: string) {
    return money(
      sum(
        all
          .filter((x) => x.type === "forecast" && x.date.startsWith(prefix))
          .map((x) => cost(x.value, x.s.currency)),
      ),
    );
  }
  const dates = Array.from(
    { length: year ? 12 : (Date.parse(until) - Date.parse(from)) / 86400000 },
    (_, i) => (year ? month(from, i).slice(0, 7) : plus(from, i)),
  );
  const shift = (n: number) =>
    move(week ? plus(from, 7 * n) : month(from, year ? 12 * n : n));
  const price = (x: (typeof all)[number]) =>
    money(
      x.value,
      "currency" in x ? (x.currency as Sub["currency"]) : x.s.currency,
    );
  return (
    <div className="stack">
      <div className="row">
        <Field
          label={t("Vista|View")}
          value={view}
          options={["month", "week", "annual", "agenda"].map((x) => [x, t(x)])}
          on={set}
        />
        <Field
          label={t("categories")}
          value={cat}
          on={filter}
          options={["", ...c.cats].map((x) => [x, x || t("Todas|All")])}
        />
        <button
          onClick={() =>
            download(
              "subly.ics",
              ics(
                all.map((x, i) => ({
                  name: x.s.name + " · " + t(x.type) + " " + price(x),
                  date: x.date,
                  id: x.s.id + "-" + x.type + "-" + i,
                })),
              ),
              "text/calendar",
            )
          }
        >
          ICS
        </button>
      </div>
      <div className="line">
        <button aria-label={t("Anterior|Previous")} onClick={() => shift(-1)}>
          <ChevronLeft />
        </button>
        <b>
          {fmt(from)} · {t("forecast")} {total("")}
        </b>
        <button aria-label={t("Siguiente|Next")} onClick={() => shift(1)}>
          <ChevronRight />
        </button>
      </div>
      <div
        className={year ? "grid3" : view === "agenda" ? "stack" : "calendar"}
      >
        {dates.map((day, i) => {
          const rows = all.filter((x) => x.date.startsWith(day));
          if (view === "agenda" && !rows.length) return null;
          return (
            <article
              className="card"
              key={day}
              style={
                !i && !year && view !== "agenda"
                  ? {
                      gridColumnStart:
                        1 +
                        ((new Date(day).getUTCDay() + 7 - Number(p.first)) % 7),
                    }
                  : undefined
              }
            >
              {year ? (
                <button
                  onClick={() => {
                    move(day + "-01");
                    set("month");
                  }}
                >
                  {day}
                </button>
              ) : (
                <b>
                  {new Date(day).toLocaleDateString(p.lang, {
                    day: "numeric",
                    weekday: "short",
                    timeZone: "UTC",
                  })}
                </b>
              )}
              <small>{total(day)}</small>
              {!year &&
                rows.map((x, j) => (
                  <button className="event" key={j} onClick={() => c.edit(x.s)}>
                    <Badge s={x.s} c={c} />
                    {x.s.name} · {t(x.type)} {x.value.gt(0) && price(x)}
                  </button>
                ))}
            </article>
          );
        })}
      </div>
      {!all.length && (
        <p>{t("Sin eventos en este periodo.|No events in this period.")}</p>
      )}
    </div>
  );
}
export function Saving({ c }: { c: Context }) {
  const { b, p, t, d, money, tips, send, r } = c;
  const [edits, set] = useState<ScenarioRow[]>([]);
  const rateDate = p.rateDate || c.fxDay;
  const result = scenario(b.subscriptions, edits, d, p.currency, r, rateDate);
  const { before: total, after: next, diff, error, items, rows } = result;
  function change(id: string, row?: ScenarioRow) {
    set((current) => {
      if (!row) return current.filter((x) => x.draft.id !== id);
      return current.some((x) => x.draft.id === id)
        ? current.map((x) => (x.draft.id === id ? row : x))
        : [...current, row];
    });
  }
  return (
    <div className="stack">
      <h2>
        {t(
          "Simulador · sin cambios hasta confirmar|Simulator · changes require confirmation",
        )}
      </h2>
      <p>
        {t(
          "Se compara el coste recurrente mensual de las facturas completas. Los pagos únicos y prepagos no se incluyen en ese total. El precio corresponde a cada cobro. Cambiar la frecuencia conserva ese precio. La conversión de moneda incluye precio, descuento, cuota individual y oferta anual.|This compares recurring monthly costs for full invoices. One-off charges and prepayments are excluded from this total. The price is per charge. Changing frequency keeps that price. Currency conversion includes price, discount, individual share and annual offer.",
        )}{" "}
        {rateDate && "FX · " + c.fmt(rateDate)}
      </p>
      {error && (
        <p role="alert">
          {t(
            error === "conflict"
              ? "Un servicio modificado en el escenario ha cambiado o se ha eliminado. Restablece antes de continuar.|An edited service changed or was deleted. Reset before continuing."
              : error === "fx"
                ? "Falta un cambio válido. La conversión no se ha aplicado. Restablece el escenario o revisa las tasas en Configuración.|A valid exchange rate is missing. No conversion was applied. Reset or check rates in Settings."
                : "Revisa nombre, precio, descuentos, intervalo y fechas. Máximo 500 cambios por operación.|Check name, price, discounts, interval and dates. Up to 500 changes per operation.",
          )}
        </p>
      )}
      {total && next && diff && (
        <Tiles
          values={[
            [t("Actual|Current"), money(total)],
            [t("Nuevo|New"), money(next)],
            [t("Ahorro mensual|Monthly savings"), money(diff)],
            [t("year"), money(diff.mul(12))],
            ["3 " + t("años|years"), money(diff.mul(36))],
            ["5 " + t("años|years"), money(diff.mul(60))],
            [
              t("Reducción|Reduction"),
              total.gt(0) ? diff.div(total).mul(100).toFixed(1) + "%" : "—",
            ],
            [
              t("Disponible|Remaining"),
              +p.budget ? money(new D(p.budget).minus(next)) : "—",
            ],
          ]}
        />
      )}
      {rows.map((row) => {
        const { draft: s, original } = row;
        const update = (v: Partial<Sub>) =>
          change(s.id, {
            ...row,
            draft: { ...s, ...v },
            source: v.price !== undefined ? undefined : row.source,
            error: undefined,
          });
        return (
          <div key={s.id} className="card row">
            <Field
              label={t("Servicio|Service")}
              value={s.name}
              on={(name) => update({ name })}
            />
            <Field
              label={s.currency}
              value={s.price}
              on={(price) => update({ price: price.replace(",", ".") })}
            />
            <Field
              label="Plan"
              value={s.plan}
              on={(plan) => update({ plan })}
            />
            <Field
              label={t("period")}
              value={s.period}
              options={periods.map((k) => [k, t(k)])}
              on={(period) =>
                update({
                  period: period as Sub["period"],
                  interval: original?.interval ?? 1,
                  end: original?.end ?? "",
                })
              }
            />
            {["custom", "years"].includes(s.period) && (
              <Field
                type="number"
                label={
                  s.period === "years"
                    ? t("Intervalo en años|Interval in years")
                    : t("Intervalo en días|Interval in days")
                }
                value={String(s.interval || "")}
                on={(value) => update({ interval: Number(value) })}
              />
            )}
            {s.period === "prepaid" && (
              <Field
                type="date"
                label={t("Fin de prepago|Prepaid until")}
                value={s.end}
                on={(end) => update({ end })}
              />
            )}
            <Field
              label={t("currency")}
              value={s.currency}
              options={currency.options.map((k) => [k, k])}
              on={(to) =>
                change(
                  s.id,
                  changeCurrency(row, currency.parse(to), r, rateDate, d),
                )
              }
            />
            {row.source && s.currency !== row.source.currency && (
              <small>
                {row.source.price} {row.source.currency} → {s.price}{" "}
                {s.currency}
              </small>
            )}
            {original ? (
              <Check
                label={t("Cancelar|Cancel")}
                value={s.state === "cancelled"}
                on={(value) =>
                  update({ state: value ? "cancelled" : original.state })
                }
              />
            ) : (
              <button onClick={() => change(s.id)}>
                {t("Quitar alta|Remove new service")}
              </button>
            )}
          </div>
        );
      })}
      <div className="row">
        <button
          onClick={() => set([...edits, { draft: { ...newSub(p), name: "" } }])}
        >
          <Plus />
          {t("Simular alta|Simulate new service")}
        </button>
        <button onClick={() => set([])}>{t("Restablecer|Reset")}</button>
        <button
          className="primary"
          disabled={!items.length}
          onClick={async () => {
            if (
              confirm(
                t(
                  "¿Guardar solo los cambios simulados? No cancela con proveedores.|Save only scenario changes? Providers are unaffected.",
                ) +
                  " (" +
                  items.length +
                  ")",
              ) &&
              (await send({ op: "save", items }))
            )
              set([]);
          }}
        >
          {t("Aplicar cambios|Apply changes")}
        </button>
      </div>
      <h2>{t("Recomendaciones|Recommendations")}</h2>
      <p>
        {t(
          "El ahorro potencial estima el mayor ahorro mensual por servicio según tu coste individual. Para nombres repetidos se conserva al menos uno sin cambios. Compartir categoría o no indicar uso solo invita a revisar. Comprueba equivalencia y condiciones antes de cancelar. Las proyecciones suponen costes constantes.|Potential savings use the largest monthly estimate per service based on your personal cost. At least one service per repeated name stays unchanged. Shared categories and missing usage only prompt a review. Verify equivalence and terms before cancelling. Projections assume constant costs.",
        )}
      </p>
      {tips.map((x) => (
        <article key={x.key} className="card">
          <h3>
            {x.s.name} ·{" "}
            {x.amount.gt(0) ? (
              <>
                {money(x.amount)} / {t("month")} · {money(x.amount.mul(12))} /{" "}
                {t("annual")}
              </>
            ) : (
              t("Revisar sin estimación|Review without estimate")
            )}
          </h3>
          <p>
            {t(x.code)} · {x.data}
          </p>
          <div className="row">
            {["accept", "dismiss", "later"].map((action) => (
              <button
                key={action}
                onClick={async () => {
                  if (
                    (await send({
                      op: "decision",
                      item: {
                        id: uuid(),
                        key: x.key,
                        action,
                        until: action === "later" ? plus(d, 30) : "9999-12-31",
                      },
                    })) &&
                    action === "accept"
                  )
                    c.edit(x.s);
                }}
              >
                {t(action)}
              </button>
            ))}
          </div>
        </article>
      ))}
    </div>
  );
}
export function Budgets({ c }: { c: Context }) {
  const { b, t, total, money, send, d, cats } = c;
  const [v, set] = useState(b.settings),
    [category, choose] = useState(cats[0]),
    [cap, change] = useState("0");
  const history = b.budgets
    .slice()
    .sort((a, b) => b.date.localeCompare(a.date));
  function bar(label: string, x: InstanceType<typeof D>, max: string) {
    return (
      <div key={label}>
        <p>
          {label} · {money(x)} / {money(max)}
        </p>
        <progress value={+x} max={+max || 1} />
      </div>
    );
  }
  return (
    <div className="stack">
      <section className="card">
        {bar(t("monthly"), total, v.budget)}
        {bar(t("year"), total.mul(12), v.yearly)}
        {[...new Set(history.map((x) => x.category).filter(Boolean))].map((k) =>
          bar(
            k,
            sum(
              b.subscriptions
                .filter((s) => s.category === k)
                .map((s) => c.eq(s)),
            ),
            history.find((x) => x.category === k)!.amount,
          ),
        )}
      </section>
      <form
        className="card"
        onSubmit={(e) => {
          e.preventDefault();
          send({ op: "settings", item: v });
        }}
      >
        <div className="grid2">
          {(["budget", "yearly", "goal", "reduce"] as const).map((k, i) => (
            <Field
              key={k}
              label={t(
                [
                  "monthly",
                  "year",
                  "Objetivo de ahorro|Savings goal",
                  "Reducción %|Reduction %",
                ][i],
              )}
              value={v[k]}
              on={(x) => set({ ...v, [k]: x })}
            />
          ))}
        </div>
        <button
          disabled={[v.budget, v.yearly, v.goal, v.reduce].some(
            (x) => !amount.safeParse(x).success,
          )}
        >
          {t("Guardar|Save")}
        </button>
      </form>
      <div className="card row">
        <Field
          label={t("categories")}
          value={category}
          options={cats.map((x) => [x, x])}
          on={choose}
        />
        <Field label={v.currency} value={cap} on={change} />
        <button
          disabled={!amount.safeParse(cap).success}
          onClick={() =>
            send({
              op: "budget",
              item: budget.parse({
                id: uuid(),
                date: d,
                category,
                amount: cap,
              }),
            })
          }
        >
          {t("Guardar|Save")}
        </button>
      </div>
      <section className="card">
        <h2>{t("Historial de presupuestos|Budget history")}</h2>
        {history.map((x) => (
          <p key={x.id}>
            {x.date} · {x.category} · {money(x.amount)}
          </p>
        ))}
      </section>
    </div>
  );
}
