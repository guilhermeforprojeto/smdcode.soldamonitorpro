// Painel local da coleta de datasheets: iniciar, parar e ver o andamento pelo navegador.
// Uso: npm run coleta  →  http://127.0.0.1:8790
// Roda scripts/marcacoes-extrair.mjs em lotes (RETOMAR=1 SEM_CACHE=1 LIMITE=300) sobre data/fontes-catalogo.json
// até não sobrar PDF. Só escuta no próprio computador. O site publicado só recebe os dados novos depois de
// npm run build e do deploy (ver data/CURADORIA.md).
import http from "node:http";
import fs from "node:fs";
import path from "node:path";
import { spawn } from "node:child_process";

const root = process.cwd();
const PORTA = Number(process.env.PORTA) || 8790;
const LOTE = 300;
const catalogoFile = path.join(root, "data", "fontes-catalogo.json");
const dsFile = path.join(root, "data", "datasheets.json");
const outDir = path.join(root, "data", "marcacoes");
// Fila do site: peças buscadas sem resultado (api/datasheet.php). Baixada com o admin_token do painel do site
// (admin-token.local.txt, fora do git) e lida antes do catálogo.
const pedidosFile = path.join(root, "data", "fontes-pedidos.json");
const SITE = (process.env.SITE_URL ?? "https://consultcibr.arbeltec.com.br").replace(/\/$/, "");
let filaSite = { buscadas: 0, comPdf: 0, sincronizado: null, erro: null };
async function sincronizarFila() {
  const tf = path.join(root, "admin-token.local.txt");
  const token = (process.env.ADMIN_TOKEN ?? (fs.existsSync(tf) ? fs.readFileSync(tf, "utf8") : "")).trim();
  if (token.length < 24) { filaSite.erro = "sem admin-token.local.txt"; return; }
  try {
    const r = await fetch(`${SITE}/admin/?api=fila`, { headers: { "X-Admin-Token": token }, signal: AbortSignal.timeout(30_000) });
    const lista = await r.json();
    if (!Array.isArray(lista)) throw new Error("HTTP " + r.status);
    const fontes = lista.filter((x) => x.url).map((x) => ({ fabricante: x.fabricante, url: x.url, pedido: x.q, vezes: x.vezes }));
    fs.writeFileSync(pedidosFile + ".tmp", JSON.stringify(fontes, null, 1) + "\n");
    fs.renameSync(pedidosFile + ".tmp", pedidosFile);
    filaSite = { buscadas: lista.length, comPdf: fontes.length, sincronizado: new Date().toISOString(), erro: null };
  } catch (e) { filaSite.erro = String(e.message ?? e).slice(0, 120); }
}

// Mesmo nome de saída do extrator (tagDe + nome do arquivo), para saber o que já foi processado.
const tagDe = (url) => (new URL(url).hostname.match(/(ti|onsemi|diodes|keccorp|kec)\.co/)?.[1] ?? new URL(url).hostname.split(".").slice(-2, -1)[0].replace(/[^a-z]/g, ""));
const nomeSaida = (url) => { let n = url.split("/").pop().replace(/[^A-Za-z0-9._-]/g, "_"); if (!n.endsWith(".pdf")) n += ".pdf"; return tagDe(url) + "-" + n.replace(/\.pdf$/, ""); };
const lerJson = (f, padrao) => { try { return JSON.parse(fs.readFileSync(f, "utf8")); } catch { return padrao; } };

// ---- estado ----
let filho = null;
let parando = false;
let lote = 0;
let falhasSeguidas = 0;
let inicio = null;
let pares = null; // pares de confiança alta na base inteira (recontado no fim de cada lote)
const log = [];
const amostras = []; // [hora, feitos] para a velocidade
const registrar = (txt) => {
  const h = new Date().toLocaleTimeString("pt-BR", { hour12: false });
  log.push(`${h}  ${txt}`);
  if (log.length > 200) log.shift();
};

function contarPares() {
  let n = 0;
  for (const f of fs.readdirSync(outDir)) {
    if (!f.endsWith(".json")) continue;
    const l = lerJson(path.join(outDir, f), []);
    for (const r of l) if (r.confianca === "alta") n++;
  }
  pares = n;
}

