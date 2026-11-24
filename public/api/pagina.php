<?php
// Página pública de um código criado pelo conteúdo automático. O .htaccess manda para cá
// /codigo-smd/{slug}/ quando não existe a página estática do build.
declare(strict_types=1);
require __DIR__ . '/_render.php';

$pedido = (string)($_GET['slug'] ?? '');
$slug = strtolower(preg_replace('/[^A-Za-z0-9]/', '', $pedido) ?? '');
$st = db()->prepare("SELECT json FROM pagina WHERE slug = ? AND status = 'publicada'");
$st->execute([$slug]);
$json = $st->fetchColumn();
if ($slug === '' || $json === false) {
    http_response_code(404);
    $nf = dirname(__DIR__) . '/404.html';
    if (is_file($nf)) readfile($nf); else echo 'Página não encontrada.';
    exit;
}
// URL canônica: minúscula e com barra no fim.
$uri = (string)parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH);
if ($uri !== '' && $uri !== "/codigo-smd/$slug/" && !str_contains($uri, 'pagina.php')) { header("Location: /codigo-smd/$slug/", true, 301); exit; }
header('Content-Type: text/html; charset=utf-8');
header('Cache-Control: public, max-age=300');
echo rd_pagina(json_decode((string)$json, true));
