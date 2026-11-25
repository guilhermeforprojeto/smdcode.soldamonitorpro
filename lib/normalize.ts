/**
 * Normalização da marcação digitada pelo técnico.
 * Regras (CONTEXTO §7): maiúsculas, sem espaço/hífen/ponto; confusões de leitura
 * O/0, I/1/L, S/5, Z/2, B/8 (e T/7, G/6, D/0, Q/0, comuns na leitura da foto); letras extras de código de data no fim (A7W → A7).
 */
export function normalizeCode(raw: string): string {
  return raw.toUpperCase().normalize("NFD").replace(/[\u0300-\u036f]/g, "").replace(/[^A-Z0-9]/g, "");
}

export function slugify(raw: string): string {
  return normalizeCode(raw).toLowerCase();
}

const CONFUSIONS: Record<string, string[]> = {
  O: ["0"], "0": ["O"], I: ["1", "L"], "1": ["I", "L"], L: ["1", "I"],
  S: ["5"], "5": ["S"], Z: ["2"], "2": ["Z"], B: ["8"], "8": ["B"],
  // confusões típicas da leitura automática da foto
  T: ["7"], "7": ["T"], G: ["6"], "6": ["G"], D: ["0"], Q: ["0"],
};

/** Variações plausíveis de leitura, trocando um caractere por vez. */
export function readingVariants(norm: string): string[] {
  const out = new Set<string>();
  for (let i = 0; i < norm.length; i++) {
    for (const alt of CONFUSIONS[norm[i]] ?? []) out.add(norm.slice(0, i) + alt + norm.slice(i + 1));
  }
  out.delete(norm);
  return [...out];
}

/** Prefixos do código, do maior para o menor (mín. 2 caracteres), para descartar código de data. */
export function prefixes(norm: string): string[] {
  const out: string[] = [];
  for (let n = norm.length - 1; n >= 2; n--) out.push(norm.slice(0, n));
  return out;
}
