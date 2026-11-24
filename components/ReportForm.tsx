"use client";
// Formulário "Reportar um problema": texto + print opcional (captura da tela, anexo ou Ctrl+V).
// O print é reduzido no navegador (máx. 1600 px, JPEG), o que também remove dados de localização da foto.
// Envia para /api/reporte.php; aparece no painel em /admin/?v=reportes.
import { useEffect, useRef, useState } from "react";

export const TIPOS = [
  ["melhoria", "O que falta ou pode melhorar"],
  ["comparacao", "Outro site faz melhor (diga qual e o quê)"],
  ["informacao", "Informação errada numa página"],
  ["defeito", "Algo não funciona no site"],
  ["identificacao", "A identificação pela foto errou"],
  ["sugestao", "Sugestão ou código que falta"],
  ["outro", "Outro assunto"],
] as const;

type Props = {
  pagina: string;
  tipoInicial?: string;
  /** Esconde o diálogo enquanto o navegador captura a tela (para o print mostrar a página, não o formulário). */
  onCaptureStart?: () => void;
  onCaptureEnd?: () => void;
  onDone?: () => void;
};

async function toJpeg(src: CanvasImageSource, w: number, h: number): Promise<string> {
  const scale = Math.min(1, 1600 / Math.max(w, h));
  const c = document.createElement("canvas");
  c.width = Math.round(w * scale);
  c.height = Math.round(h * scale);
  c.getContext("2d")!.drawImage(src, 0, 0, c.width, c.height);
  return c.toDataURL("image/jpeg", 0.85);
}

async function fileToJpeg(file: Blob): Promise<string> {
  const bmp = await createImageBitmap(file);
  try {
    return await toJpeg(bmp, bmp.width, bmp.height);
  } finally {
    bmp.close();
  }
}

async function captureScreen(): Promise<string> {
  const stream = await navigator.mediaDevices.getDisplayMedia({
    video: { displaySurface: "browser" },
    audio: false,
    // Chrome/Edge: oferece "esta aba" primeiro.
    ...({ preferCurrentTab: true, selfBrowserSurface: "include" } as object),
  } as DisplayMediaStreamOptions);
  try {
    const video = document.createElement("video");
    video.muted = true;
    video.srcObject = stream;
    await video.play();
    await new Promise((r) => setTimeout(r, 350)); // deixa o aviso de compartilhamento sumir
    return await toJpeg(video, video.videoWidth, video.videoHeight);
  } finally {
    stream.getTracks().forEach((t) => t.stop());
  }
}

