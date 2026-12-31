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
function Google() {
  return (
    <svg viewBox="0 0 24 24" aria-hidden>
      <path
        fill="#4285F4"
        d="M22.6 12.2c0-.8-.1-1.6-.2-2.2H12v4.3h6a5.1 5.1 0 0 1-2.2 3.3v2.8h3.6c2.1-1.9 3.2-4.8 3.2-8.2Z"
      />
      <path
        fill="#34A853"
        d="M12 23c3 0 5.5-1 7.4-2.6l-3.6-2.8A6.6 6.6 0 0 1 5.7 14H2v2.9A11 11 0 0 0 12 23"
      />
      <path fill="#FBBC05" d="M5.7 14a7 7 0 0 1 0-4V7H2a11 11 0 0 0 0 10Z" />
      <path
        fill="#EA4335"
        d="M12 5.3c1.7 0 3.2.6 4.4 1.7l3.2-3.1A11 11 0 0 0 2 7l3.7 3A6.6 6.6 0 0 1 12 5.3"
      />
    </svg>
  );
}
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
            <a className="btn primary" href="/auth/login">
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
              <a href="/auth/login" className="btn primary">
                <span className="google">
                  <Google />
                </span>
                {t("Continuar con Google|Continue with Google")}
              </a>
              <a href={preview} className="btn">
                <Play size={16} />
                {t("Probar el panel|Try dashboard")}
              </a>
            </div>
            {failed && (
              <p role="alert">
                {t(
                  "Google no está disponible. Comprueba la configuración de acceso.|Google is unavailable. Check login configuration.",
                )}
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
                <h2 className="calculator-title">
                  <img src="/mascot/05-calculadora.png" width="58" height="58" alt="" />
                  {t("Calculadora de gastos|Spending calculator")}
                </h2>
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
              "Accede con Google, añade tus servicios o importa un CSV y revisa tus próximos pagos. Decide qué conservar con el simulador de ahorro.|Sign in with Google, add services or import CSV and review upcoming payments. Use the simulator to decide what to keep.",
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
