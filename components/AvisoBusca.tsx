"use client";
import { useEffect, useState } from "react";

// Busca sem resultado: o site pesquisa o código nos datasheets (em segundo plano) e a pessoa pode pedir um aviso por e-mail.
// O e-mail só é guardado com o aceite marcado; "novidades" é outro aceite, separado e desmarcado. Ver api/avisar.php.

const ETAPAS = [
  "Procurando o código nos datasheets dos fabricantes",
  "Conferindo a marcação no PDF oficial",
  "Montando a página com a peça e o substituto",
];

export function Procurando({ codigo }: { codigo: string }) {
  const [i, setI] = useState(0);
  useEffect(() => {
    const t = setInterval(() => setI((v) => (v + 1) % ETAPAS.length), 2600);
    return () => clearInterval(t);
  }, []);
  return (
    <div className="procura" role="status" aria-live="polite">
      <svg className="procura-chip" width="56" height="56" viewBox="0 0 56 56" fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round" strokeLinejoin="round" aria-hidden="true">
        <rect x="14" y="14" width="28" height="28" rx="5" />
        <path d="M21 8v6M28 8v6M35 8v6M21 42v6M28 42v6M35 42v6M8 21h6M8 28h6M8 35h6M42 21h6M42 28h6M42 35h6" />
        <path className="procura-scan" d="M18 28h20" />
      </svg>
      <div>
        <p className="procura-titulo">Pesquisando <span className="mono">{codigo}</span></p>
        <p className="muted procura-etapa">{ETAPAS[i]}…</p>
      </div>
    </div>
  );
}

export default function AvisoBusca({ codigo }: { codigo: string }) {
  const [state, setState] = useState<"idle" | "sending" | "ok" | "error">("idle");
  const [msg, setMsg] = useState("");
  const [adiado, setAdiado] = useState(false);

  async function submit(e: React.FormEvent<HTMLFormElement>) {
    e.preventDefault();
    const f = new FormData(e.currentTarget);
    setState("sending");
    try {
      const res = await fetch("/api/avisar.php", {
        method: "POST",
        headers: { "Content-Type": "application/json" },
        body: JSON.stringify({
          email: f.get("email"),
          q: codigo,
          consentimento: f.get("consentimento") === "on",
          novidades: f.get("novidades") === "on",
          site: f.get("site"), // honeypot
        }),
      });
      const data = await res.json().catch(() => ({}));
      if (res.ok) { setAdiado(data.adiado === true); setState("ok"); }
      else { setState("error"); setMsg(data.erro ?? "Não foi possível salvar agora."); }
    } catch {
      setState("error");
      setMsg("Sem conexão. Tente de novo em instantes.");
    }
  }

  if (state === "ok") {
    return (
      <div className="aviso aviso-ok" role="status">
        <b>Combinado.</b> Assim que o código <span className="mono">{codigo}</span> estiver no site, mandamos um e-mail com o link.{adiado ? " Há uma fila de pedidos, então pode levar alguns dias." : ""} Pode fechar esta página.
      </div>
    );
  }
  return (
    <form className="aviso" onSubmit={submit}>
      <p className="aviso-titulo"><b>Quer ser avisado quando achar?</b></p>
      <p className="muted small">Pesquisar e conferir no PDF do fabricante leva de alguns minutos a algumas horas. Deixe seu e-mail e a gente avisa.</p>
      <label htmlFor="aviso-email">Seu e-mail</label>
      <input id="aviso-email" name="email" type="email" required autoComplete="email" inputMode="email" placeholder="voce@exemplo.com.br" />
      <input type="text" name="site" tabIndex={-1} autoComplete="off" aria-hidden="true" style={{ position: "absolute", left: "-9999px" }} />
      <label className="check">
        <input type="checkbox" name="consentimento" required />
        <span className="small">Quero receber um e-mail quando o código <b>{codigo}</b> estiver no site.</span>
      </label>
      <label className="check">
        <input type="checkbox" name="novidades" />
        <span className="small">Também quero receber novidades do ConsultCIBR (opcional).</span>
      </label>
      <p className="muted small">Usamos o e-mail só para isso, e você pode pedir para sair quando quiser. Veja a <a href="/privacidade/">política de privacidade</a>.</p>
      <p><button className="btn" disabled={state === "sending"}>{state === "sending" ? "Salvando…" : "Avisar por e-mail"}</button></p>
      {state === "error" && <p className="small" role="alert" style={{ color: "var(--bad)" }}>{msg}</p>}
    </form>
  );
}
