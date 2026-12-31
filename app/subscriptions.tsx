import { useState } from "react";
import { type Context, newSub, uuid, allowed } from "@/lib/client";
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
import {
  Pencil,
  Copy,
  Trash2,
  Plus,
  Search,
  SlidersHorizontal,
  LayoutGrid,
  List as Rows,
  AlignJustify,
  ArrowLeftRight,
  ChevronRight,
  X,
  ArrowLeft,
} from "lucide-react";
export function Badge({ s, c }: { s: Sub; c: Context }) {
  const file = c.b.attachments
    .filter((x) => x.sub === s.id && x.data.logo)
    .at(-1);
  return (
    <Logo
      name={s.provider || s.name}
      url={file ? "/api/file?id=" + file.id : undefined}
    />
  );
}
const normalize = (v: string) =>
  v.trim().normalize("NFD").replace(/\p{M}/gu, "").toLowerCase();
const popular = [
  "Netflix",
  "Spotify",
  "YouTube Premium",
  "Apple Music",
  "Claude",
  "Google One",
  "Notion",
  "PlayStation Plus",
  "Twitch",
  "Duolingo",
  "Figma",
  "HBO Max",
  "Disney+",
  "Prime Video",
  "ChatGPT",
];
type Provider = Context["b"]["providers"][number];
function Catalog({
  c,
  choose,
}: {
  c: Context;
  choose: (provider: Provider) => void;
}) {
  const { t, b } = c;
  const [search, find] = useState(""),
    [category, filter] = useState(""),
    [count, more] = useState(12);
  const matches = b.providers.filter(
    (x) =>
      (!category || x.category === category) &&
      normalize([x.name, x.domain, x.category].join(" ")).includes(
        normalize(search),
      ),
  );
  const rank = (x: Provider) =>
    popular.includes(x.name) ? popular.indexOf(x.name) : popular.length;
  matches.sort(
    (a, b) => rank(a) - rank(b) || a.name.localeCompare(b.name, c.p.lang),
  );
  const custom = () =>
    choose({ name: search.trim(), domain: "", category: category || "Otros" });
  return (
    <div className="catalog">
      <div className="finder">
        <label className="searchbox">
          <Search />
          <input
            type="search"
            aria-label={t("Buscar plataforma|Search platforms")}
            placeholder={t("Buscar plataforma|Search platforms")}
            value={search}
            onChange={(e) => {
              find(e.target.value);
              more(12);
            }}
            onKeyDown={(e) => {
              if (e.key === "Enter" && search.trim()) {
                if (matches.length) choose(matches[0]);
                else custom();
              }
            }}
          />
        </label>
        <select
          aria-label={t("Categoría de plataforma|Platform category")}
          value={category}
          onChange={(e) => {
            filter(e.target.value);
            more(12);
          }}
        >
          <option value="">{t("Todas las categorías|All categories")}</option>
          {Array.from(new Set(b.providers.map((x) => x.category)))
            .sort()
            .map((x) => (
              <option key={x}>{x}</option>
            ))}
        </select>
      </div>
      <div className="line">
        <h3>
          {search || category
            ? t("Resultados|Results")
            : t("Plataformas populares|Popular platforms")}
        </h3>
        <button className="custom" onClick={custom}>
          <Plus />
          {t("Servicio personalizado|Custom service")}
          {search.trim() ? " · " + search.trim() : ""}
        </button>
      </div>
      <div className="provider-grid">
        {matches.slice(0, count).map((x) => (
          <button key={x.name} onClick={() => choose(x)}>
            <Logo name={x.name} />
            {x.name}
          </button>
        ))}
      </div>
      {!matches.length && (
        <p>
          {t(
            "No encontramos esa plataforma. Puedes crearla con tu propio nombre.|No matches. Use your own name instead.",
          )}
        </p>
      )}
      <div className="line catalog-foot">
        <small aria-live="polite">
          {matches.length} {t("servicios|services")}
        </small>
        {count < matches.length && (
          <button className="plain more" onClick={() => more(count + 24)}>
            {t("Ver más|Show more")} <ChevronRight />
          </button>
        )}
      </div>
    </div>
  );
}
function draft(c: Context, x: Provider): Sub {
  return {
    ...newSub(c.p),
    name: x.name,
    category: x.category,
    provider: x.domain ? x.name : "",
    url: x.domain ? "https://" + x.domain : "",
    price: "",
  };
}
export function List({ c }: { c: Context }) {
  const { t, b, money, fmt, edit, send, cats } = c;
  const [query, q] = useState(""),
    [state, st] = useState(""),
    [cat, ca] = useState(""),
    [filters, show] = useState(false),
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
          .normalize("NFD")
          .replace(/\p{M}/gu, "")
          .includes(normalize(query)),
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
  const clear = () => {
    st("");
    ca("");
    arch(false);
    q("");
    jump(0);
    mark([]);
  };
  const changed = Number(!!state) + Number(!!cat) + Number(archived);
  const categories = Array.from(
    new Set([...cats, ...b.subscriptions.map((x) => x.category)]),
  ).filter(Boolean);
  return (
    <>
      <div className="line sub-actions">
        <div>
          <h2>
            {!b.subscriptions.length
              ? t(
                  "¿Qué servicio quieres añadir?|Which service do you want to add?",
                )
              : t("Mis servicios|My services")}
          </h2>
          <small>
            {!b.subscriptions.length
              ? t(
                  "Elige una plataforma o escribe el nombre de la tuya.|Choose a platform or enter your own.",
                )
              : rows.length + " " + t("en esta vista|in this view")}
          </small>
        </div>
        <div className="row">
          {allowed(b, "files") && (
            <button onClick={() => c.go("files")}>
              <ArrowLeftRight />
              {t("files")}
            </button>
          )}
          <button className="primary" onClick={() => edit()}>
            <Plus />
            {t("Añadir suscripción|Add subscription")}
          </button>
        </div>
      </div>
      {!b.subscriptions.length ? (
        <section className="card">
          <Catalog c={c} choose={(x) => edit(draft(c, x))} />
        </section>
      ) : (
        <>
          <section className="search-tools">
            <div className="finder">
              <label className="searchbox">
                <Search />
                <input
                  type="search"
                  aria-label={t("Buscar|Search")}
                  placeholder={t(
                    "Nombre, plan o etiqueta|Search name, plan or tag",
                  )}
                  value={query}
                  onChange={(e) => {
                    q(e.target.value);
                    jump(0);
                    mark([]);
                  }}
                />
              </label>
              <button
                aria-expanded={filters}
                className={changed || filters ? "highlight" : ""}
                onClick={() => show(!filters)}
              >
                <SlidersHorizontal />
                {t("Filtros|Filters")}
                {changed ? " · " + changed : ""}
              </button>
              <select
                value={sort}
                aria-label={t("Orden|Order")}
                onChange={(e) => {
                  order(e.target.value);
                  jump(0);
                }}
              >
                <option value="name">{t("Nombre A–Z|Name A–Z")}</option>
                <option value="price">
                  {t("Mayor coste mensual|Highest monthly cost")}
                </option>
                <option value="next">{t("next")}</option>
              </select>
              <div className="switcher">
                {(
                  [
                    ["cards", LayoutGrid],
                    ["table", Rows],
                    ["compact", AlignJustify],
                  ] as const
                ).map(([k, Icon]) => (
                  <button
                    key={k}
                    aria-label={t(k)}
                    title={t(k)}
                    aria-pressed={view === k}
                    onClick={() => v(k)}
                  >
                    <Icon />
                  </button>
                ))}
              </div>
            </div>
            {filters && (
              <div className="row filter-body">
                <Field
                  label={t("state")}
                  value={state}
                  on={(x) => {
                    st(x);
                    jump(0);
                    mark([]);
                  }}
                  options={["", ...states].map((k) => [k, t(k || "Todos|All")])}
                />
                <Field
                  label={t("Categoría|Category")}
                  value={cat}
                  on={(x) => {
                    ca(x);
                    jump(0);
                    mark([]);
                  }}
                  options={["", ...categories].map((k) => [
                    k,
                    k || t("Todas|All"),
                  ])}
                />
                <Check
                  label={t("Solo archivadas|Archived only")}
                  value={archived}
                  on={(x) => {
                    arch(x);
                    jump(0);
                    mark([]);
                  }}
                />
              </div>
            )}
            {(changed > 0 || query) && (
              <div className="row applied">
                {state && (
                  <button onClick={() => st("")}>
                    {t(state)}
                    <X />
                  </button>
                )}
                {cat && (
                  <button onClick={() => ca("")}>
                    {cat}
                    <X />
                  </button>
                )}
                {archived && (
                  <button onClick={() => arch(false)}>
                    {t("archived")}
                    <X />
                  </button>
                )}
                <button className="plain" onClick={clear}>
                  {t("Limpiar todo|Clear all")}
                </button>
              </div>
            )}
          </section>
          {selected.length > 0 && (
            <div className="row">
              <b>{selected.length}</b>
              {["active", "paused", "cancelled", "archived", "delete"].map(
                (k) => (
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
                ),
              )}
            </div>
          )}
          {!rows.length && (
            <div className="empty">
              <img src="/mascot/12-buscar.png" alt="" width="90" height="90" />
              <p>
                {t("No hay servicios en esta vista.|No services in this view.")}
              </p>
              <button onClick={clear}>
                {t("Quitar filtros|Clear filters")}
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
                    schedule(s, c.d, month(c.d, 60), b.payments)[0] ||
                      s.end ||
                      "",
                  )}
                </small>
                {view !== "compact" && (
                  <div className="row">
                    <button
                      aria-label={t("Editar|Edit")}
                      onClick={() => edit(s)}
                    >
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
      )}{" "}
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
    [err, error] = useState(""),
    [picking, pick] = useState(!value);
  const old = b.subscriptions.find((x) => x.id === s.id);
  const next = old
    ? schedule(old, d, month(d, 60), b.payments)[0] || old.next
    : d;
  const [pay, update] = useState({
    due: next,
    date: d,
    amount: old ? gross(old, next).toFixed(2) : "0",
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
        inputMode={k === "price" ? "decimal" : undefined}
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
  if (picking)
    return (
      <Modal
        key="picker"
        title={t("Elige una plataforma|Choose a platform")}
        close={close}
      >
        <Catalog
          c={c}
          choose={(x) => {
            const { name, category, provider, url } = draft(c, x);
            set({
              ...s,
              name,
              category,
              provider,
              url,
              price: s.price === "0" && !s.name ? "" : s.price,
            });
            pick(false);
          }}
        />
      </Modal>
    );
  return (
    <Modal
      title={t(
        old
          ? "Editar suscripción|Edit subscription"
          : "Añadir suscripción|Add subscription",
      )}
      close={close}
    >
      <div className="line identity">
        <div className="row">
          <Badge s={s} c={c} />
          <h3>
            {s.provider || s.name || t("Servicio personalizado|Custom service")}
          </h3>
        </div>
        {!old && (
          <button
            className="plain"
            onClick={() => {
              pick(true);
              error("");
            }}
          >
            <ArrowLeft />
            {t("Cambiar plataforma|Change platform")}
          </button>
        )}
      </div>
      <form
        className="editor"
        onSubmit={async (e) => {
          e.preventDefault();
          const v = sub.safeParse({ ...s, price: s.price.replace(",", ".") });
          if (!v.success && v.error.issues[0]?.path[0] === "price")
            return error(
              t(
                "Revisa el precio. Usa un importe positivo o cero y hasta dos decimales.|Check the price. Use zero or more with up to two decimals.",
              ),
            );
          if (!v.success && s.next < s.start)
            return error(
              t(
                "El próximo cobro debe ser posterior o igual al inicio.|Next charge must be on or after the start.",
              ),
            );
          if (
            !v.success &&
            ((s.state === "trial" && !s.trial) ||
              (s.state === "ending" && !s.end) ||
              (s.period === "prepaid" && !s.end))
          )
            return error(
              t(
                "Indica la fecha de fin en Fechas y avisos.|Enter the end date under Dates and reminders.",
              ),
            );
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
          {field("next", "next", undefined, "date")}
          {s.period === "prepaid" && field("end", "Fin|End", undefined, "date")}
        </div>
        <details>
          <summary>
            {t("Fechas, estado y avisos|Dates, status and reminders")}
          </summary>
          <div className="grid2">
            {field("state", "state", states)}
            {field("start", "Inicio|Start", undefined, "date")}
            {s.period !== "prepaid" &&
              field("end", "Fin|End", undefined, "date")}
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
        </details>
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
        <div className="row editor-foot">
          <button type="button" onClick={close}>
            {t("Cancelar|Cancel")}
          </button>
          <button className="primary">{t("Guardar|Save")}</button>
        </div>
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
