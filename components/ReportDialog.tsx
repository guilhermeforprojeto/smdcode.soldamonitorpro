"use client";
// Abre o "Reportar um problema" num diálogo sobre a página atual (assim o print mostra a página certa).
// Qualquer link com data-reportar abre o diálogo; sem JavaScript (ou nas páginas geradas pelo servidor)
// o mesmo link leva para /reportar/.
import { useEffect, useRef, useState } from "react";
import ReportForm from "./ReportForm";

export default function ReportDialog() {
  const ref = useRef<HTMLDialogElement>(null);
  const [pagina, setPagina] = useState("");
  const [tipo, setTipo] = useState("");
  const [chave, setChave] = useState(0); // remonta o formulário a cada abertura nova

  useEffect(() => {
    function onClick(e: MouseEvent) {
      const a = (e.target as Element | null)?.closest?.("[data-reportar]");
      if (!a || e.defaultPrevented || e.metaKey || e.ctrlKey || e.shiftKey) return;
      e.preventDefault();
      setPagina(location.pathname + location.search);
      setTipo(a.getAttribute("data-reportar-tipo") ?? "");
      setChave((k) => k + 1);
      ref.current?.showModal();
    }
    document.addEventListener("click", onClick);
    return () => document.removeEventListener("click", onClick);
  }, []);

  const fechar = () => ref.current?.close();

  return (
    <dialog ref={ref} className="report-dialog" aria-labelledby="rp-titulo" onClick={(e) => e.target === ref.current && fechar()}>
      <div className="report-head">
        <h2 id="rp-titulo">{tipo === "melhoria" ? "O que podemos melhorar?" : "Reportar um problema"}</h2>
        <button type="button" className="report-close" onClick={fechar} aria-label="Fechar">
          <svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round" aria-hidden="true">
            <path d="M6 6l12 12M18 6L6 18" />
          </svg>
        </button>
      </div>
      {chave > 0 && (
        <ReportForm
          key={chave}
          pagina={pagina}
          tipoInicial={tipo || undefined}
          onCaptureStart={() => ref.current?.close()}
          onCaptureEnd={() => ref.current?.showModal()}
          onDone={fechar}
        />
      )}
    </dialog>
  );
}
