// Busca nos pares "marcação → peça" extraídos dos datasheets oficiais (scripts/marcacoes-indice.mjs gera out/m/).
// Cada registro aponta para o PDF do fabricante e a página que prova a marcação.
import { normalizeCode, prefixes, readingVariants } from "./normalize";

export interface Registro {
  m: string; // marcação normalizada
  p: string; // peça
  f: string; // fabricante
  k: string; // encapsulamento
  u: string; // PDF oficial
  g: number; // página
}
export type ComoAchou = "exato" | "comeca" | "peca" | "data" | "leitura";
export interface Achado extends Registro { como: ComoAchou }

const cache = new Map<string, Promise<Registro[]>>();
const shard = (s: string) => (s.slice(0, 2) || "_").padEnd(2, "_");
let partes: Promise<Set<string> | null> | null = null;
function carregar(nome: string): Promise<Registro[]> {
  partes ??= fetch("/m/_partes.json").then((r) => (r.ok ? r.json() : null)).then((l) => (l ? new Set<string>(l) : null)).catch(() => null);
  if (!cache.has(nome)) {
    cache.set(nome, partes.then((p) => (p && !p.has(nome) ? [] : fetch(`/m/${nome}.json`).then((r) => (r.ok ? r.json() : [])))).catch(() => []));
  }
  return cache.get(nome)!;
}

/** Exato > part number (começa com) > sem código de data no fim > troca de leitura (O/0, I/1…). */
export async function buscarMarcacoes(raw: string): Promise<Achado[]> {
  const q = normalizeCode(raw);
  if (!q) return [];
  const out: Achado[] = [];
  const visto = new Set<string>();
  const push = (r: Registro, como: ComoAchou) => {
    const k = `${r.m}|${r.p}|${r.f}`;
    if (visto.has(k)) return;
    visto.add(k);
    out.push({ ...r, como });
  };
  const mesmoShard = await carregar(shard(q));
  for (const r of mesmoShard) if (r.m === q) push(r, "exato");
  // A48 → A48A: marcação com uma letra a mais no fim (variante do fabricante); só com 2+ caracteres digitados.
  if (q.length >= 2) for (const r of mesmoShard) if (r.m.length === q.length + 1 && r.m.startsWith(q)) push(r, "comeca");
  if (q.length >= 3) for (const r of await carregar("p-" + shard(q))) if (normalizeCode(r.p).startsWith(q)) push(r, "peca");
  if (!out.length) {
    for (const pre of prefixes(q)) for (const r of await carregar(shard(pre))) if (r.m === pre) push(r, "data");
  }
  const variantes = readingVariants(q).filter((v) => v !== q);
  for (const v of variantes) for (const r of await carregar(shard(v))) if (r.m === v) push(r, "leitura");
  return out.slice(0, 60);
}

/** Link direto para a página do PDF (os leitores de PDF do navegador aceitam #page=N). */
export const linkPdf = (r: Registro) => `${r.u}#page=${r.g}`;
