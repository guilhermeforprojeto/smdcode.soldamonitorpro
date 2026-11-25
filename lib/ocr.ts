// Leitura grátis da marcação, no próprio aparelho (Tesseract.js). Nenhuma foto sai do navegador.
// O que faz a leitura funcionar (medido em teste): recorte justo no corpo da peça, preto e branco pelo
// limiar de Otsu, texto escuro em fundo branco e letras com ~160 px de altura do recorte. Por isso:
// 1) acha sozinho o corpo da peça (a maior mancha escura ou clara que não encosta na borda);
// 2) lê esse recorte, a vista que a pessoa escolheu e as duas giradas 180°;
// 3) prefere leituras que existem na nossa base. A pessoa sempre confirma ou corrige o texto.
import type { Worker } from "tesseract.js";
import { type EnhanceOptions, render } from "./enhance";
import { normalizeCode } from "./normalize";
import { OCR_VERSION } from "./ocr-version";

export interface Leitura {
  /** Texto normalizado (A–Z, 0–9). */
  texto: string;
  /** 0 a 100, a confiança do Tesseract. */
  confianca: number;
}

interface Caixa { x: number; y: number; w: number; h: number }

const BASE = `/ocr/${OCR_VERSION}`;
const WHITELIST = "ABCDEFGHIJKLMNOPQRSTUVWXYZ0123456789";
let workerP: Promise<Worker> | null = null;

/** Carrega o leitor uma vez (≈ 7 MB na primeira vez; depois fica no cache do navegador). */
export function carregarLeitor(onProgress?: (p: number) => void): Promise<Worker> {
  if (workerP) return workerP;
  workerP = (async () => {
    const T = await import("tesseract.js");
    const w = await T.createWorker("eng", T.OEM.LSTM_ONLY, {
      workerPath: `${BASE}/worker.min.js`,
      corePath: `${BASE}/core`,
      langPath: `${BASE}/lang`,
      workerBlobURL: false,
      logger: (m: { status: string; progress: number }) => {
        if (onProgress && m.status.startsWith("loading")) onProgress(m.progress);
      },
    });
    await w.setParameters({ tessedit_char_whitelist: WHITELIST, user_defined_dpi: "300" });
    return w;
  })();
  workerP.catch(() => { workerP = null; });
  return workerP;
}

/** Luminância de um canvas, com desfoque 3×3 leve (tira o ruído do sensor). Sem ctx.filter (Safari). */
function luminancia(c: HTMLCanvasElement): Float32Array {
  const { width: W, height: H } = c;
  const d = c.getContext("2d", { willReadFrequently: true })!.getImageData(0, 0, W, H).data;
  const l = new Float32Array(W * H);
  for (let i = 0, p = 0; i < l.length; i++, p += 4) l[i] = 0.299 * d[p] + 0.587 * d[p + 1] + 0.114 * d[p + 2];
  const b = new Float32Array(W * H);
  for (let y = 0; y < H; y++)
    for (let x = 0; x < W; x++) {
      let s = 0, n = 0;
      for (let dy = -1; dy <= 1; dy++) for (let dx = -1; dx <= 1; dx++) {
        const xx = x + dx, yy = y + dy;
        if (xx >= 0 && yy >= 0 && xx < W && yy < H) { s += l[yy * W + xx]; n++; }
      }
      b[y * W + x] = s / n;
    }
  return b;
}

function otsu(l: Float32Array): number {
  const hist = new Float64Array(256);
  for (const v of l) hist[Math.max(0, Math.min(255, v | 0))]++;
  let sum = 0;
  for (let v = 0; v < 256; v++) sum += v * hist[v];
  let sB = 0, wB = 0, best = -1, th = 128;
  for (let v = 0; v < 256; v++) {
    wB += hist[v];
    if (!wB) continue;
    const wF = l.length - wB;
    if (!wF) break;
    sB += v * hist[v];
    const btw = wB * wF * (sB / wB - (sum - sB) / wF) ** 2;
    if (btw > best) { best = btw; th = v; }
  }
  return th;
}

