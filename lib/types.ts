export type Confidence = "alta" | "media" | "baixa";

export interface Candidate {
  part_number: string;
  manufacturer: string;
  type: string;
  package: string;
  pins: number;
  pinout?: string;
  specs: Record<string, string>;
  confidence: Confidence;
  source: "datasheet" | "distribuidor";
  source_ref: string;
  source_note?: string;
  datasheet_url?: string;
  notes_pt?: string;
}

export interface CodeEntry {
  code: string;
  slug: string;
  variants: string[];
  search_volume: number;
  status: "published" | "draft";
  type_hint: "transistor" | "diodo" | "regulador" | "ci" | "outro";
  summary_pt: string;
  /** Título opcional (até ~45 caracteres, o layout acrescenta " | ConsultCIBR"). */
  seo_title?: string;
  candidates: Candidate[];
  disambiguation_pt: string;
  /** source_ref: datasheet em que os números do substituto foram conferidos (não aparece na página). */
  substitutes: { part_number: string; compatibility: "direta" | "com_ressalva"; notes_pt: string; source_ref?: string }[];
  faq: { q: string; a: string }[];
  related: string[];
  verified_at: string;
  verified_by: string;
}

/** Entrada enxuta enviada ao navegador para a busca. */
export interface SearchItem {
  c: string; // código normalizado
  s: string; // slug
  t: string; // tipo
  p: string[]; // part numbers
  v?: string[]; // variantes normalizadas (só para a busca)
}
