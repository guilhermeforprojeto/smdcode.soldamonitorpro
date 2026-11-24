// Convida uma pessoa para o painel /admin/: o servidor cria o usuário e manda o e-mail com o link para criar a senha.
// Uso: npm run admin:convidar -- email@exemplo.com "Nome"
// Usa o admin_token do servidor (admin-token.local.txt, fora do git) no cabeçalho X-Admin-Token, por HTTPS.
// Depois do primeiro acesso, os convites podem ser feitos pela aba "Usuários" do painel.
import fs from "node:fs";
import path from "node:path";

const [email, ...nomeParts] = process.argv.slice(2);
const nome = nomeParts.join(" ").trim();
if (!email || !email.includes("@")) throw new Error('Uso: npm run admin:convidar -- email@exemplo.com "Nome"');

const tokenFile = path.join(process.cwd(), "admin-token.local.txt");
const token = (process.env.ADMIN_TOKEN ?? (fs.existsSync(tokenFile) ? fs.readFileSync(tokenFile, "utf8") : "")).trim();
if (token.length < 24) throw new Error("Falta o admin_token (admin-token.local.txt ou ADMIN_TOKEN).");
const site = (process.env.NEXT_PUBLIC_SITE_URL ?? "https://smdcode.soldamonitorpro.com.br").replace(/\/$/, "");

const r = await fetch(`${site}/admin/?api=convidar`, {
  method: "POST",
  headers: { "Content-Type": "application/json", "X-Admin-Token": token },
  body: JSON.stringify({ email, nome }),
});
const j = await r.json().catch(() => ({}));
const msg = { ok: "convite enviado (link vale 7 dias)", existe: "já tem acesso", invalido: "e-mail inválido", falha_email: "usuário criado, mas o e-mail não saiu" };
if (!r.ok) throw new Error(`Falhou: HTTP ${r.status}`);
console.log(`${email}: ${msg[j.resultado] ?? JSON.stringify(j)}`);
if (j.resultado === "falha_email") process.exitCode = 1;
