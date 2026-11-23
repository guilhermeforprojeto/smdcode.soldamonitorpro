import type { Metadata } from "next";
import { Suspense } from "react";
import { getSearchIndex } from "@/lib/data";
import SearchResults from "./SearchResults";

export const metadata: Metadata = {
  title: "Buscar código SMD",
  robots: { index: false, follow: true },
  alternates: { canonical: "/buscar/" },
};

export default function BuscarPage() {
  return (
    <Suspense fallback={<p className="muted">Carregando…</p>}>
      <SearchResults index={getSearchIndex()} />
    </Suspense>
  );
}
