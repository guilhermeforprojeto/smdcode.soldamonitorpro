// Publica out/ no cPanel. Não apaga nada no servidor (preserva api/config.php e api/data/).
//
// Publicação pela API do cPanel por HTTPS após confirmar o document root do domínio.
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
if (api.host && api.user && api.token && api.dir) await deployApi();
else {
  console.error("Faltam credenciais da API do cPanel (host, user, token, dir). Veja docs/DEPLOY.md.");
  process.exit(1);
}

async function deployApi() {
  const base = `https://${api.host}:2083`;
  const headers = { Authorization: `cpanel ${api.user}:${api.token}` };
  const domain = "consultcibr.arbeltec.com.br";
  const resposta = await fetch(base + "/execute/DomainInfo/single_domain_data?" + new URLSearchParams({ domain }), { headers });
  const info = await resposta.json();
  if (!resposta.ok || Number(info.status) !== 1 || info.data?.domain !== domain || info.data?.documentroot !== api.dir) {
    throw new Error("O diretório configurado não corresponde ao domínio ConsultCIBR no cPanel.");
  }
  // Preserva o bloco que o MultiPHP Manager escreve no .htaccess (AddHandler da versão do PHP).
  // Sem ele, o subdomínio cai na versão padrão da conta (PHP 7.4) e a API quebra.
  const remote = await (await fetch(`${base}/execute/Fileman/get_file_content?${new URLSearchParams({ dir: api.dir, file: ".htaccess" })}`, { headers })).json().catch(() => ({}));
  const block = remote?.data?.content?.match(/# php -- BEGIN cPanel-generated handler[\s\S]*?# php -- END cPanel-generated handler[^\n]*\n?/)?.[0];
  const htaccess = path.join(out, ".htaccess");
  const local_ht = fs.readFileSync(htaccess, "utf8");
  const versao = block?.match(/^\s*AddHandler\s+application\/x-httpd-(?:ea|alt)-php(\d)(\d+)(?:___lsphp)?\s+[^\r\n]*\.php\b/im);
  if (Number(remote?.status) !== 1 || !versao || Number(versao[1]) * 100 + Number(versao[2]) < 801) {
    throw new Error("Não foi possível confirmar um handler MultiPHP 8.1 ou superior no destino.");
  }
  if (process.argv.includes("--conferir")) {
    console.log("Destino e handler MultiPHP confirmados: " + api.dir);
    return;
  }
  const semHandler = local_ht.replace(/# php -- BEGIN cPanel-generated handler[\s\S]*?# php -- END cPanel-generated handler[^\n]*\n?/, "");
  fs.writeFileSync(htaccess, block.trimEnd() + "\n\n" + semHandler.trimStart());

  const name = `deploy-${Date.now()}.tar.gz`;
  // Caminho relativo: o tar do Git Bash trata "C:" como host remoto.
  const local = name;
  const entradas = fs.readdirSync(out).filter((nome) => nome !== "api");
  for (const nome of fs.readdirSync(path.join(out, "api"))) {
    if (nome !== "config.php" && nome !== "data") entradas.push("api/" + nome);
  }
  // O postbuild gera os dois JSON que as páginas PHP leem junto à regra de acesso.
  entradas.push("api/data/.htaccess", "api/data/base-codigos.json", "api/data/casca.json");
  const tar = spawnSync("tar", ["-czf", local, "-C", "out", "--", ...entradas], { stdio: "inherit" });
  if (tar.status !== 0) throw new Error("falha ao empacotar out/");

  const api2 = async (func, params) => {
    const q = new URLSearchParams({ cpanel_jsonapi_user: api.user, cpanel_jsonapi_apiversion: "2", cpanel_jsonapi_module: "Fileman", cpanel_jsonapi_func: func, ...params });
    const r = await fetch(`${base}/json-api/cpanel?${q}`, { headers });
    const j = await r.json().catch(() => ({}));
    const res = j?.cpanelresult;
    if (!r.ok || res?.error || Number(res?.event?.result) !== 1 || !Array.isArray(res.data) || !res.data.length || !res.data.every((d) => Number(d.result) === 1)) {
      throw new Error(func + ": cPanel não confirmou a operação (HTTP " + r.status + ").");
    }
    return res;
  };

  try {
    const form = new FormData();
    const pastaDoPacote = path.posix.dirname(api.dir);
    form.append("dir", pastaDoPacote);
    form.append("overwrite", "1");
    form.append("file-1", new Blob([fs.readFileSync(local)]), name);
    const r = await fetch(`${base}/execute/Fileman/upload_files`, { method: "POST", headers, body: form });
    const j = await r.json().catch(() => ({}));
    if (!r.ok || Number(j.status) !== 1) throw new Error(`upload: ${r.status} ${JSON.stringify(j.errors ?? j)}`);

    const remote = `${pastaDoPacote}/${name}`;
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