function reduzir(src: HTMLCanvasElement, max: number): HTMLCanvasElement {
  const k = Math.min(1, max / Math.max(src.width, src.height));
  const c = document.createElement("canvas");
  c.width = Math.max(1, Math.round(src.width * k));
  c.height = Math.max(1, Math.round(src.height * k));
  c.getContext("2d")!.drawImage(src, 0, 0, c.width, c.height);
  return c;
}

/** Limiar de Otsu só entre os pixels de uma faixa (para separar, por exemplo, peça escura de placa escura). */
function otsuFaixa(l: Float32Array, lo: number, hi: number): number | null {
  const sel = l.filter((v) => v >= lo && v <= hi);
  return sel.length > 50 ? otsu(sel) : null;
}

/**
 * Corpo provável da peça: manchas retangulares que não encostam na borda da vista, procuradas em vários
 * níveis de cinza (placa e peça podem cair na mesma faixa num só limiar). As melhores primeiro.
 */
function acharPeca(v: HTMLCanvasElement): Caixa[] {
  const p = reduzir(v, 360);
  const { width: W, height: H } = p;
  const l = luminancia(p);
  const t0 = otsu(l);
  const limiares = [t0, otsuFaixa(l, 0, t0), otsuFaixa(l, t0, 255)].filter((t): t is number => t !== null);
  const k = v.width / W;
  const achadas: { c: Caixa; nota: number }[] = [];
  for (const th of limiares) for (const escuro of [true, false]) {
    const visto = new Uint8Array(W * H);
    for (let i0 = 0; i0 < W * H; i0++) {
      if (visto[i0] || (l[i0] <= th) !== escuro) continue;
      let area = 0, x0 = W, y0 = H, x1 = 0, y1 = 0, borda = false;
      const pilha = [i0];
      visto[i0] = 1;
      while (pilha.length) {
        const i = pilha.pop()!;
        const x = i % W, y = (i / W) | 0;
        area++;
        if (x < x0) x0 = x; if (x > x1) x1 = x; if (y < y0) y0 = y; if (y > y1) y1 = y;
        if (x === 0 || y === 0 || x === W - 1 || y === H - 1) borda = true;
        if (x > 0 && !visto[i - 1] && (l[i - 1] <= th) === escuro) { visto[i - 1] = 1; pilha.push(i - 1); }
        if (x < W - 1 && !visto[i + 1] && (l[i + 1] <= th) === escuro) { visto[i + 1] = 1; pilha.push(i + 1); }
        if (y > 0 && !visto[i - W] && (l[i - W] <= th) === escuro) { visto[i - W] = 1; pilha.push(i - W); }
        if (y < H - 1 && !visto[i + W] && (l[i + W] <= th) === escuro) { visto[i + W] = 1; pilha.push(i + W); }
      }
      const bw = x1 - x0 + 1, bh = y1 - y0 + 1, caixa = bw * bh;
      if (borda || caixa < W * H * 0.005 || caixa > W * H * 0.9 || bw < 12 || bh < 8) continue;
      const retangulo = area / caixa; // a marcação faz "furos": 0,5+ ainda é um corpo de peça
      if (retangulo < 0.5) continue;
      // tira 4% de cada lado: a borda do corpo vira linha preta no limiar e atrapalha
      const mx = bw * 0.04, my = bh * 0.04;
      achadas.push({ c: { x: (x0 + mx) * k, y: (y0 + my) * k, w: (bw - 2 * mx) * k, h: (bh - 2 * my) * k }, nota: caixa * retangulo });
    }
  }
  // sem repetir caixas quase iguais
  const out: Caixa[] = [];
  for (const { c } of achadas.sort((a, b) => b.nota - a.nota)) {
    if (out.some((o) => Math.abs(o.x - c.x) < o.w * 0.1 && Math.abs(o.y - c.y) < o.h * 0.1 && Math.abs(o.w - c.w) < o.w * 0.15)) continue;
    out.push(c);
    if (out.length === 4) break;
  }
  return out;
}

