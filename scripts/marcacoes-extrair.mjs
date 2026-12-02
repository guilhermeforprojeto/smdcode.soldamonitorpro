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
import { ehNomeDePacote } from "./marcacoes-peca.mjs";

const root = process.cwd();
const lista = JSON.parse(fs.readFileSync(process.argv[2] ?? path.join(root, "data", "fontes-pdf.json"), "utf8"));
const cache = path.join(root, ".cache", "pdf");
const outDir = path.join(root, "data", "marcacoes");
fs.mkdirSync(cache, { recursive: true });
fs.mkdirSync(outDir, { recursive: true });

const PACOTES = /\b(SOT-?23(?:-[356])?|SOT-?323|SOT-?363|SOT-?523|SOT-?223|SOT-?89|SC-?70|SC-?59|SC-?88|SOD-?123F?|SOD-?323F?|SOD-?523|SOD-?923|SMA|SMB|SMC|DO-?214A[ABC]|TO-?92|TO-?220|SOIC-?\d+|TSSOP-?\d+|DFN\S*|QFN\S*|PDIP-?\d+)\b/i;
// Palavras que aparecem depois do part number e não são marcação.
const NAO = new Set(["YM", "YWW", "WW", "ADJ", "EOL", "SOT", "SOD", "TAPE", "REEL", "PB", "FREE", "MIN", "MAX", "TYP", "NOM", "VDC", "MA", "MW", "NS", "PF", "V", "A", "W", "G", "NC", "AND", "OR", "THE", "SEE", "NOTE", "DEVICE", "MARKING", "PACKAGE", "SHIPPING", "UNIT", "ALL", "SMA", "SMB", "SMC", "QFN", "DFN", "SOIC", "TSSOP", "PDIP"]);
// Part number "de tabela": letras + dígitos, com sufixos de pedido (LT1G, T1G, -NC...). Começa a linha.
const PN = /^\s*((?:S|SZ|NSV)?[A-Z]{1,5}\d{1,5}[A-Z0-9]{0,8}(?:-\d{1,2})?(?:-[A-Z0-9]{1,4})?)(?=\s)/;
// Tensão nominal da série JEDEC 1N5221B…1N5267B (índice 0 = 5221). Usada só para conferir a linha da tabela.
const V52 = [2.4, 2.5, 2.7, 2.8, 3, 3.3, 3.6, 3.9, 4.3, 4.7, 5.1, 5.6, 6, 6.2, 6.8, 7.5, 8.2, 8.7, 9.1, 10, 11, 12, 13, 14, 15, 16, 17, 18, 19, 20, 22, 24, 25, 27, 28, 30, 33, 36, 39, 43, 47, 51, 56, 60, 62, 68, 75];
const baseDe =(pn) => pn.replace(/-NC$/, "").replace(/(LT1G|LT3G|T1G|T3G|WT1G|ET1G|G)$/, "").replace(/^(SZ|NSV|S)(?=[A-Z]{2})/, "");

const tagDe = (url) => (new URL(url).hostname.match(/(ti|onsemi|diodes|keccorp|kec).co/)?.[1] ?? new URL(url).hostname.split(".").slice(-2, -1)[0].replace(/[^a-z]/g, ""));
// robots.txt de cada site é respeitado: caminho com "Disallow" para todos os robôs não é baixado
// (a Diodes bloqueia /assets/Datasheets/ desde que conferimos em 25/11/2026).
const robots = new Map();
// Grava em arquivo temporário e troca de nome: parar a coleta no meio nunca deixa JSON pela metade.
const gravar = (f, txt) => { fs.writeFileSync(f + ".tmp", txt); fs.renameSync(f + ".tmp", f); };
async function permitido(url) {
  const u = new URL(url);
  if (!robots.has(u.host)) {
    const txt = await fetch(`${u.protocol}//${u.host}/robots.txt`, { signal: AbortSignal.timeout(20_000) }).then((r) => (r.ok ? r.text() : "")).catch(() => "");
    const regras = [];
    let geral = false;
    for (const l of txt.replace(/\r/g, "").split("\n")) {
      const [k, ...v] = l.split(":");
      const val = v.join(":").trim();
      if (/^user-agent$/i.test(k.trim())) geral = val === "*";
      else if (geral && /^disallow$/i.test(k.trim()) && val) regras.push(val.replace(/\*/g, ""));
    }
    robots.set(u.host, regras);
  }
  return !robots.get(u.host).some((r) => u.pathname.toLowerCase().startsWith(r.toLowerCase()));
}
async function baixar(url) {
  // Prefixo do fabricante: a TI e a Diodes têm "tl431.pdf"/"TL431.pdf", que no Windows são o mesmo arquivo.
  const nome = url.split("/").pop().replace(/[^A-Za-z0-9._-]/g, "_");
  const f = path.join(cache, tagDe(url) + "-" + (nome.endsWith(".pdf") ? nome : nome + ".pdf"));
  // Cache só vale se for PDF de verdade (alguns sites devolvem página HTML com status 200).
  if (fs.existsSync(f) && fs.readFileSync(f).subarray(0, 4).toString() !== "%PDF") fs.rmSync(f);
  if (!fs.existsSync(f)) {
    if (!(await permitido(url))) throw new Error("robots.txt do site não permite download automático");
    await new Promise((ok) => setTimeout(ok, 500)); // um download por vez, com folga para o servidor do fabricante
    const r = await fetch(url, { headers: { "User-Agent": "Mozilla/5.0 (ConsultCIBR curadoria)" }, signal: AbortSignal.timeout(90_000) });
    const buf = Buffer.from(await r.arrayBuffer());
    if (!r.ok || buf.subarray(0, 4).toString() !== "%PDF") throw new Error(`HTTP ${r.status}, não é PDF`);
    gravar(f, buf);
  }
  return f;
}

