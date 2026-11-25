// Copia os arquivos de terceiros servidos pelo site: leitura grátis da foto (Tesseract.js, roda no navegador) para public/ocr/<versão>/.
// Servidos pela nossa hospedagem: nenhuma foto sai do aparelho e não há serviço de terceiros.
// Roda antes do build (npm run build). public/ocr/ fica fora do git (gerado).
import fs from "node:fs";
import path from "node:path";

const root = process.cwd();
const nm = (...p) => path.join(root, "node_modules", ...p);
const ver = JSON.parse(fs.readFileSync(nm("tesseract.js", "package.json"), "utf8")).version;
const dest = path.join(root, "public", "ocr", ver);

const files = [
  [nm("tesseract.js", "dist", "worker.min.js"), "worker.min.js"],
  // Só as variantes LSTM (o modelo que usamos); o worker escolhe a mais rápida que o navegador suporta.
  ...["tesseract-core-lstm.wasm.js", "tesseract-core-simd-lstm.wasm.js", "tesseract-core-relaxedsimd-lstm.wasm.js"].map((f) => [nm("tesseract.js-core", f), `core/${f}`]),
  // Modelo de inglês "best_int": letras e números latinos, 2,9 MB comprimido.
  [nm("@tesseract.js-data", "eng", "4.0.0_best_int", "eng.traineddata.gz"), "lang/eng.traineddata.gz"],
];

fs.rmSync(path.join(root, "public", "ocr"), { recursive: true, force: true });
for (const [from, to] of files) {
  const target = path.join(dest, to);
  fs.mkdirSync(path.dirname(target), { recursive: true });
  fs.copyFileSync(from, target);
}
fs.writeFileSync(path.join(root, "lib", "ocr-version.ts"), `// Gerado por scripts/ocr-assets.mjs.\nexport const OCR_VERSION = "${ver}";\n`);
// QR code do autenticador no painel (/admin/): gerado no navegador, o segredo não passa por terceiros.
fs.copyFileSync(nm("qrcode-generator", "dist", "qrcode.js"), path.join(root, "public", "admin", "qrcode.js"));
console.log(`OCR: arquivos em public/ocr/${ver}/ · QR do painel em public/admin/qrcode.js`);
