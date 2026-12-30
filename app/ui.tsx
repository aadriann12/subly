"use client";
import icons from "@/lib/icons.json";
import { useEffect, useRef, type ReactNode } from "react";
import { X } from "lucide-react";
export function Brand() {
  return (
    <a className="brand" href="/">
      <img src="/mark.svg" alt="" width="34" height="34" />
      Subly
    </a>
  );
}
export function Logo({ name, url }: { name: string; url?: string }) {
  const icon = Object.hasOwn(icons, name)
    ? (icons as Record<string, string[]>)[name]
    : undefined;
  return (
    <span
      aria-hidden
      className={"logo " + (["Netflix", "DAZN"].includes(name) ? "black" : "")}
    >
      {url ? (
        <img alt="" src={url} />
      ) : name === "Figma" ? (
        <svg viewBox="0 0 20 30">
          {["#f24e1e", "#ff7262", "#a259ff", "#1abcfe", "#0acf83"].map(
            (c, i) => (
              <rect
                key={c}
                fill={c}
                x={(i % 2) * 10}
                y={Math.floor(i / 2) * 10}
                width="10"
                height="10"
                rx="5"
              />
            ),
          )}
        </svg>
      ) : icon ? (
        <svg viewBox="0 0 24 24" fill={icon[1]}>
          <path d={icon[0]} />
        </svg>
      ) : (
        name.slice(0, 2).toUpperCase() || "+"
      )}
    </span>
  );
}
export function Modal({
  close,
  title,
  children,
}: {
  close: () => void;
  title: string;
  children: ReactNode;
}) {
  const ref = useRef<HTMLDialogElement>(null);
  useEffect(() => {
    const d = ref.current!;
    d.showModal();
    return () => d.close();
  }, []);
  return (
    <dialog aria-label={title} ref={ref} onCancel={close}>
      <div className="line">
        <h2>{title}</h2>
        <button aria-label="Cerrar / Close" onClick={close}>
          <X />
        </button>
      </div>
      {children}
    </dialog>
  );
}
export function Install() {
  useEffect(() => {
    if ("serviceWorker" in navigator && process.env.NODE_ENV === "production")
      navigator.serviceWorker.register("/sw.js").catch(() => {});
  }, []);
  return null;
}
export function Field({
  label,
  value,
  on,
  type = "text",
  list,
  required = false,
  inputMode,
  options,
}: {
  label: string;
  value: string;
  on: (v: string) => void;
  type?: string;
  list?: string;
  required?: boolean;
  inputMode?: "decimal";
  options?: [string, string][];
}) {
  return (
    <label>
      {label}
      {options ? (
        <select value={value} onChange={(e) => on(e.target.value)}>
          {options.map(([k, v]) => (
            <option key={k} value={k}>
              {v}
            </option>
          ))}
        </select>
      ) : (
        <input
          inputMode={inputMode}
          required={required}
          type={type}
          list={list}
          value={value}
          onChange={(e) => on(e.target.value)}
        />
      )}
    </label>
  );
}
export function Check({
  label,
  value,
  on,
}: {
  label: string;
  value: boolean;
  on: (v: boolean) => void;
}) {
  return (
    <label className="check">
      <input
        type="checkbox"
        checked={value}
        onChange={(e) => on(e.target.checked)}
      />
      {label}
    </label>
  );
}
