"use client";
import Link from "next/link";
import { useSearchParams } from "next/navigation";
import { useEffect, useMemo, useRef, useState } from "react";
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

type ConsultaOnline =
  | { estado: "encontrado"; url: string; fabricante: string }
  | { estado: "ausente" | "limite" | "conexao" | "erro" };

async function consultarFabricantes(codigo: string): Promise<ConsultaOnline> {
  const res = await fetch(`/api/datasheet.php?q=${encodeURIComponent(codigo)}`, { signal: AbortSignal.timeout(45_000) }).catch(() => null);
  if (!res) return { estado: "conexao" };
  if (res.status === 429) return { estado: "limite" };
  if (!res.ok) return { estado: "erro" };

  const dados = await res.json().catch(() => null);
  if (dados?.achou === false) return { estado: "ausente" };
  if (dados?.achou === true && typeof dados.url === "string" && dados.url.startsWith("https://") && typeof dados.fabricante === "string") {
    return { estado: "encontrado", url: dados.url, fabricante: dados.fabricante };
  }
  return { estado: "erro" };
}

export default function SearchResults({ index }: { index: SearchItem[] }) {
  const q = useSearchParams().get("q") ?? "";
  const norm = normalizeCode(q);
  const [tentativa, setTentativa] = useState(0);
  return <Resultados key={`${norm}:${tentativa}`} index={index} q={q} norm={norm} tentarNovamente={() => setTentativa((n) => n + 1)} />;
}

function Resultados({ index, q, norm, tentarNovamente }: { index: SearchItem[]; q: string; norm: string; tentarNovamente: () => void }) {
  const registrado = useRef(false);
  const estaticos = useMemo(() => search(index, q), [index, q]);
  // Páginas criadas pelo conteúdo automático (servidor), quando a base do build não tem o código.
  const [extra, setExtra] = useState<SearchItem[] | "erro" | null>(null);
  useEffect(() => {
    if (!norm || estaticos.length) return;
    let vivo = true;
    fetch(`/api/codigos.php?q=${encodeURIComponent(norm)}`, { signal: AbortSignal.timeout(12_000) })
      .then((r) => (r.ok ? r.json() : null))
      .catch(() => null)
      .then((itens) => { if (vivo) setExtra(Array.isArray(itens) ? itens : "erro"); });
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
  const [ds, setDs] = useState<Achado[] | "erro" | null>(null);
  useEffect(() => {
    if (!norm) return;
    let vivo = true;
    buscarMarcacoes(norm).then(
      (itens) => { if (vivo) setDs(itens); },
      () => { if (vivo) setDs("erro"); },
    );
    return () => { vivo = false; };
  }, [norm]);
  const achados = Array.isArray(ds) ? ds : [];
  const datasheets = achados.filter((a) => a.t === "d").slice(0, 8);
  const marcados = achados.filter((a) => a.t !== "d");
  // Busca pelo nome da peça (todas as marcações vieram pelo nome): muda o texto do bloco.
  const porNome = marcados.length > 0 && marcados.every((a) => a.como === "peca");
  const carregando = !!norm && ((!estaticos.length && extra === null) || ds === null);
  const baseFalhou = extra === "erro" || ds === "erro";
  const results = estaticos.length ? estaticos : (Array.isArray(extra) ? extra.map((item) => ({ item, kind: "exato" as MatchKind })) : []);

  // Nada na base e parece nome de peça: o servidor procura o datasheet oficial nos sites dos fabricantes
  // (api/datasheet.php) e põe a peça na fila da coleta. Marcação curta (J3Y) não tem datasheet próprio.
  const semNada = !!norm && !carregando && results.length === 0 && achados.length === 0;
  const pedeOnline = semNada && !baseFalhou && /^(?=.*\d)[A-Z0-9]{4,24}$/.test(norm);
  const [online, setOnline] = useState<ConsultaOnline | null>(null);
  useEffect(() => {
    if (!pedeOnline) return;
    let vivo = true;
    consultarFabricantes(norm).then((resultado) => { if (vivo) setOnline(resultado); });
    return () => { vivo = false; };
  }, [pedeOnline, norm]);
  const procurando = pedeOnline && !online;
  const buscaVazia = semNada && !baseFalhou && (!pedeOnline || online?.estado === "ausente");
  const erro = semNada && baseFalhou ? "Não foi possível carregar a base de códigos e datasheets."
    : online?.estado === "limite" ? "A consulta aos fabricantes atingiu o limite temporário. Tente novamente em alguns minutos."
    : online?.estado === "conexao" ? "A consulta aos fabricantes perdeu a conexão ou demorou demais."
    : online?.estado === "erro" ? "A consulta aos fabricantes está temporariamente indisponível."
    : null;

  useEffect(() => {
    if (!norm || carregando || procurando || registrado.current) return;
    const naBase = results.length + achados.length;
    const desfecho = naBase > 0 ? "base" : online?.estado === "encontrado" ? "fabricante" : buscaVazia ? "ausente" : "temporario";
    registrado.current = true;
    track({ tipo: "busca", q: norm.slice(0, 24), resultados: naBase + Number(desfecho === "fabricante"), desfecho });
  }, [norm, carregando, procurando, results.length, achados.length, online, buscaVazia]);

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
      {(carregando || procurando) && (
        <div className="card" style={{ marginTop: 16 }}>
          <Procurando codigo={norm} etapa={carregando ? "Consultando a base de códigos e datasheets…" : "Consultando os sites dos fabricantes…"} />
        </div>
      )}
      {online?.estado === "encontrado" && (
        <section className="ds" aria-labelledby="dso-tit">
          <h2 id="dso-tit">Datasheet oficial de {norm}</h2>
          <p className="muted">PDF encontrado no site do fabricante.</p>
          <ul className="ds-lista">
            <li>
              <div>
                <span className="ds-peca">{norm}</span>
                <small>{online.fabricante} · PDF do fabricante</small>
              </div>
              <a href={online.url} target="_blank" rel="noopener noreferrer">Abrir o PDF</a>
            </li>
          </ul>
        </section>
      )}
      {erro && (
        <div className="card" style={{ marginTop: 16 }}>
          <p role="status">{erro}</p>
          <button className="btn" type="button" onClick={tentarNovamente}>Tentar novamente</button>
        </div>
      )}
      {buscaVazia && (
        <div className="card" style={{ marginTop: 16 }}>
          <p role="status"><b>{pedeOnline ? `Nenhum PDF encontrado para ${norm} nos sites consultados.` : `Nenhum resultado para ${norm} na base.`}</b></p>
          <p className="muted">
            Confira se não há confusão de leitura (O e 0, I e 1, S e 5) e se as letras do fim não são código de data.
          </p>
          <AvisoBusca codigo={norm} />
          <p className="row" style={{ marginTop: 16 }}>
            {iaAtiva ? (
              <Link className="btn" href={`/identificar/?q=${encodeURIComponent(q.trim())}`}>Identificar {norm} pela foto ou texto</Link>
            ) : (
              <Link className="btn" href={`/reportar/?tipo=sugestao&de=${encodeURIComponent("/buscar/?q=" + norm)}`}>Pedir o código {norm}</Link>
            )}
            {pareceCI && !iaAtiva && (
              <a href={`https://www.google.com/search?q=${encodeURIComponent(norm + " datasheet pdf")}`} target="_blank" rel="noopener noreferrer">Procurar o datasheet de {norm}</a>
            )}
            <Link href="/codigo-smd/">Ver os códigos da base</Link>
          </p>
        </div>
      )}
    </>
  );
}
