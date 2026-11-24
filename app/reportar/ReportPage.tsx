"use client";
// Na página /reportar/ a página do problema é a de onde a pessoa veio (mesmo site) ou ?de=.
import { useEffect, useState } from "react";
import ReportForm from "@/components/ReportForm";

export default function ReportPage() {
  const [pagina, setPagina] = useState("/reportar/");
  const [tipo, setTipo] = useState<string | undefined>();
  useEffect(() => {
    const qs = new URLSearchParams(location.search);
    const de = qs.get("de");
    setTipo(qs.get("tipo") ?? undefined);
    let ref = "";
    try {
      const u = document.referrer ? new URL(document.referrer) : null;
      if (u && u.hostname === location.hostname && u.pathname !== "/reportar/") ref = u.pathname + u.search;
    } catch {}
    if (de && de.startsWith("/")) setPagina(de);
    else if (ref) setPagina(ref);
  }, []);
  return <ReportForm key={tipo ?? ""} pagina={pagina} tipoInicial={tipo} />;
}
