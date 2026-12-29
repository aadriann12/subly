"use client";
import { useEffect, useState, useMemo, useRef, useCallback } from "react";
import { useRouter } from "next/navigation";
import dynamic from "next/dynamic";
import {
  LayoutDashboard,
  CalendarDays,
  ChartSpline,
  Layers3,
  PiggyBank,
  Wallet,
  Users,
  CreditCard,
  Settings,
  ArrowLeftRight,
  Plus,
  Bell,
  Menu,
  Shield,
  LogOut,
} from "lucide-react";
import {
  metrics,
  local,
  blank,
  allowed,
  type Context,
  type Cmd,
  type Data,
} from "@/lib/client";
import { type Rates, type Sub, initial } from "@/lib/model";
import { Brand, Install, Modal } from "./ui";
import { Editor, List } from "./subscriptions";
import { Dashboard, Calendar, Saving, Budgets } from "./views";
import { Preferences, Methods, Alerts } from "./preferences";
const Files = dynamic(() => import("./files")),
  Groups = dynamic(() => import("./groups")),
  Admin = dynamic(() => import("./admin-view"));
const nav = {
  home: LayoutDashboard,
  subs: Layers3,
  calendar: CalendarDays,
  stats: ChartSpline,
  saving: PiggyBank,
  budget: Wallet,
  methods: CreditCard,
  groups: Users,
  files: ArrowLeftRight,
  alerts: Bell,
  settings: Settings,
};
export default function Workspace({
  user,
  admin = false,
}: {
  user?: { name: string; photo: string };
  admin?: boolean;
}) {
  const [b, set] = useState<Data>(),
    [fx, setFx] = useState<{ day: string; rates: Rates }>({
      day: "",
      rates: { EUR: "1" },
    }),
    [tab, select] = useState(admin ? "admin" : "home"),
    [editing, edit] = useState<Sub | null | undefined>(null),
    [menu, toggle] = useState(false),
    [msg, error] = useState(""),
    [welcome, show] = useState(false);
  const router = useRouter();
  const busy = useRef(false),
    first = useRef(true);
  const reload = useCallback(async () => {
    if (!user) {
      set({
        ...blank,
        settings: {
          ...initial,
          lang: location.search.includes("lang=en") ? "en" : "es",
        },
      });
      return;
    }
    const res = await fetch("/api/data" + (admin ? "?admin=1" : ""), {
      cache: "no-store",
    });
    if (!res.ok) throw Error(String(res.status));
    const data: Data = await res.json();
    if (!data.settings.name) data.settings.name = user.name;
    set(data);
    if (first.current) {
      show(!data.settings.done && !admin);
      first.current = false;
    }
  }, [user, admin]);
  useEffect(() => {
    const change = () => {
      const v = location.hash.slice(1).split("=")[0];
      if (!admin) select(Object.hasOwn(nav, v) ? v : "home");
    };
    if (user && !admin) {
      const invite = sessionStorage.getItem("sc-invite");
      if (invite !== null) {
        sessionStorage.removeItem("sc-invite");
        if (/^[a-f0-9]{64}$/.test(invite)) {
          history.replaceState(null, "", "#groups=" + invite);
        }
      }
    }
    change();
    window.addEventListener("hashchange", change);
    Promise.resolve()
      .then(reload)
      .catch(() =>
        error(
          "No se pudo acceder. Revisa tu sesión o permisos. / Access unavailable.",
        ),
      );
    if (user)
      fetch("/api/fx")
        .then((x) => x.ok && x.json())
        .then((x) => {
          if (x) setFx(x);
        })
        .catch(() => {});
    const back = (e: PageTransitionEvent) => {
      if (e.persisted && user) location.reload();
    };
    window.addEventListener("pageshow", back);
    return () => {
      window.removeEventListener("hashchange", change);
      window.removeEventListener("pageshow", back);
    };
  }, [reload, admin, user]);
  const r = b?.settings.rateDate ? b.settings.manual : fx.rates;
  const m = useMemo(() => (b ? metrics(b, r) : null), [b, r]);
  useEffect(() => {
    if (b) document.documentElement.lang = b.settings.lang;
  }, [b]);
  useEffect(() => {
    if (msg && b) {
      const timer = setTimeout(() => error(""), 6000);
      return () => clearTimeout(timer);
    }
  }, [msg, b]);
  if (!b || !m)
    return msg ? (
      <main className="section wrap">
        {msg}
        <a className="btn" href="/auth/login">
          Google
        </a>
      </main>
    ) : (
      <main className="skeleton" />
    );
  const { p, t } = m;
  async function send(a: Cmd) {
    if (busy.current || !b) return false;
    busy.current = true;
    try {
      if (!user) set(local(b, a));
      else {
        const res = await fetch("/api/data", {
          method: "POST",
          headers: { "Content-Type": "application/json" },
          body: JSON.stringify({ ...a, revision: b.revision }),
        });
        if (!res.ok) throw Error(String(res.status));
        if (["logout", "erase"].includes(a.op)) {
          location.replace("/");
          return true;
        }
        const { token } = await res.json();
        if (token)
          window.prompt(
            t("Enlace privado · 7 días|Private link · 7 days"),
            location.origin + "/invite#groups=" + token,
          );
        await reload();
      }
      error(t("Guardado|Saved"));
      return true;
    } catch (e) {
      error(
        t(
          e instanceof Error && e.message === "409"
            ? "Duplicado o cambios en otra sesión. Recarga y revisa los datos.|Duplicate or stale version. Reload and check."
            : "No se pudo guardar. Revisa los datos y la conexión.|Could not save. Check input and connection.",
        ),
      );
      return false;
    } finally {
      busy.current = false;
    }
  }
  function go(v: string) {
    if (admin) router.push("/panel#" + v);
    else {
      history.pushState(null, "", "#" + v);
      select(v);
      toggle(false);
      window.scrollTo(0, 0);
    }
  }
  const c: Context = {
    ...m,
    fxDay: fx.day,
    send,
    preview: !user,
    edit: (value) => {
      error("");
      edit(value);
    },
    error,
    go,
    reload,
  };
  const views: Record<string, React.ReactNode> = {
    home: <Dashboard c={c} />,
    subs: <List c={c} />,
    calendar: <Calendar c={c} />,
    stats: <Dashboard key="stats" stats c={c} />,
    saving: <Saving c={c} />,
    budget: <Budgets c={c} />,
    methods: <Methods c={c} />,
    settings: (
      <Preferences key={b.revision} c={c} fx={fx} welcome={() => show(true)} />
    ),
    alerts: <Alerts c={c} />,
    files: <Files c={c} />,
    groups: <Groups c={c} />,
    admin: <Admin c={c} />,
  };
  function link(v: keyof typeof nav) {
    const Icon = nav[v];
    return (
      <button
        key={v}
        className={tab === v ? "selected" : ""}
        onClick={() => go(v)}
      >
        <Icon />
        {t(v)}
      </button>
    );
  }
  return (
    <div data-theme={p.theme} className="app">
      <Install />
      <aside className={menu ? "open" : ""}>
        <Brand />
        {(Object.keys(nav) as (keyof typeof nav)[])
          .filter((v) => allowed(b, v))
          .map(link)}
        {b.admin && (
          <a href="/admin">
            <Shield />
            {t("admin")}
          </a>
        )}
        {user ? (
          <button onClick={() => send({ op: "logout" })}>
            <LogOut />
            {t("Cerrar sesión|Sign out")}
          </button>
        ) : (
          <a href="/auth/login">
            Google <ArrowLeftRight />
          </a>
        )}
      </aside>
      <main>
        {!user && (
          <div className="notice">
            {t(
              "Vista de prueba · Los cambios se pierden al recargar.|Preview · Changes are lost on reload.",
            )}{" "}
            <a href="/auth/login">{t("Iniciar sesión|Sign in")}</a>
          </div>
        )}
        <div className="line top">
          <h1>{t(tab)}</h1>
          <div className="row">
            <button aria-label={t("alerts")} onClick={() => go("alerts")}>
              <Bell />
              {b.notifications.length || ""}
            </button>
            {user?.photo && (
              <img
                className="photo"
                src={user.photo}
                alt={p.name}
                referrerPolicy="no-referrer"
              />
            )}
            <button className="primary desktop" onClick={() => edit(undefined)}>
              <Plus />
              {t("Añadir suscripción|Add subscription")}
            </button>
          </div>
        </div>
        {m.missing && (
          <p role="alert">
            {t(
              "Totales incompletos. Configura los tipos de cambio que faltan.|Incomplete totals. Set missing rates.",
            )}
          </p>
        )}
        {allowed(b, tab)
          ? views[tab]
          : t("Función desactivada|Feature disabled")}
      </main>
      <nav className="bottom">
        {link("home")}
        {link("subs")}
        <button
          className="primary"
          aria-label={t("Añadir|Add")}
          onClick={() => {
            toggle(false);
            edit(undefined);
          }}
        >
          <Plus />
        </button>
        {link("calendar")}
        <button onClick={() => toggle(!menu)}>
          <Menu />
          {t("Más|More")}
        </button>
      </nav>
      {welcome && (
        <Modal
          title={t("Bienvenido a Subly|Welcome to Subly")}
          close={() => show(false)}
        >
          <Preferences c={c} fx={fx} finish={() => show(false)} />
          {msg && <p role="alert">{msg}</p>}
        </Modal>
      )}
      {editing !== null && (
        <Editor c={c} value={editing} close={() => edit(null)} message={msg} />
      )}
      {msg && (
        <div role="status" className="toast">
          {msg}
        </div>
      )}
    </div>
  );
}
