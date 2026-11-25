"use client";
// Identificação por foto ou texto. 1º: leitura grátis da marcação no próprio aparelho (lib/ocr.ts). Se ela for segura,
// a pessoa confirma e buscamos na base. 2º: se não for segura e a IA estiver ativa no servidor, a foto vai sozinha para
// a IA (/api/identificar.php, Claude Haiku 5.5, ~US$ 0,001), que lê a marcação, pergunta o que falta e explica a peça.
import Link from "next/link";
import IconCamera from "./IconCamera";
import { useEffect, useRef, useState } from "react";
import { DEFAULT_ENHANCE, type EnhanceOptions, loadImage, render, toBase64Jpeg } from "@/lib/enhance";
import { normalizeCode } from "@/lib/normalize";
import { LEITURA_SEGURA, type Leitura, lerMarcacao } from "@/lib/ocr";
import { search } from "@/lib/search";
import { track } from "@/lib/track";
import type { SearchItem } from "@/lib/types";

type Conf = "alta" | "media" | "baixa";
interface Resultado {
  status: "identificado" | "precisa_info" | "nao_identificado";
  mensagem: string;
  leitura: string;
  confianca: Conf;
  candidatos: { part_number: string; fabricante: string; tipo: string; encapsulamento: string; confianca: Conf; motivo: string }[];
  perguntas: { pergunta: string; opcoes: string[] }[];
  dicas_foto: string[];
  componente: {
    nome: string; part_number: string; fabricante: string; categoria: string; encapsulamento: string;
    o_que_e: string; como_funciona: string; aplicacoes: string[];
    pinagem: { pino: string; nome: string; funcao: string }[];
    parametros: { nome: string; valor: string }[];
    substitutos: { part_number: string; observacao: string }[];
    cuidados: string[];
  };
  datasheets: { titulo: string; url: string }[];
}
interface Resposta { ok: true; id: number; resultado: Resultado; links_busca: { titulo: string; url: string }[]; pagina_local: string | null }

const CONF_LABEL: Record<Conf, string> = { alta: "Confiança alta", media: "Confiança média", baixa: "Confiança baixa" };
const LOADING = ["Enviando a foto…", "A IA está lendo a marcação…", "Comparando encapsulamento e pinos…", "Escrevendo a explicação…"];

const TIPO: Record<string, string> = { transistor: "Transistor", diodo: "Diodo", regulador: "Regulador", ci: "CI", outro: "Componente" };