let cacheEstado = null, cacheHora = 0;
function estado() {
  if (cacheEstado && Date.now() - cacheHora < 2500) return cacheEstado;
  const dadosCatalogo = lerJson(catalogoFile, null);
  const catalogoValido = Array.isArray(dadosCatalogo) && dadosCatalogo.length > 0 && dadosCatalogo.every((f) =>
    f && typeof f.fabricante === "string" && typeof f.url === "string" && URL.canParse(f.url));
  const catalogo = catalogoValido ? dadosCatalogo : [];
  const ds = lerJson(dsFile, {});
  const arquivos = new Set(fs.existsSync(outDir) ? fs.readdirSync(outDir) : []);
  const porFab = {};
  const erros = {};
  let feitos = 0, comPecas = 0;
  for (const f of catalogo) {
    const fab = (porFab[f.fabricante] ??= { total: 0, feitos: 0 });
    fab.total++;
    const d = ds[f.url];
    const feito = d || arquivos.has(nomeSaida(f.url) + ".json");
    if (!feito) continue;
    feitos++;
    fab.feitos++;
    if (d?.erro) erros[d.erro] = (erros[d.erro] ?? 0) + 1;
    else if (d?.pecas?.length) comPecas++;
  }
  const pedidos = lerJson(pedidosFile, []);
  const pedidosPendentes = pedidos.filter((f) => !ds[f.url] && !arquivos.has(nomeSaida(f.url) + ".json")).length;
  const agora = Date.now();
  amostras.push([agora, feitos]);
  while (amostras.length && agora - amostras[0][0] > 10 * 60_000) amostras.shift();
  const [t0, f0] = amostras[0];
  const porMin = filho && agora - t0 > 60_000 ? ((feitos - f0) / (agora - t0)) * 60_000 : null;
  const faltam = catalogo.length - feitos;
  cacheEstado = {
    rodando: !!filho || !!inicio, parando, publicando, ultimaPublicacao, avisar: AVISAR, lote, inicio, filaSite, pedidosPendentes, catalogoValido, total: catalogo.length, feitos, faltam, comPecas, erros, porFab, pares,
    porMin: porMin && porMin > 0 ? Math.round(porMin * 10) / 10 : null,
    restanteMin: porMin && porMin > 0 ? Math.round(faltam / porMin) : null,
    log: log.slice(-60),
  };
  cacheHora = agora;
  return cacheEstado;
}

