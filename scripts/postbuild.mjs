// Gera out/.htaccess para o Apache do cPanel: HTTPS, 404, cache, segurança e
// redirecionamentos 301 das variações de escrita de cada código para a URL canônica.
import fs from "node:fs";
import path from "node:path";

const out = path.join(process.cwd(), "out");
const dir = process.env.SMD_DATA_DIR ?? path.join(process.cwd(), "data", "codigos");
const codes = fs
  .readdirSync(dir)
  .filter((f) => f.endsWith(".json"))
  .map((f) => JSON.parse(fs.readFileSync(path.join(dir, f), "utf8")))
  .filter((c) => c.status === "published");

const esc = (s) => s.replace(/[.*+?^${}()|[\]\\]/g, "\\$&");
const redirects = [];
for (const c of codes) {
  // variações: maiúsculas/minúsculas (NC), sem barra final, com hífen/espaço/ponto entre caracteres
  const forms = new Set([c.slug, ...c.variants.map((v) => v.toLowerCase().replace(/\s+/g, "-"))]);
  for (const f of forms) {
    const pattern = esc(f).replace(/-/g, "[-_.\\s]?");
    redirects.push(
      `RewriteCond %{REQUEST_URI} !^/codigo-smd/${c.slug}/$\nRewriteRule ^codigo-smd/${pattern}/?$ /codigo-smd/${c.slug}/ [R=301,L,NC]`
    );
  }
}

const htaccess = `# Gerado por scripts/postbuild.mjs. Não editar no servidor.
Options -Indexes
DirectoryIndex index.html index.php
ErrorDocument 404 /404.html
AddDefaultCharset utf-8

<IfModule mod_rewrite.c>
RewriteEngine On

# HTTPS e sem www
RewriteCond %{HTTPS} !=on
RewriteCond %{HTTP:X-Forwarded-Proto} !=https
RewriteRule ^ https://%{HTTP_HOST}%{REQUEST_URI} [R=301,L]
RewriteCond %{HTTP_HOST} ^www\\.(.+)$ [NC]
RewriteRule ^ https://%1%{REQUEST_URI} [R=301,L]

# Painel: /admin → /admin/
RewriteRule ^admin$ /admin/ [R=301,L]

# Variações de escrita do código → URL canônica
${redirects.join("\n")}

# Sitemap das páginas criadas pelo conteúdo automático
RewriteRule ^sitemap-codigos\\.xml$ /api/sitemap-codigos.php [L]

# Páginas de código criadas pelo conteúdo automático (painel): quando não há página estática, o PHP responde.
RewriteCond %{DOCUMENT_ROOT}/codigo-smd/$1/index.html !-f
RewriteRule ^codigo-smd/([A-Za-z0-9]{1,8})/?$ /api/pagina.php?slug=$1 [L,QSA]

# Barra final nas páginas (o export gera pasta/index.html)
RewriteCond %{REQUEST_FILENAME} !-f
RewriteCond %{REQUEST_URI} !\\.[a-zA-Z0-9]{2,5}$
RewriteCond %{REQUEST_URI} !/$
RewriteCond %{DOCUMENT_ROOT}%{REQUEST_URI}/index.html -f
RewriteRule ^(.*)$ /$1/ [R=301,L]
</IfModule>

<IfModule mod_headers.c>
Header always set X-Content-Type-Options "nosniff"
Header always set Referrer-Policy "strict-origin-when-cross-origin"
Header always set X-Frame-Options "SAMEORIGIN"
Header always set Permissions-Policy "camera=(), microphone=(), geolocation=()"
Header always set Strict-Transport-Security "max-age=31536000"
# CSP: o export do Next usa scripts inline; o OCR (Tesseract) precisa de WebAssembly e worker em blob. Nada de domínio externo.
Header always set Content-Security-Policy "default-src 'self'; script-src 'self' 'unsafe-inline' 'wasm-unsafe-eval' blob:; worker-src 'self' blob:; style-src 'self' 'unsafe-inline'; img-src 'self' data: blob:; font-src 'self' data:; connect-src 'self' data: blob:; object-src 'none'; base-uri 'self'; form-action 'self'; frame-ancestors 'self'"
# Leitura grátis da foto: arquivos versionados na pasta (/ocr/<versão>/), cache longo.
<FilesMatch "\\.(traineddata\\.gz|wasm\\.js)$">
  Header set Cache-Control "public, max-age=31536000, immutable"
</FilesMatch>
<FilesMatch "\\.(html)$">
  Header set Cache-Control "public, max-age=0, must-revalidate"
</FilesMatch>
</IfModule>

<IfModule mod_expires.c>
ExpiresActive On
ExpiresByType text/css "access plus 1 year"
ExpiresByType application/javascript "access plus 1 year"
ExpiresByType image/svg+xml "access plus 1 month"
ExpiresByType image/png "access plus 1 month"
</IfModule>

<IfModule mod_deflate.c>
AddOutputFilterByType DEFLATE text/html text/css application/javascript application/json image/svg+xml text/xml application/xml text/plain
</IfModule>
`;