const resumo = [];
// data/datasheets.json: URL do PDF → peças que ele cobre (para a busca pelo nome). Mescla com o que já existe.
const dsFile = path.join(root, "data", "datasheets.json");
const datasheets = fs.existsSync(dsFile) ? JSON.parse(fs.readFileSync(dsFile, "utf8")) : {};
// Lote grande (catálogo inteiro): RETOMAR=1 pula PDF já processado; SEM_CACHE=1 apaga o PDF depois de ler
// (34 mil PDFs ocupariam ~50 GB). LIMITE=N processa só N fontes novas por rodada.
const RETOMAR = process.env.RETOMAR === "1", SEM_CACHE = process.env.SEM_CACHE === "1", LIMITE = Number(process.env.LIMITE) || Infinity;
const nomeSaida = (url) => { let n = url.split("/").pop().replace(/[^A-Za-z0-9._-]/g, "_"); if (!n.endsWith(".pdf")) n += ".pdf"; return tagDe(url) + "-" + n.replace(/\.pdf$/, ""); };
let novos = 0;
for (const fonte of lista) {
  if (RETOMAR && (datasheets[fonte.url] || fs.existsSync(path.join(outDir, nomeSaida(fonte.url) + ".json")))) continue;
  if (novos >= LIMITE) break;
  novos++;
  if (novos % 50 === 0) console.error(`… ${novos} PDFs novos`);
  let pdf;
  try { pdf = await baixar(fonte.url); } catch (e) { resumo.push({ url: fonte.url, erro: String(e.message) }); datasheets[fonte.url] ??= { fabricante: fonte.fabricante, pecas: [], erro: String(e.message).slice(0, 60) }; continue; }
  // Dois modos do pdftotext (xpdf): -table alinha as linhas de tabelas elétricas; -layout pega melhor as
  // tabelas de pedido. Os pares dos dois se juntam (o primeiro que achar fica, com o modo anotado).
  const ler = (modo) => execFileSync("pdftotext", [modo, "-enc", "UTF-8", pdf, "-"], { maxBuffer: 64 << 20, stdio: ["ignore", "pipe", "ignore"] }).toString("utf8").replace(/\r/g, "");
  let textos;
  // PDF corrompido (download interrompido) não derruba o lote.
  try { textos = [["table", ler("-table")], ["layout", ler("-layout")]]; }
  catch { fs.rmSync(pdf, { force: true }); resumo.push({ url: fonte.url, erro: "PDF ilegível" }); datasheets[fonte.url] ??= { fabricante: fonte.fabricante, pecas: [], erro: "PDF ilegível" }; continue; }
  const txt = textos[0][1];
  const paginas = txt.split("\f");
  const pacoteDoc = (txt.match(PACOTES) ?? [])[1]?.toUpperCase().replace(/^SOT(\d)/, "SOT-$1") ?? "";
  const pares = new Map();
  for (const [modo, texto] of textos) texto.split("\f").forEach((pg, i) => {
    if (!/marking/i.test(pg)) return;
    for (const linha of pg.split("\n")) {
      const m = linha.match(PN);
      if (!m || ehNomeDePacote(m[1])) continue;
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
  const nome = path.basename(pdf, ".pdf"); // "ti-tl431", "diodes-TL431"
  // Tabela "Orderable" (TI e outros que usam o mesmo adendo): no modo -table cada linha é
  // "PEÇA  Active  Production  SOT-23 (DBV) | 5  …  0 to 70  (TACG, TACJ)" — a marcação vem depois da faixa de
  // temperatura. Estruturada e com a peça exata de pedido: confiança alta.
  {
    const ls = textos[0][1].split("\f");
    ls.forEach((pg, i) => {
      const linhas = pg.split("\n");
      linhas.forEach((l, j) => {
        const m = l.match(/^\s*([A-Z0-9][A-Z0-9\-]{3,})(?:\.[A-Z])?\s+(?:Active|NRND|Preview|Obsolete|Last Time Buy|Production)\b.*?\b([A-Z][A-Z0-9\-]*(?:\s[A-Z0-9\-]+)?)\s*\(([A-Z0-9]+)\)\s*\|\s*(\d+).*?(-?\d+\s+to\s+-?\d+)\s+(.+)$/);
        if (!m) return;
        if (/\.[A-Z]\s/.test(l.trimStart().split(/\s/)[0] + " ")) return; // linhas ".A" repetem a anterior
        let marc = m[6].trim();
        // lista entre parênteses que continua na linha de baixo: "(TAC3, TACG, TACS," + "TACU)"
        if (marc.startsWith("(") && !marc.includes(")")) {
          const cont = (linhas[j + 1] ?? "").trim();
          if (/^[A-Z0-9,\s]+\)$/.test(cont)) marc += " " + cont;
        }
        const lista = marc.replace(/[()]/g, "").split(/[,\s]+/).filter((x) => /^[A-Z0-9]{2,8}$/.test(x) && !/^(N\/A|NA|TBD|CALL|TI)$/.test(x));
        const peca = m[1];
        const pac = `${m[2].trim()}-${m[4]} (${m[3]})`;
        for (const mk of lista) {
          const chave = `${mk}|${peca}`;
          if (!pares.has(chave)) pares.set(chave, { marcacao: mk, peca, encapsulamento: pac, fabricante: fonte.fabricante, url: fonte.url, pagina: i + 1, modo: "orderable", confianca: "alta", linha: l.trim().replace(/\s+/g, " ").slice(0, 160) });
        }
      });
    });
  }
  // Tabela de pedidos com a coluna de marcação no meio da linha (Diodes "Part Number | Marking ID | Packing"):
  // "1.2V  AP2112K-1.2TRG1  G3L  3000/7/Tape & Reel". Peça de pedido + código curto + embalagem na mesma linha.
  textos[0][1].split("\f").forEach((pg, i) => {
    if (!/Marking\s*(ID|Code)|Marking/i.test(pg)) return;
    for (const l of pg.split("\n")) {
      const m = l.match(/(?:^|\s)([A-Z]{1,5}\d[A-Z0-9\-.]{2,24})\s+([A-Z0-9]{2,5})\s+[\d,]+\s*(?:\/|pcs|Units)?.*?(Tape|Reel|Tube|Bulk)/i);
      if (!m || NAO.has(m[2].toUpperCase()) || /^\d+$/.test(m[2]) || m[2] === m[1]) continue;
      if (/^(SOT|SOD|SC\d|SMA|SMB|SMC|DFN|QFN|TO\d|SO\d|MSOP|TSOT|UDFN|DO\d)/i.test(m[2])) continue; // encapsulamento, não marcação
      if (/\||Level-|NIPDAU|Active|NRND/i.test(l)) continue; // adendo "orderable" tem leitor próprio
      // BC846CLT1G-NC → BC846C (variante de pedido da onsemi); AP2112K-3.3TRG1 fica inteiro (nome de pedido).
      const peca = m[1].replace(/[.\-]$/, "").replace(/-NC$/, "").replace(/(LT1G|LT3G|T1G|T3G)$/, ""), marc = m[2];
      const chave = `${marc}|${peca}`;
      const pac = (l.match(PACOTES) ?? [])[1]?.toUpperCase() ?? pacoteDoc;
      if (!pares.has(chave)) pares.set(chave, { marcacao: marc, peca, encapsulamento: pac, fabricante: fonte.fabricante, url: fonte.url, pagina: i + 1, modo: "pedido", confianca: "alta", linha: l.trim().replace(/\s+/g, " ").slice(0, 160) });
    }
  });
  // Tabela de marcação com vários pares por linha (KEC: "4.8V KIC77A48T A48 KIC77B48T B48 KIC77C48T C48 …").
  // Exige 2+ pares na mesma linha, numa página que fala de marcação, e que a marcação não pareça peça.
  textos[0][1].split("\f").forEach((pg, i) => {
    if (!/mark/i.test(pg)) return;
    for (const l of pg.split("\n")) {
      // "peça [encapsulamento] marcação" — Diodes APX803L: "APX803L-29C3 SOT323 2V Active". Encapsulamento nunca é peça.
      const EH_PAC = /^(SOT-?\d{2,3}(-\d)?|SC-?\d{2}(-\d)?|SOD-?\d{3}F?|TSOT\S*|DFN\S*|QFN\S*|X\d\S*|SMA|SMB|SMC|TO-?\d+\S*|SO-?\d+|MSOP\S*|SIP\S*|DIP\S*)$/i;
      const ps = [...l.matchAll(/(?:^|\s)([A-Z]{2,6}\d[A-Z0-9\-]{2,14})\s+(?:(\S+)\s+)??([A-Z0-9]{2,4})(?=\s|$)/g)]
        .map((m) => ({ peca: m[1], pac: m[2] && EH_PAC.test(m[2]) ? m[2] : "", marc: m[3], meio: m[2] }))
        .filter((x) => (!x.meio || x.pac) && !EH_PAC.test(x.peca) && !EH_PAC.test(x.marc) && !/^\d+$/.test(x.marc) && !NAO.has(x.marc)
          && !["EOL", "NRND", "LTB"].includes(x.marc) && !/^[A-Z]{2,6}\d{3,}/.test(x.marc));
      if (ps.length < 2) continue;
      for (const x of ps) {
        const chave = `${x.marc}|${x.peca}`;
        if (!pares.has(chave)) pares.set(chave, { marcacao: x.marc, peca: x.peca, encapsulamento: x.pac.toUpperCase() || ((l.match(PACOTES) ?? [])[1]?.toUpperCase() ?? ""), fabricante: fonte.fabricante, url: fonte.url, pagina: i + 1, modo: "pares", confianca: "alta", linha: l.trim().replace(/\s+/g, " ").slice(0, 160) });
      }
    }
  });
  // Peça principal do PDF: o part number base que mais aparece no documento (aceita nome começando por número,
  // como 2N7002; sufixos de pedido -7, LT1G, T1G saem).
  const contagem = new Map();
  for (const l of textos[1][1].split("\n")) for (const m of l.matchAll(/\b(\d?[A-Z]{1,5}\d{2,5}[A-Z0-9]{0,6}(?:-0\d)?)(?:-\d{1,2}|LT1G|LT3G|T1G|T3G)?\b/g)) {
    if (ehNomeDePacote(m[1])) continue;
    const b = baseDe(m[1]);
    if (b.length >= 5 && /\d/.test(b) && !/^(JESD|ISO|IEC|AEC|UL|MSL|EIA|IPC|ANSI|DFN|UDFN|QFN|SOT|SOD|TSOT|SC\d|DSN|WLCSP|MSOP|TSSOP|SOIC|PDIP|DO\d|TO\d|DS\d|SL[A-Z]{2}\d)/.test(b)) contagem.set(b, (contagem.get(b) ?? 0) + 1);
  }
  // Tem de bater com o nome do arquivo oficial (mbr140sft1-d → MBR140SF, não a versão automotiva NRVB140SF nem
  // uma nota de aplicação citada no texto). Sem nome que bata, as regras de peça única não se aplicam.
  const raiz = path.basename(pdf, ".pdf").replace(/^[a-z]+-/, "").toUpperCase().replace(/-D$/, "").replace(/[^A-Z0-9]/g, "").slice(0, 6);
  const principal = [...contagem.entries()]
    .filter(([b]) => raiz.length >= 4 && b.replace(/[^A-Z0-9]/g, "").startsWith(raiz.slice(0, Math.min(6, Math.max(4, raiz.length)))))
    .sort((a, b) => b[1] - a[1])[0]?.[0];
  const addPrincipal = (marc, pagina, linha, como) => {
    const chave = `${marc}|${principal}`;
    if (!pares.has(chave)) pares.set(chave, { marcacao: marc, peca: principal, encapsulamento: pacoteDoc, fabricante: fonte.fabricante, url: fonte.url, pagina, modo: como, confianca: "alta", linha: linha.trim().replace(/\s+/g, " ").slice(0, 160) });
  };
  // Regras para PDF de uma peça só. Em vez de adivinhar se o PDF é de família, exige que o documento inteiro
  // aponte UM código só; dois ou mais (BC846A/B/C…) ficam para as regras de tabela.
  const achadosPorRegra = { frase: new Map(), desenho: new Map(), tabela: new Map() };
  if (principal) textos[1][1].split("\f").forEach((pg, i) => {
    // 1) Frase explícita (onsemi "2A = Specific Device Code"; Diodes "G23 = Product Type Marking Code"). XXX/xx = genérico.
    for (const m of pg.matchAll(/(?:^|\s)([A-Z0-9]{1,4})\s*=\s*(?:(?:Specific\s+)?Device\s+Code|Product\s+Type\s+Marking\s+Code)\b/g)) {
      if (/^X+$/.test(m[1]) || NAO.has(m[1])) continue;
      if (!achadosPorRegra.frase.has(m[1])) achadosPorRegra.frase.set(m[1], [i + 1, m[0]]);
    }
    // 1b) Desenho da onsemi com o código impresso ("702 MG") e legenda "M = Date Code".
    if (/MARKING/i.test(pg) && /M\s*=\s*Date Code/i.test(pg)) {
      const ls = pg.split("\n");
      ls.forEach((l, j) => {
        if (!/MARKING|DIAGRAM/.test(l)) return;
        for (const perto of ls.slice(j + 1, j + 7)) {
          const m = perto.match(/(?:^|\s{2,})([A-Z0-9]{2,4})\s?M\s?G?\s*$/);
          if (!m || /^X+$/.test(m[1]) || NAO.has(m[1])) continue;
          if (!achadosPorRegra.desenho.has(m[1])) achadosPorRegra.desenho.set(m[1], [i + 1, "desenho de marcação: " + m[0].trim()]);
        }
      });
    }
    // 2) Tabela de pedidos com célula mesclada: cabeçalho "Marking Code" e um único código curto sozinho na região.
    const linhas = pg.split("\n");
    const h = linhas.findIndex((l) => /Marking\s+Code/i.test(l) && /Device/i.test(l));
    if (h < 0) return;
    for (const l of linhas.slice(h + 1, h + 16)) for (const t of l.trim().split(/\s{2,}/)) {
      const x = t.trim();
      if (/^[A-Z0-9]{1,4}$/.test(x) && !/^\d+$/.test(x) && !NAO.has(x) && !PN.test(x + " ") && !PACOTES.test(x))
        if (!achadosPorRegra.tabela.has(x)) achadosPorRegra.tabela.set(x, [i + 1, `tabela de pedidos (${principal}): ${x}`]);
    }
  });
  for (const [como, mapa] of Object.entries(achadosPorRegra))
    if (mapa.size === 1) for (const [marc, [pagina, linha]] of mapa) addPrincipal(marc, pagina, linha, como);
  // Se o mesmo PDF já prova a marcação de uma peça (alta), a leitura divergente "conferir" é desalinhamento: sai.
  const provadas = new Set([...pares.values()].filter((r) => r.confianca === "alta").map((r) => r.peca));
  const rows = [...pares.values()].filter((r) => !ehNomeDePacote(r.peca) && (r.confianca === "alta" || !provadas.has(r.peca)));
  gravar(path.join(outDir, `${nome}.json`), JSON.stringify(rows, null, 1) + "\n");
  // Peças que o datasheet cobre (busca pelo nome: BC547, IRF540, LM2596 → PDF oficial). Vêm das 2 primeiras
  // páginas (título e lista de peças), sem nomes de encapsulamento nem normas.
  const pecasDoc = new Set();
  for (const l of paginas.slice(0, 2).join("\n").split("\n"))
    for (const m of l.matchAll(/\b(\d?[A-Z]{1,5}\d{2,5}[A-Z0-9]{0,6})\b/g)) {
      const b = baseDe(m[1]);
      if (contagem.has(b) && b.length >= 4 && !/^(JESD|ISO|IEC|AEC|UL|MSL|EIA|IPC|ANSI|DFN|UDFN|QFN|SOT|SOD|TSOT|SC\d|DSN|WLCSP|MSOP|TSSOP|SOIC|PDIP|DO\d|TO\d|DS\d|SL[A-Z]{2}\d)/.test(b)) pecasDoc.add(b);
    }
  if (principal) pecasDoc.add(principal);
  // Só peças da mesma família do arquivo (lm2596.pdf traz anúncios de LMR51430 e TLVM13630 no rodapé: saem).
  const numRaiz = raiz.replace(/^[A-Z]+/, "").match(/^\d{3,}/)?.[0];
  const familia = (b) => b.slice(0, 3) === raiz.slice(0, 3) || (principal && b.slice(0, 3) === principal.slice(0, 3)) || (numRaiz && b.includes(numRaiz));
  const pecasOk = [...pecasDoc].filter(familia);
  // O próprio nome do arquivo também é peça (p2n2222a → P2N2222A, irf540npbf → IRF540N).
  const doArquivo = path.basename(pdf, ".pdf").replace(/^[a-z]+-/, "").toUpperCase().replace(/-D$/, "").replace(/PBF$/, "").replace(/[^A-Z0-9]/g, "");
  if (/^[A-Z0-9]{4,}$/.test(doArquivo) && /\d/.test(doArquivo) && /^[A-Z0-9]*[A-Z][A-Z0-9]*$/.test(doArquivo) && !/^DS\d/.test(doArquivo) && !pecasOk.some((p) => doArquivo.startsWith(p))) pecasOk.unshift(doArquivo);
  datasheets[fonte.url] = { fabricante: fonte.fabricante, pecas: pecasOk.slice(0, 60) };
  const kbPdf = Math.round(fs.statSync(pdf).size / 1024);
  if (SEM_CACHE) fs.rmSync(pdf, { force: true });
  if (novos % 25 === 0) gravar(dsFile, JSON.stringify(datasheets, null, 1) + "\n");
  resumo.push({ arquivo: nome, fabricante: fonte.fabricante, paginas: paginas.length, pares: rows.length, alta: rows.filter((r) => r.confianca === "alta").length, kb_pdf: kbPdf });
}
// Consolidação: par "conferir" confirmado por outro PDF (outra URL) vira alta.
const arquivos = fs.readdirSync(outDir).filter((f) => f.endsWith(".json") && !f.startsWith("_"));
const todos = arquivos.flatMap((f) => { try { return [[f, JSON.parse(fs.readFileSync(path.join(outDir, f), "utf8"))]]; } catch { return []; } });
const fontesDoPar = new Map();
for (const [, rows] of todos) for (const r of rows) {
  const k = r.marcacao + "|" + r.peca;
  fontesDoPar.set(k, (fontesDoPar.get(k) ?? new Set()).add(r.url));
}
let confirmados = 0;
for (const [f, rows] of todos) {
  let mudou = false;
  for (const r of rows) if (r.confianca === "conferir" && fontesDoPar.get(r.marcacao + "|" + r.peca).size > 1) { r.confianca = "alta"; r.confirmado_por = [...fontesDoPar.get(r.marcacao + "|" + r.peca)].filter((u) => u !== r.url); mudou = true; confirmados++; }
  if (mudou) gravar(path.join(outDir, f), JSON.stringify(rows, null, 1) + "\n");
  const x = resumo.find((z) => z.arquivo + ".json" === f); if (x) x.alta = rows.filter((r) => r.confianca === "alta").length;
}
const total = resumo.reduce((s, r) => s + (r.pares ?? 0), 0);
const altas = resumo.reduce((s, r) => s + (r.alta ?? 0), 0);
const bytes = fs.readdirSync(outDir).reduce((s, f) => s + fs.statSync(path.join(outDir, f)).size, 0);
console.table(resumo);
gravar(dsFile, JSON.stringify(datasheets, null, 1) + "\n");
console.log(`Datasheets com peças: ${Object.keys(datasheets).length} · peças pelo nome: ${new Set(Object.values(datasheets).flatMap((d) => d.pecas)).size}`);
console.log(`Total: ${total} pares (${altas} de confiança alta, ${confirmados} confirmados por 2 fontes) de ${resumo.filter((r) => r.pares !== undefined).length} PDFs · ${(bytes / 1024).toFixed(1)} KB em data/marcacoes/ (${total ? Math.round(bytes / total) : 0} bytes por par)`);
