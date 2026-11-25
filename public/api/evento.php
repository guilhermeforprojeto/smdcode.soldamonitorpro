<?php
// POST {tipo: "busca", q, resultados} | {tipo: "clique", codigo, loja, peca} | {tipo: "ocr", lida, confirmada, achou, ms}
//    | {tipo: "visita", pagina, origem, utm, aparelho, nova}. Anônimo: sem IP, sem cookie.
declare(strict_types=1);
require __DIR__ . '/_db.php';

$in = read_json();
// Robôs não contam como visita. O user-agent só é lido aqui; nunca é gravado.
$isBot = (bool)preg_match('/bot|crawl|spider|slurp|preview|headless|lighthouse|pingdom|uptime|curl|wget|python|java\//i',
    $_SERVER['HTTP_USER_AGENT'] ?? 'bot');
try {
    if (($in['tipo'] ?? '') === 'busca') {
        $q = clean($in['q'] ?? '', 24, '/[^A-Z0-9]/');
        if ($q !== '') db()->prepare('INSERT INTO search_log (query_norm, results_count, created_at) VALUES (?,?,?)')
            ->execute([$q, max(0, min(99, (int)($in['resultados'] ?? 0))), now()]);
    } elseif (($in['tipo'] ?? '') === 'ocr') {
        // Acerto da leitura grátis da foto: o que foi lido, o que a pessoa confirmou, se achou na base. Sem foto.
        db()->prepare('INSERT INTO ocr_log (lida, confirmada, achou, ms, created_at) VALUES (?,?,?,?,?)')->execute([
            clean($in['lida'] ?? '', 14, '/[^A-Z0-9]/'), clean($in['confirmada'] ?? '', 14, '/[^A-Z0-9]/'),
            ($in['achou'] ?? false) === true ? 1 : 0, max(0, min(600000, (int)($in['ms'] ?? 0))), now()]);
    } elseif (($in['tipo'] ?? '') === 'clique') {
        $store = in_array($in['loja'] ?? '', ['mercadolivre', 'shopee'], true) ? $in['loja'] : 'outra';
        db()->prepare('INSERT INTO outbound_click (code, store, part, created_at) VALUES (?,?,?,?)')
            ->execute([clean($in['codigo'] ?? '', 24), $store, clean($in['peca'] ?? '', 40), now()]);
    } elseif (($in['tipo'] ?? '') === 'visita' && !$isBot) {
        $path = clean($in['pagina'] ?? '', 120, '/[^a-z0-9_\-\/.]/');
        if ($path !== '' && $path[0] === '/') {
            $device = in_array($in['aparelho'] ?? '', ['celular', 'tablet', 'desktop'], true) ? $in['aparelho'] : null;
            db()->prepare('INSERT INTO pageview (path, ref, utm, device, new_visit, created_at) VALUES (?,?,?,?,?,?)')
                ->execute([
                    $path,
                    clean(strtolower((string)($in['origem'] ?? '')), 80, '/[^a-z0-9.\-]/') ?: null, // só o domínio
                    clean(strtolower((string)($in['utm'] ?? '')), 40, '/[^a-z0-9_\-.]/') ?: null,
                    $device,
                    ($in['nova'] ?? false) === true ? 1 : 0,
                    now(),
                ]);
        }
    }
} catch (Throwable $e) {
    error_log('evento.php: ' . $e->getMessage());
}
http_response_code(204);
