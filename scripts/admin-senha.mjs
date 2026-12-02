// Gera (ou troca) a senha do painel /admin/ e grava o hash em api/config.php no servidor.
// Uso: npm run admin:senha            → senha aleatória
//      npm run admin:senha -- "minha senha forte"
// Precisa do PHP local (para o hash bcrypt) e das credenciais da API do cPanel (deploy.config.json).
// A senha fica em admin-senha.local.txt (fora do git). Trocar a senha encerra só os próximos logins;
// sessões abertas expiram em até 8 h.
import { diretorioConfig } from "./config-diretorio.mjs";
import fs from "node:fs";
import path from "node:path";
import crypto from "node:crypto";
import { spawnSync } from "node:child_process";

const cfg = JSON.parse(fs.readFileSync(path.join(process.cwd(), "deploy.config.json"), "utf8")).cpanel ?? {};
const host = process.env.CPANEL_HOST ?? cfg.host;
const user = process.env.CPANEL_USER ?? cfg.user;
const token = process.env.CPANEL_TOKEN ?? cfg.token;
const siteDir = (process.env.CPANEL_DIR ?? cfg.dir ?? "").replace(/\/$/, "");
if (!host || !user || !token) throw new Error("Faltam credenciais da API do cPanel (ver docs/DEPLOY.md).");

const senha = process.argv[2] ?? crypto.randomBytes(15).toString("base64url");
if (senha.length < 12) throw new Error("Use uma senha com pelo menos 12 caracteres.");

const php = spawnSync("php", ["-r", "echo password_hash(stream_get_contents(STDIN), PASSWORD_DEFAULT);"], { input: senha, encoding: "utf8" });
if (php.status !== 0 || !php.stdout.startsWith("$2y$")) throw new Error("Falha ao gerar o hash com o PHP local: " + php.stderr);
const hash = php.stdout.trim();

const base = `https://${host}:2083/execute/Fileman`;
const headers = { Authorization: `cpanel ${user}:${token}` };
const dir = await diretorioConfig(siteDir, host, headers);
const get = await (await fetch(`${base}/get_file_content?${new URLSearchParams({ dir, file: "config.php" })}`, { headers })).json();
if (!get.status) throw new Error("Não li api/config.php no servidor: " + JSON.stringify(get.errors));
let conf = get.data.content;

const line = `    'admin_password_hash' => '${hash}',`;
if (/'admin_password_hash'\s*=>/.test(conf)) conf = conf.replace(/^.*'admin_password_hash'\s*=>.*$/m, line);
else conf = conf.replace(/\];\s*$/, `    // Senha do painel /admin/ (gerada por scripts/admin-senha.mjs)\n${line}\n];\n`);
if (!conf.includes(hash)) throw new Error("Formato inesperado de config.php; edite à mão.");

const body = new URLSearchParams({ dir, file: "config.php", content: conf });
const save = await (await fetch(`${base}/save_file_content`, { method: "POST", headers, body })).json();
if (!save.status) throw new Error("Não salvei api/config.php: " + JSON.stringify(save.errors));

fs.writeFileSync("admin-senha.local.txt", `Painel: /admin/\nSenha: ${senha}\nGerada em: ${new Date().toISOString()}\n`);
console.log("Senha do painel gravada no servidor. Está em admin-senha.local.txt (fora do git).");
