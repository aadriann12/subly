import { useState } from "react";
import { type Context, uuid, newSub } from "@/lib/client";
import { type Rates, settings, sub, method } from "@/lib/model";
import { Field, Check } from "./ui";
import { notices } from "@/lib/insights";
export function Preferences({
  c,
  fx,
  finish,
  welcome,
}: {
  c: Context;
  fx: { rates: Rates; day: string };
  finish?: () => void;
  welcome?: () => void;
}) {
  const { b, p, t, send, preview } = c;
  const [v, set] = useState(p),
    [selected, choose] = useState<Record<string, string>>({}),
    [msg, error] = useState("");
  function field(k: keyof typeof p, label: string, opts?: string[]) {
    return (
      <Field
        key={k}
        label={t(label)}
        value={String(v[k])}
        on={(x) => set({ ...v, [k]: x })}
        options={opts?.map((x) => [x, t(x)])}
      />
    );
  }
  function check(k: keyof typeof p, label: string) {
    return (
      <Check
        label={t(label)}
        value={!!v[k]}
        on={(x) => set({ ...v, [k]: x })}
      />
    );
  }
  async function push() {
    try {
      const key = process.env.NEXT_PUBLIC_VAPID_KEY;
      if (
        !key ||
        !("PushManager" in window) ||
        !navigator.serviceWorker.controller
      )
        throw Error();
      const sub = await (
        await navigator.serviceWorker.ready
      ).pushManager.subscribe({
        userVisibleOnly: true,
        applicationServerKey: key,
      });
      if (await send({ op: "device", item: sub.toJSON() }))
        window.alert(
          t(
            "Dispositivo registrado. Activa Push y guarda.|Device registered. Enable Push and save.",
          ),
        );
    } catch {
      error(
        t(
          "Push no disponible. Revisa permisos y configuración.|Push unavailable. Check permissions and setup.",
        ),
      );
    }
  }
  return (
    <div className="stack">
      <form
        className="card"
        onSubmit={async (e) => {
          e.preventDefault();
          const data = settings.safeParse({ ...v, done: true });
          const items = Object.entries(selected).map(([name, price]) =>
            sub.safeParse({
              ...newSub(v, name),
              price,
              category: b.providers.find((x) => x.name === name)?.category,
            }),
          );
          if (!data.success || items.some((x) => !x.success))
            return error(
              t(
                "Revisa importes, zona y avisos.|Check amounts, timezone and alerts.",
              ) +
                " " +
                (!data.success ? data.error.issues[0]?.path.join(".") : ""),
            );
          if (
            await send({
              op: "settings",
              item: data.data,
              items: items.map((x) => x.data!),
            })
          )
            finish?.();
        }}
      >
        <div className="grid2">
          {field("name", "Nombre|Name")}
          {field("country", "País|Country")}
          {field("currency", "currency", ["EUR", "USD", "GBP"])}
          {field("lang", "Idioma|Language", ["es", "en"])}
          {field(
            "zone",
            "Zona horaria|Time zone",
            Intl.supportedValuesOf("timeZone").concat("UTC"),
          )}
          {field("budget", "Presupuesto mensual|Monthly budget")}
        </div>
        <div className="row">
          {check("email", "Correo|Email")}
          {check("weekly", "Resumen semanal|Weekly digest")}
          {check("monthly", "Resumen mensual|Monthly digest")}
        </div>
        {finish ? (
          <>
            <h3>
              {t(
                "Primeros servicios · mensuales desde hoy|First services · monthly from today",
              )}
            </h3>
            <div className="grid2">
              {b.providers
                .slice()
                .sort((x, y) => x.name.localeCompare(y.name))
                .filter((x) =>
                  [
                    "Netflix",
                    "Spotify",
                    "YouTube Premium",
                    "ChatGPT",
                    "Disney+",
                    "Prime Video",
                    "Claude",
                    "Apple Music",
                  ].includes(x.name),
                )
                .map((x) => (
                  <div key={x.name}>
                    <Check
                      label={x.name}
                      value={x.name in selected}
                      on={(on) => {
                        const values = { ...selected };
                        if (on) values[x.name] = "";
                        else delete values[x.name];
                        choose(values);
                      }}
                    />
                    {x.name in selected && (
                      <Field
                        required
                        label={v.currency}
                        value={selected[x.name]}
                        on={(price) => choose({ ...selected, [x.name]: price })}
                      />
                    )}
                  </div>
                ))}
            </div>
          </>
        ) : (
          <>
            <div className="grid2">
              {field("theme", "Tema|Theme", ["system", "dark", "light"])}
              {field("format", "Fecha|Date", ["local", "ISO"])}
              <Field
                label={t("Primer día|First day")}
                value={v.first}
                options={[
                  ["1", t("Lunes|Monday")],
                  ["0", t("Domingo|Sunday")],
                ]}
                on={(x) => set({ ...v, first: x as "0" | "1" })}
              />
              {field("categories", "Categorías · a,b|Categories · a,b")}
              {field("tags", "Etiquetas · a,b|Tags · a,b")}
              {field(
                "days",
                "Días antes · 0,1,3,7,15,30|Days before · 0,1,3,7,15,30",
              )}
              {field("thresholds", "Avisos %|Thresholds %")}
            </div>
            {check("push", "Push")}
            <h3>{t("Cambio · unidades por EUR|Rates · units per EUR")}</h3>
            <p>
              {fx.day
                ? "BCE / ECB · " +
                  fx.day +
                  " · USD " +
                  fx.rates.USD +
                  " · GBP " +
                  fx.rates.GBP
                : t(
                    "Sin cambio automático disponible|Automatic rates unavailable",
                  )}
            </p>
            <div className="grid3">
              {(["USD", "GBP"] as const).map((k) => (
                <Field
                  key={k}
                  label={k}
                  value={v.manual[k] || ""}
                  on={(x) =>
                    set({ ...v, manual: { ...v.manual, [k]: x || undefined } })
                  }
                />
              ))}
              <Field
                label={t(
                  "Fecha manual · vacía para BCE|Manual date · clear for ECB",
                )}
                type="date"
                value={v.rateDate}
                on={(rateDate) => set({ ...v, rateDate })}
              />
            </div>
            <h3>{t("Módulos del panel|Dashboard modules")}</h3>
            {Array.from(
              new Set<(typeof v.modules)[number]>([
                ...v.modules,
                "trend",
                "categories",
                "upcoming",
                "expensive",
                "alerts",
              ]),
            ).map((k, i) => (
              <div className="line" key={k}>
                <Check
                  label={t(k)}
                  value={v.modules.includes(k)}
                  on={(on) =>
                    set({
                      ...v,
                      modules: on
                        ? [...v.modules, k]
                        : v.modules.filter((x) => x !== k),
                    })
                  }
                />
                {i > 0 && i < v.modules.length && (
                  <button
                    type="button"
                    aria-label={t("Subir|Move up") + " " + t(k)}
                    onClick={() => {
                      const modules = [...v.modules];
                      modules.splice(i, 1);
                      modules.splice(i - 1, 0, k);
                      set({ ...v, modules });
                    }}
                  >
                    ↑
                  </button>
                )}
              </div>
            ))}
          </>
        )}
        {msg && <p role="alert">{msg}</p>}
        <div className="row">
          <button className="primary">{t("Guardar|Save")}</button>
          {finish && (
            <button
              type="button"
              onClick={async () => {
                if (await send({ op: "settings", item: { ...p, done: true } }))
                  finish();
              }}
            >
              {t("Omitir|Skip")}
            </button>
          )}
        </div>
      </form>
      {!finish && (
        <section className="card stack">
          <button onClick={welcome}>
            {t("Retomar introducción|Resume onboarding")}
          </button>
          <button onClick={() => c.go("files")}>{t("files")}</button>
          {!preview && (
            <>
              <button onClick={push}>
                {t(
                  "Registrar este dispositivo para push|Register device for push",
                )}
              </button>
              <button onClick={() => send({ op: "others" })}>
                {t("Cerrar las demás sesiones|Sign out other sessions")}
              </button>
              <button
                onClick={() => {
                  const body = prompt(
                    t(
                      "Describe la incidencia sin datos financieros|Report an issue without financial details",
                    ),
                  );
                  if (body) send({ op: "report", body });
                }}
              >
                {t("Comunicar incidencia|Report issue")}
              </button>
              <button
                className="danger"
                onClick={() => {
                  if (
                    prompt(
                      t(
                        "Se borrará tu cuenta y los grupos que administras. Escribe DELETE|Erase account and owned groups. Type DELETE",
                      ),
                    ) === "DELETE"
                  )
                    send({ op: "erase", confirm: "DELETE" });
                }}
              >
                {t("Eliminar cuenta|Delete account")}
              </button>
            </>
          )}
        </section>
      )}
    </div>
  );
}
export function Methods({ c }: { c: Context }) {
  const { b, t, send } = c;
  const fresh = () => ({
    id: uuid(),
    name: "",
    bank: "",
    type: "PayPal",
    color: "#008963",
    last: "",
    expiry: "",
  });
  const [v, set] = useState(fresh);
  return (
    <div className="stack">
      <form
        className="card"
        onSubmit={async (e) => {
          e.preventDefault();
          const x = method.safeParse(v);
          if (!x.success)
            return c.error(
              t(
                "Revisa el alias y los cuatro dígitos|Check alias and last four digits",
              ),
            );
          if (await send({ op: "method", item: x.data })) set(fresh());
        }}
      >
        <h2>{t("Solo información descriptiva|Descriptive details only")}</h2>
        <p>
          {t(
            "Nunca introduzcas números completos de tarjeta, CVV ni credenciales.|Never enter card numbers, CVV or credentials.",
          )}
        </p>
        <div className="grid2">
          {Object.entries({
            name: "Alias",
            bank: "Entidad|Bank",
            type: "Tipo|Type",
            last: "Últimos 4|Last 4",
            expiry: "Caducidad|Expiry",
            color: "Color",
          }).map(([k, label]) => (
            <Field
              key={k}
              label={t(label)}
              value={v[k as keyof typeof v]}
              type={k === "expiry" ? "month" : k === "color" ? k : "text"}
              options={
                k === "type"
                  ? [
                      "Crédito|Credit",
                      "Débito|Debit",
                      "PayPal",
                      "Apple Pay",
                      "Google Pay",
                      "Domiciliación|Direct debit",
                      "Regalo|Gift",
                      "Prepago|Prepaid",
                      "Otros|Other",
                    ].map((x) => [x, t(x)])
                  : undefined
              }
              on={(x) => set({ ...v, [k]: x })}
            />
          ))}
        </div>
        <button>{t("Guardar|Save")}</button>
      </form>
      {b.payment_methods.map((x) => (
        <article
          className="card"
          style={{ borderLeft: "6px solid " + x.color }}
          key={x.id}
        >
          <h3>
            {x.name} · {t(x.type)} · {x.last}
          </h3>
          <p>
            {b.subscriptions
              .filter((s) => s.method === x.id)
              .map((s) => s.name)
              .join(", ")}
          </p>
          <div className="row">
            <button onClick={() => set(x)}>{t("Editar|Edit")}</button>
            <button
              disabled={b.subscriptions.some((s) => s.method === x.id)}
              onClick={() =>
                confirm(t("¿Eliminar?|Delete?")) &&
                send({ op: "removeMethod", id: x.id })
              }
            >
              {t("Eliminar|Delete")}
            </button>
          </div>
        </article>
      ))}
    </div>
  );
}
export function Alerts({ c }: { c: Context }) {
  const { b, t, d, r } = c;
  const list = [
    ...new Set([
      ...b.notifications.map((x) => x.data.date + " · " + x.data.body),
      ...(!c.missing ? notices(b, d, r).map((x) => d + " · " + x.body) : []),
    ]),
  ]
    .sort()
    .reverse();
  return (
    <div className="card">
      <div className="row">
        <button onClick={() => c.go("settings")}>{t("settings")}</button>
        {!!b.notifications.length && (
          <button onClick={() => c.send({ op: "clear" })}>
            {t("Borrar historial|Clear history")}
          </button>
        )}
      </div>
      {list.length ? (
        list.map((x) => <p key={x}>{x}</p>)
      ) : (
        <p>{t("No hay avisos.|No alerts.")}</p>
      )}
    </div>
  );
}
