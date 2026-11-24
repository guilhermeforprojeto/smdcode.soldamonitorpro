"use client";
import Link from "next/link";
import { useSearchParams } from "next/navigation";
import { useEffect, useMemo, useState } from "react";
import SearchBox from "@/components/SearchBox";
import { normalizeCode } from "@/lib/normalize";
import { search, type MatchKind } from "@/lib/search";
import { track } from "@/lib/track";
import type { SearchItem } from "@/lib/types";

const KIND: Record<MatchKind, string> = {
  exato: "Marcação exata",
  part_number: "Pelo nome da peça",
  codigo_de_data: "Sem as letras finais (provável código de data)",
  leitura: "Leitura parecida (O/0, I/1, S/5…)",
};
const TYPE: Record<string, string> = { transistor: "Transistor", diodo: "Diodo", regulador: "Regulador", ci: "CI", outro: "Componente" };

export default function SearchResults({ index }: { index: SearchItem[] }) {
  const q = useSearchParams().get("q") ?? "";
  const norm = normalizeCode(q);
  const estaticos = useMemo(() => search(index, q), [index, q]);
  // Páginas criadas pelo conteúdo automático (servidor), quando a base do build não tem o código.
  const [extra, setExtra] = useState<{ q: string; itens: SearchItem[] } | null>(null);
  useEffect(() => {
    if (!norm || estaticos.length) return;
    let vivo = true;
    fetch(`/api/codigos.php?q=${encodeURIComponent(norm)}`)
      .then((r) => (r.ok ? r.json() : []))
      .catch(() => [])
      .then((itens: SearchItem[]) => { if (vivo) setExtra({ q: norm, itens: Array.isArray(itens) ? itens : [] }); });
    return () => { vivo = false; };
  }, [norm, estaticos.length]);
  const pronto = !norm || estaticos.length > 0 || extra?.q === norm;
  const results = estaticos.length ? estaticos : (extra?.q === norm ? extra.itens.map((item) => ({ item, kind: "exato" as MatchKind })) : []);

  useEffect(() => {
    if (norm && pronto) track({ tipo: "busca", q: norm.slice(0, 24), resultados: results.length });
  }, [norm, pronto, results.length]);

  return (
    <>
      <h1>{norm ? <>Resultado para <span className="mono">{norm}</span></> : "Buscar código SMD"}</h1>
      <SearchBox key={q} initial={q} autoFocus={!norm} />
      {norm && results.length > 0 && (
        <ul className="results">
          {results.map((r) => (
            <li key={r.item.s}>
              {estaticos.length ? (
                <Link className="chip" href={`/codigo-smd/${r.item.s}/`}>
                  <b>{r.item.c}</b> · {TYPE[r.item.t]} {r.item.p.join(", ")}
                  <small>{KIND[r.kind]}</small>
                </Link>
              ) : (
                // Página criada pelo servidor (sem dados do Next): navegação comum.
                <a className="chip" href={`/codigo-smd/${r.item.s}/`}>
                  <b>{r.item.c}</b> · {TYPE[r.item.t]} {r.item.p.join(", ")}
                  <small>{KIND[r.kind]}</small>
                </a>
              )}
            </li>
          ))}
        </ul>
      )}
      {norm && pronto && results.length === 0 && (
        <div className="card" style={{ marginTop: 16 }}>
          <p><b>Ainda não temos o código {norm} revisado.</b></p>
          <p className="muted">
            Registramos esta busca (sem nenhum dado pessoal) para priorizar os próximos códigos. Confira se não há confusão de leitura (O e 0, I e 1, S e 5) e se as letras do fim não são código de data.
            Se for um CI ou part number (ex.: 3845, IRF540), a identificação com IA acha o datasheet e explica a peça.
          </p>
          <p className="row">
            <Link className="btn" href={`/identificar/?q=${encodeURIComponent(q.trim())}`}>Identificar {norm} com IA</Link>
            <Link href="/codigo-smd/">Ver os códigos já revisados</Link>
          </p>
        </div>
      )}
    </>
  );
}