// ---- publicação automática (sem IA): npm run build → deploy → e-mail ----
// Destinatários do aviso (pedido do dono, 25/11/2026). Dá para trocar com AVISAR="a@x,b@y".
const AVISAR = (process.env.AVISAR ?? "guilherme@systembee.com.br,arthur@arbeleletronica.com.br").split(",").map((x) => x.trim()).filter(Boolean);
let publicando = null; // null ou texto da etapa
let ultimaPublicacao = null;
function rodar(cmd, args, rotulo) {
  return new Promise((ok) => {
    registrar(rotulo + "…");
    // Shell só para o npm no Windows (npm.cmd); o node vai direto (o caminho "C:/Program Files/…" quebra no shell).
    const viaShell = process.platform === "win32" && cmd === "npm";
    const p = spawn(viaShell ? "npm run build" : cmd, viaShell ? [] : args, { cwd: root, shell: viaShell, windowsHide: true, env: { ...process.env, MSYS_NO_PATHCONV: "1" } });
    let fim = "";
    p.on("error", (e) => ok({ codigo: 1, fim: fim + " | " + String(e.message ?? e) }));
    const guarda = (b) => { fim = (fim + b.toString("utf8")).slice(-4000); };
    p.stdout.on("data", guarda);
    p.stderr.on("data", guarda);
    p.on("close", (codigo) => ok({ codigo, fim }));
  });
}
async function avisar(assunto, linhas) {
  const tf = path.join(root, "admin-token.local.txt");
  const token = (process.env.ADMIN_TOKEN ?? (fs.existsSync(tf) ? fs.readFileSync(tf, "utf8") : "")).trim();
  if (token.length < 24) { registrar("E-mail não enviado: falta admin-token.local.txt."); return; }
  try {
    const r = await fetch(SITE + "/admin/?api=avisar", {
      method: "POST", headers: { "X-Admin-Token": token, "Content-Type": "application/json" },
      body: JSON.stringify({ para: AVISAR, assunto, linhas }), signal: AbortSignal.timeout(60_000),
    });
    const j = await r.json().catch(() => ({}));
    const enviados = Object.entries(j.enviado ?? {}).filter(([, v]) => v).map(([k]) => k);
    registrar(enviados.length ? "E-mail enviado para " + enviados.join(", ") + "." : "E-mail não enviado (" + (j.erro ?? "HTTP " + r.status) + ").");
  } catch (e) { registrar("E-mail não enviado: " + String(e.message ?? e).slice(0, 120)); }
}
async function publicar(motivo) {
  if (publicando || filho) return "ocupado";
  try { return await publicarDeVerdade(motivo); }
  catch (e) { registrar("Publicação falhou: " + String(e.message ?? e).slice(0, 160)); return "falhou"; }
  finally { publicando = null; cacheHora = 0; }
}
async function publicarDeVerdade(motivo) {
  const t0 = Date.now();
  publicando = "build";
  cacheHora = 0;
  const build = await rodar("npm", ["run", "build"], "Publicação: gerando o site (npm run build)");
  const indice = (build.fim.match(/índice: [^\n]+/) ?? [""])[0];
  let deploy = { codigo: 1, fim: "" };
  if (build.codigo === 0) {
    publicando = "deploy";
    for (let t = 1; t <= 3 && deploy.codigo !== 0; t++) {
      deploy = await rodar(process.execPath, [path.join(root, "scripts", "deploy.mjs")], `Publicação: enviando para o servidor (tentativa ${t})`);
      if (!/Deploy concluído/.test(deploy.fim)) deploy.codigo = deploy.codigo || 1;
    }
  }
  publicando = motivo ? "aviso" : "concluindo";
  cacheHora = 0;
  const e = estado();
  const min = Math.round((Date.now() - t0) / 60_000);
  const ok = build.codigo === 0 && deploy.codigo === 0;
  ultimaPublicacao = { quando: new Date().toISOString(), ok };
  registrar(ok ? `Publicado no site (${min} min). ${indice}` : "Publicação falhou: " + (build.codigo !== 0 ? "build" : "envio ao servidor") + ".");
  if (!motivo) return ok ? "ok" : "falhou";
  const fmt = (n) => Number(n ?? 0).toLocaleString("pt-BR");
  await avisar(ok ? "ConsultCIBR: base de datasheets atualizada no site" : "ConsultCIBR: a publicação da base falhou", [
    motivo,
    ok ? "O site já está com os dados novos: " + SITE + "/buscar/" : "Confira no servidor a versão disponível. Detalhe no fim desta mensagem.",
    `Datasheets lidos: ${fmt(e.feitos)} de ${fmt(e.total)} do catálogo (TI e onsemi). Com peças identificadas: ${fmt(e.comPecas)}.`,
    `Pares marcação → peça na base: ${fmt(e.pares)}.`,
    indice ? "Na busca do site: " + indice.replace(/^índice: /, "") + "." : "",
    Object.keys(e.erros).length ? "Não aproveitados: " + Object.entries(e.erros).map(([m, n]) => `${m} (${fmt(n)})`).join("; ") + "." : "",
    ok ? "" : (build.codigo !== 0 ? build.fim : deploy.fim).split("\n").filter(Boolean).slice(-6).join(" | "),
    "Aviso automático do painel da coleta (sem IA).",
  ].filter(Boolean));
  return ok ? "ok" : "falhou";
}

