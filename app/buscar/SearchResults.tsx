"use client";
import Link from "next/link";
import { useSearchParams } from "next/navigation";
import { useEffect, useMemo, useState } from "react";
import SearchBox from "@/components/SearchBox";
import AvisoBusca, { Procurando } from "@/components/AvisoBusca";
import { normalizeCode } from "@/lib/normalize";
import { search, type MatchKind } from "@/lib/search";
import { buscarMarcacoes, linkPdf, type Achado, type ComoAchou } from "@/lib/marcacoes";
import { track } from "@/lib/track";
import type { SearchItem } from "@/lib/types";

const KIND: Record<MatchKind, string> = {
  exato: "Marcação exata",
  part_number: "Pelo nome da peça",
  codigo_de_data: "Sem as letras finais (provável código de data)",
  leitura: "Leitura parecida (O/0, I/1, S/5…)",
};
const COMO: Record<ComoAchou, string> = {
  exato: "Marcação exata",
  comeca: "Marcação com uma letra a mais",
  peca: "Pelo nome da peça",
  serie: "Datasheet da série",
  data: "Sem as letras finais (provável código de data)",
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
  // IA ligada no servidor? Desligada, o botão "Identificar com IA" levava de volta para cá (laço; reporte #2).
  const [iaAtiva, setIaAtiva] = useState(false);
  useEffect(() => {
    fetch("/api/identificar.php?status=1").then((r) => (r.ok ? r.json() : null)).then((j) => setIaAtiva(j?.ativa === true)).catch(() => {});
  }, []);
  // Parece part number (letras e números, 4+ caracteres: ULN2003, LM358, 3845), não marcação curta.
  const pareceCI = norm.length >= 4;
  // Pares extraídos dos datasheets oficiais (cada um com o PDF e a página que provam a marcação).
  const [ds, setDs] = useState<{ q: string; itens: Achado[] } | null>(null);
  useEffect(() => {
    if (!norm) return;
    let vivo = true;
    buscarMarcacoes(norm).then((itens) => { if (vivo) setDs({ q: norm, itens }); });
    return () => { vivo = false; };
  }, [norm]);
  const achados = ds?.q === norm ? ds.itens : [];
  const datasheets = achados.filter((a) => a.t === "d").slice(0, 8);
  const marcados = achados.filter((a) => a.t !== "d");
  // Busca pelo nome da peça (todas as marcações vieram pelo nome): muda o texto do bloco.
  const porNome = marcados.length > 0 && marcados.every((a) => a.como === "peca");
  const pronto = !norm || ((estaticos.length > 0 || extra?.q === norm) && ds?.q === norm);
  const results = estaticos.length ? estaticos : (extra?.q === norm ? extra.itens.map((item) => ({ item, kind: "exato" as MatchKind })) : []);

  // Nada na base e parece nome de peça: o servidor procura o datasheet oficial nos sites dos fabricantes
  // (api/datasheet.php) e põe a peça na fila da coleta. Marcação curta (J3Y) não tem datasheet próprio.
  const semNada = !!norm && pronto && results.length === 0 && achados.length === 0;
  const pedeOnline = semNada && /^(?=.*\d)[A-Z0-9]{4,24}$/.test(norm);
  const [online, setOnline] = useState<{ q: string; achou: boolean; url?: string; fabricante?: string } | null>(null);
  useEffect(() => {
    if (!pedeOnline) return;
    let vivo = true;
    fetch(`/api/datasheet.php?q=${encodeURIComponent(norm)}`)
      .then((r) => (r.ok ? r.json() : null))
      .catch(() => null)
      .then((j) => { if (vivo) setOnline({ q: norm, achou: j?.achou === true && typeof j.url === "string", url: j?.url, fabricante: j?.fabricante }); });
    return () => { vivo = false; };
  }, [pedeOnline, norm]);
  const onlineAqui = online?.q === norm ? online : null;
  const procurando = pedeOnline && !onlineAqui;
  const achouOnline = pedeOnline && onlineAqui?.achou;

  useEffect(() => {
    if (norm && pronto) track({ tipo: "busca", q: norm.slice(0, 24), resultados: results.length + achados.length });
  }, [norm, pronto, results.length, achados.length]);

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
      {norm && datasheets.length > 0 && (
        <section className="ds" aria-labelledby="dsp-tit">
          <h2 id="dsp-tit">Datasheet oficial de {norm}</h2>
          <p className="muted">PDF do fabricante, com pinagem, função e características elétricas.</p>
          <ul className="ds-lista">
            {datasheets.map((a) => (
              <li key={`d-${a.p}-${a.u}`}>
                <div>
                  <span className="ds-peca">{a.p}</span>
                  <small>{a.f}{a.como === "serie" ? " · datasheet da série" : ""}</small>
                </div>
                <a href={a.u} target="_blank" rel="noopener noreferrer">Abrir o PDF</a>
              </li>
            ))}
          </ul>
        </section>
      )}
      {norm && marcados.length > 0 && (
        <section className="ds" aria-labelledby="ds-tit">
          {porNome ? (
            <>
              <h2 id="ds-tit">Código impresso em cada versão de {norm}</h2>
              <p className="muted">Segundo o PDF oficial. A marcação muda com o encapsulamento e a variante.</p>
            </>
          ) : (
            <>
              <h2 id="ds-tit">{results.length ? "Também nos datasheets dos fabricantes" : "Nos datasheets dos fabricantes"}</h2>
              <p className="muted">
                {new Set(marcados.map((a) => a.p)).size === 1 ? "Uma peça usa" : `${new Set(marcados.map((a) => a.p)).size} peças usam`} esta marcação segundo o PDF oficial.
                {marcados.length > 1 && " Confira o encapsulamento e o número de pinos para saber qual é a sua."}
              </p>
            </>
          )}
          <ul className="ds-lista">
            {marcados.map((a) => (
              <li key={`${a.m}-${a.p}-${a.f}`}>
                <div>
                  <b className="mono">{a.m}</b> <span className="ds-peca">{a.p}</span>
                  <small>{a.f}{a.k ? ` · ${a.k}` : ""} · {COMO[a.como]}</small>
                </div>
                <a href={linkPdf(a)} target="_blank" rel="noopener noreferrer">Datasheet, p. {a.g}</a>
              </li>
            ))}
          </ul>
        </section>
      )}
      {procurando && (
        <div className="card" style={{ marginTop: 16 }}>
          <Procurando codigo={norm} />
          <p className="muted small" style={{ marginTop: 10 }}>Ainda não temos esta peça na base. Procurando o datasheet nos sites dos fabricantes; leva alguns segundos.</p>
        </div>
      )}
      {achouOnline && onlineAqui?.url && (
        <section className="ds" aria-labelledby="dso-tit">
          <h2 id="dso-tit">Datasheet oficial de {norm}</h2>
          <p className="muted">Achamos agora no site do fabricante. Vamos ler este PDF e colocar as marcações de {norm} na nossa base.</p>
          <ul className="ds-lista">
            <li>
              <div>
                <span className="ds-peca">{norm}</span>
                <small>{onlineAqui.fabricante} · PDF do fabricante</small>
              </div>
              <a href={onlineAqui.url} target="_blank" rel="noopener noreferrer">Abrir o PDF</a>
            </li>
          </ul>
          <AvisoBusca codigo={norm} />
        </section>
      )}
      {semNada && !procurando && !achouOnline && (
        <div className="card" style={{ marginTop: 16 }}>
          <Procurando codigo={norm} />
          <p style={{ marginTop: 12 }}><b>Ainda não temos o código {norm} revisado.</b> Registramos a busca e vamos pesquisar nos datasheets dos fabricantes.</p>
          <p className="muted">
            {pedeOnline ? "Procuramos nos sites dos fabricantes e ainda não achamos o datasheet. A peça entrou na nossa fila de coleta." : "Registramos esta busca (sem nenhum dado pessoal) para priorizar os próximos códigos."} Confira se não há confusão de leitura (O e 0, I e 1, S e 5) e se as letras do fim não são código de data.
            {pareceCI && !iaAtiva && <> Se {norm} for o nome da peça (e não a marcação), o datasheet do fabricante traz a pinagem e a função. Peça o código e a gente coloca na base.</>}
            {iaAtiva && <> Se for um CI ou part number (ex.: 3845, IRF540), a identificação com IA acha o datasheet e explica a peça.</>}
          </p>
          <AvisoBusca codigo={norm} />
          <p className="row" style={{ marginTop: 16 }}>
            {iaAtiva ? (
              <Link className="btn" href={`/identificar/?q=${encodeURIComponent(q.trim())}`}>Identificar {norm} com IA</Link>
            ) : (
              <Link className="btn" href={`/reportar/?tipo=sugestao&de=${encodeURIComponent("/buscar/?q=" + norm)}`}>Pedir o código {norm}</Link>
            )}
            {pareceCI && !iaAtiva && (
              <a href={`https://www.google.com/search?q=${encodeURIComponent(norm + " datasheet pdf")}`} target="_blank" rel="noopener noreferrer">Procurar o datasheet de {norm}</a>
            )}
            <Link href="/codigo-smd/">Ver os códigos já revisados</Link>
          </p>
        </div>
      )}
    </>
  );
}
