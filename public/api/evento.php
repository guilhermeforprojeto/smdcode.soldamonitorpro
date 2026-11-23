<?php
// POST {tipo: "busca", q, resultados} | {tipo: "clique", codigo, loja, peca}. Anônimo: sem IP.
declare(strict_types=1);
require __DIR__ . '/_db.php';

$in = read_json();
try {
    if (($in['tipo'] ?? '') === 'busca') {
        $q = clean($in['q'] ?? '', 24, '/[^A-Z0-9]/');
        if ($q !== '') db()->prepare('INSERT INTO search_log (query_norm, results_count, created_at) VALUES (?,?,?)')
            ->execute([$q, max(0, min(99, (int)($in['resultados'] ?? 0))), now()]);
    } elseif (($in['tipo'] ?? '') === 'clique') {
        $store = in_array($in['loja'] ?? '', ['mercadolivre', 'shopee'], true) ? $in['loja'] : 'outra';
        db()->prepare('INSERT INTO outbound_click (code, store, part, created_at) VALUES (?,?,?,?)')
            ->execute([clean($in['codigo'] ?? '', 24), $store, clean($in['peca'] ?? '', 40), now()]);
    }
} catch (Throwable $e) {
    error_log('evento.php: ' . $e->getMessage());
}
http_response_code(204);
