import fs from "node:fs";
import path from "node:path";
import type { CodeEntry, SearchItem } from "./types";
import { normalizeCode } from "./normalize";

const DIR = process.env.SMD_DATA_DIR ?? path.join(process.cwd(), "data", "codigos");
const ORDER = { alta: 0, media: 1, baixa: 2 } as const;

let cache: CodeEntry[] | null = null;

/** Todos os códigos com status "published", candidatos ordenados por confiança. */
export function getCodes(): CodeEntry[] {
  if (cache) return cache;
  const files = fs.existsSync(DIR) ? fs.readdirSync(DIR).filter((f) => f.endsWith(".json")) : [];
  cache = files
    .map((f) => JSON.parse(fs.readFileSync(path.join(DIR, f), "utf8")) as CodeEntry)
    .filter((c) => c.status === "published" && c.candidates.some((k) => k.confidence === "alta"))
    .map((c) => ({ ...c, candidates: [...c.candidates].sort((a, b) => ORDER[a.confidence] - ORDER[b.confidence]) }))
    .sort((a, b) => b.search_volume - a.search_volume);
  return cache;
}

export function getCode(slug: string): CodeEntry | undefined {
  return getCodes().find((c) => c.slug === slug);
}

export function getSearchIndex(): SearchItem[] {
  return getCodes().map((c) => ({
    c: normalizeCode(c.code),
    s: c.slug,
    t: c.type_hint,
    p: c.candidates.map((k) => k.part_number),
    // variantes só para achar ("3845", "555", "ULN2003" levam à página do CI); não aparecem na lista
    v: (c.variants ?? []).map(normalizeCode).filter((x) => x && x !== normalizeCode(c.code)),
  }));
}

export const TYPE_LABEL: Record<CodeEntry["type_hint"], string> = {
  transistor: "Transistor",
  diodo: "Diodo",
  regulador: "Regulador",
  ci: "Circuito integrado",
  outro: "Componente",
};
