// Triagem dos reportes dos visitantes pela linha de comando, em texto curto (gasta pouco contexto numa sessão).
//   npm run reportes                         → novos e em análise, uma linha cada
//   npm run reportes -- --todos              → inclui resolvidos e descartados
//   npm run reportes -- print 12             → baixa o print do reporte 12 para reportes-prints.local/
//   npm run reportes -- analise 12           → marca "em análise"
//   npm run reportes -- resolver 12 "nota"   → marca resolvido (com nota opcional)
//   npm run reportes -- descartar 12 "nota"  → marca descartado
//   npm run reportes -- ocr [dias]           → acerto da leitura grátis da foto
// Usa o admin_token (admin-token.local.txt) no cabeçalho X-Admin-Token, por HTTPS. Ver docs/PAINEL.md.
import fs from "node:fs";
import path from "node:path";

const tokenFile = path.join(process.cwd(), "admin-token.local.txt");
const token = (process.env.ADMIN_TOKEN ?? (fs.existsSync(tokenFile) ? fs.readFileSync(tokenFile, "utf8") : "")).trim();
if (token.length < 24) throw new Error("Falta o admin_token (admin-token.local.txt ou ADMIN_TOKEN).");
const site = (process.env.SITE_URL ?? process.env.NEXT_PUBLIC_SITE_URL ?? "https://consultcibr.arbeltec.com.br").replace(/\/$/, "");
const headers = { "X-Admin-Token": token };
const api = (q, init = {}) => fetch(`${site}/admin/?api=${q}`, { ...init, headers: { ...headers, ...(init.headers ?? {}) } });

const [cmd = "", id, ...resto] = process.argv.slice(2);
const nota = resto.join(" ").trim();
const STATUS = { analise: "analise", resolver: "resolvido", descartar: "descartado", novo: "novo" };

if (cmd in STATUS) {
  const r = await api("reporte", { method: "POST", headers: { "Content-Type": "application/json" }, body: JSON.stringify({ id: Number(id), status: STATUS[cmd], nota }) });
  const j = await r.json().catch(() => ({}));
  console.log(j.ok ? `#${id} → ${STATUS[cmd]}` : `Falhou (#${id}): HTTP ${r.status} ${JSON.stringify(j)}`);
} else if (cmd === "print") {
  const r = await api(`print&id=${Number(id)}`);
  if (!r.ok) throw new Error(`Sem print para #${id} (HTTP ${r.status}).`);
  const ext = { "image/png": "png", "image/webp": "webp" }[r.headers.get("content-type")] ?? "jpg";
  const dir = path.join(process.cwd(), "reportes-prints.local");
  fs.mkdirSync(dir, { recursive: true });
  const file = path.join(dir, `reporte-${Number(id)}.${ext}`);
  fs.writeFileSync(file, Buffer.from(await r.arrayBuffer()));
  console.log(file);
} else if (cmd === "ocr") {
  const r = await api(`ocr&dias=${Number(id) || 30}`);
  const { resumo: s, corrigidas } = await r.json();
  const pct = (a) => (s.total ? `${Math.round((100 * a) / s.total)}%` : "—");
  console.log(`Leituras: ${s.total} · sem correção ${pct(s.sem_correcao)} · nada lido ${pct(s.nada_lido)} · achou na base ${pct(s.achou)} · ${(s.ms_medio / 1000).toFixed(1)} s em média`);
  for (const c of corrigidas) console.log(`  lido "${c.lida}" → corrigido "${c.confirmada}"${c.achou ? " (achou)" : ""}`);
} else if (cmd === "buscas") {
  // npm run reportes -- buscas [dias]: o que as pessoas buscaram, sem resultado primeiro.
  const r = await api(`buscas&dias=${Number(id) || 30}`);
  const lista = await r.json();
  if (!Array.isArray(lista)) throw new Error(`HTTP ${r.status}`);
  for (const b of lista) {
    const resumo = b.historico === undefined ? "sem desfecho final" :
      [b.base + " na base", b.fabricante + " no fabricante", b.zero + " ausentes", b.temporario + " temporários", b.historico + " históricos"].join(" · ");
    console.log([b.q, b.n + " buscas", resumo, b.ultima].join(" · "));
  }
} else if (cmd === "avisos-legados") {
  const r = await api("avisos_legados");
  if (!r.ok) throw new Error("Inventário indisponível, HTTP " + r.status);
  const lista = await r.json();
  if (!lista.length) console.log("Nenhum aviso para nomes longos.");
  for (const item of lista) console.log(item.codigo, item.pedidos + " pedidos", item.pendentes + " pendentes");
} else {
  const r = await api(`reportes${cmd === "--todos" ? "&todos=1" : ""}`);
  if (!r.ok) throw new Error(`Falhou: HTTP ${r.status}`);
  const { reportes } = await r.json();
  if (!reportes.length) console.log("Nenhum reporte aberto.");
  for (const x of reportes) {
    const msg = String(x.mensagem).replace(/\s+/g, " ").trim();
    const extra = [x.pagina, x.aparelho, x.tela, x.print ? "print" : ""].filter(Boolean).join(" · ");
    console.log(`#${x.id} [${x.status}] ${x.tipo} ${String(x.created_at).slice(0, 10)} · ${extra}\n   ${msg}${x.nota ? `\n   nota: ${x.nota}` : ""}`);
  }
}
