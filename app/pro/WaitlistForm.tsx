"use client";
import { useState } from "react";

export default function WaitlistForm() {
  const [state, setState] = useState<"idle" | "sending" | "ok" | "error">("idle");
  const [msg, setMsg] = useState("");
  async function submit(e: React.FormEvent<HTMLFormElement>) {
    e.preventDefault();
    const f = new FormData(e.currentTarget);
    setState("sending");
    try {
      const res = await fetch("/api/espera.php", {
        method: "POST",
        headers: { "Content-Type": "application/json" },
        body: JSON.stringify({
          email: f.get("email"),
          perfil: f.get("perfil"),
          consentimento: f.get("consentimento") === "on",
          origem: document.referrer ? new URL(document.referrer).pathname : "/pro/",
          site: f.get("site"), // honeypot
        }),
      });
      const data = await res.json().catch(() => ({}));
      if (res.ok) setState("ok");
      else { setState("error"); setMsg(data.erro ?? "Não foi possível enviar agora."); }
    } catch {
      setState("error");
      setMsg("Sem conexão. Tente de novo em instantes.");
    }
  }
  if (state === "ok") return <div className="card"><b>Pronto! Você está na lista.</b> Avisaremos por e-mail quando o Pro abrir.</div>;
  return (
    <form className="card" onSubmit={submit}>
      <label htmlFor="email">E-mail</label>
      <input id="email" name="email" type="email" required autoComplete="email" />
      <label htmlFor="perfil">Você é</label>
      <select id="perfil" name="perfil" defaultValue="tecnico">
        <option value="tecnico">Técnico ou assistência técnica</option>
        <option value="loja">Loja de componentes</option>
        <option value="hobby">Estudante ou hobbista</option>
      </select>
      <input type="text" name="site" tabIndex={-1} autoComplete="off" aria-hidden="true" style={{ position: "absolute", left: "-9999px" }} />
      <label style={{ fontWeight: 400, display: "flex", gap: 8, alignItems: "flex-start" }}>
        <input type="checkbox" name="consentimento" required style={{ marginTop: 5 }} />
        <span className="small">Aceito receber e-mails sobre o lançamento do Pro. Posso sair da lista quando quiser. Veja a <a href="/privacidade/">política de privacidade</a>.</span>
      </label>
      <p style={{ marginTop: 14 }}>
        <button className="btn" disabled={state === "sending"}>{state === "sending" ? "Enviando…" : "Entrar na lista"}</button>
      </p>
      {state === "error" && <p className="small" style={{ color: "var(--bad)" }}>{msg}</p>}
    </form>
  );
}
