// Índice da busca a partir dos pares consolidados dos datasheets (data/marcacoes-alta/*.json, gerado por
// scripts/marcacoes-consolidar.mjs a partir do cache data/marcacoes/; ver data/CURADORIA.md).
// Roda depois do next build. Só entram pares de confiança "alta". Divide em arquivos pequenos pelas 2 primeiras
// letras, para a busca baixar só o pedaço que precisa (escala para centenas de milhares de pares):
//   out/m/<AB>.json   → por marcação   (busca "A48" baixa m/A4.json)
//   out/m/p-<AB>.json → por part number (busca "BZX84" baixa m/p-BZ.json)
// Registro: { m: marcação, p: peça, f: fabricante, k: encapsulamento, u: url do PDF, g: página }
import fs from "node:fs";
import path from "node:path";

const root = process.cwd();
const dir = path.join(root, "data", "marcacoes-alta");
const out = path.join(root, "out", "m");
const norm = (s) => String(s).toUpperCase().replace(/[^A-Z0-9]/g, "");
const semPrefixo = (s) => s.replace(/^[A-Z]{1,3}(?=\d)/, "");
const shard = (s) => (s.slice(0, 2) || "_").padEnd(2, "_");

const vistos = new Map();
const regs = [];
for (const f of fs.existsSync(dir) ? fs.readdirSync(dir).filter((x) => x.endsWith(".json")) : []) {
  let linhas;
  try { linhas = JSON.parse(fs.readFileSync(path.join(dir, f), "utf8")); } catch { console.warn("ignorado (JSON inválido):", f); continue; }
  for (const r of linhas) {
    if (r.confianca !== "alta") continue;
    // Variantes de pedido (rolo, tubo, sufixos G4/E4) da mesma marcação e encapsulamento viram uma linha só,
    // com o nome de pedido mais curto (TL431ACDBZR, não TL431ACDBZRG4).
    // Só agrupa linhas de tabela "orderable" (variantes de pedido); peças discretas diferentes nunca se juntam.
    const k = r.modo === "orderable" ? `${norm(r.marcacao)}|${r.encapsulamento}|${r.fabricante}` : `${norm(r.marcacao)}|${norm(r.peca)}|${r.fabricante}`;
    const novo = { m: norm(r.marcacao), p: r.peca, f: r.fabricante, k: r.encapsulamento || "", u: r.url, g: r.pagina };
    if (vistos.has(k)) {
      const i = vistos.get(k);
      if (novo.p.length < regs[i].p.length || (novo.p.length === regs[i].p.length && novo.p < regs[i].p)) regs[i] = novo; // desempate fixo: o índice não depende da ordem dos arquivos
      continue;
    }
    vistos.set(k, regs.length);
    regs.push(novo);
  }
}

// Datasheets pelo nome da peça (data/datasheets.json, do extrator): registro sem marcação (m = ""), t = "d".
const dsFile = path.join(root, "data", "datasheets.json");
const dsVistos = new Set();
let nDs = 0;
if (fs.existsSync(dsFile)) for (const [u, d] of Object.entries(JSON.parse(fs.readFileSync(dsFile, "utf8")))) for (const p of d.pecas) {
  const k = norm(p) + "|" + u;
  if (dsVistos.has(k)) continue;
  dsVistos.add(k);
  regs.push({ m: "", p, f: d.fabricante, k: "", u, g: 1, t: "d" });
  nDs++;
}

fs.rmSync(out, { recursive: true, force: true });
fs.mkdirSync(out, { recursive: true });
// Cada registro entra pela chave (marcação, nome, nome sem prefixo). Arquivo de 2 letras acima de ~150 KB
// é dividido pela 3ª letra (p-LM → p-LM2, p-LM3…), para a busca nunca baixar arquivo grande.
const grupos = new Map();
const add = (tipo, chave, r) => {
  const nome = tipo + shard(chave);
  (grupos.get(nome) ?? grupos.set(nome, []).get(nome)).push([chave, r]);
};
for (const r of regs) {
  if (r.m) add("", r.m, r);
  add("p-", norm(r.p), r);
  // Também pelo nome sem o prefixo do fabricante (UA78L05 → 78L05, LM7805 → 7805), que é como o técnico digita.
  const sem = semPrefixo(norm(r.p));
  if (sem !== norm(r.p) && shard(sem) !== shard(norm(r.p))) add("p-", sem, r);
}
const finais = new Map();
// Divide pela letra seguinte enquanto passar de ~150 KB (p-AD → p-ADS → p-ADS1…), até 6 caracteres de chave.
const LIMITE_KB = 150_000;
function dividir(nome, lista, nivel) {
  const so = lista.map(([, r]) => r);
  if (JSON.stringify(so).length <= LIMITE_KB || nivel >= 6) { finais.set(nome, so); return; }
  const subs = new Map();
  for (const item of lista) {
    const sub = nome + (item[0][nivel] ?? "_");
    (subs.get(sub) ?? subs.set(sub, []).get(sub)).push(item);
  }
  for (const [sub, l] of subs) dividir(sub, l, nivel + 1);
}
for (const [nome, lista] of grupos) dividir(nome, lista, 2);
for (const [nome, lista] of finais) fs.writeFileSync(path.join(out, `${nome}.json`), JSON.stringify(lista));
// Lista das partes que existem: a busca não pede arquivo que não há (sem 404) e sabe quais foram divididas.
fs.writeFileSync(path.join(out, "_partes.json"), JSON.stringify([...finais.keys()].sort()));
const maior = Math.max(...[...finais.values()].map((l) => JSON.stringify(l).length));
const marcas = new Set(regs.filter((r) => r.m).map((r) => r.m)).size;
console.log(`índice: ${regs.length - nDs} pares marcação→peça, ${nDs} datasheets pelo nome, ${marcas} marcações, ${finais.size} arquivos em out/m/ (maior: ${Math.round(maior / 1024)} KB)`);
