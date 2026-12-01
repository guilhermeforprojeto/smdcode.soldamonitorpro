// Instala no cPanel (pela API, HTTPS) o cron do conteúdo automático: api/cron.php a cada 5 minutos.
// Idempotente: se já existir uma linha com api/cron.php, não duplica. Uso: `npm run cron:instalar`.
import fs from "node:fs";
import path from "node:path";

const cfg = JSON.parse(fs.readFileSync(path.join(process.cwd(), "deploy.config.json"), "utf8")).cpanel ?? {};
const host = process.env.CPANEL_HOST ?? cfg.host;
const user = process.env.CPANEL_USER ?? cfg.user;
const token = process.env.CPANEL_TOKEN ?? cfg.token;
const dir = (process.env.CPANEL_DIR ?? cfg.dir ?? "").replace(/\/$/, "");
if (!host || !user || !token || !dir) throw new Error("Faltam credenciais da API do cPanel (ver docs/DEPLOY.md).");

const php = process.env.CRON_PHP ?? "/opt/cpanel/ea-php83/root/usr/bin/php";
const command = `${php} -q ${dir}/api/cron.php >/dev/null 2>&1`;
const headers = { Authorization: `cpanel ${user}:${token}` };

async function api2(func, params = {}) {
  const q = new URLSearchParams({ cpanel_jsonapi_user: user, cpanel_jsonapi_apiversion: "2", cpanel_jsonapi_module: "Cron", cpanel_jsonapi_func: func, ...params });
  const r = await fetch(`https://${host}:2083/json-api/cpanel?${q}`, { headers });
  const j = await r.json().catch(() => ({}));
  const res = j?.cpanelresult;
  if (!r.ok || res?.error) throw new Error(`Cron::${func}: ${r.status} ${JSON.stringify(res?.error ?? j)}`);
  return res?.data ?? [];
}

const linhas = await api2("listcron");
const deCron = linhas.filter((l) => typeof l.command === "string" && l.command.includes("/api/cron.php"));
const certa = deCron.find((l) => l.command.includes(`${dir}/api/cron.php`));
// Só adiciona. Linhas de outra pasta (site antigo) são avisadas, não apagadas: remover é decisão do dono (cPanel > Cron Jobs).
for (const l of deCron.filter((x) => x !== certa)) console.warn(`Aviso: cron de outra pasta (rode e confira no cPanel): ${l.command}`);
if (certa) {
  console.log(`Cron já instalado: ${certa.minute} ${certa.hour} * * * ${certa.command}`);
} else {
  await api2("add_line", { command, minute: "*/5", hour: "*", day: "*", month: "*", weekday: "*" });
  console.log(`Cron instalado: */5 * * * * ${command}`);
}
