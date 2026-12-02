<?php
// GET ?token=...&tipo=buscas|espera|cliques|visitas|paginas|origens  → CSV. Token definido em config.php (fora do git).
declare(strict_types=1);
require __DIR__ . '/_db.php';
require_once __DIR__ . '/_busca.php';

$token = $CONFIG['admin_token'] ?? '';
if (strlen($token) < 24 || !hash_equals($token, (string)($_GET['token'] ?? ''))) { http_response_code(404); exit; }

$queries = [
    'buscas'  => 'SELECT query_norm AS codigo, COUNT(*) AS buscas, SUM(ausente) AS sem_resultado, SUM(base) AS base, SUM(fabricante) AS fabricante, SUM(temporario) AS temporario, SUM(historico) AS historico, MAX(created_at) AS ultima
                  FROM busca_resultado GROUP BY query_norm ORDER BY sem_resultado DESC, buscas DESC',
    'espera'  => 'SELECT email, profile AS perfil, consent_at AS consentimento, source_page AS origem, created_at AS criado FROM waitlist ORDER BY id',
    'cliques' => 'SELECT code AS codigo, store AS loja, part AS peca, COUNT(*) AS cliques FROM outbound_click GROUP BY code, store, part ORDER BY cliques DESC',
    'visitas' => "SELECT substr(created_at, 1, 10) AS dia, SUM(new_visit) AS visitas, COUNT(*) AS paginas_vistas,
                  SUM(new_visit = 1 AND device = 'celular') AS visitas_celular FROM pageview GROUP BY dia ORDER BY dia DESC",
    'paginas' => 'SELECT path AS pagina, COUNT(*) AS vistas, SUM(new_visit) AS entradas FROM pageview GROUP BY path ORDER BY vistas DESC',
    'origens' => "SELECT COALESCE(utm, ref, '(direto)') AS origem, COUNT(*) AS visitas FROM pageview
                  WHERE new_visit = 1 GROUP BY origem ORDER BY visitas DESC",
];
$tipo = $_GET['tipo'] ?? 'buscas';
if (!isset($queries[$tipo])) { http_response_code(400); exit('tipo inválido'); }

header('Content-Type: text/csv; charset=utf-8');
header('Content-Disposition: attachment; filename="smdcode-' . $tipo . '-' . gmdate('Y-m-d') . '.csv"');
header('Cache-Control: no-store');
$out = fopen('php://output', 'w');
fwrite($out, "\xEF\xBB\xBF");
$pdo = db();
if ($tipo === 'buscas') busca_preparar($pdo);
$rows = $pdo->query($queries[$tipo])->fetchAll(PDO::FETCH_ASSOC);
if ($rows) fputcsv($out, array_keys($rows[0]), ';', '"', '');
// Evita injeção de fórmula ao abrir no Excel/Sheets (célula começando com = + - @).
foreach ($rows as $r) fputcsv($out, array_map(fn($v) => is_string($v) && preg_match('/^[=+\-@\t\r]/', $v) ? "'" . $v : $v, $r), ';', '"', '');