fs.writeFileSync(path.join(out, ".htaccess"), htaccess);

// Next 16 grava os segmentos de prefetch em pastas (`__next.pro/__PAGE__.txt`), mas o navegador
// pede o nome achatado (`__next.pro.__PAGE__.txt`). Sem a cópia achatada, todo prefetch dá 404
// e a navegação interna vira recarga completa.
let flat = 0;
function flatten(dir) {
  for (const e of fs.readdirSync(dir, { withFileTypes: true })) {
    const full = path.join(dir, e.name);
    if (!e.isDirectory()) continue;
    if (e.name.startsWith("__next.")) {
      const walk = (d, prefix) => {
        for (const f of fs.readdirSync(d, { withFileTypes: true })) {
          const p = path.join(d, f.name);
          if (f.isDirectory()) walk(p, `${prefix}.${f.name}`);
          else {
            fs.copyFileSync(p, path.join(dir, `${prefix}.${f.name}`));
            flat++;
          }
        }
      };
      walk(full, e.name);
    } else flatten(full);
  }
}
flatten(out);
console.log(`${flat} segmentos de prefetch copiados com nome achatado`);

// Base verificada para a identificação por IA (lida só pelo PHP; api/data/ é negado na web).
const base = codes.map((c) => ({
  code: c.code,
  slug: c.slug,
  variants: c.variants,
  parts: [...new Set(c.candidates.filter((k) => k.confidence === "alta").map((k) => k.part_number))],
  package: [...new Set(c.candidates.map((k) => k.package))].join("/"),
}));
fs.mkdirSync(path.join(out, "api", "data"), { recursive: true });
fs.writeFileSync(path.join(out, "api", "data", "base-codigos.json"), JSON.stringify(base));

// Casca do site para as páginas criadas pelo conteúdo automático (api/pagina.php): CSS, ícone,
// cabeçalho e rodapé do build, sem os scripts do React.
{
  const ref = fs.readFileSync(path.join(out, "codigo-smd", codes[0].slug, "index.html"), "utf8");
  const pick = (re) => (ref.match(re) || [])[0] ?? "";
  const canonical = (ref.match(/<link rel="canonical" href="([^"]+)"/) || [])[1] ?? "";
  const casca = {
    site: canonical ? new URL(canonical).origin : (process.env.NEXT_PUBLIC_SITE_URL ?? ""),
    css: [...ref.matchAll(/<link rel="stylesheet" href="([^"]+)"/g)].map((m) => m[1]),
    icon: (ref.match(/<link rel="icon" href="([^"]+)"/) || [])[1] ?? "",
    header: pick(/<header class="top">[\s\S]*?<\/header>/),
    footer: pick(/<footer class="foot">[\s\S]*?<\/footer>/).replace(/<!-- -->/g, ""),
    afiliado: { mercadolivre: process.env.NEXT_PUBLIC_ML_AFFILIATE ?? "", shopee: process.env.NEXT_PUBLIC_SHOPEE_AFFILIATE ?? "" },
  };
  if (!casca.css.length || !casca.header || !casca.footer) throw new Error("postbuild: não achei CSS/cabeçalho/rodapé para a casca");
  fs.writeFileSync(path.join(out, "api", "data", "casca.json"), JSON.stringify(casca));
}

// SDK PHP da Anthropic (server/vendor, instalado com composer) vai junto, com acesso web negado.
const vendor = path.join(process.cwd(), "server", "vendor");
if (fs.existsSync(path.join(vendor, "autoload.php"))) {
  fs.cpSync(vendor, path.join(out, "api", "vendor"), { recursive: true });
  fs.writeFileSync(path.join(out, "api", "vendor", ".htaccess"), "Require all denied\n");
  console.log("SDK PHP copiado para out/api/vendor");
} else {
  console.warn("Aviso: server/vendor não existe (rode `composer install` em server/); a identificação por IA fica desativada.");
}
console.log(`out/.htaccess gerado (${redirects.length} regras de redirecionamento)`);
