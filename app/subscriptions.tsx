import { useState } from "react";
import { type Context, newSub, uuid } from "@/lib/client";
import {
  type Sub,
  sub,
  periods,
  states,
  payment,
  refundable,
  validRefund,
  gross,
  schedule,
  month,
} from "@/lib/model";
import { Modal, Check, Field, Logo } from "./ui";
import { Pencil, Copy, Trash2, Plus } from "lucide-react";
export function Badge({ s, c }: { s: Sub; c: Context }) {
  const file = c.b.attachments
    .filter((x) => x.sub === s.id && x.data.logo)
    .at(-1);
  return (
    <Logo name={s.name} url={file ? "/api/file?id=" + file.id : undefined} />
  );
}
export function List({ c }: { c: Context }) {
  const { t, b, money, fmt, edit, send, cats } = c;
  const [query, q] = useState(""),
    [state, st] = useState(""),
    [cat, ca] = useState(""),
    [view, v] = useState("cards"),
    [sort, order] = useState("name"),
    [archived, arch] = useState(false),
    [page, jump] = useState(0),
    [ids, mark] = useState<string[]>([]);
  const rows = b.subscriptions
    .filter(
      (s) =>
        s.archived === archived &&
        (!state || s.state === state) &&
        (!cat || s.category === cat) &&
        [s.name, s.tags, s.provider, s.plan]
          .join(" ")
          .toLowerCase()
          .includes(query.toLowerCase()),
    )
    .sort((a, b) =>
      sort === "price"
        ? c.eq(b).cmp(c.eq(a))
        : sort === "next"
          ? a.next.localeCompare(b.next)
          : a.name.localeCompare(b.name),
    );
  const selected = rows.filter((x) => ids.includes(x.id));
  const limit = Math.max(0, Math.ceil(rows.length / 12) - 1),
    n = Math.min(page, limit);
  return (
    <>
      <div className="row filters">
        <input
          type="search"
          aria-label={t("Buscar|Search")}
          placeholder={t(
            "Buscar servicios o etiquetas|Search services or tags",
          )}
          value={query}
          onChange={(e) => {
            q(e.target.value);
            jump(0);
          }}
        />
        {[
          [state, st, ["", ...states], "state"],
          [cat, ca, ["", ...cats], "categories"],
          [sort, order, ["name", "price", "next"], "Orden|Order"],
          [view, v, ["cards", "table", "compact"], "Vista|View"],
        ].map(([value, on, opts, label]) => (
          <Field
            key={String(label)}
            label={t(String(label))}
            value={String(value)}
            on={on as typeof st}
            options={(opts as string[]).map((x) => [
              x,
              t(x === "name" ? "Nombre|Name" : x || "Todas|All"),
            ])}
          />
        ))}
        <Check label={t("archived")} value={archived} on={arch} />
      </div>
      {selected.length > 0 && (
        <div className="row">
          <b>{selected.length}</b>
          {["active", "paused", "cancelled", "archived", "delete"].map((k) => (
            <button
              key={k}
              onClick={async () => {
                if (
                  confirm(
                    t(
                      "¿Aplicar a la selección? Solo cambia Subly.|Apply to selection? Only changes Subly.",
                    ),
                  ) &&
                  (await send(
                    k === "delete"
                      ? { op: k, ids: selected.map((x) => x.id) }
                      : {
                          op: "save",
                          items: selected.map((s) =>
                            k === "archived"
                              ? { ...s, archived: !s.archived }
                              : { ...s, state: k as Sub["state"] },
                          ),
                        },
                  ))
                )
                  mark([]);
              }}
            >
              {t(
                k === "delete"
                  ? "Eliminar|Delete"
                  : k === "archived" && archived
                    ? "Recuperar|Restore"
                    : k,
              )}
            </button>
          ))}
        </div>
      )}
      {!rows.length && (
        <div className="empty">
          <p>
            {t("No hay servicios en esta vista.|No services in this view.")}
          </p>
          <button className="primary" onClick={() => edit()}>
            <Plus />
            {t("Añadir suscripción|Add subscription")}
          </button>
        </div>
      )}
      <div className={view}>
        {rows.slice(n * 12, n * 12 + 12).map((s) => (
          <article key={s.id} className="card service">
            <div className="line">
              <button className="plain" onClick={() => edit(s)}>
                <Badge s={s} c={c} />
                {s.name}
              </button>
              <input
                type="checkbox"
                aria-label={s.name}
                checked={ids.includes(s.id)}
                onChange={(e) =>
                  mark(
                    e.target.checked
                      ? [...ids, s.id]
                      : ids.filter((x) => x !== s.id),
                  )
                }
              />
            </div>
            <div>
              <b>{money(s.price, s.currency)}</b> · {t(s.period)}
            </div>
            <small>
              {t(s.state)} ·{" "}
              {fmt(
                schedule(s, c.d, month(c.d, 60), b.payments)[0] || s.end || "",
              )}
            </small>
            {view !== "compact" && (
              <div className="row">
                <button aria-label={t("Editar|Edit")} onClick={() => edit(s)}>
                  <Pencil />
                </button>
                <button
                  aria-label={t("Duplicar|Duplicate")}
                  onClick={() => edit({ ...s, id: uuid() })}
                >
                  <Copy />
                </button>
                <button
                  aria-label={t("Eliminar|Delete")}
                  onClick={() =>
                    confirm(
                      t(
                        "¿Eliminar el servicio y su historial?|Delete service and history?",
                      ),
                    ) && send({ op: "delete", ids: [s.id] })
                  }
                >
                  <Trash2 />
                </button>
              </div>
            )}
          </article>
        ))}
      </div>
      {limit > 0 && (
        <div className="row">
          <button disabled={!n} onClick={() => jump(n - 1)}>
            ←
          </button>
          {n + 1}/{limit + 1}
          <button disabled={n === limit} onClick={() => jump(n + 1)}>
            →
          </button>
        </div>
      )}
    </>
  );
}
export function Editor({
  c,
  value,
  close,
  message,
}: {
  c: Context;
  value?: Sub;
  close: () => void;
  message: string;
}) {
  const { p, b, d, t, fmt, money, send } = c;
  const [s, set] = useState<Sub>(() => value || { ...newSub(p), name: "" }),
    [err, error] = useState("");
  const old = b.subscriptions.find((x) => x.id === s.id);
  const next = schedule(old || s, d, month(d, 60), b.payments)[0] || s.next;
  const [pay, update] = useState({
    due: next,
    date: d,
    amount: gross(old || s, next).toFixed(2),
    kind: "paid",
  });
  const refund = pay.kind === "refund";
  const choices = old ? refundable(b.payments, old.id) : [];
  const selectedCharge = refund
    ? choices?.find((x) => x.charge.due === pay.due)
    : undefined;
  const paymentCurrency =
    selectedCharge?.charge.currency ?? old?.currency ?? s.currency;
  function editPayment(k: string, value: string) {
    error("");
    if ((k === "kind" && value === "refund") || (refund && k === "due")) {
      const match =
        k === "due"
          ? choices?.find((x) => x.charge.due === value)
          : choices?.[0];
      update({
        ...pay,
        kind: "refund",
        due: match?.charge.due ?? "",
        amount: match?.remaining.toFixed(2) ?? "",
      });
    } else if (k === "kind" && refund && old) {
      update({
        ...pay,
        kind: value,
        due: next,
        amount: gross(old, next).toFixed(2),
      });
    } else update({ ...pay, [k]: value });
  }
  function field(
    k: keyof Sub,
    label: string = k,
    opts?: readonly string[],
    type = "text",
    list?: string,
  ) {
    return (
      <Field
        key={k}
        label={t(label)}
        type={type}
        list={list}
        value={String(s[k])}
        required={["name", "price", "start", "next"].includes(k)}
        options={opts?.map((x) => [x, t(x)])}
        on={(v) => {
          const match =
            k === "name"
              ? b.providers.find(
                  (x) => x.name.toLowerCase() === v.toLowerCase(),
                )
              : null;
          set({
            ...s,
            [k]: v,
            ...(match
              ? {
                  category: match.category,
                  provider: match.name,
                  url: "https://" + match.domain,
                }
              : {}),
          });
        }}
      />
    );
  }
  async function file(f?: File, logo = false, key: string = uuid()) {
    if (f && f.size > 2097152) return error("Máx. 2 MB");
    const res = await fetch(
      "/api/file?id=" + key + "&sub=" + s.id + (logo ? "&logo" : ""),
      { method: f ? "POST" : "DELETE", body: f },
    );
    if (!res.ok) return error(t("Archivo rechazado|File rejected"));
    await c.reload();
  }
  return (
    <Modal
      title={t(
        old
          ? "Editar suscripción|Edit subscription"
          : "Añadir suscripción|Add subscription",
      )}
      close={close}
    >
      <form
        onSubmit={async (e) => {
          e.preventDefault();
          const v = sub.safeParse({ ...s, price: s.price.replace(",", ".") });
          if (!v.success)
            return error(
              t(
                "Revisa fechas, importes y campos obligatorios. Usa punto decimal.|Check dates, amounts and required fields. Use decimal points.",
              ) +
                " " +
                v.error.issues[0]?.path.join("."),
            );
          if (
            old &&
            s.state !== old.state &&
            !confirm(
              t(
                "Solo se actualizará Subly. ¿Continuar?|Only Subly will change. Continue?",
              ),
            )
          )
            return;
          if (await send({ op: "save", items: [v.data] })) close();
        }}
      >
        <datalist id="names">
          {b.providers.map((x) => (
            <option key={x.name}>{x.name}</option>
          ))}
        </datalist>
        <datalist id="cats">
          {c.cats.map((x) => (
            <option key={x}>{x}</option>
          ))}
        </datalist>
        <datalist id="tags">
          {p.tags.split(",").map((x, i) => (
            <option key={i}>{x}</option>
          ))}
        </datalist>
        <div className="grid2">
          {field("name", "Servicio|Service", undefined, "text", "names")}
          {field("category", "Categoría|Category", undefined, "text", "cats")}
          {field("price")}
          {field("currency", "currency", ["EUR", "USD", "GBP"])}
          {field("period", "period", periods)}
          {["years", "custom"].includes(s.period) &&
            field("interval", "N", undefined, "number")}
          {field("state", "state", states)}
          {field("start", "Inicio|Start", undefined, "date")}
          {field("next", "next", undefined, "date")}
          {field("end", "Fin|End", undefined, "date")}
          {field("trial", "Fin de prueba|Trial ends", undefined, "date")}
          {field("deadline", "deadline", undefined, "date")}
          {field(
            "days",
            "Avisos · días antes (0,1,3,7,15,30)|Alerts · days before (0,1,3,7,15,30)",
          )}
          <Field
            label={t("Método de pago|Payment method")}
            value={s.method}
            on={(method) => set({ ...s, method })}
            options={[
              ["", "—"],
              ...b.payment_methods.map(
                (x) => [x.id, x.name] as [string, string],
              ),
            ]}
          />
          {field("usage", "Uso declarado|Reported usage", [
            "unknown",
            "low",
            "medium",
            "high",
          ])}
        </div>
        <div className="row">
          <Check
            label={t("Renovación automática|Auto-renew")}
            value={s.auto}
            on={(auto) => set({ ...s, auto })}
          />
          <Check
            label={t("archived")}
            value={s.archived}
            on={(archived) => set({ ...s, archived })}
          />
        </div>
        <details>
          <summary>
            {t("Plan, impuestos y más detalles|Plan, tax and details")}
          </summary>
          <div className="grid2">
            {field("plan")}
            {field("provider", "Proveedor|Provider")}
            {field("description", "Descripción|Description")}
            {field("account", "Correo asociado|Associated email")}
            {field("url", "URL", undefined, "url")}
            {field("tax", "Impuestos %|Tax %")}
            {field("discount")}
            {field(
              "until",
              "Descuento hasta|Discount through",
              undefined,
              "date",
            )}
            {field(
              "annual",
              "Oferta anual final verificada|Verified annual quote",
            )}
            {field("people", "Compartida con|Shared with")}
            {field(
              "individual",
              "Mi parte antes de impuestos|My pre-tax share",
            )}
            {field("rating", "Valoración 0–5|Rating 0–5", undefined, "number")}
            {field("tags", "Etiquetas|Tags", undefined, "text", "tags")}
            {field("notes", "Notas|Notes")}
            <Check
              label={t(
                "El proveedor permite compartir|Provider allows sharing",
              )}
              value={s.shareable}
              on={(shareable) => set({ ...s, shareable })}
            />
          </div>
          {old?.url && (
            <a href={old.url} rel="noreferrer" target="_blank">
              {t("Gestionar con proveedor|Manage with provider")}
            </a>
          )}
        </details>
        <button className="primary">{t("Guardar|Save")}</button>
      </form>
      {(err || message) && <p role="alert">{err || message}</p>}
      {old && (
        <>
          <details>
            <summary>{t("Registrar un pago|Record payment")}</summary>
            <form
              onSubmit={async (e) => {
                e.preventDefault();
                if (
                  refund &&
                  (!selectedCharge || pay.date < selectedCharge.charge.date)
                )
                  return error(
                    t(
                      "La devolución no puede ser anterior al cobro.|Refund date cannot precede the charge.",
                    ),
                  );
                let rates = c.r,
                  rateDate = p.rateDate || c.fxDay;
                if (!p.rateDate && !c.preview && pay.date < d) {
                  try {
                    const response = await fetch(
                      "/api/fx?date=" + encodeURIComponent(pay.date),
                    );
                    if (!response.ok) throw Error();
                    const history = await response.json();
                    rates = history.rates;
                    rateDate = history.day;
                  } catch {
                    return error(
                      t(
                        "No se pudo consultar el cambio histórico|Historical rate unavailable",
                      ),
                    );
                  }
                }
                const v = payment.safeParse({
                  ...pay,
                  id: uuid(),
                  sub: old.id,
                  currency: paymentCurrency,
                  provider: old.provider,
                  category: old.category,
                  method: old.method,
                  rates,
                  rateDate,
                });
                if (
                  !v.success ||
                  pay.date > d ||
                  (paymentCurrency !== p.currency &&
                    (!rates[paymentCurrency] ||
                      !rates[p.currency] ||
                      !rateDate ||
                      rateDate > pay.date))
                )
                  return error(
                    t(
                      "Revisa fecha e importe. Si falta el cambio histórico, introdúcelo en Configuración.|Check date and amount. Enter missing historical rates in Settings.",
                    ),
                  );
                if (selectedCharge && !validRefund(selectedCharge, v.data))
                  return error(
                    t(
                      "El reembolso debe ser positivo y no superar el saldo.|Refund must be positive and within the remaining balance.",
                    ),
                  );
                if (await send({ op: "payment", item: v.data })) close();
              }}
            >
              <div className="grid2">
                {Object.entries(pay).map(([k, v]) => (
                  <Field
                    key={k}
                    required
                    label={t(
                      (
                        {
                          date: "Fecha|Date",
                          due: refund
                            ? "Cobro confirmado|Confirmed charge"
                            : "Cobro asociado|Due date",
                          amount: paymentCurrency,
                          kind: "Tipo|Type",
                        } as Record<string, string>
                      )[k],
                    )}
                    value={v}
                    on={(x) => editPayment(k, x)}
                    type={["date", "due"].includes(k) ? "date" : "text"}
                    options={
                      k === "due" && refund
                        ? choices?.length
                          ? choices.map(({ charge }) => [
                              charge.due,
                              fmt(charge.due) +
                                " · " +
                                money(charge.amount, charge.currency),
                            ])
                          : [["", "—"]]
                        : k === "kind"
                          ? ["paid", "refund", "failed", "discount"].map(
                              (x) => [x, t(x)],
                            )
                          : undefined
                    }
                  />
                ))}
              </div>
              {refund && (
                <p role="status">
                  {selectedCharge ? (
                    <>
                      {t("Fecha del cobro|Charge date")}{" "}
                      {fmt(selectedCharge.charge.date)} ·{" "}
                      {t("Saldo reembolsable|Refundable balance")}{" "}
                      {money(selectedCharge.remaining, paymentCurrency)}
                    </>
                  ) : !choices ? (
                    t(
                      "Revisa los reembolsos anteriores antes de continuar.|Review previous refunds before continuing.",
                    )
                  ) : (
                    t(
                      "No hay cobros confirmados con saldo.|No confirmed charges with a remaining balance.",
                    )
                  )}
                </p>
              )}
              <button disabled={refund && !selectedCharge}>
                {t("Registrar|Record")}
              </button>
            </form>
          </details>
          <details>
            <summary>
              {t("Historial y próximos pagos|History and upcoming")}
            </summary>
            {b.payments
              .filter((x) => x.sub === s.id)
              .map((x) => (
                <p key={x.id}>
                  {fmt(x.date)} · {t(x.kind)} · {money(x.amount, x.currency)} ·
                  FX {x.rateDate}
                </p>
              ))}
            {b.subscription_events
              .filter((x) => x.sub === s.id)
              .map((x) => (
                <p key={x.id}>
                  {fmt(x.date)} · {t(x.action)} · {x.before} → {x.after}
                </p>
              ))}
            {schedule(old, d, month(d, 24), b.payments)
              .slice(0, 12)
              .map((x) => (
                <p key={x}>
                  {fmt(x)} · {t("forecast")} ·{" "}
                  {money(gross(old, x), old.currency)}
                </p>
              ))}
          </details>
          {!c.preview && (
            <details>
              <summary>
                {t("Logotipo y justificantes|Logo and receipts")}
              </summary>
              {[true, false].map((logo) => (
                <label key={String(logo)}>
                  {logo ? "Logo" : "PDF / PNG / JPG"}
                  <input
                    type="file"
                    accept={
                      logo
                        ? "image/png,image/jpeg"
                        : "image/png,image/jpeg,application/pdf"
                    }
                    onChange={(e) => file(e.target.files?.[0], logo)}
                  />
                </label>
              ))}
              {b.attachments
                .filter((x) => x.sub === s.id)
                .map((x) => (
                  <div key={x.id} className="line">
                    <a href={"/api/file?id=" + x.id}>
                      {x.data.logo ? "Logo" : x.data.contentType}
                    </a>
                    <button
                      onClick={() =>
                        confirm(t("¿Eliminar?|Delete?")) &&
                        file(undefined, false, x.id)
                      }
                    >
                      <Trash2 />
                    </button>
                  </div>
                ))}
            </details>
          )}
        </>
      )}
    </Modal>
  );
}
