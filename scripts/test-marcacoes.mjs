// Execute com Node 24: node --experimental-strip-types scripts/test-marcacoes.mjs
import assert from "node:assert/strict";
import { cp, mkdir, mkdtemp, readFile, rm } from "node:fs/promises";
import { execFileSync } from "node:child_process";
import { tmpdir } from "node:os";
import path from "node:path";
import { fileURLToPath } from "node:url";
import { registerHooks } from "node:module";

// O bundler resolve o import TypeScript sem extensão usado no navegador.
registerHooks({
  resolve(specifier, context, next) {
    if (specifier === "./normalize" && context.parentURL?.endsWith("/lib/marcacoes.ts")) {
      return next("./normalize.ts", context);
    }
    return next(specifier, context);
  },
});

const { buscarMarcacoes } = await import("../lib/marcacoes.ts");
const temporario = await mkdtemp(path.join(tmpdir(), "consultcibr-indice-"));
try {
  const dados = path.join(temporario, "data");
  await mkdir(dados);
  await cp(new URL("../data/datasheets.json", import.meta.url), path.join(dados, "datasheets.json"));
  await cp(new URL("../data/marcacoes-alta/", import.meta.url), path.join(dados, "marcacoes-alta"), { recursive: true });
  const gerador = fileURLToPath(new URL("./marcacoes-indice.mjs", import.meta.url));
  execFileSync(process.execPath, [gerador], { cwd: temporario, stdio: "inherit" });

  globalThis.fetch = async (url) => {
    assert.match(url, /^\/m\/[\w-]+\.json$/);
    return new Response(await readFile(path.join(temporario, "out", url)));
  };

  for (const q of ["ZZQ10001", "ZZQ10004", "ZZQ7805"]) {
    assert.deepEqual(await buscarMarcacoes(q), [], q + " deve chegar ao estado sem PDF");
  }
  for (const q of ["ADS1000", "ADS7805", "NCV78L09", "7811", "78054"]) {
    assert.ok(!(await buscarMarcacoes(q)).some(r => r.como === "serie"), q + " recebeu uma série indevida");
  }

  const series = async q => (await buscarMarcacoes(q)).filter(r => r.como === "serie").map(r => r.u.split("/").pop()).sort();
  for (const [q, esperado] of [
    ["7805", ["lm7800.pdf", "mc7800-d.pdf"]],
    ["7812", ["lm7800.pdf", "mc7800-d.pdf"]],
    ["78L05", ["mc78l00a-d.pdf", "ua78l.pdf"]],
    ["MC7805", ["mc7800-d.pdf"]],
    ["LM7805", ["lm7800.pdf"]],
    ["NCV7812", ["mc7800-d.pdf"]],
    ["MC78L09", ["mc78l00a-d.pdf"]],
    ["UA78L05", ["ua78l.pdf"]],
    ["79L12", ["mc79l00-d.pdf"]],
  ]) assert.deepEqual(await series(q), esperado, q);

  assert.ok((await buscarMarcacoes("ADS1000")).some(r => r.p === "ADS1000" && r.como === "peca"));
  assert.ok((await buscarMarcacoes("AA")).some(r => r.m === "AA" && r.como === "exato"));
  console.log("Consultas ausentes, séries de reguladores, nome exato e marcação curta passaram no índice exportado.");
} finally {
  await rm(temporario, { recursive: true, force: true });
}
