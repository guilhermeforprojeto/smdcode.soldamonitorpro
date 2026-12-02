// Grava a chave da API da Anthropic (e o teto de gasto mensal) em api/config.php no servidor.
// Uso: salve a chave em ia-chave.local.txt (fora do git) e rode `npm run ia:chave`.
//      Teto opcional em US$/mês: `npm run ia:chave -- 50` (padrão 100).
// A chave nunca vai para o git nem para o build; só para o config.php do servidor, pela API do cPanel (HTTPS).
import { diretorioConfig } from "./config-diretorio.mjs";
import fs from "node:fs";
import path from "node:path";

const cfg = JSON.parse(fs.readFileSync(path.join(process.cwd(), "deploy.config.json"), "utf8")).cpanel ?? {};
const host = process.env.CPANEL_HOST ?? cfg.host;
const user = process.env.CPANEL_USER ?? cfg.user;
const token = process.env.CPANEL_TOKEN ?? cfg.token;
const siteDir = (process.env.CPANEL_DIR ?? cfg.dir ?? "").replace(/\/$/, "");
if (!host || !user || !token) throw new Error("Faltam credenciais da API do cPanel (ver docs/DEPLOY.md).");

const keyFile = path.join(process.cwd(), "ia-chave.local.txt");
if (!fs.existsSync(keyFile)) throw new Error("Crie ia-chave.local.txt com a chave da API (sk-ant-...).");
const key = fs.readFileSync(keyFile, "utf8").trim();
if (!/^sk-ant-[A-Za-z0-9_\-]{20,}$/.test(key)) throw new Error("O conteúdo de ia-chave.local.txt não parece uma chave da Anthropic (sk-ant-...).");
const limit = Number(process.argv[2] ?? 100);
if (!(limit > 0 && limit < 100000)) throw new Error("Teto mensal inválido.");

const base = `https://${host}:2083/execute/Fileman`;
const headers = { Authorization: `cpanel ${user}:${token}` };
const dir = await diretorioConfig(siteDir, host, headers);
const get = await (await fetch(`${base}/get_file_content?${new URLSearchParams({ dir, file: "config.php" })}`, { headers })).json();
if (!get.status) throw new Error("Não li api/config.php no servidor: " + JSON.stringify(get.errors));
let conf = get.data.content;

function setKey(name, phpValue, comment) {
  const line = `    '${name}' => ${phpValue},`;
  const re = new RegExp(`^.*'${name}'\\s*=>.*$`, "m");
  if (re.test(conf)) conf = conf.replace(re, line);
  else conf = conf.replace(/\];\s*$/, `    // ${comment}\n${line}\n];\n`);
  if (!conf.includes(line)) throw new Error(`Formato inesperado de config.php ao gravar ${name}; edite à mão.`);
}
setKey("anthropic_api_key", `'${key}'`, "Chave da API da Anthropic para /api/identificar.php (scripts/ia-chave.mjs)");
setKey("ia_limite_mensal_usd", String(limit), "Teto de gasto da IA por mês, em US$ (a identificação para ao atingir)");

const body = new URLSearchParams({ dir, file: "config.php", content: conf });
const save = await (await fetch(`${base}/save_file_content`, { method: "POST", headers, body })).json();
if (!save.status) throw new Error("Não salvei api/config.php: " + JSON.stringify(save.errors));
console.log(`Chave da IA gravada no servidor. Teto: US$ ${limit}/mês.`);
