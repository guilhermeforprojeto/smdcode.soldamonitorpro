// Valida data/codigos/*.json antes do build. Falha o build se uma página publicada
// não tiver candidato com confiança "alta" e source_ref (regra do CONTEXTO §6/§12).
import fs from "node:fs";
import path from "node:path";

const dir = process.env.SMD_DATA_DIR ?? path.join(process.cwd(), "data", "codigos");
const files = fs.existsSync(dir) ? fs.readdirSync(dir).filter((f) => f.endsWith(".json")) : [];
const errors = [];
let published = 0;
const slugs = new Set(files.map((f) => f.replace(/\.json$/, "")));

for (const f of files) {
  let c;
  try {
    c = JSON.parse(fs.readFileSync(path.join(dir, f), "utf8"));
  } catch (e) {
    errors.push(`${f}: JSON inválido (${e.message})`);
    continue;
  }
  const req = ["code", "slug", "status", "type_hint", "summary_pt", "candidates", "faq", "verified_at"];
  for (const k of req) if (c[k] === undefined) errors.push(`${f}: campo obrigatório ausente: ${k}`);
  if (c.slug !== f.replace(/\.json$/, "")) errors.push(`${f}: slug "${c.slug}" difere do nome do arquivo`);
  if (!/^[a-z0-9]+$/.test(c.slug ?? "")) errors.push(`${f}: slug deve ser minúsculo, sem acento/espaço`);
  for (const [i, k] of (c.candidates ?? []).entries()) {
    if (!k.source_ref?.startsWith("http")) errors.push(`${f}: candidato ${i} sem source_ref`);
    if (!["alta", "media", "baixa"].includes(k.confidence)) errors.push(`${f}: candidato ${i} com confidence inválida`);
  }
  for (const [i, s] of (c.substitutes ?? []).entries()) {
    if (!["direta", "com_ressalva"].includes(s.compatibility)) errors.push(`${f}: substituto ${i} com compatibility inválida`);
    if (s.source_ref !== undefined && !s.source_ref.startsWith("http")) errors.push(`${f}: substituto ${i} com source_ref inválido`);
  }
  for (const r of c.related ?? []) if (!slugs.has(r)) errors.push(`${f}: related "${r}" não existe`);
  if (c.status === "published") {
    published++;
    if (!(c.candidates ?? []).some((k) => k.confidence === "alta"))
      errors.push(`${f}: publicado sem candidato de confiança alta`);
  }
}

if (errors.length) {
  console.error("Dados inválidos:\n- " + errors.join("\n- "));
  process.exit(1);
}
console.log(`data ok: ${files.length} códigos, ${published} publicados`);
