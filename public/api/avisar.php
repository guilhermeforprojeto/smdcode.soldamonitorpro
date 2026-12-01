<?php
// POST {email, q, consentimento, novidades, site} → guarda o pedido de aviso de uma busca sem resultado.
// A pessoa recebe um e-mail quando a página do código for publicada (api/_conteudo.php, ct_avisar_interessados).
// `consentimento` (aviso desta busca) é obrigatório; `novidades` (outros e-mails do site) é opcional e começa desmarcado.
// LGPD: só e-mail, termo buscado, os dois consentimentos e as datas. Sem IP.
declare(strict_types=1);
require __DIR__ . '/_db.php';
require_once __DIR__ . '/_conteudo.php';

const AV_LIMITE_HORA = 120; // pedidos novos por hora, no total (proteção contra abuso; não guarda IP)

$in = read_json();
if (!empty($in['site'])) json_out(200, ['ok' => true]); // honeypot: robô
$email = strtolower(trim((string)($in['email'] ?? '')));
if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 254) json_out(422, ['erro' => 'E-mail inválido.']);
if (($in['consentimento'] ?? false) !== true) json_out(422, ['erro' => 'Marque a caixa para receber o aviso por e-mail.']);
$q = norm_code((string)($in['q'] ?? ''));
if ($q === '' || strlen($q) > 24) json_out(422, ['erro' => 'Busca inválida.']);
$novidades = ($in['novidades'] ?? false) === true ? 1 : 0;

try {
    $pdo = db();
    $pdo->exec('CREATE TABLE IF NOT EXISTS aviso_busca (
        id INTEGER PRIMARY KEY, email TEXT NOT NULL, q TEXT NOT NULL, novidades INTEGER NOT NULL DEFAULT 0,
        consent_at TEXT NOT NULL, notificado_em TEXT, created_at TEXT NOT NULL, UNIQUE(email, q))');
    $n = (int)$pdo->query("SELECT COUNT(*) FROM aviso_busca WHERE created_at >= '" . gmdate('Y-m-d\TH:i:s\Z', time() - 3600) . "'")->fetchColumn();
    if ($n >= AV_LIMITE_HORA) json_out(429, ['erro' => 'Muitos pedidos agora. Tente em alguns minutos.']);
    $t = now();
    // Novo pedido para o mesmo e-mail e termo atualiza o consentimento e volta a valer (notificado_em limpo).
    $pdo->prepare('INSERT INTO aviso_busca (email, q, novidades, consent_at, created_at) VALUES (?,?,?,?,?)
        ON CONFLICT(email, q) DO UPDATE SET novidades = excluded.novidades, consent_at = excluded.consent_at, notificado_em = NULL')
        ->execute([$email, $q, $novidades, $t, $t]);
    // Quem pede aviso sobe o código na frente da fila de geração (só marcações curtas; nome longo de peça fica registrado).
    $fila = ct_enfileirar($q, 'aviso', 1000);
} catch (Throwable $e) {
    error_log('avisar.php: ' . $e->getMessage());
    json_out(500, ['erro' => 'Erro ao salvar. Tente de novo.']);
}
// Sem saldo no mês (ou automação parada), o pedido fica na fila e é atendido quando o limite renovar.
global $CONFIG;
$adiado = !ct_ia_pronta() || ia_gasto_mes(db(), 'conteudo') >= ct_limite_mensal() || ia_gasto_mes(db()) >= (float)($CONFIG['ia_limite_mensal_usd'] ?? 100);
json_out(200, ['ok' => true, 'fila' => $fila, 'adiado' => $adiado]);
