// Busca nos pares "marcação → peça" extraídos dos datasheets oficiais e nos datasheets pelo nome da peça
// (scripts/marcacoes-indice.mjs gera out/m/). Cada registro aponta para o PDF do fabricante e a página.
import { normalizeCode, prefixes, readingVariants } from "./normalize";

export interface Registro {
  m: string; // marcação normalizada ("" quando é só o datasheet da peça)
  p: string; // peça
  f: string; // fabricante
  k: string; // encapsulamento
  u: string; // PDF oficial
  g: number; // página
  t?: "d"; // "d" = datasheet pelo nome da peça, sem marcação
}
export type ComoAchou = "exato" | "comeca" | "peca" | "serie" | "data" | "leitura";
export interface Achado extends Registro { como: ComoAchou }

const cache = new Map<string, Promise<Registro[]>>();
const shard = (s: string) => (s.slice(0, 2) || "_").padEnd(2, "_");
/** Nome sem o prefixo do fabricante: UA78L05 → 78L05, LM7805 → 7805, MC7812 → 7812. */
const semPrefixo = (s: string) => s.replace(/^[A-Z]{1,3}(?=\d)/, "");
async function lerLista(url: string) {
  const res = await fetch(url, { signal: AbortSignal.timeout(12_000) });
  if (!res.ok) throw new Error(`HTTP ${res.status} ao carregar ${url}`);
  const dados = await res.json();
  if (!Array.isArray(dados)) throw new Error(`Índice inválido em ${url}`);
  return dados;
}

let partes: Promise<Set<string>> | null = null;
const listaPartes = () => (partes ??= lerLista("/m/_partes.json").then((dados) => new Set<string>(dados)).catch((erro) => {
  partes = null;
  throw erro;
}));
function baixarParte(nome: string): Promise<Registro[]> {
  if (!cache.has(nome)) cache.set(nome, lerLista(`/m/${nome}.json`).catch((erro) => {
    cache.delete(nome);
    throw erro;
  }));
  return cache.get(nome)!;
}
/** tipo "" (por marcação) ou "p-" (por nome); chave = texto buscado. Arquivos grandes são divididos pelas
 *  letras seguintes (p-AD → p-ADS → p-ADS1…): usa a parte mais específica que existir. */
async function carregarPor(tipo: "" | "p-", chave: string): Promise<Registro[]> {
  const p = await listaPartes();
  for (let n = Math.min(chave.length, 6); n >= 2; n--) {
    const nome = tipo + chave.slice(0, n).padEnd(2, "_");
    if (p.has(nome)) return baixarParte(nome);
  }
  // Busca mais curta que a divisão (ex.: "AD" com p-ADS, p-ADC…): junta as partes (até 40).
  const prefixo = tipo + shard(chave);
  const subs = [...p].filter((n) => n.startsWith(prefixo)).slice(0, 40);
  return (await Promise.all(subs.map(baixarParte))).flat();
}

/** Parece nome de peça (BC547, LM7805, 2N2222, AMS1117), não marcação curta de SMD (J3Y, 1AM, A48). */
export const pareceNomeDePeca = (q: string) => q.length >= 5 && /^\d?[A-Z]{1,5}\d{2,}/.test(q);

// O "00" significa a tensão genérica somente nestes documentos de reguladores.
// Um PDF pode citar outra família na bibliografia; confira também o nome do registro.
// Sufixos de pedido continuam pesquisáveis pelos nomes publicados no índice.
const seriesDeReguladores: Record<string, { peca: string; membros: RegExp }> = {
  "https://www.onsemi.com/download/data-sheet/pdf/mc7800-d.pdf": {
    peca: "MC7800", membros: /^(?:(?:MC)?78(?:05|06|08|09|12|15|18|24)|NCV78(?:05|08|09|12|15))$/,
  },
  "https://www.onsemi.com/download/data-sheet/pdf/mc78l00a-d.pdf": {
    peca: "MC78L00A", membros: /^(?:(?:MC)?78L(?:05|08|09|12|15|18|24)|NCV78L(?:05|08|12|15|24))$/,
  },
  "https://www.onsemi.com/download/data-sheet/pdf/mc79l00-d.pdf": {
    peca: "MC79L00A", membros: /^(?:MC)?79L(?:05|12|15|18|24)$/,
  },
  "https://www.ti.com/lit/ds/symlink/lm7800.pdf": {
    peca: "LM7800", membros: /^(?:LM)?78(?:05|08|12|15)$/,
  },
  "https://www.ti.com/lit/ds/symlink/ua78l.pdf": {
    peca: "UA78L00", membros: /^(?:UA)?78L(?:02|033|05|06|08|09|10|12|15)$/,
  },
};

function daSerie(r: Registro, q: string): boolean {
  const serie = seriesDeReguladores[r.u];
  return !!serie && r.p === serie.peca && serie.membros.test(q);
}

/** Exato > uma letra a mais > nome da peça > série > sem código de data > troca de leitura (O/0, I/1…). */
export async function buscarMarcacoes(raw: string): Promise<Achado[]> {
  const q = normalizeCode(raw);
  if (!q) return [];
  const out: Achado[] = [];
  const visto = new Set<string>();
  const push = (r: Registro, como: ComoAchou) => {
    const k = `${r.m}|${r.p}|${r.f}|${r.t ?? ""}`;
    if (visto.has(k)) return;
    visto.add(k);
    out.push({ ...r, como });
  };
  const mesmoShard = await carregarPor("", q);
  for (const r of mesmoShard) if (r.m === q) push(r, "exato");
  // A48 → A48A: marcação com uma letra a mais no fim (variante do fabricante); só com 2+ caracteres digitados.
  if (q.length >= 2) for (const r of mesmoShard) if (r.m.length === q.length + 1 && r.m.startsWith(q)) push(r, "comeca");
  if (q.length >= 3) {
    const sq = semPrefixo(q);
    const listas = await Promise.all([...new Set([q, sq])].map((c) => carregarPor("p-", c)));
    const porNome = listas.flat();
    // Datasheet da peça primeiro (é o que quem digita o nome quer), depois as marcações das variantes.
    const ordem = (r: Registro) => (r.t === "d" ? 0 : 1);
    for (const r of [...porNome].sort((a, b) => ordem(a) - ordem(b))) {
      const n = normalizeCode(r.p);
      // Sem o prefixo só quando a pessoa digitou o número puro (7805 → UA7805, 78L05 → MC78L05). Com prefixo,
      // o prefixo é do fabricante e muda a peça (SI2302 não é DMG2302U; HT7333 não é AP7333).
      if (n.startsWith(q) || (q === sq && sq.length >= 4 && semPrefixo(n).startsWith(sq))) push(r, "peca");
    }
    for (const r of porNome) if (r.t === "d" && daSerie(r, q)) push(r, "serie");
  }
  // Código de data só faz sentido em marcação curta; em nome de peça (BC547) cortar letras dava resultado errado.
  if (!out.length && !pareceNomeDePeca(q)) {
    for (const pre of prefixes(q)) for (const r of await carregarPor("", pre)) if (r.m === pre) push(r, "data");
  }
  const variantes = readingVariants(q).filter((v) => v !== q);
  for (const v of variantes) for (const r of await carregarPor("", v)) if (r.m === v) push(r, "leitura");
  return out.slice(0, 60);
}

/** Link direto para a página do PDF (os leitores de PDF do navegador aceitam #page=N). */
export const linkPdf = (r: Registro) => `${r.u}#page=${r.g}`;
