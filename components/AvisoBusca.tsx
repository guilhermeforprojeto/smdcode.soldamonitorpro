"use client";
import { useState } from "react";

export function Procurando({ codigo, etapa }: { codigo: string; etapa: string }) {
  return (
    <div className="procura" role="status" aria-live="polite">
      <svg className="procura-chip" width="56" height="56" viewBox="0 0 56 56" fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round" strokeLinejoin="round" aria-hidden="true">
        <rect x="14" y="14" width="28" height="28" rx="5" />
        <path d="M21 8v6M28 8v6M35 8v6M21 42v6M28 42v6M35 42v6M8 21h6M8 28h6M8 35h6M42 21h6M42 28h6M42 35h6" />
        <path className="procura-scan" d="M18 28h20" />
      </svg>
      <div>
        <p className="procura-titulo">Pesquisando <span className="mono">{codigo}</span></p>
        <p className="muted procura-etapa">{etapa}</p>
      </div>
    </div>
  );
}

export default function AvisoBusca({ codigo }: { codigo: string }) {
  const [state, setState] = useState<"idle" | "sending" | "registrado" | "repetido" | "enviado" | "publicado" | "indisponivel" | "error">("idle");
  const [msg, setMsg] = useState("");
  const [url, setUrl] = useState("");

  async function submit(e: React.FormEvent<HTMLFormElement>) {
    e.preventDefault();
    if (state === "sending") return;
    const f = new FormData(e.currentTarget);
    setState("sending");
    try {
      const res = await fetch("/api/avisar.php", {
        method: "POST",
        signal: AbortSignal.timeout(15_000),
        headers: { "Content-Type": "application/json" },
        body: JSON.stringify({
          email: f.get("email"),
          q: codigo,
          consentimento: f.get("consentimento") === "on",
          novidades: f.get("novidades") === "on",
          site: f.get("site"), // honeypot
        }),
      });
      const data = await res.json().catch(() => null);
      const mensagem = typeof data?.erro === "string" ? data.erro : "Não foi possível confirmar o pedido agora. Tente novamente.";
      if (res.ok && data?.ok === true && (data.estado === "registrado" || data.estado === "repetido" || data.estado === "enviado")) {
        setState(data.estado);
      } else if (res.ok && data?.estado === "publicado" && typeof data.url === "string" && /^\/codigo-smd\/[a-z0-9-]+\/$/.test(data.url)) {
        setUrl(data.url);
        setState("publicado");
      } else {
        setMsg(mensagem);
        setState(res.status === 422 && data?.estado === "indisponivel" ? "indisponivel" : "error");
      }
    } catch {
      setState("error");
      setMsg("Não foi possível confirmar o pedido. Verifique a conexão e tente novamente.");
    }
  }

  if (codigo.length > 8 || state === "indisponivel") {
    return <p className="muted small" role="status">{msg || "O aviso por e-mail está disponível para códigos de até 8 caracteres."}</p>;
  }
  if (state === "publicado") {
    return <p className="aviso aviso-ok" role="status">A página de <a href={url}>{codigo}</a> já está disponível.</p>;
  }
  if (state === "enviado") {
    return <p className="aviso aviso-ok" role="status">Já enviamos um aviso por e-mail para o código {codigo}.</p>;
  }
  if (state === "registrado" || state === "repetido") {
    return (
      <div className="aviso aviso-ok" role="status">
        <b>{state === "repetido" ? "Você já tem um pedido para este código." : "Pedido de aviso registrado."}</b>{" "}
        Se a página de <span className="mono">{codigo}</span> for publicada, você recebe o link por e-mail.
      </div>
    );
  }
  return (
    <form className="aviso" onSubmit={submit}>
      <p className="aviso-titulo"><b>Quer receber um aviso por e-mail?</b></p>
      <p className="muted small">Enviamos o link se uma página para este código for publicada.</p>
      <label htmlFor="aviso-email">Seu e-mail</label>
      <input id="aviso-email" name="email" type="email" required maxLength={254} autoComplete="email" inputMode="email" placeholder="voce@exemplo.com.br" />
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
