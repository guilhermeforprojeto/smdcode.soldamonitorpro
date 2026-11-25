// Extrai pares "marcação → peça" dos datasheets oficiais dos fabricantes, sem IA e sem copiar concorrentes.
// Uso: node scripts/marcacoes-extrair.mjs data/fontes-pdf.json
//   fontes-pdf.json: [{ "fabricante": "onsemi", "url": "https://.../mmbt3904lt1-d.pdf" }, ...]
// Baixa cada PDF para .cache/pdf/ (fora do git), converte com pdftotext -layout e procura, nas páginas que falam
// de "Marking", linhas de tabela que começam pelo part number e trazem a marcação logo depois, na mesma linha.
// Regra conservadora: o que não estiver na mesma linha fica de fora (o layout desalinha colunas). Cada par sai com
// a URL do PDF, a página e a linha original, para conferência. Saída: data/marcacoes/<arquivo>.json + resumo.
import fs from "node:fs";
import path from "node:path";
import { execFileSync } from "node:child_process";

const root = process.cwd();
const lista = JSON.parse(fs.readFileSync(process.argv[2] ?? path.join(root, "data", "fontes-pdf.json"), "utf8"));
const cache = path.join(root, ".cache", "pdf");
const outDir = path.join(root, "data", "marcacoes");
fs.mkdirSync(cache, { recursive: true });
fs.mkdirSync(outDir, { recursive: true });

const PACOTES = /\b(SOT-?23(?:-[356])?|SOT-?323|SOT-?363|SOT-?523|SOT-?223|SOT-?89|SC-?70|SC-?59|SC-?88|SOD-?123F?|SOD-?323F?|SOD-?523|SOD-?923|SMA|SMB|SMC|DO-?214A[ABC]|TO-?92|TO-?220|SOIC-?\d+|TSSOP-?\d+|DFN\S*|QFN\S*|PDIP-?\d+)\b/i;
// Palavras que aparecem depois do part number e não são marcação.
const NAO = new Set(["SOT", "SOD", "TAPE", "REEL", "PB", "FREE", "MIN", "MAX", "TYP", "NOM", "VDC", "MA", "MW", "NS", "PF", "V", "A", "W", "G", "NC", "AND", "OR", "THE", "SEE", "NOTE", "DEVICE", "MARKING", "PACKAGE", "SHIPPING", "UNIT", "ALL", "SMA", "SMB", "SMC", "QFN", "DFN", "SOIC", "TSSOP", "PDIP"]);
// Part number "de tabela": letras + dígitos, com sufixos de pedido (LT1G, T1G, -NC...). Começa a linha.
const PN = /^\s*((?:S|SZ|NSV)?[A-Z]{1,5}\d{1,5}[A-Z0-9]{0,8}(?:-\d{1,2})?(?:-[A-Z0-9]{1,4})?)(?=\s)/;
// Tensão nominal da série JEDEC 1N5221B…1N5267B (índice 0 = 5221). Usada só para conferir a linha da tabela.
const V52 = [2.4, 2.5, 2.7, 2.8, 3, 3.3, 3.6, 3.9, 4.3, 4.7, 5.1, 5.6, 6, 6.2, 6.8, 7.5, 8.2, 8.7, 9.1, 10, 11, 12, 13, 14, 15, 16, 17, 18, 19, 20, 22, 24, 25, 27, 28, 30, 33, 36, 39, 43, 47, 51, 56, 60, 62, 68, 75];
const baseDe =(pn) => pn.replace(/-NC$/, "").replace(/(LT1G|LT3G|T1G|T3G|WT1G|ET1G|G)$/, "").replace(/^(SZ|NSV|S)(?=[A-Z]{2})/, "");