/** Recorte → preto e branco (Otsu), texto escuro em fundo branco, ampliado e com margem branca. */
function binarizar(v: HTMLCanvasElement, c: Caixa, girar: boolean): HTMLCanvasElement {
  const k = Math.min(160 / c.h, 1000 / Math.max(c.w, c.h), 4);
  const W = Math.max(8, Math.round(c.w * k)), H = Math.max(8, Math.round(c.h * k));
  const t = document.createElement("canvas");
  t.width = W; t.height = H;
  const tx = t.getContext("2d", { willReadFrequently: true })!;
  tx.imageSmoothingQuality = "high";
  if (girar) { tx.translate(W, H); tx.rotate(Math.PI); }
  tx.drawImage(v, c.x, c.y, c.w, c.h, 0, 0, W, H);
  const l = luminancia(t);
  const th = otsu(l);
  let claros = 0;
  for (const x of l) if (x > th) claros++;
  const textoClaro = claros < l.length / 2; // o texto é a minoria dos pixels
  const img = tx.getImageData(0, 0, W, H);
  for (let i = 0; i < l.length; i++) {
    const fundo = (l[i] > th) !== textoClaro;
    img.data[i * 4] = img.data[i * 4 + 1] = img.data[i * 4 + 2] = fundo ? 255 : 0;
    img.data[i * 4 + 3] = 255;
  }
  tx.setTransform(1, 0, 0, 1, 0, 0);
  tx.putImageData(img, 0, 0);
  const m = Math.round(Math.min(W, H) * 0.25) + 10;
  const o = document.createElement("canvas");
  o.width = W + 2 * m; o.height = H + 2 * m;
  const ox = o.getContext("2d")!;
  ox.fillStyle = "#fff";
  ox.fillRect(0, 0, o.width, o.height);
  ox.drawImage(t, m, m);
  return o;
}

/**
 * Lê a marcação da vista atual (zoom e giro da pessoa). `existe(texto)` diz se a leitura bate com um
 * código da nossa base (ganha prioridade). Devolve até 5 leituras distintas, da mais provável para a menos.
 */
export async function lerMarcacao(src: ImageBitmap, o: EnhanceOptions, existe: (t: string) => boolean, onProgress?: (p: number) => void): Promise<Leitura[]> {
  const w = await carregarLeitor(onProgress);
  onProgress?.(1);
  const v = reduzir(render(src, { ...o, contrast: false, laser: false, sharpen: false, gray: false, invert: false }, 1600), 1600);
  // peças achadas + a vista inteira (quando a pessoa já aproximou) + o miolo da vista
  const caixas: Caixa[] = [...acharPeca(v), { x: 0, y: 0, w: v.width, h: v.height }, { x: v.width * 0.15, y: v.height * 0.2, w: v.width * 0.7, h: v.height * 0.6 }];
  const melhor = new Map<string, number>();
  const anota = (t: string, conf: number) => {
    const n = normalizeCode(t);
    if (n.length < 1 || n.length > 14) return;
    melhor.set(n, Math.max(melhor.get(n) ?? 0, conf));
  };
  for (const c of caixas) {
    for (const girar of [false, true]) {
      const img = binarizar(v, c, girar);
      for (const psm of ["6", "7"]) {
        await w.setParameters({ tessedit_pageseg_mode: psm as never });
        const { data } = await w.recognize(img, {}, { text: true, blocks: true });
        const linhas = (data.blocks ?? []).flatMap((b) => b.paragraphs.flatMap((p) => p.lines));
        for (const l of linhas) {
          anota(l.text, l.confidence);
          for (const p of l.text.trim().split(/\s+/)) if (p !== l.text.trim()) anota(p, l.confidence * 0.9);
        }
        // marcação em duas linhas (comum em CI): junta tudo
        if (linhas.length > 1) anota(linhas.map((l) => l.text).join(""), data.confidence * 0.9);
      }
    }
  }
  // Existir na base só desempata (+10): antes, um palpite fraco que coincidia com um código da base passava na
  // frente de tudo e virava falso positivo (foto real de J6LD saía "2L"). Abaixo de 45 é ruído: não mostra.
  const nota = (l: Leitura) => l.confianca + (existe(l.texto) ? 10 : 0);
  return [...melhor.entries()]
    .map(([texto, confianca]) => ({ texto, confianca: Math.round(confianca) }))
    .filter((l) => l.confianca >= 45)
    .sort((a, b) => nota(b) - nota(a))
    .slice(0, 5);
}

/** Leitura em que dá para confiar sem pedir ajuda (nem à pessoa, nem à IA). */
export const LEITURA_SEGURA = 75;
