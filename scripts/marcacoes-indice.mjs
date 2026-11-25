// Índice da busca a partir dos pares extraídos dos datasheets (data/marcacoes/*.json, ver data/CURADORIA.md).
// Roda depois do next build. Só entram pares de confiança "alta". Divide em arquivos pequenos pelas 2 primeiras
// letras, para a busca baixar só o pedaço que precisa (escala para centenas de milhares de pares):
//   out/m/<AB>.json   → por marcação   (busca "A48" baixa m/A4.json)
//   out/m/p-<AB>.json → por part number (busca "BZX84" baixa m/p-BZ.json)
// Registro: { m: marcação, p: peça, f: fabricante, k: encapsulamento, u: url do PDF, g: página }
import fs from "node:fs";
import path from "node:path";

const root = process.cwd();
const dir = path.join(root, "data", "marcacoes");
const out = path.join(root, "out", "m");
const norm = (s) => String(s).toUpperCase().replace(/[^A-Z0-9]/g, "");
const shard = (s) => (s.slice(0, 2) || "_").padEnd(2, "_");

const vistos = new Map();
const regs = [];
for (const f of fs.existsSync(dir) ? fs.readdirSync(dir).filter((x) => x.endsWith(".json")) : []) {
  for (const r of JSON.parse(fs.readFileSync(path.join(dir, f), "utf8"))) {
    if (r.confianca !== "alta") continue;
    // Variantes de pedido (rolo, tubo, sufixos G4/E4) da mesma marcação e encapsulamento viram uma linha só,
    // com o nome de pedido mais curto (TL431ACDBZR, não TL431ACDBZRG4).
    // Só agrupa linhas de tabela "orderable" (variantes de pedido); peças discretas diferentes nunca se juntam.
    const k = r.modo === "orderable" ? `${norm(r.marcacao)}|${r.encapsulamento}|${r.fabricante}` : `${norm(r.marcacao)}|${norm(r.peca)}|${r.fabricante}`;
    const novo = { m: norm(r.marcacao), p: r.peca, f: r.fabricante, k: r.encapsulamento || "", u: r.url, g: r.pagina };
    if (vistos.has(k)) {
      const i = vistos.get(k);
      if (novo.p.length < regs[i].p.length) regs[i] = novo;
      continue;
    }
    vistos.set(k, regs.length);
    regs.push(novo);
  }
}

fs.rmSync(out, { recursive: true, force: true });
fs.mkdirSync(out, { recursive: true });
const grupos = new Map();
const add = (nome, r) => (grupos.get(nome) ?? grupos.set(nome, []).get(nome)).push(r);
for (const r of regs) {
  add(shard(r.m), r);
  add("p-" + shard(norm(r.p)), r);
}
for (const [nome, lista] of grupos) fs.writeFileSync(path.join(out, `${nome}.json`), JSON.stringify(lista));
// Lista das partes que existem: a busca não pede arquivo que não há (sem 404 no console).
fs.writeFileSync(path.join(out, "_partes.json"), JSON.stringify([...grupos.keys()].sort()));
const marcas = new Set(regs.map((r) => r.m)).size;
console.log(`índice de marcações: ${regs.length} pares, ${marcas} marcações, ${grupos.size} arquivos em out/m/`);
