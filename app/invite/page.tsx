"use client";
import { useEffect, useState } from "react";
import { Brand } from "../ui";
export default function Invite() {
  const [valid, set] = useState(false);
  useEffect(() => {
    const token = location.hash.slice(8);
    if (/^[a-f0-9]{64}$/.test(token)) {
      sessionStorage.setItem("sc-invite", token);
      history.replaceState(null, "", "/invite");
      Promise.resolve().then(() => set(true));
    }
  }, []);
  return (
    <main className="wrap section">
      <Brand />
      <h1>Invitación privada · Private invitation</h1>
      {valid ? (
        <a className="btn primary" href="/panel">
          Revisar invitación · Review invitation
        </a>
      ) : (
        <p>Enlace inválido · Invalid link</p>
      )}
    </main>
  );
}
