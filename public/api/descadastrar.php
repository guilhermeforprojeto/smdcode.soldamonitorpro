<?php
// Descadastro por link, sem login: /api/descadastrar.php?i=<id do pedido>&t=<assinatura>.
// A assinatura é HMAC do id com o admin_token (o link não leva o e-mail). GET só mostra a confirmação (robôs de
// e-mail abrem links); o POST apaga todos os pedidos de aviso daquele e-mail. Também aceita o POST "one-click"
// do cabeçalho List-Unsubscribe.
declare(strict_types=1);
require_once __DIR__ . '/_db.php';

function desc_assinar(int $id): string {
    global $CONFIG;
    return substr(hash_hmac('sha256', 'descadastrar:' . $id, (string)($CONFIG['admin_token'] ?? '')), 0, 32);
}
if (basename($_SERVER['SCRIPT_FILENAME'] ?? '') !== 'descadastrar.php') return; // usado como biblioteca por _conteudo.php

function pagina(int $code, string $titulo, string $texto, string $form = ''): never {
    http_response_code($code);
    header('Content-Type: text/html; charset=utf-8');
    header('X-Robots-Tag: noindex, nofollow');
    header('Cache-Control: no-store');
    header("Content-Security-Policy: default-src 'none'; style-src 'unsafe-inline'; form-action 'self'; frame-ancestors 'none'");
    echo '<!doctype html><html lang="pt-BR"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>' . htmlspecialchars($titulo) . ' | ConsultCIBR</title>'
        . '<style>body{font:16px/1.5 Inter,system-ui,sans-serif;background:#f5f7fb;color:#0b1220;margin:0;display:grid;place-items:center;min-height:100vh;padding:16px}'
        . 'main{background:#fff;border:1px solid #d9e0ec;border-radius:16px;padding:24px;max-width:460px}h1{font-size:1.3rem;margin:0 0 8px}p{margin:8px 0}'
        . 'button{font:inherit;font-weight:600;background:#2563eb;color:#fff;border:0;border-radius:8px;padding:12px 18px;min-height:44px;cursor:pointer}'
        . 'button:focus-visible{outline:3px solid #0b1220;outline-offset:2px}</style></head><body><main><h1>' . htmlspecialchars($titulo) . '</h1><p>' . htmlspecialchars($texto) . '</p>' . $form . '</main></body></html>';
    exit;
}

$id = (int)($_GET['i'] ?? 0);
$t = (string)($_GET['t'] ?? '');
if ($id <= 0 || !hash_equals(desc_assinar($id), $t)) pagina(400, 'Link inválido', 'Este link de descadastro não é válido ou está incompleto. Se quiser sair, responda a qualquer e-mail do ConsultCIBR pedindo a remoção.');

try {
    $pdo = db();
    $st = $pdo->prepare('SELECT email FROM aviso_busca WHERE id = ?');
    $st->execute([$id]);
    $email = $st->fetchColumn();
    $st->closeCursor();
    if (!$email) pagina(200, 'Tudo certo', 'Seu e-mail já foi removido. Você não vai receber mais nada do ConsultCIBR.');
    if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
        $pdo->prepare('DELETE FROM aviso_busca WHERE email = ?')->execute([$email]);
        pagina(200, 'Pronto, você saiu', 'Removemos seu e-mail dos avisos e das novidades do ConsultCIBR. Você não vai receber mais nada.');
    }
    pagina(200, 'Parar de receber e-mails?', 'Vamos apagar seu e-mail dos avisos de busca e das novidades do ConsultCIBR.',
        '<form method="post"><button>Sim, apagar meu e-mail</button></form>');
} catch (Throwable $e) {
    error_log('descadastrar.php: ' . $e->getMessage());
    pagina(500, 'Erro', 'Não foi possível concluir agora. Tente de novo em instantes.');
}
