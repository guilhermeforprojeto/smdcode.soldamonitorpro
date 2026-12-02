<?php
// Procura o datasheet oficial de uma peça que não está na base, direto nos sites dos fabricantes.
// GET ?q=TPS62130 → {achou, url, fabricante, peca}. Sem IA e sem dado pessoal.
// Tenta endereços previsíveis (TI, onsemi, Infineon, AOS) em paralelo, lendo só o começo do arquivo para saber se é
// PDF; respeita o robots.txt de cada site. O resultado fica guardado (30 dias se achou, 7 se não) e a peça entra
// na fila_coleta, que o painel local da coleta (npm run coleta) baixa para ler as marcações. Ver docs/ARQUITETURA.md.
declare(strict_types=1);
require __DIR__ . '/_db.php';
require __DIR__ . '/_ia.php';
require __DIR__ . '/_datasheet.php';

// A API informa a falha temporária ao visitante. O detalhe fica no log do servidor.
set_exception_handler(function (Throwable $e) {
    error_log('datasheet.php: ' . $e->getMessage());
    json_out(500, ['erro' => 'Não foi possível concluir a consulta aos fabricantes.']);
});
$q = norm_code((string)($_GET['q'] ?? ''));
// Só nome de peça (letras e números, com ao menos um número, 4 a 24 caracteres); marcação curta não tem datasheet próprio.
if (!preg_match('/^(?=.*\d)[A-Z0-9]{4,24}$/', $q)) json_out(400, ['erro' => 'nome de peça inválido']);
$pdo = ds_db();

$st = $pdo->prepare('SELECT url, fabricante, peca, achou, created_at FROM datasheet_busca WHERE q = ?');
$st->execute([$q]);
$cache = $st->fetch(PDO::FETCH_ASSOC);
$st->closeCursor(); // sem isto o INSERT abaixo falha na hora se outra requisição escreveu ("database is locked")
$valido = $cache && strtotime($cache['created_at']) > time() - ($cache['achou'] ? 30 : 7) * 86400;

if (!$valido) {
    $n = (int)$pdo->query("SELECT COUNT(*) FROM datasheet_busca WHERE created_at >= '" . gmdate('Y-m-d\TH:i:s\Z', time() - 3600) . "'")->fetchColumn();
    if ($n >= DS_LIMITE_HORA) json_out(429, ['erro' => 'muitas buscas agora; tente em alguns minutos']);
    $r = ds_procurar($pdo, ds_candidatos($q), $incompleta);
    if (!$r && $incompleta) json_out(503, ['erro' => 'Não foi possível concluir a consulta aos fabricantes.']);
    $cache = ['url' => $r['url'] ?? null, 'fabricante' => $r['fabricante'] ?? null, 'peca' => $q, 'achou' => $r ? 1 : 0];
    $pdo->prepare('INSERT OR REPLACE INTO datasheet_busca (q, url, fabricante, peca, achou, created_at) VALUES (?,?,?,?,?,?)')
        ->execute([$q, $cache['url'], $cache['fabricante'], $q, $cache['achou'], now()]);
}

// Fila da coleta: toda peça buscada sem resultado entra (achada ou não), com quantas vezes foi pedida.
$pdo->prepare('INSERT INTO fila_coleta (q, url, fabricante, vezes, created_at, updated_at) VALUES (?,?,?,1,?,?)
    ON CONFLICT(q) DO UPDATE SET vezes = vezes + 1, url = COALESCE(excluded.url, fila_coleta.url),
    fabricante = COALESCE(excluded.fabricante, fila_coleta.fabricante), updated_at = excluded.updated_at')
    ->execute([$q, $cache['url'], $cache['fabricante'], now(), now()]);

json_out(200, ['achou' => (bool)$cache['achou'], 'url' => $cache['url'], 'fabricante' => $cache['fabricante'], 'peca' => $q]);
