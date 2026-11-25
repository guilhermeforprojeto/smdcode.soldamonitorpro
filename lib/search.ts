import type { SearchItem } from "./types";
import { normalizeCode, prefixes, readingVariants } from "./normalize";

export type MatchKind = "exato" | "part_number" | "codigo_de_data" | "leitura";

export interface SearchResult {
  item: SearchItem;
  kind: MatchKind;
  matched: string;
}

/** Busca no índice estático. Ordem: exato > part number > sem código de data > troca de leitura. */
export function search(index: SearchItem[], raw: string): SearchResult[] {
  const q = normalizeCode(raw);
  if (q.length < 1) return [];
  const out: SearchResult[] = [];
  const seen = new Set<string>();
  const push = (item: SearchItem, kind: MatchKind, matched: string) => {
    if (seen.has(item.s)) return;
    seen.add(item.s);
    out.push({ item, kind, matched });
  };

  for (const it of index) if (it.c === q) push(it, "exato", q);
  for (const it of index)
    for (const p of [...it.p, ...(it.v ?? [])]) {
      const pn = normalizeCode(p);
      if (pn === q || (q.length >= 4 && pn.startsWith(q))) push(it, "part_number", p);
    }
  if (out.length === 0) {
    for (const pre of prefixes(q)) for (const it of index) if (it.c === pre) push(it, "codigo_de_data", pre);
  }
  for (const v of readingVariants(q)) for (const it of index) if (it.c === v) push(it, "leitura", v);
  return out;
}
