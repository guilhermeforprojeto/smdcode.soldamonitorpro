"use client";
// Na página /reportar/ a página do problema é a de onde a pessoa veio (mesmo site) ou ?de=.
import { useEffect, useState } from "react";
import ReportForm from "@/components/ReportForm";

export default function ReportPage() {
  const [pagina, setPagina] = useState("/reportar/");
  useEffect(() => {
    const de = new URLSearchParams(location.search).get("de");
    let ref = "";
    try {
      const u = document.referrer ? new URL(document.referrer) : null;
      if (u && u.hostname === location.hostname && u.pathname !== "/reportar/") ref = u.pathname + u.search;
    } catch {}
    if (de && de.startsWith("/")) setPagina(de);
    else if (ref) setPagina(ref);
  }, []);
  return <ReportForm pagina={pagina} />;
}
