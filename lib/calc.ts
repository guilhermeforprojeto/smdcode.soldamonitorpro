// Decodificação de códigos de resistor e capacitor SMD (padrões EIA).

export const E96 = [
  100, 102, 105, 107, 110, 113, 115, 118, 121, 124, 127, 130, 133, 137, 140, 143, 147, 150, 154, 158, 162, 165, 169,
  174, 178, 182, 187, 191, 196, 200, 205, 210, 215, 221, 226, 232, 237, 243, 249, 255, 261, 267, 274, 280, 287, 294,
  301, 309, 316, 324, 332, 340, 348, 357, 365, 374, 383, 392, 402, 412, 422, 432, 442, 453, 464, 475, 487, 499, 511,
  523, 536, 549, 562, 576, 590, 604, 619, 634, 649, 665, 681, 698, 715, 732, 750, 768, 787, 806, 825, 845, 866, 887,
  909, 931, 953, 976,
];

const EIA96_MULT: Record<string, number> = {
  Z: 0.001, Y: 0.01, R: 0.01, X: 0.1, S: 0.1, A: 1, B: 10, H: 10, C: 100, D: 1000, E: 10000, F: 100000,
};

export type ResistorFormat = "3 dígitos" | "4 dígitos" | "EIA-96" | "Notação R" | "Jumper";

export interface Decoded {
  value: number; // em ohms (resistor) ou picofarads (capacitor)
  format: string;
  explain: string;
  tolerance?: string;
}

function fmt(n: number) {
  return Number(n.toPrecision(4)).toLocaleString("pt-BR", { maximumFractionDigits: 3 });
}

export function formatOhms(v: number): string {
  if (v === 0) return "0 Ω";
  if (v >= 1e6) return `${fmt(v / 1e6)} MΩ`;
  if (v >= 1e3) return `${fmt(v / 1e3)} kΩ`;
  if (v < 1) return `${fmt(v * 1e3)} mΩ`;
  return `${fmt(v)} Ω`;
}

const RES_TOL: Record<string, string> = { F: "1%", G: "2%", J: "5%", K: "10%" };

export function decodeResistor(raw: string): Decoded | null {
  let s = raw.toUpperCase().replace(/[\s.,-]/g, "");
  if (!s) return null;
  // Letra de tolerância depois de 3 ou 4 dígitos (103J = 10 kΩ ±5%)
  const tol = s.match(/^(\d{3,4})([FGJK])$/);
  if (tol) {
    const base = decodeResistor(tol[1]);
    return base && { ...base, tolerance: RES_TOL[tol[2]], explain: `${base.explain} A letra ${tol[2]} indica tolerância de ${RES_TOL[tol[2]]}.` };
  }
  // Notação K (quilo-ohm, comum no esquema e em resistores maiores): 2K2 = 2,2 kΩ, 10K = 10 kΩ
  if (/^\d+K\d*$|^K\d+$/.test(s)) {
    const v = parseFloat(s.replace("K", ".")) * 1000;
    if (Number.isNaN(v)) return null;
    return { value: v, format: "Notação K", explain: `O "K" marca a vírgula em quilo-ohms: ${s} = ${fmt(v / 1000)} kΩ.` };
  }
  s = s.replace(/Ω|OHMS?$/g, "");
  if (/^0+$/.test(s)) return { value: 0, format: "Jumper", explain: "Código 0, 00 ou 000: resistor de 0 Ω (jumper)." };
  // Notação R (ponto decimal): 4R7, R010, 10R
  if (/^\d*R\d*$/.test(s) && s !== "R") {
    const v = parseFloat(s.replace("R", ".") || "0");
    if (Number.isNaN(v)) return null;
    return { value: v, format: "Notação R", explain: `O "R" marca a vírgula: ${s} = ${fmt(v)} Ω.` };
  }
  // Notação M (miliohm, resistor shunt): 5M0 = 5,0 mΩ
  if (/^\d+M\d*$/.test(s)) {
    const v = parseFloat(s.replace("M", ".")) / 1000;
    return { value: v, format: "Notação M", explain: `O "M" marca a vírgula em miliohms: ${s} = ${fmt(v * 1000)} mΩ.` };
  }
  // EIA-96: 2 dígitos + letra
  let m = s.match(/^(\d{2})([ZYRXSABHCDEF])$/);
  if (m) {
    const idx = parseInt(m[1], 10);
    if (idx < 1 || idx > 96) return null;
    const v = E96[idx - 1] * EIA96_MULT[m[2]];
    return {
      value: v,
      format: "EIA-96",
      explain: `${m[1]} = ${E96[idx - 1]} na tabela E96; ${m[2]} = ×${EIA96_MULT[m[2]]}.`,
      tolerance: "1%",
    };
  }
  m = s.match(/^(\d{2})(\d)$/);
  if (m) {
    const v = parseInt(m[1], 10) * 10 ** parseInt(m[2], 10);
    return { value: v, format: "3 dígitos", explain: `${m[1]} × 10^${m[2]} = ${fmt(v)} Ω.`, tolerance: "5% (típico)" };
  }
  m = s.match(/^(\d{3})(\d)$/);
  if (m) {
    const v = parseInt(m[1], 10) * 10 ** parseInt(m[2], 10);
    return { value: v, format: "4 dígitos", explain: `${m[1]} × 10^${m[2]} = ${fmt(v)} Ω.`, tolerance: "1% (típico)" };
  }
  return null;
}

