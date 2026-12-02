import assert from "node:assert/strict";
import { mkdtemp, mkdir, readFile, rm, writeFile } from "node:fs/promises";
import os from "node:os";
import path from "node:path";
import { spawnSync } from "node:child_process";
import { fileURLToPath, pathToFileURL } from "node:url";
import test from "node:test";

const script = fileURLToPath(new URL("./deploy.mjs", import.meta.url));
const domain = "consultcibr.arbeltec.com.br";
const dir = "/home/fixture/" + domain;

test("publicação confirma o destino, o MultiPHP e a extração antes de anunciar sucesso", async () => {
  const cwd = await mkdtemp(path.join(os.tmpdir(), "consultcibr-deploy-"));
  try {
    await mkdir(path.join(cwd, "out", "api", "data"), {recursive: true});
    await writeFile(path.join(cwd, "out", "api", "data", ".htaccess"), "Require all denied");
    for (const nome of ["base-codigos.json", "casca.json"]) await writeFile(path.join(cwd, "out", "api", "data", nome), "{}");
    await writeFile(path.join(cwd, "out", "api", "data", "foto.jpg"), "fixture privada");
    await writeFile(path.join(cwd, "out", "api", "config.php"), "fixture privada");
    await writeFile(path.join(cwd, "out", "index.html"), "fixture");
    await writeFile(path.join(cwd, "out", ".htaccess"), "DirectoryIndex index.html\n");
    const mock = path.join(cwd, "cpanel.mjs");
    await writeFile(mock, `
import assert from "node:assert/strict";
import { spawnSync } from "node:child_process";
const dir = process.env.CPANEL_DIR;
const caso = process.env.CASO;
globalThis.fetch = async (input, opts = {}) => {
  const url = new URL(input);
  let body;
  if (url.pathname.endsWith("/single_domain_data")) {
    body = {status: 1, data: {domain: "${domain}", documentroot: caso === "destino" ? "/home/fixture/antigo" : dir}};
  } else if (url.pathname.endsWith("/get_file_content")) {
    const handler = "# php -- BEGIN cPanel-generated handler\\nAddHandler application/x-httpd-ea-php83___lsphp .php\\n# php -- END cPanel-generated handler\\n";
    body = {status: 1, data: {content: caso === "handler" ? "" : caso === "versao" ? handler.replace("php83", "php74") : handler}};
  } else if (url.pathname.endsWith("/upload_files")) {
    assert.equal(opts.body.get("dir"), "/home/fixture");
    const pacote = opts.body.get("file-1");
    const lista = spawnSync("tar", ["-tzf", pacote.name], {encoding: "utf8"});
    assert.equal(lista.status, 0);
    for (const nome of [".htaccess", "base-codigos.json", "casca.json"]) assert.ok(lista.stdout.includes("api/data/" + nome));
    assert.ok(!lista.stdout.includes("foto.jpg") && !lista.stdout.includes("api/config.php"));
    body = {status: 1};
  } else {
    assert.equal(url.searchParams.get("cpanel_jsonapi_func"), "fileop");
    assert.match(url.searchParams.get("sourcefiles"), /^\\/home\\/fixture\\/deploy-\\d+\\.tar\\.gz$/);
    const extract = url.searchParams.get("op") === "extract";
    if (extract) assert.equal(url.searchParams.get("destfiles"), dir);
    body = {cpanelresult: {event: {result: 1}, data: caso === "vazio" && extract ? [] : [{result: 1}]}};
  }
  return Response.json(body);
};
`);
    const run = (caso, ...args) => spawnSync(process.execPath, ["--import", pathToFileURL(mock).href, script, ...args], {
      cwd, encoding: "utf8", timeout: 30000, env: { ...process.env, CPANEL_HOST: "example.invalid", CPANEL_USER: "fixture", CPANEL_TOKEN: "fixture", CPANEL_DIR: dir, CASO: caso },
    });
    for (const caso of ["destino", "handler", "versao"]) assert.equal(run(caso, "--conferir").status, 1);
    const preflight = run("ok", "--conferir");
    assert.equal(preflight.status, 0, preflight.stderr);
    assert.equal(await readFile(path.join(cwd, "out", ".htaccess"), "utf8"), "DirectoryIndex index.html\n");
    const vazio = run("vazio");
    assert.equal(vazio.status, 1);
    assert.match(vazio.stderr, /cPanel não confirmou a operação/);
    const publicado = run("ok");
    assert.equal(publicado.status, 0, publicado.stderr);
    assert.match(publicado.stdout, /Deploy concluído/);
  } finally {
    await rm(cwd, {recursive: true, force: true});
  }
});
