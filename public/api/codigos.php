<?php
// Códigos criados pelo conteúdo automático (complementa o índice estático do build).
// GET ?q=J3Y → resultados da busca · GET (sem q) → lista para o índice. Sem dado pessoal.
declare(strict_types=1);
require __DIR__ . '/_conteudo.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: public, max-age=300');
$q = norm_code((string)($_GET['q'] ?? ''));
$out = [];
foreach (db()->query("SELECT slug, code, json FROM pagina WHERE status = 'publicada' ORDER BY published_at DESC") as $r) {
    $c = json_decode($r['json'], true) ?: [];
    $parts = array_values(array_unique(array_column($c['candidates'] ?? [], 'part_number')));
    $item = ['c' => $r['code'], 's' => $r['slug'], 't' => $c['type_hint'] ?? 'outro', 'p' => $parts];
    if ($q === '') { $out[] = $item; continue; }
    $hay = array_merge([norm_code($r['code'])], array_map('norm_code', $c['variants'] ?? []), array_map('norm_code', $parts));
    foreach ($hay as $h) if ($h !== '' && ($h === $q || (strlen($q) >= 3 && str_starts_with($h, $q)))) { $out[] = $item; break; }
}
echo json_encode(array_slice($out, 0, 200), JSON_UNESCAPED_UNICODE);