async function baixar(url) {
  const nome = url.split("/").pop().replace(/[^A-Za-z0-9._-]/g, "_");
  const f = path.join(cache, nome.endsWith(".pdf") ? nome : nome + ".pdf");
  if (!fs.existsSync(f)) {
    const r = await fetch(url, { headers: { "User-Agent": "Mozilla/5.0 (ConsultCIBR curadoria)" } });
    const buf = Buffer.from(await r.arrayBuffer());
    if (!r.ok || buf.subarray(0, 4).toString() !== "%PDF") throw new Error(`HTTP ${r.status}, não é PDF`);
    fs.writeFileSync(f, buf);
  }
  return f;
}

const resumo = [];
for (const fonte of lista) {
  let pdf;
  try { pdf = await baixar(fonte.url); } catch (e) { resumo.push({ url: fonte.url, erro: String(e.message) }); continue; }
  // Dois modos do pdftotext (xpdf): -table alinha as linhas de tabelas elétricas; -layout pega melhor as
  // tabelas de pedido. Os pares dos dois se juntam (o primeiro que achar fica, com o modo anotado).
  const ler = (modo) => execFileSync("pdftotext", [modo, "-enc", "UTF-8", pdf, "-"], { maxBuffer: 64 << 20, stdio: ["ignore", "pipe", "ignore"] }).toString("utf8");
  const textos = [["table", ler("-table")], ["layout", ler("-layout")]];
  const txt = textos[0][1];
  const paginas = txt.split("\f");
  const pacoteDoc = (txt.match(PACOTES) ?? [])[1]?.toUpperCase().replace(/^SOT(\d)/, "SOT-$1") ?? "";
  const pares = new Map();
  for (const [modo, texto] of textos) texto.split("\f").forEach((pg, i) => {
    if (!/marking/i.test(pg)) return;
    for (const linha of pg.split("\n")) {
      const m = linha.match(PN);
      if (!m) continue;
      const resto = linha.slice(m[0].length).trim().split(/\s+/);
      // a marcação é o primeiro token "curto" depois do part number (1 a 4 caracteres, letra e/ou dígito)
      const tok = resto[0] ?? "";
      const marc = tok.replace(/[*†]+$/, "");
      if (!/^[A-Z0-9]{1,4}$/.test(marc) || NAO.has(marc) || /^\d+$/.test(marc) && marc.length > 2) continue;
      if (/^\d+[.,]\d/.test(resto[0] ?? "")) continue; // valor numérico (2.4 V etc.)
      // ruído conhecido: tabelas "orderable" da TI (colunas com |, status, MSL), rodapé "1 of 6",
      // marcação só com dígitos (página, tensão, "65"/"80" do desenho) e palavras de status.
      if (/\||Level-|NIPDAU|Active|NRND|Obsolete|\bof\s+\d+\b/i.test(linha)) continue;
      if (/^\d+$/.test(marc) || ["SN", "YES", "NO"].includes(marc)) continue;
      const parte = baseDe(m[1]);
      if (parte.length < 4 || parte === marc) continue;
      // Confiança. Linha de tabela de pedido (encapsulamento, rolo, Pb-Free na mesma linha) = alta.
      // Tabela elétrica ou linha "PEÇA MARCAÇÃO" solta = conferir: o pdftotext desalinha linhas de várias alturas
      // (na onsemi BZX84 a marcação saiu 2 linhas fora). Conferir só sobe para alta se outra fonte independente
      // trouxer o mesmo par (consolidação no fim).
      const pedido = PACOTES.test(linha) || /Tape|Reel|Pb-?Free|Shipping/i.test(linha);
      const numeros = resto.slice(1).filter((t) => /^[−-]?\d+([.,]\d+)?$/.test(t));
      if (!pedido && numeros.length < 2 && resto.length !== 1) continue;
      let confianca = pedido ? "alta" : "conferir";
      // No modo -table as linhas ficam alinhadas: zener cuja tensão do nome (C3V3 = 3.3, C10 = 10) está entre
      // os 3 primeiros números da linha (Min/Nom/Max) se confere sozinho.
      const vz = parte.match(/[BC](\d+)V(\d)$|[BC](\d+)$/);
      const n52 = parte.match(/52(\d\d)B$/); // série 1N52xx (MMSZ5221B, MMBZ5231B…): tensão pela numeração JEDEC
      const v52 = n52 ? V52[Number(n52[1]) - 21] : undefined;
      if (!pedido && modo === "table" && (vz || v52)) {
        const v = v52 ?? Number(vz[1] ? `${vz[1]}.${vz[2]}` : vz[3]);
        if (numeros.slice(0, 3).some((t) => Number(t.replace(",", ".").replace("−", "-")) === v)) confianca = "alta";
      }
      const pac = (linha.match(PACOTES) ?? [])[1]?.toUpperCase() ?? pacoteDoc;
      const chave = `${marc}|${parte}`;
      if (!pares.has(chave)) pares.set(chave, { marcacao: marc, peca: parte, encapsulamento: pac, fabricante: fonte.fabricante, url: fonte.url, pagina: i + 1, modo, confianca, linha: linha.trim().replace(/\s+/g, " ").slice(0, 160) });
    }
  });
  const nome = path.basename(pdf, ".pdf");
  // Se o mesmo PDF já prova a marcação de uma peça (alta), a leitura divergente "conferir" é desalinhamento: sai.
  const provadas = new Set([...pares.values()].filter((r) => r.confianca === "alta").map((r) => r.peca));
  const rows = [...pares.values()].filter((r) => r.confianca === "alta" || !provadas.has(r.peca));
  fs.writeFileSync(path.join(outDir, `${nome}.json`), JSON.stringify(rows, null, 1) + "\n");
  resumo.push({ arquivo: nome, fabricante: fonte.fabricante, paginas: paginas.length, pares: rows.length, alta: rows.filter((r) => r.confianca === "alta").length, kb_pdf: Math.round(fs.statSync(pdf).size / 1024) });
}
// Consolidação: par "conferir" confirmado por outro PDF (outra URL) vira alta.
const arquivos = fs.readdirSync(outDir).filter((f) => f.endsWith(".json") && !f.startsWith("_"));
const todos = arquivos.map((f) => [f, JSON.parse(fs.readFileSync(path.join(outDir, f), "utf8"))]);
const fontesDoPar = new Map();
for (const [, rows] of todos) for (const r of rows) {
  const k = r.marcacao + "|" + r.peca;
  fontesDoPar.set(k, (fontesDoPar.get(k) ?? new Set()).add(r.url));
}
let confirmados = 0;
for (const [f, rows] of todos) {
  let mudou = false;
  for (const r of rows) if (r.confianca === "conferir" && fontesDoPar.get(r.marcacao + "|" + r.peca).size > 1) { r.confianca = "alta"; r.confirmado_por = [...fontesDoPar.get(r.marcacao + "|" + r.peca)].filter((u) => u !== r.url); mudou = true; confirmados++; }
  if (mudou) fs.writeFileSync(path.join(outDir, f), JSON.stringify(rows, null, 1) + "\n");
  const x = resumo.find((z) => z.arquivo + ".json" === f); if (x) x.alta = rows.filter((r) => r.confianca === "alta").length;
}
const total = resumo.reduce((s, r) => s + (r.pares ?? 0), 0);
const altas = resumo.reduce((s, r) => s + (r.alta ?? 0), 0);
const bytes = fs.readdirSync(outDir).reduce((s, f) => s + fs.statSync(path.join(outDir, f)).size, 0);
console.table(resumo);
console.log(`Total: ${total} pares (${altas} de confiança alta, ${confirmados} confirmados por 2 fontes) de ${resumo.filter((r) => r.pares !== undefined).length} PDFs · ${(bytes / 1024).toFixed(1)} KB em data/marcacoes/ (${total ? Math.round(bytes / total) : 0} bytes por par)`);
