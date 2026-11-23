// Publica out/ no cPanel por FTPS. Não apaga nada no servidor (preserva api/config.php e api/data/).
// Credenciais: variáveis FTP_HOST, FTP_USER, FTP_PASS, FTP_DIR ou arquivo deploy.config.json (fora do git).
import fs from "node:fs";
import path from "node:path";
import { Client } from "basic-ftp";

const cfgFile = path.join(process.cwd(), "deploy.config.json");
const file = fs.existsSync(cfgFile) ? JSON.parse(fs.readFileSync(cfgFile, "utf8")) : {};
const cfg = {
  host: process.env.FTP_HOST ?? file.host,
  user: process.env.FTP_USER ?? file.user,
  password: process.env.FTP_PASS ?? file.password,
  dir: process.env.FTP_DIR ?? file.dir ?? "/",
  secure: (process.env.FTP_SECURE ?? String(file.secure ?? true)) !== "false",
};
if (!cfg.host || !cfg.user || !cfg.password) {
  console.error("Faltam credenciais. Crie deploy.config.json (veja docs/DEPLOY.md).");
  process.exit(1);
}
const out = path.join(process.cwd(), "out");
if (!fs.existsSync(path.join(out, "index.html")) || !fs.existsSync(path.join(out, ".htaccess"))) {
  console.error("Rode `npm run build` antes do deploy.");
  process.exit(1);
}
// Nunca enviar o banco local de testes.
fs.rmSync(path.join(out, "api", "data", "smdcode.sqlite"), { force: true });
for (const f of ["smdcode.sqlite-wal", "smdcode.sqlite-shm"]) fs.rmSync(path.join(out, "api", "data", f), { force: true });

const client = new Client(60_000);
try {
  await client.access({ host: cfg.host, user: cfg.user, password: cfg.password, secure: cfg.secure, secureOptions: { servername: cfg.host } });
  await client.ensureDir(cfg.dir);
  await client.uploadFromDir(out, cfg.dir);
  console.log(`Deploy concluído em ${cfg.host}:${cfg.dir}`);
} catch (e) {
  console.error("Falha no deploy:", e.message);
  process.exitCode = 1;
} finally {
  client.close();
}
