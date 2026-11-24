<?php
// Sitemap das páginas criadas pelo conteúdo automático (o sitemap.xml do build cobre as estáticas).
declare(strict_types=1);
require __DIR__ . '/_conteudo.php';

$site = rtrim((string)(ct_casca()['site'] ?? ''), '/');
header('Content-Type: application/xml; charset=utf-8');
header('Cache-Control: public, max-age=3600');
echo '<?xml version="1.0" encoding="UTF-8"?>', "\n", '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">', "\n";
foreach (db()->query("SELECT slug, updated_at FROM pagina WHERE status = 'publicada' ORDER BY published_at") as $r) {
    echo '<url><loc>', htmlspecialchars("$site/codigo-smd/{$r['slug']}/"), '</loc><lastmod>', substr($r['updated_at'], 0, 10), '</lastmod></url>', "\n";
}
echo '</urlset>', "\n";