let ultimaSinc = 0;
async function proximoLote() {
  if (parando) { parando = false; inicio = null; cacheHora = 0; registrar("Coleta parada."); return; }
  if (Date.now() - ultimaSinc > 5 * 60_000) {
    ultimaSinc = Date.now();
    await sincronizarFila();
    if (filaSite.erro) registrar("Fila do site: " + filaSite.erro);
  }
  if (parando) { parando = false; inicio = null; cacheHora = 0; registrar("Coleta parada."); return; }
  const e = (cacheHora = 0, estado());
  if (!e.catalogoValido || (filaSite.erro && e.faltam === 0 && !e.pedidosPendentes)) {
    inicio = null;
    cacheHora = 0;
    registrar(e.catalogoValido ? "Coleta pausada. Sincronize a fila antes de concluir a publicação automática." : "Coleta pausada. Confira o arquivo do catálogo.");
    ultimaSinc = 0;
    return;
  }
  if (e.pedidosPendentes > 0) {
    lote++;
    registrar(`Lote ${lote}: ${e.pedidosPendentes} peça(s) pedida(s) no site primeiro.`);
    rodarLote(pedidosFile);
    return;
  }
  if (e.faltam <= 0) {
    registrar("Catálogo inteiro processado. Publicando sozinho…");
    inicio = null;
    cacheHora = 0;
    publicar("A coleta do catálogo terminou.");
    return;
  }
  lote++;
  registrar(`Lote ${lote} começou (até ${LOTE} PDFs; faltam ${e.faltam.toLocaleString("pt-BR")}).`);
  rodarLote(catalogoFile);
}
function rodarLote(arquivo) {
  filho = spawn(process.execPath, [path.join(root, "scripts", "marcacoes-extrair.mjs"), arquivo], {
    cwd: root, env: { ...process.env, RETOMAR: "1", SEM_CACHE: "1", LIMITE: String(LOTE) }, windowsHide: true,
  });
  cacheHora = 0; // o estado calculado antes do spawn dizia "parado"
  const linhas = (buf, deErro) => {
    for (const l of buf.toString("utf8").split(/\r?\n/)) {
      const t = l.trim();
      if (!t) continue;
      if (/^…|^Datasheets|^Total/.test(t)) registrar(t);
      else if (deErro && /error|erro/i.test(t)) registrar("Erro: " + t.slice(0, 200));
    }
  };
  filho.stdout.on("data", (b) => linhas(b, false));
  filho.stderr.on("data", (b) => linhas(b, true));
  filho.on("error", (err) => registrar("Falha ao iniciar o extrator: " + err.message));
  filho.on("close", (codigo) => {
    filho = null;
    cacheHora = 0;
    if (parando) { parando = false; registrar("Coleta parada. O que já foi lido está salvo; Iniciar continua de onde parou."); inicio = null; return; }
    if (codigo === 0) { falhasSeguidas = 0; registrar(`Lote ${lote} terminou.`); }
    else {
      falhasSeguidas++;
      registrar(`Lote ${lote} terminou com erro (código ${codigo}).`);
      // Só um e-mail, no fim (pedido do dono, 25/11/2026). Erro no meio (internet caiu, site fora): espera 15 min e
      // tenta de novo. Se continuar falhando por ~3 h (12 lotes), encerra assim mesmo: publica o que já tem e avisa.
      if (falhasSeguidas >= 12) {
        registrar("12 lotes seguidos com erro: encerrando a coleta e publicando o que já foi lido.");
        inicio = null;
        cacheHora = 0;
        publicar("A coleta foi encerrada antes do fim porque os últimos lotes deram erro seguidos (por umas 3 horas). A publicação dos dados já lidos foi solicitada. Para continuar, abra o painel (npm run coleta) e clique em Iniciar: ele segue de onde parou.");
        return;
      }
      if (falhasSeguidas % 3 === 0) {
        registrar(`${falhasSeguidas} lotes seguidos com erro: esperando 15 min para tentar de novo.`);
        try { contarPares(); } catch {}
        setTimeout(proximoLote, 15 * 60_000);
        return;
      }
    }
    try { contarPares(); } catch {}
    setTimeout(proximoLote, 2000);
  });
}

function iniciar() {
  if (publicando) return "publicação em andamento";
  if (filho || inicio) return "já está rodando";
  if (!fs.existsSync(catalogoFile)) return "falta data/fontes-catalogo.json (rode node scripts/catalogo-descobrir.mjs)";
  parando = false;
  falhasSeguidas = 0;
  inicio = new Date().toISOString();
  amostras.length = 0;
  registrar("Coleta iniciada.");
  proximoLote();
  return "ok";
}
function parar() {
  if (!filho && !inicio) return "não está rodando";
  parando = true;
  if (!filho) { registrar("Parando…"); cacheHora = 0; return "ok"; }
  registrar("Parando… (o PDF em andamento é descartado; o resto fica salvo)");
  filho.kill();
  cacheHora = 0;
  return "ok";
}

