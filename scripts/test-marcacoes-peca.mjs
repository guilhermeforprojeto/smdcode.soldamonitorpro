import assert from "node:assert/strict";
import { execFileSync } from "node:child_process";
import fs from "node:fs";
import os from "node:os";
import path from "node:path";
import { fileURLToPath } from "node:url";
import test from "node:test";
import { ehNomeDePacote } from "./marcacoes-peca.mjs";

test("nomes de encapsulamento não entram como peças, inclusive a partir do cache antigo", (t) => {
  for (const peca of ["TSSOP8", "SOT-23", "OT563", "PDIP8", "DFNW14"]) assert.ok(ehNomeDePacote(peca));
  for (const peca of ["7WBD3306", "ATL431AIDBZR", "SC5901", "DFN5A123"]) assert.equal(ehNomeDePacote(peca), false);

  const cwd = fs.mkdtempSync(path.join(os.tmpdir(), "consultcibr-marcacoes-"));
  t.after(() => fs.rmSync(cwd, { recursive: true, force: true }));
  const cache = path.join(cwd, "data", "marcacoes");
  fs.mkdirSync(cache, { recursive: true });
  const fonte = { marcacao: "AAE", fabricante: "onsemi", encapsulamento: "TSSOP8", pagina: 1,
    url: "https://www.onsemi.com/download/data-sheet/pdf/7wbd3306-d.pdf", confianca: "alta" };
  const historico = [{ ...fonte, modo: "table", peca: "TSSOP8" }, { ...fonte, modo: "frase", peca: "7WBD3306" }];
  fs.writeFileSync(path.join(cache, "onsemi-7wbd3306-d.json"), JSON.stringify(historico));
  for (const script of ["marcacoes-consolidar.mjs", "marcacoes-indice.mjs"]) {
    execFileSync(process.execPath, [fileURLToPath(new URL(script, import.meta.url))], { cwd });
  }
  const shard = JSON.parse(fs.readFileSync(path.join(cwd, "out", "m", "AA.json"), "utf8"));
  assert.deepEqual(shard, [{ m: "AAE", p: "7WBD3306", f: "onsemi", k: "TSSOP8", u: fonte.url, g: 1 }]);
  assert.deepEqual(JSON.parse(fs.readFileSync(path.join(cache, "onsemi-7wbd3306-d.json"), "utf8")), historico);
});
