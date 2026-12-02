// Verifica por leitura o site publicado. --referencia mede a versão já no ar antes do deploy.
import assert from "node:assert/strict";
import { readFile } from "node:fs/promises";

const site = "https://consultcibr.arbeltec.com.br";
const antigo = "https://smdcode.soldamonitorpro.com.br";
const resultados = [];
async function verificar(nome, teste) {
  try {
    await teste();
    resultados.push([nome, "OK"]);
  } catch (erro) {
    resultados.push([nome, erro.message]);
    process.exitCode = 1;
  }
}
async function obter(url, opcoes = {}) {
  const resposta = await fetch(url, { signal: AbortSignal.timeout(25000), ...opcoes });
  assert.ok(resposta.ok, "HTTP " + resposta.status);
  return resposta;
}
function scripts(html) {
  return [...html.matchAll(/<script\b[^>]*\bsrc="([^"]+)"/g)].map((m) => m[1]).sort();
}
await verificar("Redirecionamento antigo preserva caminho e consulta", async () => {
  const caminho = "/buscar/?q=A48";
  const r = await fetch(antigo + caminho, { redirect: "manual", signal: AbortSignal.timeout(15000) });
  assert.equal(r.status, 301);
  assert.equal(r.headers.get("location"), site + caminho);
});
await verificar(process.argv.includes("--referencia") ? "Página de busca da versão anterior" : "Página de busca coincide com a versão exportada", async () => {
  const html = await (await obter(site + "/buscar/?q=A48")).text();
  const publicados = scripts(html);
  assert.ok(publicados.length && html.includes("ConsultCIBR"));
  if (!process.argv.includes("--referencia")) {
    const local = await readFile(new URL("../out/buscar/index.html", import.meta.url), "utf8");
    assert.deepEqual(publicados, scripts(local), "Os scripts da busca publicada divergem da exportação local.");
  }
});
await verificar("Sitemap do domínio novo", async () => {
  const xml = await (await obter(site + "/sitemap.xml")).text();
  assert.ok(xml.includes("<loc>" + site + "/"));
  if (!process.argv.includes("--referencia")) assert.ok(xml.includes(site + "/codigo-smd/s4/"));
});
if (!process.argv.includes("--referencia")) {
  await verificar("S4 exibe os três candidatos com seus PDFs e encapsulamentos", async () => {
    const ficha = JSON.parse(await readFile(new URL("../data/codigos/s4.json", import.meta.url), "utf8"));
    const html = await (await obter(site + "/codigo-smd/s4/")).text();
    for (const candidato of ficha.candidates) {
      assert.ok(html.includes(candidato.part_number) && html.includes(candidato.package) && html.includes(candidato.datasheet_url), candidato.part_number);
    }
  });
}
await verificar("A48 no índice e PDF da KEC", async () => {
  const manifesto = await (await obter(site + "/m/_partes.json")).json();
  const parte = ["A48", "A4"].find((nome) => manifesto.includes(nome));
  assert.ok(parte);
  const registros = await (await obter(site + "/m/" + parte + ".json")).json();
  const linha = registros.find((r) => r.m === "A48" && r.p === "KIC77A48T" && r.g > 0);
  assert.ok(linha, "Marcação A48 ausente no índice");
  const url = new URL(linha.u);
  assert.equal(url.origin, "https://www.keccorp.com");
  const pdf = await obter(url, { headers: { Range: "bytes=0-1023" }, redirect: "error" });
  const reader = pdf.body.getReader();
  try {
    let inicio = Buffer.alloc(0);
    while (inicio.length < 4) {
      const { done, value } = await reader.read();
      if (done) break;
      inicio = Buffer.concat([inicio, value]);
    }
    assert.equal(inicio.subarray(0, 4).toString(), "%PDF");
  } finally {
    await reader.cancel();
  }
});
for (const [nome, resultado] of resultados) console.log(nome + " — " + resultado);