export default function Identifier({ initialText = "", index = [] }: { initialText?: string; index?: SearchItem[] }) {
  const [iaAtiva, setIaAtiva] = useState(false);
  const [extraIndex, setExtraIndex] = useState<SearchItem[]>([]);
  const [lendo, setLendo] = useState("");
  const [leituras, setLeituras] = useState<Leitura[] | null>(null);
  const [leitura, setLeitura] = useState("");
  const lidoRef = useRef(""); // o que o leitor leu primeiro (para medir se a pessoa precisou corrigir)
  const inicioRef = useRef(0);
  const [bitmap, setBitmap] = useState<ImageBitmap | null>(null);
  const [opts, setOpts] = useState<EnhanceOptions>(DEFAULT_ENHANCE);
  const [texto, setTexto] = useState(initialText);
  const [consent, setConsent] = useState(false);
  const [loading, setLoading] = useState(false);
  const [step, setStep] = useState(0);
  const [erro, setErro] = useState("");
  const [res, setRes] = useState<Resposta | null>(null);
  const [answers, setAnswers] = useState<Record<number, string>>({});
  const [history, setHistory] = useState<{ pergunta: string; resposta: string }[]>([]);
  const preview = useRef<HTMLCanvasElement | null>(null);
  const fileCam = useRef<HTMLInputElement>(null);
  const fileGal = useRef<HTMLInputElement>(null);
  const resultRef = useRef<HTMLDivElement>(null);

  // Vindo da busca sem resultado (/identificar/?q=3845): já preenche o texto.
  useEffect(() => {
    const q = new URLSearchParams(window.location.search).get("q");
    if (q && !initialText) setTexto(q.slice(0, 300));
  }, [initialText]);

  // IA ligada no servidor? E códigos criados depois do build (páginas do servidor).
  useEffect(() => {
    fetch("/api/identificar.php?status=1").then((r) => (r.ok ? r.json() : null)).then((j) => setIaAtiva(j?.ativa === true)).catch(() => {});
    fetch("/api/codigos.php").then((r) => (r.ok ? r.json() : [])).then((j) => Array.isArray(j) && setExtraIndex(j)).catch(() => {});
  }, []);

  const todos = [...index, ...extraIndex];
  const existe = (t: string) => search(todos, t).some((m) => m.kind === "exato" || m.kind === "part_number");
  const achados = leitura ? search(todos, leitura) : [];

  async function ler() {
    if (!bitmap) return;
    setErro(""); setRes(null); setLeituras(null);
    inicioRef.current = performance.now();
    setLendo("Preparando o leitor (só na primeira vez demora um pouco)…");
    try {
      const out = await lerMarcacao(bitmap, opts, existe, (p) => setLendo(p >= 1 ? "Lendo a marcação…" : `Preparando o leitor… ${Math.round(p * 100)}%`));
      const segura = !!out[0] && out[0].confianca >= LEITURA_SEGURA && existe(out[0].texto);
      lidoRef.current = out[0]?.texto ?? "";
      if (!segura && iaAtiva) {
        // A leitura grátis não deu conta: a IA lê a mesma vista (a pessoa não precisa fazer nada).
        registrar("", false);
        setLendo("");
        await send();
        return;
      }
      setLeituras(segura ? out : out.filter((l) => l.confianca >= LEITURA_SEGURA));
      setLeitura(segura ? out[0].texto : "");
      const calmo = window.matchMedia("(prefers-reduced-motion: reduce)").matches;
      setTimeout(() => resultRef.current?.scrollIntoView({ behavior: calmo ? "auto" : "smooth", block: "start" }), 50);
    } catch {
      setLendo("");
      if (iaAtiva) { await send(); return; } // sem o leitor grátis (aparelho antigo), a IA lê
      setErro("Não consegui carregar o leitor neste aparelho. Digite a marcação no campo abaixo.");
    } finally {
      setLendo("");
    }
  }

  /** Mede o acerto da leitura grátis (anônimo): o que foi lido, o que a pessoa confirmou e se achou na base. */
  function registrar(confirmado: string, achou: boolean) {
    track({ tipo: "ocr", lida: lidoRef.current.slice(0, 14), confirmada: normalizeCode(confirmado).slice(0, 14), achou, ms: Math.round(performance.now() - inicioRef.current) });
  }

  // Prévia da foto tratada
  useEffect(() => {
    if (!bitmap || !preview.current) return;
    const c = render(bitmap, opts, 900);
    const p = preview.current;
    p.width = c.width;
    p.height = c.height;
    p.getContext("2d")!.drawImage(c, 0, 0);
  }, [bitmap, opts]);

  useEffect(() => {
    if (!loading) return;
    const t = setInterval(() => setStep((s) => Math.min(s + 1, LOADING.length - 1)), 6000);
    return () => clearInterval(t);
  }, [loading]);

  async function onFile(f: File | undefined) {
    if (!f) return;
    setErro("");
    try {
      setBitmap(await loadImage(f));
      setOpts(DEFAULT_ENHANCE);
      setRes(null);
      setLeituras(null);
      setLeitura("");
      setHistory([]);
    } catch {
      setErro("Não consegui abrir esta imagem. Tente outra foto (JPG ou PNG).");
    }
  }

  function tapToCenter(e: React.MouseEvent<HTMLCanvasElement>) {
    if (opts.rotate !== 0) return; // o toque só posiciona o recorte na foto sem giro
    const r = e.currentTarget.getBoundingClientRect();
    const fx = (e.clientX - r.left) / r.width;
    const fy = (e.clientY - r.top) / r.height;
    // converte do recorte atual para a foto inteira
    const span = 1 / opts.zoom;
    const x0 = Math.min(Math.max(opts.cx - span / 2, 0), 1 - span);
    const y0 = Math.min(Math.max(opts.cy - span / 2, 0), 1 - span);
    setOpts({ ...opts, cx: x0 + fx * span, cy: y0 + fy * span, zoom: Math.max(opts.zoom, 2) });
  }

  async function send(extra: { pergunta: string; resposta: string }[] = []) {
    const respostas = [...history, ...extra];
    if (!bitmap && !texto.trim()) { setErro("Tire uma foto ou digite o código da peça."); return; }
    setErro("");
    setLoading(true);
    setStep(bitmap ? 0 : 1);
    try {
      const body: Record<string, unknown> = { texto: texto.trim(), respostas, consentimento_foto: consent };
      if (bitmap) body.imagem = toBase64Jpeg(render(bitmap, opts));
      if (res?.resultado.leitura) body.leitura_anterior = res.resultado.leitura;
      const r = await fetch("/api/identificar.php", { method: "POST", headers: { "Content-Type": "application/json" }, body: JSON.stringify(body) });
      const j = await r.json().catch(() => ({
        erro: r.status === 504 || r.status === 502 || r.status === 524
          ? "A análise demorou mais que o servidor aguenta. Tente de novo; com foto, aproxime só o componente."
          : "O servidor respondeu de um jeito inesperado. Tente de novo em instantes.",
      }));
      if (!r.ok || !j.ok) throw new Error(j.erro || "Não foi possível identificar agora.");
      setHistory(respostas);
      setAnswers({});
      setRes(j as Resposta);
      const calmo = window.matchMedia("(prefers-reduced-motion: reduce)").matches;
      setTimeout(() => resultRef.current?.scrollIntoView({ behavior: calmo ? "auto" : "smooth", block: "start" }), 50);
    } catch (e) {
      setErro(e instanceof Error ? e.message : "Erro de conexão. Tente de novo.");
    } finally {
      setLoading(false);
    }
  }

  function buscarTexto() {
    const q = normalizeCode(texto);
    if (!q) { setErro("Digite a marcação da peça ou tire uma foto."); return; }
    const m = search(todos, q);
    if (m.length === 1 && m[0].kind === "exato") { window.location.href = `/codigo-smd/${m[0].item.s}/`; return; }
    if (!m.length && iaAtiva && texto.trim().length > 3) { send(); return; }
    window.location.href = `/buscar/?q=${encodeURIComponent(q)}`;
  }

  function answerAll() {
    const r = res?.resultado;
    if (!r) return;
    const extra = r.perguntas.map((p, i) => ({ pergunta: p.pergunta, resposta: (answers[i] ?? "").trim() })).filter((a) => a.resposta);
    if (!extra.length) { setErro("Responda pelo menos uma pergunta."); return; }
    send(extra);
  }

  function reset() {
    setBitmap(null); setRes(null); setHistory([]); setAnswers({}); setTexto(""); setErro(""); setLeituras(null); setLeitura("");
    if (fileCam.current) fileCam.current.value = "";
    if (fileGal.current) fileGal.current.value = "";
  }

  const r = res?.resultado;
  const comp = r?.componente;
  // "Outras possibilidades" não repete a peça já identificada.
  const principal = (comp?.part_number || r?.leitura || "").toUpperCase();
  const outros = (r?.candidatos ?? []).filter((c) => r?.status !== "identificado" || c.part_number.toUpperCase() !== principal);

  return (
    <div className="ident">
      {/* 1. Foto e texto */}
      <section className="card ident-input">
        <div className="row">
          <button type="button" className="btn" onClick={() => fileCam.current?.click()}><IconCamera /> Tirar foto</button>
          <button type="button" className="btn ghost" onClick={() => fileGal.current?.click()}>Escolher da galeria</button>
          <input ref={fileCam} type="file" accept="image/*" capture="environment" hidden onChange={(e) => onFile(e.target.files?.[0])} />
          <input ref={fileGal} type="file" accept="image/*" hidden onChange={(e) => onFile(e.target.files?.[0])} />
        </div>

        {bitmap && (
          <div className="ident-editor">
            <canvas ref={preview} className="ident-preview" onClick={tapToCenter} aria-label="Prévia da foto tratada. Toque no componente para aproximar." />
            <p className="small muted">Toque na marcação para aproximar: quanto mais a marcação ocupar o quadro, melhor a leitura. Se ela estiver de lado, use Girar.</p>
            <label className="ident-zoom">
              Zoom
              <input type="range" min={1} max={6} step={0.25} value={opts.zoom} onChange={(e) => setOpts({ ...opts, zoom: Number(e.target.value) })} />
            </label>
            <div className="chips" role="group" aria-label="Ajustes da imagem">
              {([["contrast", "Realce"], ["laser", "Laser"], ["sharpen", "Nitidez"], ["gray", "Cinza"], ["invert", "Inverter"]] as const).map(([k, label]) => (
                <button key={k} type="button" className="chip-toggle" aria-pressed={opts[k]} onClick={() => setOpts({ ...opts, [k]: !opts[k] })}>{label}</button>
              ))}
              <button type="button" className="chip-toggle" onClick={() => setOpts({ ...opts, rotate: (((opts.rotate + 90) % 360) as EnhanceOptions["rotate"]) })}>Girar 90°</button>
              <button type="button" className="chip-toggle" onClick={() => setOpts(DEFAULT_ENHANCE)}>Desfazer</button>
            </div>
          </div>
        )}

        {!bitmap && (
        <label className="ident-text">
          Ou digite a marcação ou o part number
          <input
            value={texto}
            onChange={(e) => setTexto(e.target.value)}
            placeholder="Ex.: J3Y, M7, 2TY"
            maxLength={300}
            onKeyDown={(e) => { if (e.key === "Enter") buscarTexto(); }}
          />
        </label>
        )}

        {bitmap && iaAtiva && (
        <label className="ident-text">
          Quer acrescentar algo para a IA? (opcional)
          <input value={texto} onChange={(e) => setTexto(e.target.value)} placeholder="Ex.: está na fonte da TV, perto do trafo" maxLength={300} />
        </label>
        )}

        {bitmap && iaAtiva && (
          <label className="check small">
            <input type="checkbox" checked={consent} onChange={(e) => setConsent(e.target.checked)} />
            <span>Autorizo guardar esta foto para melhorar a identificação (opcional). Sem a autorização, a foto é descartada depois da análise.</span>
          </label>
        )}

        <div className="row">
          {bitmap ? (
            <button type="button" className="btn" disabled={!!lendo || loading} onClick={ler}>{lendo || loading ? "Lendo…" : leituras || res ? "Ler de novo" : "Ler a marcação"}</button>
          ) : (
            <button type="button" className="btn" disabled={loading} onClick={buscarTexto}>Buscar</button>
          )}
          {(bitmap || res || leituras) && <button type="button" className="btn ghost" onClick={reset} disabled={loading || !!lendo}>Começar de novo</button>}
        </div>
        {lendo && <p className="ident-loading" role="status"><span className="spinner" aria-hidden /> {lendo}</p>}
        {loading && <p className="ident-loading" role="status"><span className="spinner" aria-hidden /> {LOADING[step]} <span className="muted small">(pode levar até um minuto)</span></p>}
        {erro && <p className="ident-error" role="alert">{erro}</p>}
      </section>

      {/* 2. Leitura grátis: a pessoa confirma o texto e buscamos na base */}
      {leituras && !r && (
        <section ref={resultRef} className="card ident-read" aria-live="polite">
          <h2>{leituras[0] && leitura === leituras[0].texto ? <>Li na foto: <code>{leitura}</code></> : "Não consegui ler com segurança"}</h2>
          {leituras[0] && leitura === leituras[0].texto ? (
            <p>Está certo? Compare com a peça. Se não for isso, corrija abaixo: letras parecidas, como O e 0 ou I e 1, costumam se confundir.</p>
          ) : (
            <p>Aproxime a marcação até ela ocupar boa parte do quadro, com luz vinda de lado, e leia de novo. Ou digite abaixo o que está escrito na peça.</p>
          )}
          <label className="ident-text">
            O que está escrito na peça
            <input className="reading-input" value={leitura} onChange={(e) => setLeitura(e.target.value.toUpperCase().slice(0, 14))} autoCapitalize="characters" autoComplete="off" spellCheck={false} />
          </label>
          {leituras.length > 1 && (
            <div className="chips" role="group" aria-label="Outras leituras possíveis">
              <span className="small muted">Também pode ser:</span>
              {leituras.filter((l) => l.texto !== leitura).slice(0, 4).map((l) => (
                <button key={l.texto} type="button" className="chip-toggle mono" onClick={() => setLeitura(l.texto)}>{l.texto}</button>
              ))}
            </div>
          )}
          {leitura && (achados.length ? (
            <>
              <h3>Encontrei na base</h3>
              <ul className="results">
                {achados.slice(0, 6).map((m) => (
                  <li key={m.item.s}>
                    <a className="chip" href={`/codigo-smd/${m.item.s}/`} onClick={() => registrar(m.item.c, true)}>
                      <b>{m.item.c}</b> · {TIPO[m.item.t] ?? "Componente"} {m.item.p.join(", ")}
                      {m.kind !== "exato" && <small>{m.kind === "leitura" ? "leitura parecida" : m.kind === "codigo_de_data" ? "sem o código de data" : "part number"}</small>}
                    </a>
                  </li>
                ))}
              </ul>
            </>
          ) : (
            <div className="ident-miss">
              <p>O código <code>{normalizeCode(leitura)}</code> ainda não está na nossa base.</p>
              <div className="row">
                <a className="btn ghost" href={`/buscar/?q=${encodeURIComponent(normalizeCode(leitura))}`} onClick={() => registrar(leitura, false)}>Buscar mesmo assim</a>
                <a className="btn ghost" href={`/reportar/?tipo=identificacao`} data-reportar data-reportar-tipo="identificacao" onClick={() => registrar(leitura, false)}>Pedir este código</a>
                {iaAtiva && <button type="button" className="btn ghost" disabled={loading} onClick={() => { registrar(leitura, false); send(); }}>Analisar com IA</button>}
              </div>
            </div>
          ))}
        </section>
      )}

      {/* 3. Resultado da IA */}
      {r && (
        <div ref={resultRef} className="ident-result">
          {r.status === "precisa_info" && (
            <section className="card ident-ask">
              <h2>Preciso de uma ajuda para ter certeza</h2>
              {r.leitura && <p>Até agora li: <code className="reading">{r.leitura}</code></p>}
              <p>{r.mensagem}</p>
              {r.perguntas.map((p, i) => (
                <div key={i} className="ask">
                  <p className="q">{p.pergunta}</p>
                  {p.opcoes.length > 0 && (
                    <div className="chips">
                      {p.opcoes.map((o) => (
                        <button key={o} type="button" className="chip-toggle" aria-pressed={answers[i] === o} onClick={() => setAnswers({ ...answers, [i]: o })}>{o}</button>
                      ))}
                    </div>
                  )}
                  <input placeholder="Ou escreva a resposta" value={p.opcoes.includes(answers[i] ?? "") ? "" : answers[i] ?? ""} onChange={(e) => setAnswers({ ...answers, [i]: e.target.value })} />
                </div>
              ))}
              {r.dicas_foto.length > 0 && (
                <details>
                  <summary>Dicas para uma foto melhor</summary>
                  <ul>{r.dicas_foto.map((d) => <li key={d}>{d}</li>)}</ul>
                </details>
              )}
              <div className="row">
                <button type="button" className="btn" disabled={loading} onClick={answerAll}>Responder e identificar</button>
                <button type="button" className="btn ghost" disabled={loading} onClick={() => fileCam.current?.click()}>Tirar outra foto</button>
              </div>
            </section>
          )}

          {r.status === "nao_identificado" && (
            <section className="card">
              <h2>Não consegui identificar</h2>
              <p>{r.mensagem}</p>
              {r.dicas_foto.length > 0 && <ul>{r.dicas_foto.map((d) => <li key={d}>{d}</li>)}</ul>}
            </section>
          )}

          {r.status === "identificado" && comp && (
            <>
              <section className="card ident-head">
                <span className={`badge ${r.confianca}`}>{CONF_LABEL[r.confianca]}</span>
                <h2>{comp.nome || comp.part_number}</h2>
                <p className="muted">
                  {[comp.part_number, comp.fabricante, comp.categoria, comp.encapsulamento].filter(Boolean).join(" · ")}
                  {r.leitura && <> · marcação lida: <code>{r.leitura}</code></>}
                </p>
                <p className="answer">{r.mensagem}</p>
                {res.pagina_local && <p><Link href={res.pagina_local}>Ver a página verificada deste código no site →</Link></p>}
                {r.confianca !== "alta" && <p className="warn">Confirme no datasheet antes de trocar a peça: a leitura ou a marcação podem levar a mais de um componente.</p>}
              </section>

              {outros.length > 0 && (
                <section className="card">
                  <h2>Outras possibilidades</h2>
                  <div className="table-wrap"><table className="stack">
                    <thead><tr><th>Peça</th><th>Tipo</th><th>Encapsulamento</th><th>Por quê</th></tr></thead>
                    <tbody>{outros.map((c) => (
                      <tr key={c.part_number + c.fabricante}>
                        <td data-label="Peça"><span><b>{c.part_number}</b>{c.fabricante && <> · {c.fabricante}</>}</span></td>
                        <td data-label="Tipo">{c.tipo}</td>
                        <td data-label="Encapsulamento">{c.encapsulamento}</td>
                        <td data-label="Por quê"><span>{c.motivo} <span className="muted small">({CONF_LABEL[c.confianca].toLowerCase()})</span></span></td>
                      </tr>
                    ))}</tbody>
                  </table></div>
                </section>
              )}

              <section className="card">
                <h2>Datasheet</h2>
                {r.datasheets.length > 0 ? (
                  <ul className="links">{r.datasheets.map((d) => <li key={d.url}><a href={d.url} target="_blank" rel="noopener nofollow">{d.titulo} (PDF)</a></li>)}</ul>
                ) : <p className="muted">Não achei o PDF oficial automaticamente. Procure nos distribuidores abaixo.</p>}
                {res.links_busca.length > 0 && (
                  <p className="small">Buscar em: {res.links_busca.map((l, i) => <span key={l.url}>{i > 0 && " · "}<a href={l.url} target="_blank" rel="noopener nofollow">{l.titulo}</a></span>)}</p>
                )}
              </section>

              {(comp.o_que_e || comp.como_funciona) && (
                <section className="card">
                  <h2>O que é e como funciona</h2>
                  {comp.o_que_e && <p>{comp.o_que_e}</p>}
                  {comp.como_funciona && <p>{comp.como_funciona}</p>}
                  {comp.aplicacoes.length > 0 && (<><h3>Onde é mais usado</h3><ul>{comp.aplicacoes.map((a) => <li key={a}>{a}</li>)}</ul></>)}
                </section>
              )}

              {comp.pinagem.length > 0 && (
                <section className="card">
                  <h2>Pinagem{comp.encapsulamento && ` (${comp.encapsulamento})`}</h2>
                  <div className="table-wrap"><table>
                    <thead><tr><th>Pino</th><th>Nome</th><th>Função</th></tr></thead>
                    <tbody>{comp.pinagem.map((p) => <tr key={p.pino + p.nome}><td><b>{p.pino}</b></td><td><code>{p.nome}</code></td><td>{p.funcao}</td></tr>)}</tbody>
                  </table></div>
                </section>
              )}

              {comp.parametros.length > 0 && (
                <section className="card">
                  <h2>Parâmetros principais</h2>
                  <dl className="params">{comp.parametros.map((p) => <div key={p.nome}><dt>{p.nome}</dt><dd>{p.valor}</dd></div>)}</dl>
                </section>
              )}

              {comp.substitutos.length > 0 && (
                <section className="card">
                  <h2>Substitutos</h2>
                  <ul>{comp.substitutos.map((s) => <li key={s.part_number}><b>{s.part_number}</b>{s.observacao && <>: {s.observacao}</>}</li>)}</ul>
                </section>
              )}

              {comp.cuidados.length > 0 && (
                <section className="card">
                  <h2>Cuidados na troca e no teste</h2>
                  <ul>{comp.cuidados.map((c) => <li key={c}>{c}</li>)}</ul>
                </section>
              )}

              <p className="small muted">
                Resultado gerado por inteligência artificial a partir da foto e de datasheets. Pode conter erros: confira no
                datasheet do fabricante antes de substituir a peça.
              </p>
            </>
          )}
        </div>
      )}
    </div>
  );
}
