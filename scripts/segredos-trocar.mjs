// Troca os segredos do servidor de uma vez: admin_token do painel e senha do e-mail que envia (SMTP).
// Uso: npm run segredos:trocar -- [/home/usuario/pasta1 /home/usuario/pasta2 ...]
//      (sem pastas: a do deploy.config.json). Grava o mesmo valor em api/config.php de cada pasta e o token
//      novo em admin-token.local.txt (fora do git). Nada é impresso. Depois: POST /admin/?api=reiniciar_acessos
//      para todos configurarem o app autenticador de novo (ver docs/PAINEL.md).
// No Git Bash, rode com MSYS_NO_PATHCONV=1 para os caminhos /home/... não virarem C:/Program Files/Git/home/...
import { diretorioConfig } from "./config-diretorio.mjs";
import fs from "node:fs";
import path from "node:path";
import crypto from "node:crypto";

const cfg = JSON.parse(fs.readFileSync(path.join(process.cwd(), "deploy.config.json"), "utf8")).cpanel ?? {};
const host = process.env.CPANEL_HOST ?? cfg.host;
const user = process.env.CPANEL_USER ?? cfg.user;
const token = process.env.CPANEL_TOKEN ?? cfg.token;
const dirs = (process.argv.slice(2).length ? process.argv.slice(2) : [cfg.dir]).map((d) => String(d).replace(/\/$/, ""));
if (!host || !user || !token || !dirs.length) throw new Error("Faltam credenciais da API do cPanel (ver docs/DEPLOY.md).");
for (const d of dirs) if (!d.startsWith("/home/")) throw new Error(`Pasta estranha: ${d} (no Git Bash, use MSYS_NO_PATHCONV=1).`);

const headers = { Authorization: `cpanel ${user}:${token}` };
const base = `https://${host}:2083/execute`;
const uapi = async (mod, fn, params) => (await fetch(`${base}/${mod}/${fn}?${new URLSearchParams(params)}`, { headers })).json();
const esc = (s) => s.replace(/\\/g, "\\\\").replace(/'/g, "\\'");

const confs = [];
for (const site of dirs) {
  const d = await diretorioConfig(site, host, headers);
  const get = await uapi("Fileman", "get_file_content", { dir: d, file: "config.php" });
  if (!get.status) throw new Error(`Não li ${d}/config.php: ${JSON.stringify(get.errors)}`);
  confs.push([d, get.data.content]);
}

// Conta de envio atual (a mesma em todas as pastas).
const conta = (confs[0][1].match(/'smtp'\s*=>\s*\[[^\]]*'user'\s*=>\s*'([^']+)'/) ?? [])[1];
if (!conta) throw new Error("Não achei o SMTP em config.php (rode npm run email:configurar antes).");
const [local, dominio] = conta.split("@");
const senha = crypto.randomBytes(18).toString("base64url") + "a1!";
const adminToken = crypto.randomBytes(32).toString("hex");

const pw = await uapi("Email", "passwd_pop", { email: local, domain: dominio, password: senha });
if (!pw.status) throw new Error(`cPanel recusou a senha nova de ${conta}: ${JSON.stringify(pw.errors)}`);

for (let [d, conf] of confs) {
  const set = (name, phpValue) => {
    const line = `    '${name}' => ${phpValue},`;
    const re = new RegExp(`^.*'${name}'\\s*=>.*$`, "m");
    if (!re.test(conf)) throw new Error(`${d}: config.php sem '${name}'; edite à mão.`);
    conf = conf.replace(re, line);
  };
  set("admin_token", `'${adminToken}'`);
  set("smtp", `['host' => 'localhost', 'port' => 465, 'user' => '${esc(conta)}', 'pass' => '${esc(senha)}']`);
  const save = await (await fetch(`${base}/Fileman/save_file_content`, { method: "POST", headers, body: new URLSearchParams({ dir: d, file: "config.php", content: conf }) })).json();
  if (!save.status) throw new Error(`Não salvei ${d}/config.php: ${JSON.stringify(save.errors)}`);
}
fs.writeFileSync(path.join(process.cwd(), "admin-token.local.txt"), adminToken + "\n");
console.log(`Segredos trocados em ${dirs.length} pasta(s): admin_token novo (admin-token.local.txt) e senha nova de ${conta}.`);
