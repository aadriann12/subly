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
  ChevronDown,
  UserRound,
  Link2,
  Check,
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
    [profile, setProfile] = useState(false),
    [overlay, open] = useState(""),
    [invite, setInvite] = useState(""),
    [copied, copy] = useState(false),
    [menu, toggle] = useState(false),
    [msg, error] = useState(""),
    [welcome, show] = useState(false);
  const router = useRouter();
  const account = useRef<HTMLDivElement>(null);
  useEffect(() => {
    if (!profile && !menu) return;
    function outside(e: PointerEvent) {
      if (!account.current?.contains(e.target as Node)) setProfile(false);
    }
    function escape(e: KeyboardEvent) {
      if (e.key === "Escape") {
        setProfile(false);
        toggle(false);
      }
    }
    document.addEventListener("pointerdown", outside);
    document.addEventListener("keydown", escape);
    return () => {
      document.removeEventListener("pointerdown", outside);
      document.removeEventListener("keydown", escape);
    };
  }, [profile, menu]);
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
      if (!admin) {
        open(v === "files" || v === "alerts" ? v : "");
        select(
          v === "files"
            ? "subs"
            : v === "alerts"
              ? "home"
              : Object.hasOwn(nav, v)
                ? v
                : "home",
        );
        setProfile(false);
        toggle(false);
        edit(null);
      }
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
        if (token) {
          copy(false);
          setInvite(location.origin + "/invite#groups=" + token);
        }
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
    setProfile(false);
    toggle(false);
    if (v === "alerts" || v === "files") {
      open(v);
      return;
    }
    open("");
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

    groups: <Groups c={c} />,
    admin: <Admin c={c} />,
  };
  function link(v: keyof typeof nav) {
    const Icon = nav[v];
    return (
      <button
        key={v}
        aria-current={tab === v ? "page" : undefined}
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
      {menu && (
        <button
          className="shield-menu"
          aria-label={t("Cerrar menú|Close menu")}
          onClick={() => toggle(false)}
        />
      )}
      <aside className={menu ? "open" : ""}>
        <Brand />
        {(["home", "subs", "calendar"] as const).map(
          (v) => allowed(b, v) && link(v),
        )}
        <small>{t("Finanzas|Finances")}</small>
        {(["stats", "saving", "budget", "methods"] as const).map(
          (v) => allowed(b, v) && link(v),
        )}
        {allowed(b, "groups") && (
          <>
            <small>{t("Compartir|Sharing")}</small>
            {link("groups")}
          </>
        )}
        <div className="sidebar-space" />
        {allowed(b, "settings") && link("settings")}
        {b.admin && (
          <a href="/admin">
            <Shield />
            {t("admin")}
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
          <div className="row toolbar">
            {allowed(b, "alerts") && (
              <button
                className="bell"
                aria-label={t("alerts")}
                onClick={() => go("alerts")}
              >
                <Bell />
                {b.notifications.length > 0 && <i />}
              </button>
            )}
            <div
              className="account"
              ref={account}
              onBlur={(e) => {
                if (!e.currentTarget.contains(e.relatedTarget))
                  setProfile(false);
              }}
            >
              <button
                className="plain"
                aria-label={t("Perfil|Profile")}
                aria-expanded={profile}
                onClick={() => setProfile(!profile)}
              >
                {user?.photo ? (
                  <img className="photo" src={user.photo} alt="" referrerPolicy="no-referrer" />
                ) : (
                  <span className="avatar">
                    {p.name.trim()[0]?.toUpperCase() || <UserRound />}
                  </span>
                )}
                <ChevronDown />
              </button>
              {profile && (
                <div className="pop card">
                  <b>{p.name || t("Perfil|Profile")}</b>
                  {allowed(b, "settings") && (
                    <button onClick={() => go("settings")}>
                      <Settings />
                      {t("settings")}
                    </button>
                  )}
                  {user ? (
                    <button
                      className="danger"
                      onClick={() => send({ op: "logout" })}
                    >
                      <LogOut />
                      {t("Cerrar sesión|Sign out")}
                    </button>
                  ) : (
                    <a className="btn" href="/auth/login">
                      {t("Iniciar sesión|Sign in")}
                    </a>
                  )}
                </div>
              )}
            </div>
          </div>
        </div>
        {overlay && allowed(b, overlay) && (
          <Modal
            key={overlay}
            title={t(overlay)}
            close={() => {
              open("");
              if (["#files", "#alerts"].includes(location.hash))
                history.replaceState(null, "", "#" + tab);
            }}
          >
            {overlay === "files" ? <Files c={c} /> : <Alerts c={c} />}
            {msg && <p role="status">{msg}</p>}
          </Modal>
        )}
        {invite && (
          <Modal
            title={t("Invitación privada|Private invitation")}
            close={() => setInvite("")}
          >
            <p>
              {t(
                "Comparte el enlace con una persona. Caduca en 7 días y solo se puede usar una vez.|Share this link with one person. It expires in 7 days and works once.",
              )}
            </p>
            <div className="stack">
              <input
                aria-label={t("Enlace|Link")}
                readOnly
                value={invite}
                onFocus={(e) => e.target.select()}
              />
              <button
                className="primary"
                onClick={async () => {
                  try {
                    await navigator.clipboard.writeText(invite);
                    copy(true);
                  } catch {
                    error(
                      t(
                        "Selecciona y copia el enlace.|Select and copy the link.",
                      ),
                    );
                  }
                }}
              >
                {copied ? <Check /> : <Link2 />}
                {copied ? t("Copiado|Copied") : t("Copiar enlace|Copy link")}
              </button>
              {msg && <small>{msg}</small>}
            </div>
          </Modal>
        )}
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
          <Preferences
            c={c}
            fx={fx}
            finish={() => {
              show(false);
              if (!b.subscriptions.length && tab !== "groups") go("subs");
            }}
          />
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
