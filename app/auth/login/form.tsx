"use client";
import { useState, type FormEvent } from "react";
import { ArrowRight, Eye, EyeOff, Mail, LockKeyhole } from "lucide-react";
import { Brand } from "../../ui";

type Mode = "login" | "register" | "forgot" | "confirm" | "reset";
export default function Login({
  available,
  english,
  expired,
  googleError,
}: {
  available: boolean;
  english: boolean;
  expired: boolean;
  googleError: boolean;
}) {
  const [mode, setMode] = useState<Mode>("login"),
    [shown, show] = useState(false),
    [busy, wait] = useState(false),
    [error, fail] = useState(""),
    [note, notify] = useState(""),
    [email, setEmail] = useState("");
  const t = (es: string, en: string) => (english ? en : es);
  const titles = {
    login: t("Iniciar sesión", "Sign in"),
    register: t("Crear cuenta", "Create account"),
    forgot: t("Recuperar contraseña", "Recover password"),
    confirm: t("Confirmar correo", "Confirm email"),
    reset: t("Cambiar contraseña", "Change password"),
  };
  const code = mode === "confirm" || mode === "reset";
  const needsPassword =
    mode === "login" || mode === "register" || mode === "reset";
  function go(next: Mode) {
    setMode(next);
    show(false);
    fail("");
    notify("");
  }
  async function google() {
    if (!available || busy) return;
    wait(true);
    fail("");
    try {
      const response = await fetch("/auth/google", {
        method: "POST",
        cache: "no-store",
        redirect: "error",
      });
      if (!response.ok) throw Error();
      const { url } = await response.json();
      location.assign(url);
    } catch {
      wait(false);
      fail(
        t(
          "No se pudo conectar con Google. Vuelve a intentarlo.",
          "Could not connect to Google. Try again.",
        ),
      );
    }
  }
  async function submit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    if (busy || !available) return;
    const form = new FormData(event.currentTarget);
    // Read the submitted field, including password-manager autofill.
    const address = String(form.get("email") ?? "").trim();
    setEmail(address);
    if (
      (mode === "register" || mode === "reset") &&
      form.get("password") !== form.get("confirmPassword")
    ) {
      fail(t("Las contraseñas no coinciden.", "Passwords do not match."));
      event.currentTarget
        .querySelector<HTMLInputElement>('[name="confirmPassword"]')
        ?.focus();
      return;
    }
    const body = JSON.stringify({
      mode,
      email: address,
      ...(needsPassword ? { password: form.get("password") } : {}),
      ...(code ? { token: form.get("token") } : {}),
    });
    wait(true);
    fail("");
    notify("");
    try {
      const res = await fetch("/auth/password", {
        method: "POST",
        headers: { "Content-Type": "application/json" },
        body,
        redirect: "error",
        cache: "no-store",
      });
      if (mode === "reset" && res.status === 409) {
        go("login");
        fail(
          t(
            "Contraseña cambiada. No pudimos confirmar el cierre de las demás sesiones. Entra y ciérralas desde tu cuenta.",
            "Password changed. We could not confirm other sessions were closed. Sign in and close them from your account.",
          ),
        );
        return;
      }
      if (!res.ok) {
        fail(
          res.status === 429
            ? t(
                "Espera unos minutos antes de volver a intentarlo.",
                "Wait a few minutes before trying again.",
              )
            : res.status >= 500
              ? t(
                  "El acceso no está disponible ahora.",
                  "Sign-in is unavailable right now.",
                )
              : mode === "login"
                ? t(
                    "Comprueba tu correo y contraseña. Si acabas de registrarte, confirma tu correo.",
                    "Check your email and password. If you just signed up, confirm your email.",
                  )
                : t(
                    "Revisa los datos o solicita un código nuevo.",
                    "Check your details or request another code.",
                  ),
        );
        return;
      }
      if (mode === "login") {
        location.replace("/panel");
        return;
      }
      if (mode === "register" || mode === "forgot") {
        go(mode === "register" ? "confirm" : "reset");
        return;
      }
      go("login");
      notify(
        t(
          "Ya puedes iniciar sesión con tu contraseña.",
          "You can now sign in with your password.",
        ),
      );
    } catch {
      fail(
        t(
          "Comprueba tu conexión e inténtalo de nuevo.",
          "Check your connection and try again.",
        ),
      );
    } finally {
      wait(false);
    }
  }
  return (
    <main className="signin" lang={english ? "en" : "es"}>
      <section className="card">
        <div className="line">
          <Brand />
          <a href={english ? "/auth/login" : "/auth/login?lang=en"}>
            {english ? "ES" : "EN"}
          </a>
        </div>
        <h1>{titles[mode]}</h1>
        <p>
          {code
            ? t(
                "Si corresponde, recibirás un código en tu correo. Escríbelo aquí.",
                "If eligible, you’ll receive an email code. Enter it here.",
              )
            : mode === "forgot"
              ? t(
                  "Introduce el correo de tu cuenta para solicitar un código.",
                  "Enter your account email to request a code.",
                )
              : mode === "register"
                ? t(
                    "Confirma tu correo para guardar tus suscripciones.",
                    "Confirm your email to save your subscriptions.",
                  )
                : t(
                    "Accede con Google o con tu correo y contraseña.",
                    "Sign in with Google or your email and password.",
                  )}
        </p>
        {!available ? (
          <div className="notice" role="status">
            {t(
              "El acceso todavía no está configurado. Puedes probar el panel sin cuenta.",
              "Sign-in isn’t configured yet. Try the dashboard without an account.",
            )}
          </div>
        ) : expired && !note && mode === "login" ? (
          <p role="alert">
            {t("Vuelve a iniciar sesión.", "Please sign in again.")}
          </p>
        ) : null}
        {mode === "login" && (
          <>
            {googleError && available && (
              <p role="alert">
                {t(
                  "No se pudo completar el acceso con Google. Vuelve a intentarlo o usa tu correo.",
                  "Google sign-in failed. Try again or use email.",
                )}
              </p>
            )}

            <button
              type="button"
              onClick={google}
              className="btn"
              disabled={!available || busy}
            >
              {t("Continuar con Google", "Continue with Google")}
            </button>
            <small style={{ textAlign: "center" }}>
              {t("o usa tu correo", "or use email")}
            </small>
          </>
        )}
        <form
          key={mode}
          method="post"
          action="/auth/password"
          onSubmit={submit}
        >
          <label>
            {t("Correo electrónico", "Email")}
            <span>
              <Mail size={18} />
              <input
                name="email"
                type="email"
                autoComplete={mode === "forgot" ? "email" : "username"}
                autoCapitalize="none"
                autoCorrect="off"
                spellCheck={false}
                maxLength={254}
                required
                value={email}
                onChange={(e) => setEmail(e.target.value)}
                readOnly={code}
                disabled={!available || busy}
                placeholder={t("tu@correo.com", "you@example.com")}
              />
            </span>
          </label>
          {code && (
            <label>
              {t("Código del correo", "Email code")}
              <input
                name="token"
                autoComplete="one-time-code"
                inputMode="numeric"
                pattern="[0-9]{6,10}"
                required
                disabled={busy}
              />
            </label>
          )}
          {needsPassword && (
            <label>
              {mode === "reset"
                ? t("Nueva contraseña", "New password")
                : t("Contraseña", "Password")}
              <span>
                <LockKeyhole size={18} />
                <input
                  type={shown ? "text" : "password"}
                  name="password"
                  autoComplete={
                    mode === "login" ? "current-password" : "new-password"
                  }
                  required
                  minLength={mode === "login" ? 1 : 12}
                  maxLength={256}
                  disabled={!available || busy}
                />
                <button
                  type="button"
                  className="plain"
                  aria-label={
                    shown
                      ? t("Ocultar contraseña", "Hide password")
                      : t("Mostrar contraseña", "Show password")
                  }
                  aria-pressed={shown}
                  onClick={() => show(!shown)}
                >
                  {shown ? <EyeOff /> : <Eye />}
                </button>
              </span>
              {mode !== "login" && (
                <small>
                  {t("Mínimo 12 caracteres.", "At least 12 characters.")}
                </small>
              )}
            </label>
          )}
          {(mode === "register" || mode === "reset") && (
            <label>
              {t("Repite la contraseña", "Repeat password")}
              <span>
                <LockKeyhole size={18} />
                <input
                  type={shown ? "text" : "password"}
                  name="confirmPassword"
                  autoComplete="new-password"
                  required
                  minLength={12}
                  maxLength={256}
                  disabled={!available || busy}
                />
              </span>
            </label>
          )}
          {mode === "login" && (
            <button
              type="button"
              disabled={busy}
              className="plain"
              onClick={() => go("forgot")}
            >
              {t("¿Olvidaste la contraseña?", "Forgot password?")}
            </button>
          )}
          {error && <p role="alert">{error}</p>}
          {note && <p role="status">{note}</p>}
          <button
            type="submit"
            className="primary"
            disabled={!available || busy}
          >
            {busy
              ? t("Un momento…", "Please wait…")
              : mode === "forgot"
                ? t("Solicitar código", "Request code")
                : titles[mode]}{" "}
            <ArrowRight />
          </button>
        </form>
        <button
          className="plain"
          disabled={busy}
          onClick={() => go(mode === "login" ? "register" : "login")}
        >
          {mode === "login"
            ? titles.register
            : t("Volver al inicio de sesión", "Back to sign in")}
        </button>
        <a href={english ? "/preview?lang=en" : "/preview"}>
          {t("Probar el panel sin cuenta", "Try without an account")}
        </a>
      </section>
    </main>
  );
}
