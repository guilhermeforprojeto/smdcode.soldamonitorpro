"use client";
// Identificação por foto ou texto: trata a imagem no aparelho, manda para /api/identificar.php,
// faz perguntas guiadas quando a leitura não é segura e mostra peça, datasheet e explicação.
import Link from "next/link";
import IconCamera from "./IconCamera";
import { useEffect, useRef, useState } from "react";
import { DEFAULT_ENHANCE, type EnhanceOptions, loadImage, render, toBase64Jpeg } from "@/lib/enhance";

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
const LOADING = ["Tratando a foto…", "Lendo a marcação…", "Comparando encapsulamento e pinos…", "Procurando o datasheet oficial…", "Escrevendo a explicação…"];

export default function Identifier({ initialText = "" }: { initialText?: string }) {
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

  function answerAll() {
    const r = res?.resultado;
    if (!r) return;
    const extra = r.perguntas.map((p, i) => ({ pergunta: p.pergunta, resposta: (answers[i] ?? "").trim() })).filter((a) => a.resposta);
    if (!extra.length) { setErro("Responda pelo menos uma pergunta."); return; }
    send(extra);
  }

  function reset() {
    setBitmap(null); setRes(null); setHistory([]); setAnswers({}); setTexto(""); setErro("");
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
            <p className="small muted">Toque no componente para aproximar. A foto vai assim para a análise.</p>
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

        <label className="ident-text">
          {bitmap ? "Quer acrescentar algo? (opcional)" : "Ou digite o código, o part number ou a sua dúvida"}
          <input
            value={texto}
            onChange={(e) => setTexto(e.target.value)}
            placeholder={bitmap ? "Ex.: está na fonte da TV, perto do trafo" : "Ex.: 3845, J3Y, IRF540, como funciona o TL494"}
            maxLength={300}
            onKeyDown={(e) => { if (e.key === "Enter" && !loading) send(); }}
          />
        </label>

        {bitmap && (
          <label className="check small">
            <input type="checkbox" checked={consent} onChange={(e) => setConsent(e.target.checked)} />
            <span>Autorizo guardar esta foto para melhorar a identificação (opcional). Sem a autorização, a foto é descartada depois da análise.</span>
          </label>
        )}

        <div className="row">
          <button type="button" className="btn" disabled={loading} onClick={() => send()}>{loading ? "Analisando…" : "Identificar"}</button>
          {(bitmap || res) && <button type="button" className="btn ghost" onClick={reset} disabled={loading}>Começar de novo</button>}
        </div>
        {loading && <p className="ident-loading" role="status"><span className="spinner" aria-hidden /> {LOADING[step]} <span className="muted small">(pode levar até um minuto)</span></p>}
        {erro && <p className="ident-error" role="alert">{erro}</p>}
      </section>

      {/* 2. Resultado */}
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
