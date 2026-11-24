<?php
// Banco SQLite local da API. Sem IP e sem dado pessoal além do e-mail da lista (LGPD).
declare(strict_types=1);

if (basename($_SERVER['SCRIPT_FILENAME'] ?? '') === '_db.php') { http_response_code(404); exit; }

$cfgFile = __DIR__ . '/config.php';
$CONFIG = is_file($cfgFile) ? require $cfgFile : [];

function json_out(int $code, array $data): never {
    http_response_code($code);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}

function read_json(): array {
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') json_out(405, ['erro' => 'Use POST.']);
    $raw = file_get_contents('php://input', false, null, 0, 4096) ?: '';
    $data = json_decode($raw, true);
    return is_array($data) ? $data : [];
}

function db(): PDO {
    global $CONFIG;
    $dir = $CONFIG['data_dir'] ?? (__DIR__ . '/data');
    if (!is_dir($dir)) mkdir($dir, 0750, true);
    $pdo = new PDO('sqlite:' . $dir . '/smdcode.sqlite', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
    $pdo->exec('PRAGMA journal_mode=WAL');
    $pdo->exec('CREATE TABLE IF NOT EXISTS waitlist (
        id INTEGER PRIMARY KEY, email TEXT UNIQUE NOT NULL, profile TEXT NOT NULL,
        consent_at TEXT NOT NULL, source_page TEXT, created_at TEXT NOT NULL)');
    $pdo->exec('CREATE TABLE IF NOT EXISTS search_log (
        id INTEGER PRIMARY KEY, query_norm TEXT NOT NULL, results_count INTEGER NOT NULL, created_at TEXT NOT NULL)');
    $pdo->exec('CREATE TABLE IF NOT EXISTS outbound_click (
        id INTEGER PRIMARY KEY, code TEXT, store TEXT, part TEXT, created_at TEXT NOT NULL)');
    // Visitas: uma linha por página vista. Sem IP, user-agent, cookie ou identificador (LGPD).
    // new_visit = 1 na primeira página da aba (sessionStorage): é assim que contamos "visitas".
    $pdo->exec('CREATE TABLE IF NOT EXISTS pageview (
        id INTEGER PRIMARY KEY, path TEXT NOT NULL, ref TEXT, utm TEXT, device TEXT,
        new_visit INTEGER NOT NULL DEFAULT 0, created_at TEXT NOT NULL)');
    $pdo->exec('CREATE INDEX IF NOT EXISTS pageview_created ON pageview (created_at)');
    // Identificações por foto/texto (IA). Sem IP. photo_file só existe com consentimento explícito.
    $pdo->exec('CREATE TABLE IF NOT EXISTS ia_consulta (
        id INTEGER PRIMARY KEY, created_at TEXT NOT NULL, has_photo INTEGER NOT NULL, text_in TEXT,
        status TEXT, reading TEXT, part TEXT, confidence TEXT, photo_file TEXT,
        input_tokens INTEGER, output_tokens INTEGER, searches INTEGER, cost_usd REAL, ms INTEGER, error TEXT)');
    $pdo->exec('CREATE INDEX IF NOT EXISTS ia_consulta_created ON ia_consulta (created_at)');
    return $pdo;
}

function now(): string { return gmdate('Y-m-d\TH:i:s\Z'); }

function clean(mixed $v, int $max, string $pattern = '/[^A-Za-z0-9 _\-\/]/'): string {
    return substr(preg_replace($pattern, '', (string)($v ?? '')) ?? '', 0, $max);
}
