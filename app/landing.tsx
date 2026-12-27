"use client";
import { useState } from "react";
import {
  ArrowRight,
  Plus,
  ChevronDown,
  ChartSpline,
  CalendarDays,
  Wallet,
  LayoutDashboard,
  Layers3,
  Trash2,
  Play,
  Menu,
} from "lucide-react";
import { Brand, Logo, Install } from "./ui";
import { translate } from "@/lib/i18n";
import { D, sum } from "@/lib/model";
import catalog from "@/lib/catalog.json";
export default function Landing({ failed }: { failed: boolean }) {
  const [en, lang] = useState(false),
    [menu, toggle] = useState(false),
    t = translate(en ? "en" : "es");
  const [rows, set] = useState([{ name: "", price: "", annual: false }]);
  const total = sum(
    rows.map((x) => new D(x.price || 0).div(x.annual ? 12 : 1)),
  );
  const links = [
    "Funciones|Features",
    "Cómo funciona|How it works",
    "Calculadora|Calculator",
    "Preguntas frecuentes|FAQ",
  ];
  const preview = "/preview" + (en ? "?lang=en" : "");
  return (
    <div className="landing" lang={en ? "en" : "es"}>
      <Install />
      <header>
        <div className="wrap line">
          <Brand />
          <nav className={menu ? "open" : ""}>
            {links.map((x, i) => (
              <a key={i} href={"#s" + i} onClick={() => toggle(false)}>
                {t(x)}
              </a>
            ))}
          </nav>
          <div className="row">
            <button className="plain" onClick={() => lang(!en)}>
              {en ? "ES" : "EN"}
            </button>
            <a
              className="btn primary"
              href={en ? "/auth/login?lang=en" : "/auth/login"}
            >
              {t("Iniciar sesión|Sign in")} <ArrowRight />
            </a>
            <button
              aria-label="Menu"
              className="burger"
              onClick={() => toggle(!menu)}
            >
              <Menu />
            </button>
          </div>
        </div>
      </header>
      <main>
        <div className="sky">
          <section className="hero wrap">
            {[
              "Spotify",
              "Netflix",
              "Notion",
              "YouTube Premium",
              "Figma",
              "Dropbox",
            ].map((x, i) => (
              <div key={x} className={"float f" + i}>
                <Logo name={x} />
              </div>
            ))}
            <div className="badge">
              <span />
              {t("Gestor de suscripciones|Subscription manager")}
            </div>
            <h1>
              {t("Tus suscripciones,|Your subscriptions,")}
              <br />
              <em>{t("bajo control.|under control.")}</em>
            </h1>
            <p>
              {t(
                "Descubre cuánto gastas, anticipa tus próximos cobros y encuentra nuevas formas de ahorrar.|See what you spend, plan for upcoming charges and find new ways to save.",
              )}
            </p>
            <div className="actions">
              <a
                href={en ? "/auth/login?lang=en" : "/auth/login"}
                className="btn primary"
              >
                <ArrowRight />
                {t("Entrar con correo|Sign in with email")}
              </a>
              <a href={preview} className="btn">
                <Play size={16} />
                {t("Probar el panel|Try dashboard")}
              </a>
            </div>
            {failed && (
              <p role="alert">
                {t("Vuelve a iniciar sesión.|Please sign in again.")}
              </p>
            )}
          </section>
          <div className="sample wrap" id="s2">
            <aside>
              <Brand />
              {[
                LayoutDashboard,
                Layers3,
                CalendarDays,
                ChartSpline,
                Wallet,
              ].map((Icon, i) => (
                <a
                  href={
                    preview +
                    "#" +
                    ["home", "subs", "calendar", "stats", "saving"][i]
                  }
                  key={i}
                >
                  <Icon />
                  {t(["home", "subs", "calendar", "stats", "saving"][i])}
                </a>
              ))}
            </aside>
            <div className="calc">
              <div className="line">
                <h2>{t("Calculadora de gastos|Spending calculator")}</h2>
                <a href={preview} className="btn primary">
                  {t("Abrir panel|Open dashboard")} <ArrowRight />
                </a>
              </div>
              <div className="grid3">
                {[
                  t("Gasto mensual|Monthly total"),
                  t("Gasto anual|Annual total"),
                  t("subs"),
                ].map((x, i) => (
                  <div className="card" key={x}>
                    <small>{x}</small>
                    <strong>
                      {i === 2
                        ? rows.filter((v) => v.price).length
                        : total
                            .times(i ? 12 : 1)
                            .toNumber()
                            .toLocaleString(en ? "en" : "es", {
                              style: "currency",
                              currency: "EUR",
                            })}
                    </strong>
                  </div>
                ))}
              </div>
              <datalist id="catalog">
                {catalog.map((x) => (
                  <option key={x.name}>{x.name}</option>
                ))}
              </datalist>
              {rows.map((x, i) => (
                <div className="row calculator" key={i}>
                  <Logo name={x.name || "€"} />
                  <input
                    aria-label={t("Servicio|Service")}
                    placeholder={t("Nombre del servicio|Service name")}
                    list="catalog"
                    value={x.name}
                    onChange={(e) =>
                      set(
                        rows.map((v) =>
                          v === x ? { ...v, name: e.target.value } : v,
                        ),
                      )
                    }
                  />
                  <input
                    type="number"
                    step=".01"
                    min="0"
                    aria-label="EUR"
                    placeholder="0,00 €"
                    value={x.price}
                    onChange={(e) => {
                      if (/^\d{0,8}(\.\d{0,2})?$/.test(e.target.value))
                        set(
                          rows.map((v) =>
                            v === x ? { ...v, price: e.target.value } : v,
                          ),
                        );
                    }}
                  />
                  <select
                    aria-label={t("period")}
                    value={+x.annual}
                    onChange={(e) =>
                      set(
                        rows.map((v) =>
                          v === x ? { ...v, annual: !!+e.target.value } : v,
                        ),
                      )
                    }
                  >
                    <option value="0">{t("monthly")}</option>
                    <option value="1">{t("year")}</option>
                  </select>
                  <button
                    aria-label={t("Eliminar|Delete")}
                    onClick={() => set(rows.filter((v) => v !== x))}
                  >
                    <Trash2 />
                  </button>
                </div>
              ))}
              <button
                onClick={() =>
                  set([...rows, { name: "", price: "", annual: false }])
                }
              >
                <Plus />
                {t("Añadir servicio|Add service")}
              </button>
            </div>
          </div>
        </div>
        <section className="wrap section" id="s0">
          <h2>
            {t(
              "Todo lo que pagas, en un solo lugar.|Every recurring expense in one place.",
            )}
          </h2>
          <div className="grid3">
            {[CalendarDays, ChartSpline, Wallet].map((Icon, i) => (
              <article key={i}>
                <Icon />
                <h3>
                  {t(
                    [
                      "Anticipa los cobros|Plan ahead",
                      "Conoce tus gastos|Know your spending",
                      "Simula el ahorro|Simulate savings",
                    ][i],
                  )}
                </h3>
                <p>
                  {t(
                    [
                      "Consulta el calendario y recibe avisos antes de renovar.|Check your calendar and get renewal alerts.",
                      "Separa lo pagado del coste mensual equivalente.|Separate actual payments from monthly equivalents.",
                      "Compara planes antes de cambiar tus suscripciones.|Compare plans before changing subscriptions.",
                    ][i],
                  )}
                </p>
              </article>
            ))}
          </div>
        </section>
        <section id="s1" className="wrap section">
          <h2>{t(links[1])}</h2>
          <p>
            {t(
              "Accede con tu correo, añade tus servicios o importa un CSV y revisa tus próximos pagos. Decide qué conservar con el simulador de ahorro.|Sign in with email, add services or import CSV and review upcoming payments. Use the simulator to decide what to keep.",
            )}
          </p>
          <a className="btn" href={preview}>
            {t("Explorar sin cuenta|Explore without an account")}
            <ArrowRight />
          </a>
        </section>
        <section className="wrap section" id="s3">
          <h2>{t(links[3])}</h2>
          {[
            [
              "¿Necesito conectar mi banco?|Do I need to connect my bank?",
              "No. Puedes añadir servicios manualmente o seleccionar movimientos locales.|No. Add services manually or select transactions locally.",
            ],
            [
              "¿Se cancelan mis suscripciones automáticamente?|Are services cancelled automatically?",
              "No. Debes gestionar la baja con el proveedor.|No. Cancel with your provider.",
            ],
            [
              "¿Cuánto cuesta?|How much does it cost?",
              "Todas las funciones están disponibles gratis en esta fase.|All features are free during this phase.",
            ],
          ].map(([q, a]) => (
            <details key={q}>
              <summary>
                {t(q)}
                <ChevronDown />
              </summary>
              {t(a)}
            </details>
          ))}
        </section>
      </main>
      <footer className="wrap line">
        <Brand />
        {["privacidad", "terminos", "contacto"].map((s, i) => (
          <a key={s} href={"/" + s}>
            {t(["Privacidad|Privacy", "Términos|Terms", "Contacto|Contact"][i])}
          </a>
        ))}
      </footer>
    </div>
  );
}
