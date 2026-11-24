// Tratamento da foto no navegador, antes de mandar para a IA: recorte com zoom, realce de contraste,
// nitidez, tons de cinza e inversão (ajuda em marcação a laser, que tem pouco contraste).

export interface EnhanceOptions {
  /** Centro do recorte, de 0 a 1 (onde o técnico tocou na foto). */
  cx: number;
  cy: number;
  /** 1 = foto inteira; 4 = recorte de 1/4 do lado. */
  zoom: number;
  /** Giro em múltiplos de 90°. */
  rotate: 0 | 90 | 180 | 270;
  contrast: boolean;
  /** Contraste local (realça gravação a laser em CI escuro, mesmo com fundo claro em volta). */
  laser: boolean;
  sharpen: boolean;
  gray: boolean;
  invert: boolean;
}

export const DEFAULT_ENHANCE: EnhanceOptions = { cx: 0.5, cy: 0.5, zoom: 1, rotate: 0, contrast: true, laser: false, sharpen: true, gray: false, invert: false };

const MAX_SIDE = 1568; // tamanho que a IA aproveita sem reduzir de novo

export async function loadImage(file: Blob): Promise<ImageBitmap> {
  try {
    return await createImageBitmap(file, { imageOrientation: "from-image" });
  } catch {
    return await createImageBitmap(file);
  }
}

/** Desenha a foto tratada num canvas e devolve o canvas. */
export function render(src: ImageBitmap, o: EnhanceOptions, maxSide = MAX_SIDE): HTMLCanvasElement {
  // 1. Recorte (no espaço da foto original)
  const cw = src.width / o.zoom;
  const ch = src.height / o.zoom;
  const sx = Math.min(Math.max(o.cx * src.width - cw / 2, 0), src.width - cw);
  const sy = Math.min(Math.max(o.cy * src.height - ch / 2, 0), src.height - ch);
  const scale = Math.min(1, maxSide / Math.max(cw, ch));
  const w = Math.max(1, Math.round(cw * scale));
  const h = Math.max(1, Math.round(ch * scale));

  // 2. Giro
  const turned = o.rotate === 90 || o.rotate === 270;
  const canvas = document.createElement("canvas");
  canvas.width = turned ? h : w;
  canvas.height = turned ? w : h;
  const ctx = canvas.getContext("2d", { willReadFrequently: true })!;
  ctx.imageSmoothingQuality = "high";
  ctx.translate(canvas.width / 2, canvas.height / 2);
  ctx.rotate((o.rotate * Math.PI) / 180);
  ctx.drawImage(src, sx, sy, cw, ch, -w / 2, -h / 2, w, h);
  ctx.setTransform(1, 0, 0, 1, 0, 0);

  if (!o.contrast && !o.laser && !o.sharpen && !o.gray && !o.invert) return canvas;
  const img = ctx.getImageData(0, 0, canvas.width, canvas.height);
  const d = img.data;

  // 2b. Laser: normalização local da luminância (média e desvio numa janela), em tons de cinza.
  if (o.laser) {
    const W = canvas.width, H = canvas.height, N = W * H;
    const r = Math.max(6, Math.round(Math.max(W, H) / 40));
    const lum = new Float32Array(N);
    for (let i = 0, p = 0; i < N; i++, p += 4) lum[i] = 0.299 * d[p] + 0.587 * d[p + 1] + 0.114 * d[p + 2];
    // imagens integrais de soma e soma dos quadrados
    const S = new Float64Array((W + 1) * (H + 1));
    const Q = new Float64Array((W + 1) * (H + 1));
    for (let y = 0; y < H; y++) {
      let rs = 0, rq = 0;
      for (let x = 0; x < W; x++) {
        const v = lum[y * W + x];
        rs += v; rq += v * v;
        const k = (y + 1) * (W + 1) + x + 1;
        S[k] = S[k - W - 1] + rs;
        Q[k] = Q[k - W - 1] + rq;
      }
    }
    for (let y = 0; y < H; y++) {
      const y0 = Math.max(0, y - r), y1 = Math.min(H, y + r + 1);
      for (let x = 0; x < W; x++) {
        const x0 = Math.max(0, x - r), x1 = Math.min(W, x + r + 1);
        const a = y0 * (W + 1), b = y1 * (W + 1);
        const n = (y1 - y0) * (x1 - x0);
        const sum = S[b + x1] - S[b + x0] - S[a + x1] + S[a + x0];
        const sq = Q[b + x1] - Q[b + x0] - Q[a + x1] + Q[a + x0];
        const mean = sum / n;
        const sd = Math.sqrt(Math.max(sq / n - mean * mean, 0));
        const v = 128 + ((lum[y * W + x] - mean) / (sd + 6)) * 48;
        const p = (y * W + x) * 4;
        d[p] = d[p + 1] = d[p + 2] = v;
      }
    }
  }

  // 3. Cinza
  if (o.gray) {
    for (let i = 0; i < d.length; i += 4) {
      const y = 0.299 * d[i] + 0.587 * d[i + 1] + 0.114 * d[i + 2];
      d[i] = d[i + 1] = d[i + 2] = y;
    }
  }

  // 4. Realce: estica a luminância entre os percentis 1% e 99% (a marcação clara e o corpo escuro se separam)
  if (o.contrast) {
    const hist = new Uint32Array(256);
    for (let i = 0; i < d.length; i += 4) hist[(0.299 * d[i] + 0.587 * d[i + 1] + 0.114 * d[i + 2]) | 0]++;
    const total = d.length / 4;
    let lo = 0, hi = 255, acc = 0;
    for (let v = 0; v < 256; v++) { acc += hist[v]; if (acc >= total * 0.01) { lo = v; break; } }
    acc = 0;
    for (let v = 255; v >= 0; v--) { acc += hist[v]; if (acc >= total * 0.01) { hi = v; break; } }
    if (hi - lo > 8) {
      const k = 255 / (hi - lo);
      const lut = new Uint8ClampedArray(256);
      for (let v = 0; v < 256; v++) lut[v] = (v - lo) * k;
      for (let i = 0; i < d.length; i += 4) { d[i] = lut[d[i]]; d[i + 1] = lut[d[i + 1]]; d[i + 2] = lut[d[i + 2]]; }
    }
  }

  // 5. Nitidez (máscara de nitidez 3x3 leve)
  if (o.sharpen) {
    const W = canvas.width, H = canvas.height;
    const srcPx = new Uint8ClampedArray(d);
    const amount = 0.6;
    for (let y = 1; y < H - 1; y++) {
      for (let x = 1; x < W - 1; x++) {
        const p = (y * W + x) * 4;
        for (let c = 0; c < 3; c++) {
          const blur = (srcPx[p - 4 + c] + srcPx[p + 4 + c] + srcPx[p - W * 4 + c] + srcPx[p + W * 4 + c]) / 4;
          d[p + c] = srcPx[p + c] + amount * (srcPx[p + c] - blur);
        }
      }
    }
  }

  // 6. Inverter (marcação escura em corpo claro fica mais legível para alguns)
  if (o.invert) for (let i = 0; i < d.length; i += 4) { d[i] = 255 - d[i]; d[i + 1] = 255 - d[i + 1]; d[i + 2] = 255 - d[i + 2]; }

  ctx.putImageData(img, 0, 0);
  return canvas;
}

/** JPEG em base64 (sem o prefixo data:). */
export function toBase64Jpeg(canvas: HTMLCanvasElement, quality = 0.9): string {
  return canvas.toDataURL("image/jpeg", quality).split(",")[1] ?? "";
}