export default function ReportForm({ pagina, tipoInicial, onCaptureStart, onCaptureEnd, onDone }: Props) {
  const [tipo, setTipo] = useState<string>(TIPOS.some(([v]) => v === tipoInicial) ? tipoInicial! : "informacao");
  const [mensagem, setMensagem] = useState("");
  const [email, setEmail] = useState("");
  const [print, setPrint] = useState<string | null>(null);
  const [autoriza, setAutoriza] = useState(false);
  const [podeCapturar, setPodeCapturar] = useState(false);
  const [estado, setEstado] = useState<"" | "enviando" | "ok">("");
  const [erro, setErro] = useState("");
  const fileRef = useRef<HTMLInputElement>(null);

  useEffect(() => {
    // Captura de tela só existe no computador (Chrome, Edge, Firefox, Safari); no celular, o anexo resolve.
    setPodeCapturar(typeof navigator !== "undefined" && !!navigator.mediaDevices?.getDisplayMedia && window.innerWidth >= 768);
  }, []);

  async function capturar() {
    setErro("");
    onCaptureStart?.();
    try {
      setPrint(await captureScreen());
      setAutoriza(true);
    } catch {
      setErro("A captura foi cancelada. Você pode anexar um print salvo.");
    } finally {
      onCaptureEnd?.();
    }
  }

  async function anexar(file?: Blob | null) {
    if (!file) return;
    setErro("");
    if (!file.type.startsWith("image/")) return setErro("Escolha uma imagem (JPG, PNG ou WebP).");
    try {
      setPrint(await fileToJpeg(file));
      setAutoriza(true);
    } catch {
      setErro("Não consegui abrir essa imagem. Tente outra.");
    }
  }

  function colar(e: React.ClipboardEvent) {
    const item = [...e.clipboardData.items].find((i) => i.type.startsWith("image/"));
    if (item) {
      e.preventDefault();
      anexar(item.getAsFile());
    }
  }

  async function enviar(e: React.FormEvent<HTMLFormElement>) {
    e.preventDefault();
    setErro("");
    if (mensagem.trim().length < 5) return setErro("Conte em poucas palavras o que aconteceu.");
    setEstado("enviando");
    const w = window.innerWidth;
    try {
      const r = await fetch("/api/reporte.php", {
        method: "POST",
        headers: { "Content-Type": "application/json" },
        body: JSON.stringify({
          tipo,
          mensagem,
          pagina,
          tela: `${w}x${window.innerHeight}`,
          aparelho: w < 768 ? "celular" : w < 1100 ? "tablet" : "desktop",
          email: email.trim(),
          print: print && autoriza ? print.split(",")[1] : undefined,
          autoriza_print: !!print && autoriza,
          site: (e.currentTarget.elements.namedItem("site") as HTMLInputElement | null)?.value ?? "",
        }),
      });
      const j = await r.json().catch(() => ({}));
      if (!r.ok) throw new Error(j.erro ?? "Não conseguimos enviar agora. Tente de novo.");
      setEstado("ok");
    } catch (err) {
      setEstado("");
      setErro(err instanceof Error ? err.message : "Não conseguimos enviar agora. Tente de novo.");
    }
  }

  if (estado === "ok") {
    return (
      <div className="report-done" role="status">
        <h2>Recebido, obrigado</h2>
        <p>Vamos analisar e corrigir. {email ? "Se precisarmos de algo, respondemos no seu e-mail." : ""}</p>
        {onDone && <button type="button" className="btn" onClick={onDone}>Fechar</button>}
      </div>
    );
  }

  return (
    <form className="report" onSubmit={enviar} onPaste={colar} noValidate>
      <label htmlFor="rp-tipo">Assunto</label>
      <select id="rp-tipo" value={tipo} onChange={(e) => setTipo(e.target.value)}>
        {TIPOS.map(([v, l]) => <option key={v} value={v}>{l}</option>)}
      </select>

      <label htmlFor="rp-msg">{tipo === "melhoria" || tipo === "comparacao" ? "Conte o que sentiu falta" : "Conte o que viu"}</label>
      <textarea
        id="rp-msg"
        rows={4}
        maxLength={2000}
        required
        value={mensagem}
        onChange={(e) => setMensagem(e.target.value)}
        placeholder={tipo === "melhoria" || tipo === "comparacao" ? "Ex.: no outro site eu filtro por encapsulamento; aqui não achei." : "Ex.: o código J3Y mostra o S8050, mas na minha placa era outra peça."}
      />

      <div className="report-print">
        <span className="report-label">Print da tela (opcional)</span>
        {print ? (
          <figure>
            {/* eslint-disable-next-line @next/next/no-img-element */}
            <img src={print} alt="Print que será enviado" />
            <button type="button" className="btn ghost" onClick={() => { setPrint(null); setAutoriza(false); }}>Remover print</button>
          </figure>
        ) : (
          <div className="report-actions">
            {podeCapturar && <button type="button" className="btn ghost" onClick={capturar}>Capturar esta tela</button>}
            <button type="button" className="btn ghost" onClick={() => fileRef.current?.click()}>Anexar imagem</button>
            <input ref={fileRef} type="file" accept="image/*" hidden onChange={(e) => anexar(e.target.files?.[0])} />
          </div>
        )}
        {!print && <p className="report-hint">{podeCapturar ? "Você também pode colar um print com Ctrl+V." : "Tire um print no celular e anexe aqui."}</p>}
        {print && (
          <label className="report-check">
            <input type="checkbox" checked={autoriza} onChange={(e) => setAutoriza(e.target.checked)} />
            Autorizo guardar este print para análise. Ele é apagado em até 90 dias.
          </label>
        )}
      </div>

      <label htmlFor="rp-email">Seu e-mail (opcional, só se quiser resposta)</label>
      <input id="rp-email" type="email" autoComplete="email" value={email} onChange={(e) => setEmail(e.target.value)} />

      <input type="text" name="site" tabIndex={-1} autoComplete="off" hidden aria-hidden="true" />
      {erro && <p className="report-err" role="alert">{erro}</p>}
      <button type="submit" className="btn" disabled={estado === "enviando"}>{estado === "enviando" ? "Enviando…" : "Enviar reporte"}</button>
      <p className="report-hint">Não guardamos IP nem dados do seu navegador. Veja a <a href="/privacidade/">política de privacidade</a>.</p>
    </form>
  );
}
