// Cria (ou recria a senha de) a conta de e-mail que envia os e-mails do painel e grava o SMTP em api/config.php.
// Uso: npm run email:configurar            → nao-responda@<domínio do deploy>
//      npm run email:configurar -- conta@dominio.com.br
// A hospedagem atual desativa o mail() do PHP; por isso o envio é por SMTP (api/_mail.php → smtp_enviar).
// A senha é aleatória e fica só no config.php do servidor (fora do git). Tudo pela API do cPanel (HTTPS).
import { diretorioConfig } from "./config-diretorio.mjs";
import fs from "node:fs";
import path from "node:path";
import crypto from "node:crypto";

const cfg = JSON.parse(fs.readFileSync(path.join(process.cwd(), "deploy.config.json"), "utf8")).cpanel ?? {};
const host = process.env.CPANEL_HOST ?? cfg.host;
const user = process.env.CPANEL_USER ?? cfg.user;
const token = process.env.CPANEL_TOKEN ?? cfg.token;
const siteDir = (process.env.CPANEL_DIR ?? cfg.dir ?? "").replace(/\/$/, "");
if (!host || !user || !token || !siteDir) throw new Error("Faltam credenciais da API do cPanel (ver docs/DEPLOY.md).");

const site = (process.env.NEXT_PUBLIC_SITE_URL ?? "https://consultcibr.arbeltec.com.br").replace(/\/$/, "");
const conta = process.argv[2] ?? `nao-responda@${new URL(site).hostname.replace(/^www\./, "")}`;
const [local, dominio] = conta.split("@");
if (!local || !dominio) throw new Error("E-mail inválido.");
const senha = crypto.randomBytes(18).toString("base64url") + "a1!";
const headers = { Authorization: `cpanel ${user}:${token}` };
const dir = await diretorioConfig(siteDir, host, headers);
const uapi = async (mod, fn, params) => {
  const r = await fetch(`https://${host}:2083/execute/${mod}/${fn}?${new URLSearchParams(params)}`, { headers });
  return r.json();
};

const base = `https://${host}:2083/execute/Fileman`;
const get = await (await fetch(`${base}/get_file_content?${new URLSearchParams({ dir, file: "config.php" })}`, { headers })).json();
if (!get.status) throw new Error("Não li api/config.php no servidor: " + JSON.stringify(get.errors));
const lista = await uapi("Email", "list_pops", { regex: `^${local}@${dominio.replace(/\./g, "\\.")}$` });
const existe = (lista.data ?? []).some((p) => p.email === conta);
const res = existe
  ? await uapi("Email", "passwd_pop", { email: local, domain: dominio, password: senha })
  : await uapi("Email", "add_pop", { email: local, domain: dominio, password: senha, quota: "50", send_welcome_email: "0" });
if (!res.status) throw new Error(`cPanel recusou a conta ${conta}: ${JSON.stringify(res.errors)}`);

let conf = get.data.content;
const esc = (s) => s.replace(/\\/g, "\\\\").replace(/'/g, "\\'");
function setKey(name, phpValue, comment) {
  const line = `    '${name}' => ${phpValue},`;
  const re = new RegExp(`^.*'${name}'\\s*=>.*$`, "m");
  if (re.test(conf)) conf = conf.replace(re, line);
  else conf = conf.replace(/\];\s*$/, `    // ${comment}\n${line}\n];\n`);
  if (!conf.includes(line)) throw new Error(`Formato inesperado de config.php ao gravar ${name}; edite à mão.`);
}
setKey("smtp", `['host' => 'localhost', 'port' => 465, 'user' => '${esc(conta)}', 'pass' => '${esc(senha)}']`, "SMTP dos e-mails do painel (scripts/email-configurar.mjs)");
setKey("mail_from", `'${esc(conta)}'`, "Remetente dos e-mails do painel");
const save = await (await fetch(`${base}/save_file_content`, { method: "POST", headers, body: new URLSearchParams({ dir, file: "config.php", content: conf }) })).json();
if (!save.status) throw new Error("Não salvei api/config.php: " + JSON.stringify(save.errors));
console.log(`Conta ${conta} ${existe ? "com senha nova" : "criada"}; SMTP gravado no servidor.`);
