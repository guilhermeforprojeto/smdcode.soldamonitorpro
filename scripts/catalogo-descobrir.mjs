// Descobre os datasheets pelos sitemaps oficiais dos fabricantes (o que eles mesmos publicam para robôs)
// e grava data/fontes-catalogo.json no formato de data/fontes-pdf.json. robots.txt é conferido no download
// (scripts/marcacoes-extrair.mjs). Uso: node scripts/catalogo-descobrir.mjs
//   TI:     https://www.ti.com/lit/gpn/sitemap-datasheets-standard.xml  → /lit/gpn/<peça> vira /lit/ds/symlink/<peça>.pdf
//   onsemi: https://www.onsemi.com/sitemap_com_documents_N.xml          → só /download/data-sheet/pdf/
import fs from "node:fs";
import path from "node:path";

const UA = { "User-Agent": "Mozilla/5.0 (ConsultCIBR curadoria)" };
const locs = async (url) => {
  const r = await fetch(url, { headers: UA, signal: AbortSignal.timeout(180_000) });
  if (!r.ok) throw new Error(`${url}: HTTP ${r.status}`);
  return [...(await r.text()).matchAll(/<loc>\s*([^<\s]+)\s*<\/loc>/g)].map((m) => m[1]);
};

const fontes = [];
// Texas Instruments: um datasheet por produto (GPN). Variantes -Q1 (automotivo) costumam ter PDF próprio.
for (const u of await locs("https://www.ti.com/lit/gpn/sitemap-datasheets-standard.xml")) {
  const gpn = u.split("/lit/gpn/")[1];
  if (gpn) fontes.push({ fabricante: "Texas Instruments", url: `https://www.ti.com/lit/ds/symlink/${gpn.toLowerCase()}.pdf` });
}
// onsemi: sitemaps de documentos; só datasheets.
for (let i = 1; i <= 8; i++) {
  let l;
  try { l = await locs(`https://www.onsemi.com/sitemap_com_documents_${i}.xml`); } catch { break; }
  for (const u of l) if (u.includes("/download/data-sheet/pdf/")) fontes.push({ fabricante: "onsemi", url: u });
}

const unicos = [...new Map(fontes.map((f) => [f.url, f])).values()];
const out = path.join(process.cwd(), "data", "fontes-catalogo.json");
fs.writeFileSync(out, JSON.stringify(unicos, null, 1) + "\n");
const por = unicos.reduce((a, f) => ((a[f.fabricante] = (a[f.fabricante] ?? 0) + 1), a), {});
console.log(`${unicos.length} datasheets descobertos`, por);