export function formatFarads(pf: number): string {
  if (pf >= 1e6) return `${fmt(pf / 1e6)} µF`;
  if (pf >= 1e3) return `${fmt(pf / 1e3)} nF`;
  return `${fmt(pf)} pF`;
}

// Letra de tensão usada em capacitores de tântalo (EIA).
export const VOLT_LETTER: Record<string, string> = {
  G: "4 V", J: "6,3 V", A: "10 V", C: "16 V", D: "20 V", E: "25 V", V: "35 V", H: "50 V",
};

export function decodeCapacitor(raw: string): (Decoded & { voltage?: string }) | null {
  let s = raw.toUpperCase().replace(/[\s.,-]/g, "");
  if (!s) return null;
  // Notação com unidade no lugar da vírgula: 2p2, 4n7, 1u0 (µ também vale)
  const unit = s.replace("µ", "U").match(/^(\d*)([PNU])(\d*)F?$/);
  if (unit && (unit[1] || unit[3])) {
    const k = { P: 1, N: 1e3, U: 1e6 }[unit[2] as "P" | "N" | "U"];
    const v = parseFloat(`${unit[1] || "0"}.${unit[3] || "0"}`) * k;
    return { value: v, format: "Notação com unidade", explain: `A letra ${unit[2].toLowerCase()} marca a vírgula e a unidade: ${formatFarads(v)}.` };
  }
  // Letra de tolerância de cerâmico depois dos 3 dígitos: 104K (±10%), 104M (±20%), 104Z (+80/−20%)
  const tol = s.match(/^(\d{3})([KMZ])$/);
  if (tol) {
    const base = decodeCapacitor(tol[1]);
    const t = { K: "±10%", M: "±20%", Z: "+80/−20%" }[tol[2] as "K" | "M" | "Z"];
    return base && { ...base, tolerance: t, explain: `${base.explain} A letra ${tol[2]} indica tolerância de ${t}.` };
  }
  let voltage: string | undefined;
  const lead = s.match(/^([GJACDEVH])(\d.*)$/);
  const tail = s.match(/^(\d.*?)([GJACDEVH])$/);
  if (lead) { voltage = VOLT_LETTER[lead[1]]; s = lead[2]; }
  else if (tail && !/R/.test(tail[1])) { voltage = VOLT_LETTER[tail[2]]; s = tail[1]; }
  if (/^\d*R\d+$/.test(s)) {
    const v = parseFloat(s.replace("R", "."));
    return { value: v, format: "Notação R", explain: `O "R" marca a vírgula: ${fmt(v)} pF.`, voltage };
  }
  const m = s.match(/^(\d{2})(\d)$/);
  if (m) {
    const mult = parseInt(m[2], 10);
    const k = mult === 8 ? 0.01 : mult === 9 ? 0.1 : 10 ** mult;
    const v = parseInt(m[1], 10) * k;
    return { value: v, format: "3 dígitos (pF)", explain: `${m[1]} × ${mult >= 8 ? k : "10^" + mult} pF = ${formatFarads(v)}.`, voltage };
  }
  return null;
}