// ---- página ----
const PAGINA = String.raw`<!doctype html>
<html lang="pt-BR"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title>Coleta de datasheets · ConsultCIBR</title>
<link rel="icon" href="data:image/svg+xml,%3Csvg xmlns=%22http://www.w3.org/2000/svg%22 viewBox=%220 0 24 24%22%3E%3Crect x=%222%22 y=%222%22 width=%2220%22 height=%2220%22 rx=%225%22 fill=%22%232563EB%22/%3E%3C/svg%3E">
<style>
:root { --azul:#2563EB; --marinho:#0B1220; --bg:#F5F7FB; --surface:#fff; --text:#0B1220; --muted:#4B5565; --border:#D9DEE7;
  --ok:#15803D; --ok-bg:#E8F5EC; --erro:#B42318; --erro-bg:#FDECEA; --radius:16px; --pad:16px; --radius-in:max(calc(var(--radius) - var(--pad)), 4px); --radius-ctl:8px; color-scheme: light dark; }
@media (prefers-color-scheme: dark) { :root { --bg:#0B1220; --surface:#111A2E; --text:#E7ECF5; --muted:#A3AEC2; --border:#24314D;
  --azul:#6E9BFF; --ok:#5BD38A; --ok-bg:#12301F; --erro:#FF8A80; --erro-bg:#3A1714; } }
* { box-sizing: border-box; }
body { margin:0; background:var(--bg); color:var(--text); font: 16px/1.5 Inter, system-ui, -apple-system, "Segoe UI", sans-serif; }
.topo { background:var(--marinho); color:#fff; padding:20px 16px; }
.topo .w, main { max-width: 960px; margin: 0 auto; }
.rotulo { font: 600 12px/1 ui-monospace, "Cascadia Mono", Consolas, monospace; letter-spacing:.12em; text-transform:uppercase; color:#9DB6FF; }
h1 { margin:8px 0 0; font-size: clamp(1.4rem, 4vw, 1.9rem); text-wrap: balance; }
main { padding: 20px 16px 48px; display:grid; gap:16px; }
.card { background:var(--surface); border:1px solid var(--border); border-radius:var(--radius); padding:var(--pad); }
@supports (corner-shape: squircle) { .card { corner-shape: squircle; } }
.linha { display:flex; flex-wrap:wrap; gap:12px; align-items:center; justify-content:space-between; }
.pilula { display:inline-flex; align-items:center; gap:8px; padding:4px 12px; border-radius:999px; font-weight:600; font-size:.9rem; border:1px solid var(--border); }
.pilula.on { color:var(--ok); background:var(--ok-bg); border-color:currentColor; }
.bola { width:8px; height:8px; border-radius:50%; background:currentColor; }
.botoes { display:flex; gap:8px; flex-wrap:wrap; }
button { font:inherit; font-weight:600; min-height:44px; padding:0 20px; border-radius:var(--radius-ctl); border:1px solid var(--border); background:var(--surface); color:var(--text); cursor:pointer; }
button.prim { background:var(--azul); border-color:var(--azul); color:#fff; }
button:disabled { opacity:.45; cursor:not-allowed; }
button:focus-visible { outline: 3px solid var(--azul); outline-offset: 2px; }
.barra { height:12px; border-radius:var(--radius-in); background:var(--bg); border:1px solid var(--border); overflow:hidden; margin:12px 0 6px; }
.barra > div { height:100%; background:var(--azul); width:0; }
@media (prefers-reduced-motion: no-preference) { .barra > div { transition: width .6s ease; } }
.num { font-variant-numeric: tabular-nums; }
.grade { display:grid; grid-template-columns: repeat(auto-fit, minmax(170px, 1fr)); gap:12px; }
.grade div { border:1px solid var(--border); border-radius:var(--radius-in); padding:12px; }
.grade b { display:block; font-size:1.35rem; }
.grade small, .muted { color:var(--muted); }
h2 { margin:0 0 8px; font-size:1.05rem; }
table { width:100%; border-collapse:collapse; font-variant-numeric: tabular-nums; }
td, th { text-align:left; padding:8px 4px; border-top:1px solid var(--border); }
th { color:var(--muted); font-weight:600; font-size:.85rem; border-top:0; }
td:last-child, th:last-child { text-align:right; }
pre { margin:0; max-height:320px; overflow:auto; font: 13px/1.6 ui-monospace, "Cascadia Mono", Consolas, monospace; white-space:pre-wrap; color:var(--muted); }
.aviso { color:var(--erro); background:var(--erro-bg); border:1px solid currentColor; border-radius:var(--radius-in); padding:8px 12px; margin-top:12px; display:none; }
p { max-width: 70ch; margin: 0; }
</style></head><body>
<header class="topo"><div class="w"><span class="rotulo">ConsultCIBR · local</span><h1>Coleta de datasheets</h1></div></header>
<main>
  <section class="card">
    <div class="linha">
      <span id="pilula" class="pilula"><span class="bola"></span><span id="sit">Carregando…</span></span>
      <div class="botoes">
        <button id="ini" class="prim" type="button">Iniciar</button>
        <button id="par" type="button">Parar</button>
        <button id="pub" type="button" title="Gera o site com o que já foi coletado e envia ao servidor">Publicar agora</button>
      </div>
    </div>
    <div class="barra" role="progressbar" aria-label="Progresso da coleta" aria-valuemin="0" aria-valuemax="100" id="barra"><div id="enche"></div></div>
    <p class="num muted" id="resumo">—</p>
    <p class="muted" id="pubinfo" style="margin-top:6px"></p>
    <div class="aviso" id="aviso" role="alert"></div>
  </section>
  <section class="grade num" aria-label="Números">
    <div><small>Lidos</small><b id="feitos">—</b></div>
    <div><small>Faltam</small><b id="faltam">—</b></div>
    <div><small>Velocidade</small><b id="vel">—</b></div>
    <div><small>Tempo restante</small><b id="eta">—</b></div>
    <div><small>Pares marcação → peça</small><b id="pares">—</b></div>
    <div><small>Datasheets com peças</small><b id="pecas">—</b></div>
    <div><small>Pedidos do site (a ler)</small><b id="pedidos">—</b></div>
  </section>
  <section class="card"><h2>Por fabricante</h2><table><thead><tr><th>Fabricante</th><th>Lidos</th><th>%</th></tr></thead><tbody id="fabs"></tbody></table></section>
  <section class="card"><h2>Não aproveitados</h2><table><thead><tr><th>Motivo</th><th>PDFs</th></tr></thead><tbody id="erros"></tbody></table>
    <p class="muted" style="margin-top:8px">"robots.txt" = o site do fabricante não permite download automático; respeitamos.</p></section>
  <section class="card"><h2>Mensagens</h2><pre id="log" aria-live="polite"></pre></section>
  <p class="muted">Os dados novos entram no site depois de <code>npm run build</code> e do deploy.</p>
</main>
<script>
const $ = (id) => document.getElementById(id);
const fmt = (n) => n == null ? "—" : Number(n).toLocaleString("pt-BR");
const tempo = (min) => min == null ? "—" : min < 60 ? min + " min" : Math.floor(min / 60) + " h " + (min % 60) + " min";
let ocupado = false;
async function acao(qual) {
  if (ocupado) return; ocupado = true;
  try {
    const r = await fetch("/api/" + qual, { method: "POST", headers: { "X-Coleta": "1" } });
    const j = await r.json();
    $("aviso").style.display = j.resultado === "ok" ? "none" : "block";
    $("aviso").textContent = j.resultado === "ok" ? "" : j.resultado;
  } catch { $("aviso").style.display = "block"; $("aviso").textContent = "O painel não respondeu. Ele ainda está rodando no terminal?"; }
  ocupado = false; atualizar();
}
$("ini").onclick = () => acao("iniciar");
$("par").onclick = () => acao("parar");
$("pub").onclick = () => acao("publicar");
async function atualizar() {
  let e;
  try { e = await (await fetch("/api/estado")).json(); } catch { $("sit").textContent = "Painel desligado"; $("pilula").className = "pilula"; return; }
  const pct = e.total ? (100 * e.feitos / e.total) : 0;
  const etapas = { build: "Publicando · gerando o site", deploy: "Publicando · enviando ao servidor", aviso: "Enviando aviso da coleta", concluindo: "Concluindo publicação" };
  $("sit").textContent = etapas[e.publicando] || (e.parando ? "Parando…" : e.rodando ? "Rodando · lote " + e.lote : "Parado");
  $("pilula").className = "pilula" + (e.rodando ? " on" : "");
  $("ini").disabled = e.rodando || !!e.publicando; $("par").disabled = !e.rodando || e.parando; $("pub").disabled = e.rodando || !!e.publicando;
  $("pubinfo").textContent = "Ao terminar tudo, publica sozinho e só então avisa " + e.avisar.join(" e ") + "." + (e.ultimaPublicacao ? " Última publicação: " + new Date(e.ultimaPublicacao.quando).toLocaleString("pt-BR") + (e.ultimaPublicacao.ok ? "" : " (falhou)") + "." : "");
  $("enche").style.width = pct.toFixed(2) + "%"; $("barra").setAttribute("aria-valuenow", pct.toFixed(1));
  $("resumo").textContent = fmt(e.feitos) + " de " + fmt(e.total) + " datasheets do catálogo (" + pct.toFixed(1).replace(".", ",") + "%)";
  $("feitos").textContent = fmt(e.feitos); $("faltam").textContent = fmt(e.faltam);
  $("vel").textContent = e.porMin == null ? "—" : String(e.porMin).replace(".", ",") + "/min";
  $("eta").textContent = tempo(e.restanteMin);
  $("pares").textContent = fmt(e.pares); $("pecas").textContent = fmt(e.comPecas);
  $("pedidos").textContent = e.filaSite.sincronizado ? fmt(e.pedidosPendentes) + " de " + fmt(e.filaSite.buscadas) : (e.filaSite.erro ? "sem acesso" : "—");
  $("fabs").innerHTML = Object.entries(e.porFab).map(([f, x]) => "<tr><td>" + f + "</td><td>" + fmt(x.feitos) + " / " + fmt(x.total) + "</td><td>" + (100 * x.feitos / x.total).toFixed(1).replace(".", ",") + "%</td></tr>").join("");
  const er = Object.entries(e.erros).sort((a, b) => b[1] - a[1]);
  $("erros").innerHTML = er.length ? er.map(([m, n]) => "<tr><td>" + m.replace(/</g, "&lt;") + "</td><td>" + fmt(n) + "</td></tr>").join("") : "<tr><td class=muted>Nenhum</td><td></td></tr>";
  const pre = $("log"), noFim = pre.scrollTop + pre.clientHeight >= pre.scrollHeight - 8;
  pre.textContent = e.log.join("\n") || "Nada ainda.";
  if (noFim) pre.scrollTop = pre.scrollHeight;
}
atualizar(); setInterval(atualizar, 3000);
</script></body></html>`;

