// Avisa Bing/Yandex (protocolo IndexNow) das URLs do sitemap. Roda depois do deploy.
// A chave é pública por definição: fica em public/<chave>.txt e é servida na raiz do site.
import fs from "node:fs";
import path from "node:path";

const pub = path.join(process.cwd(), "public");
const keyFile = fs.readdirSync(pub).find((f) => /^[a-f0-9]{32}\.txt$/.test(f));
if (!keyFile) {
  console.error("Sem arquivo de chave IndexNow em public/.");
  process.exit(1);
}
const key = keyFile.replace(".txt", "");
const sitemap = fs.readFileSync(path.join(process.cwd(), "out", "sitemap.xml"), "utf8");
const urls = [...sitemap.matchAll(/<loc>([^<]+)<\/loc>/g)].map((m) => m[1]);
if (!urls.length) {
  console.error("Sitemap vazio; rode `npm run build`.");
  process.exit(1);
}
const host = new URL(urls[0]).host;

const r = await fetch("https://api.indexnow.org/indexnow", {
  method: "POST",
  headers: { "Content-Type": "application/json; charset=utf-8" },
  body: JSON.stringify({ host, key, keyLocation: `https://${host}/${keyFile}`, urlList: urls }),
});
// 200/202 = aceito; 403 = chave não encontrada no site; 422 = URL fora do host.
console.log(`IndexNow: ${r.status} (${urls.length} URLs de ${host})`);
if (r.status >= 300) process.exitCode = 1;
