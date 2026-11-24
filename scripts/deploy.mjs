// Publica out/ no cPanel. Não apaga nada no servidor (preserva api/config.php e api/data/).
//
// Modo padrão: API do cPanel por HTTPS (porta 2083) com token. O FTP da hospedagem não tem TLS,
// então o FTP fica só como alternativa explícita.
// Credenciais em deploy.config.json (fora do git) ou variáveis de ambiente — ver docs/DEPLOY.md.
import fs from "node:fs";
import path from "node:path";
import { spawnSync } from "node:child_process";

const cfgFile = path.join(process.cwd(), "deploy.config.json");
const file = fs.existsSync(cfgFile) ? JSON.parse(fs.readFileSync(cfgFile, "utf8")) : {};
const cp = file.cpanel ?? {};
const api = {
  host: process.env.CPANEL_HOST ?? cp.host,
  user: process.env.CPANEL_USER ?? cp.user,
  token: process.env.CPANEL_TOKEN ?? cp.token,
  dir: (process.env.CPANEL_DIR ?? cp.dir ?? "").replace(/\/$/, ""),
};

const out = path.join(process.cwd(), "out");
if (!fs.existsSync(path.join(out, "index.html")) || !fs.existsSync(path.join(out, ".htaccess"))) {
  console.error("Rode `npm run build` antes do deploy.");
  process.exit(1);
}
// Nunca enviar o banco local de testes nem um config.php local (sobrescreveria o token do servidor).
fs.rmSync(path.join(out, "api", "config.php"), { force: true });
for (const f of ["smdcode.sqlite", "smdcode.sqlite-wal", "smdcode.sqlite-shm"]) fs.rmSync(path.join(out, "api", "data", f), { force: true });

if (api.host && api.user && api.token && api.dir) await deployApi();
else if (process.env.DEPLOY_FTP === "1") await deployFtp();
else {
  console.error("Faltam credenciais da API do cPanel (host, user, token, dir). Veja docs/DEPLOY.md.");
  process.exit(1);
}

async function deployApi() {
  const base = `https://${api.host}:2083`;
  const headers = { Authorization: `cpanel ${api.user}:${api.token}` };
  // Preserva o bloco que o MultiPHP Manager escreve no .htaccess (AddHandler da versão do PHP).
  // Sem ele, o subdomínio cai na versão padrão da conta (PHP 7.4) e a API quebra.
  const remote = await (await fetch(`${base}/execute/Fileman/get_file_content?${new URLSearchParams({ dir: api.dir, file: ".htaccess" })}`, { headers })).json().catch(() => ({}));
  const block = remote?.data?.content?.match(/# php -- BEGIN cPanel-generated handler[\s\S]*?# php -- END cPanel-generated handler[^\n]*\n?/)?.[0];
  const htaccess = path.join(out, ".htaccess");
  const local_ht = fs.readFileSync(htaccess, "utf8");
  if (block && !local_ht.includes("BEGIN cPanel-generated handler")) fs.writeFileSync(htaccess, block.trimEnd() + "\n\n" + local_ht);
  else if (!block) console.warn("Aviso: o .htaccess do servidor não tem o handler do MultiPHP; confira a versão do PHP no cPanel depois do deploy.");

  const name = `deploy-${Date.now()}.tar.gz`;
  // Caminho relativo: o tar do Git Bash trata "C:" como host remoto.
  const local = name;
  const tar = spawnSync("tar", ["-czf", local, "-C", "out", "."], { stdio: "inherit" });
  if (tar.status !== 0) throw new Error("falha ao empacotar out/");

  const api2 = async (func, params) => {
    const q = new URLSearchParams({ cpanel_jsonapi_user: api.user, cpanel_jsonapi_apiversion: "2", cpanel_jsonapi_module: "Fileman", cpanel_jsonapi_func: func, ...params });
    const r = await fetch(`${base}/json-api/cpanel?${q}`, { headers });
    const j = await r.json().catch(() => ({}));
    const res = j?.cpanelresult;
    if (!r.ok || res?.error || res?.data?.some?.((d) => d.result === 0)) throw new Error(`${func}: ${r.status} ${JSON.stringify(res?.error ?? res?.data ?? j)}`);
    return res;
  };

  try {
    const form = new FormData();
    form.append("dir", api.dir);
    form.append("overwrite", "1");
    form.append("file-1", new Blob([fs.readFileSync(local)]), name);
    const r = await fetch(`${base}/execute/Fileman/upload_files`, { method: "POST", headers, body: form });
    const j = await r.json().catch(() => ({}));
    if (!r.ok || !j.status) throw new Error(`upload: ${r.status} ${JSON.stringify(j.errors ?? j)}`);

    const remote = `${api.dir}/${name}`;
    try {
      await api2("fileop", { op: "extract", sourcefiles: remote, destfiles: api.dir, doubledecode: "0" });
    } finally {
      await api2("fileop", { op: "unlink", sourcefiles: remote, doubledecode: "0" }).catch((e) => console.warn("Aviso: não apagou o pacote remoto:", e.message));
    }
    console.log(`Deploy concluído em ${api.host}:${api.dir}`);
  } catch (e) {
    console.error("Falha no deploy:", e.message, e.cause?.message ?? e.cause ?? "");
    process.exitCode = 1;
  } finally {
    fs.rmSync(local, { force: true });
  }
}

// Alternativa (DEPLOY_FTP=1). Atenção: sem TLS no servidor atual, a senha trafega aberta.
async function deployFtp() {
  const { Client } = await import("basic-ftp");
  const cfg = {
    host: process.env.FTP_HOST ?? file.host,
    user: process.env.FTP_USER ?? file.user,
    password: process.env.FTP_PASS ?? file.password,
    dir: process.env.FTP_DIR ?? file.dir ?? "/",
    secure: (process.env.FTP_SECURE ?? String(file.secure ?? true)) !== "false",
  };
  const client = new Client(60_000);
  try {
    await client.access({ host: cfg.host, user: cfg.user, password: cfg.password, secure: cfg.secure, secureOptions: { servername: cfg.host } });
    await client.ensureDir(cfg.dir);
    await client.uploadFromDir(out, cfg.dir);
    console.log(`Deploy concluído em ${cfg.host}:${cfg.dir}`);
  } catch (e) {
    console.error("Falha no deploy:", e.message, e.cause?.message ?? e.cause ?? "");
    process.exitCode = 1;
  } finally {
    client.close();
  }
}
