<?php
// POST {email, q, consentimento, novidades, site} → guarda o pedido de aviso de uma busca sem resultado.
// A pessoa recebe um e-mail quando a página do código for publicada (api/_conteudo.php, ct_avisar_interessados).
// `consentimento` (aviso desta busca) é obrigatório; `novidades` (outros e-mails do site) é opcional e começa desmarcado.
// LGPD: só e-mail, termo buscado, os dois consentimentos e as datas. Sem IP.
declare(strict_types=1);
require __DIR__ . '/_db.php';
require_once __DIR__ . '/_conteudo.php';

const AV_LIMITE_HORA = 120; // pedidos novos por hora, no total (proteção contra abuso; não guarda IP)

function av_registrar(PDO $pdo, string $email, string $q, int $novidades): array {
    global $CONFIG;
    $st = $pdo->prepare("SELECT slug, status FROM pagina WHERE code = ? AND status IN ('publicada', 'rascunho') ORDER BY status LIMIT 1");
    $st->execute([$q]);
    $pagina = $st->fetch(PDO::FETCH_ASSOC);
    $slug = ct_codigos_estaticos()[$q] ?? (($pagina['status'] ?? '') === 'publicada' ? $pagina['slug'] : null);
    if ($slug !== null) return [200, ['ok' => true, 'estado' => 'publicado', 'url' => '/codigo-smd/' . rawurlencode($slug) . '/']];

    $st = $pdo->prepare('SELECT id, notificado_em FROM aviso_busca WHERE email = ? AND q = ?');
    $st->execute([$email, $q]);
    $aviso = $st->fetch(PDO::FETCH_ASSOC);
    if ($aviso && $aviso['notificado_em'] !== null) return [200, ['ok' => true, 'estado' => 'enviado']];

    if (empty($CONFIG['mail_log']) && empty($CONFIG['smtp']['user']) && !function_exists('mail')) {
        return [503, ['erro' => 'O envio de avisos está temporariamente indisponível. Tente novamente mais tarde.']];
    }
    if (!$pagina) {
        $st = $pdo->prepare('SELECT status, tentativas FROM pauta WHERE code = ?');
        $st->execute([$q]);
        $pauta = $st->fetch(PDO::FETCH_ASSOC);
        if ($pauta && $pauta['status'] !== 'gerando' && ($pauta['status'] !== 'fila' || (int)$pauta['tentativas'] >= 2)) {
            return [422, ['estado' => 'indisponivel', 'erro' => 'O aviso por e-mail está indisponível para este código.']];
        }
        if (($pauta['status'] ?? '') !== 'gerando' && (ct_ajustes($pdo)['ativo'] !== '1' || !ct_ia_pronta())) {
            return [503, ['erro' => 'O cadastro de avisos está temporariamente indisponível. Tente novamente mais tarde.']];
        }
    }

    if (!$aviso) {
        $st = $pdo->prepare('SELECT COUNT(*) FROM aviso_busca WHERE created_at >= ?');
        $st->execute([gmdate('Y-m-d\TH:i:s\Z', time() - 3600)]);
        if ((int)$st->fetchColumn() >= AV_LIMITE_HORA) return [429, ['erro' => 'Muitos pedidos agora. Tente em alguns minutos.']];
    }

    // Um rascunho já tem caminho para publicação pelo painel. Os demais precisam de uma pauta ativa.
    if (!$pagina && ($pauta['status'] ?? '') !== 'gerando') {
        $fila = ct_enfileirar($q, 'aviso', 1000, $pdo);
        if ($fila === 'sem_evidencia') return [422, ['estado' => 'indisponivel', 'erro' => 'Este código ainda precisa de revisão para receber uma página. Você pode sugerir a inclusão pelo site.']];
        if ($fila !== 'ok') return [422, ['estado' => 'indisponivel', 'erro' => 'O aviso por e-mail está indisponível para este código.']];
    }
    $t = now();
    $pdo->prepare('INSERT INTO aviso_busca (email, q, novidades, consent_at, created_at) VALUES (?,?,?,?,?)
        ON CONFLICT(email, q) DO UPDATE SET novidades = excluded.novidades, consent_at = excluded.consent_at')
        ->execute([$email, $q, $novidades, $t, $t]);
    return [200, ['ok' => true, 'estado' => $aviso ? 'repetido' : 'registrado']];
}

$in = read_json();
if (!empty($in['site'])) json_out(200, ['ok' => true]); // honeypot: robô
$email = strtolower(trim((string)($in['email'] ?? '')));
if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 254) json_out(422, ['erro' => 'E-mail inválido.']);
if (($in['consentimento'] ?? false) !== true) json_out(422, ['erro' => 'Marque a caixa para receber o aviso por e-mail.']);
$q = norm_code((string)($in['q'] ?? ''));
if (!ct_codigo_valido($q)) json_out(422, ['estado' => 'indisponivel', 'erro' => 'O aviso por e-mail está disponível para códigos de até 8 caracteres.']);
$novidades = ($in['novidades'] ?? false) === true ? 1 : 0;

try {
    $pdo = db();
    ct_criar_tabela_avisos($pdo);
    // Serializa o cadastro com a publicação. A resposta só confirma o pedido após gravar aviso e pauta juntos.
    $pdo->exec('BEGIN IMMEDIATE');
    try {
        [$status, $dados] = av_registrar($pdo, $email, $q, $novidades);
        $pdo->exec('COMMIT');
    } catch (Throwable $e) {
        $pdo->exec('ROLLBACK');
        throw $e;
    }
} catch (Throwable $e) {
    error_log('avisar.php: ' . $e->getMessage());
    json_out(500, ['erro' => 'Erro ao salvar. Tente de novo.']);
}
json_out($status, $dados);