const servidor = http.createServer((req, res) => {
  // Só aceita quem chama pelo próprio computador (evita que um site aberto no navegador acione a coleta).
  const host = (req.headers.host ?? "").replace(/:\d+$/, "");
  if (!["127.0.0.1", "localhost"].includes(host)) { res.writeHead(403).end(); return; }
  const json = (obj, cod = 200) => { res.writeHead(cod, { "Content-Type": "application/json; charset=utf-8", "Cache-Control": "no-store" }); res.end(JSON.stringify(obj)); };
  if (req.method === "GET" && req.url === "/") { res.writeHead(200, { "Content-Type": "text/html; charset=utf-8" }); res.end(PAGINA); return; }
  if (req.method === "GET" && req.url === "/api/estado") return json(estado());
  if (req.method === "POST" && req.url === "/api/publicar") {
    if (req.headers["x-coleta"] !== "1") return json({ resultado: "pedido recusado" }, 403);
    if (filho || inicio) return json({ resultado: "pare a coleta antes de publicar" });
    if (publicando) return json({ resultado: "já está publicando" });
    publicar(null); // manual: publica sem e-mail (o e-mail é só o do fim da coleta)
    return json({ resultado: "ok" });
  }
  if (req.method === "POST" && (req.url === "/api/iniciar" || req.url === "/api/parar")) {
    if (req.headers["x-coleta"] !== "1") return json({ resultado: "pedido recusado" }, 403);
    cacheHora = 0;
    return json({ resultado: req.url.endsWith("iniciar") ? iniciar() : parar() });
  }
  res.writeHead(404).end();
});
servidor.listen(PORTA, "127.0.0.1", () => {
  const url = `http://127.0.0.1:${PORTA}`;
  console.log(`Painel da coleta: ${url}  (Ctrl+C fecha o painel e para a coleta)`);
  if (process.platform === "win32" && process.argv.includes("--abrir")) {
    const navegador = spawn("rundll32.exe", ["url.dll,FileProtocolHandler", url], { windowsHide: true, stdio: "ignore" });
    navegador.on("error", () => console.log(`Abra o painel no navegador: ${url}`));
  }
  registrar("Painel aberto.");
  try { contarPares(); } catch {}
});
const sair = () => { if (filho) { parando = true; filho.kill(); } process.exit(0); };
process.on("SIGINT", sair);
process.on("SIGTERM", sair);
