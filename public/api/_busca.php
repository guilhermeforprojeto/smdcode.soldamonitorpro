<?php
declare(strict_types=1);

// As consultas antigas só mediam o índice inicial. Um desfecho ausente no histórico é desconhecido.
function busca_preparar(PDO $pdo): void {
    $pdo->exec('CREATE TABLE IF NOT EXISTS busca_desfecho (
        busca_id INTEGER PRIMARY KEY, desfecho TEXT NOT NULL
    )');
    $pdo->exec('CREATE TRIGGER IF NOT EXISTS busca_limpar_desfecho AFTER DELETE ON search_log BEGIN
        DELETE FROM busca_desfecho WHERE busca_id = OLD.id;
    END');
    $pdo->exec("CREATE VIEW IF NOT EXISTS busca_resultado AS
        SELECT l.*, COALESCE(d.desfecho, 'historico') AS desfecho,
            d.desfecho IS NULL AS historico, d.desfecho IS 'base' AS base,
            d.desfecho IS 'fabricante' AS fabricante, d.desfecho IS 'temporario' AS temporario,
            CASE WHEN d.desfecho = 'ausente' THEN 1 ELSE 0 END AS ausente
        FROM search_log l LEFT JOIN busca_desfecho d ON d.busca_id = l.id");
}

function busca_registrar(PDO $pdo, string $q, int $total, ?string $desfecho): void {
    if ($desfecho !== null && !in_array($desfecho, ['base', 'fabricante', 'ausente', 'temporario'], true)) return;
    if ($desfecho !== null && (in_array($desfecho, ['base', 'fabricante'], true) !== ($total > 0))) return;
    busca_preparar($pdo);
    $pdo->beginTransaction();
    try {
        $pdo->prepare('INSERT INTO search_log (query_norm, results_count, created_at) VALUES (?,?,?)')->execute([$q, $total, now()]);
        if ($desfecho !== null) {
            $pdo->prepare('INSERT INTO busca_desfecho (busca_id, desfecho) VALUES (?,?)')->execute([$pdo->lastInsertId(), $desfecho]);
        }
        $pdo->commit();
    } catch (Throwable $e) {
        $pdo->rollBack();
        throw $e;
    }
}
