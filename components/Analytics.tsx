"use client";
// Analytics próprio: uma "visita" por página vista, gravada em /api/evento.php (SQLite).
// Sem cookie, sem IP, sem identificador. A 1ª página da aba (sessionStorage) conta como nova visita.
// Para não contar as próprias visitas: localStorage "smd_ignorar" = "1" (o painel liga isso).
import { useEffect } from "react";
import { usePathname } from "next/navigation";
import { track } from "@/lib/track";

function store(kind: "local" | "session", key: string, value?: string): string | null {
  try {
    const s = kind === "local" ? window.localStorage : window.sessionStorage;
    if (value !== undefined) s.setItem(key, value);
    return s.getItem(key);
  } catch {
    return null;
  }
}

export default function Analytics() {
  const pathname = usePathname();
  useEffect(() => {
    if (!pathname || location.hostname === "localhost" || location.hostname === "127.0.0.1") return;
    if (store("local", "smd_ignorar") === "1") return;

    const nova = store("session", "smd_v") === null;
    if (nova) store("session", "smd_v", "1");

    let origem = "";
    try {
      const ref = document.referrer ? new URL(document.referrer).hostname : "";
      if (ref && ref !== location.hostname) origem = ref.replace(/^www\./, "");
    } catch {}
    const utm = new URLSearchParams(location.search).get("utm_source") ?? "";
    const w = window.innerWidth;
    const aparelho = w < 768 ? "celular" : w < 1100 ? "tablet" : "desktop";

    // Origem e utm só valem para a entrada no site.
    track({ tipo: "visita", pagina: pathname.toLowerCase(), origem: nova ? origem : "", utm: nova ? utm : "", aparelho, nova });
  }, [pathname]);
  return null;
}
