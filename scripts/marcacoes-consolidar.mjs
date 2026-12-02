// Consolida o cache do extrator (data/marcacoes/*.json, um arquivo por PDF, NÃO versionado) em poucos arquivos
// versionados por fabricante (data/marcacoes-alta/<fabricante>.json), só com pares de confiança "alta".
// O índice da busca (scripts/marcacoes-indice.mjs) lê só data/marcacoes-alta/, então o build se reproduz a
// partir do git, sem os ~35 mil arquivos do cache. Sem cache (clone novo), não faz nada e mantém o consolidado.
// O campo "linha" (trecho original do PDF) fica só no cache local; o consolidado guarda url + página.
// Uso: node scripts/marcacoes-consolidar.mjs
import fs from "node:fs";
import path from "node:path";
import { ehNomeDePacote } from "./marcacoes-peca.mjs";

const root = process.cwd();
const cache = path.join(root, "data", "marcacoes");
const destino = path.join(root, "data", "marcacoes-alta");
const slug = (s) => String(s || "sem-fabricante").toLowerCase().normalize("NFD").replace(/[̀-ͯ]/g, "").replace(/[^a-z0-9]+/g, "-").replace(/^-|-$/g, "") || "sem-fabricante";

const arquivos = fs.existsSync(cache) ? fs.readdirSync(cache).filter((x) => x.endsWith(".json")).sort() : [];
if (!arquivos.length) {
  console.log("consolidar: sem cache em data/marcacoes/, mantendo data/marcacoes-alta/ como está");
  process.exit(0);
}

const porFab = new Map();
let lidos = 0, invalidos = 0, altas = 0;
for (const f of arquivos) {
  let linhas;
  try { linhas = JSON.parse(fs.readFileSync(path.join(cache, f), "utf8")); } catch { console.warn("ignorado (JSON inválido):", f); invalidos++; continue; }
  lidos++;
  for (const r of linhas) {
    if (r.confianca !== "alta" || ehNomeDePacote(r.peca)) continue;
    const reg = { marcacao: r.marcacao, peca: r.peca, encapsulamento: r.encapsulamento || "", fabricante: r.fabricante, url: r.url, pagina: r.pagina, modo: r.modo, confianca: "alta" };
    const k = slug(r.fabricante);
    (porFab.get(k) ?? porFab.set(k, []).get(k)).push(reg);
    altas++;
  }
}

fs.mkdirSync(destino, { recursive: true });
// Ordem do índice depende da ordem dos registros (o mais curto vence empate), então a ordem do cache é preservada.
// Fabricante grande (TI passa de 25 MB) é dividido pela 1ª letra do nome da peça, para o git não reescrever
// um arquivo gigante a cada mudança.
const LIMITE = 2 * 1024 * 1024;
const partes = new Map();
const linhaDe = (lista) => JSON.stringify(lista).replace(/\},\{/g, "},\n{") + "\n"; // um par por linha: diff legível no git
for (const [k, lista] of porFab) {
  if (JSON.stringify(lista).length <= LIMITE) { partes.set(k, lista); continue; }
  for (const r of lista) {
    const l = (String(r.peca).toUpperCase().match(/[A-Z0-9]/) ?? ["_"])[0].toLowerCase();
    const n = `${k}-${l}`;
    (partes.get(n) ?? partes.set(n, []).get(n)).push(r);
  }
}
const novos = new Set();
for (const [k, lista] of [...partes].sort(([a], [b]) => a.localeCompare(b))) {
  const alvo = path.join(destino, `${k}.json`);
  const texto = linhaDe(lista);
  if (!fs.existsSync(alvo) || fs.readFileSync(alvo, "utf8") !== texto) fs.writeFileSync(alvo, texto);
  novos.add(`${k}.json`);
}
for (const f of fs.readdirSync(destino)) if (f.endsWith(".json") && !novos.has(f)) fs.rmSync(path.join(destino, f));

const kb = [...novos].reduce((s, f) => s + fs.statSync(path.join(destino, f)).size, 0) / 1024;
console.log(`consolidar: ${lidos} arquivos do cache (${invalidos} inválidos) → ${altas} pares de confiança alta em ${novos.size} arquivos (${kb.toFixed(0)} KB) em data/marcacoes-alta/`);
