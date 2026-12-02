<?php
// Painel de gestão do ConsultCIBR: números do site, identificações, conteúdo, reportes, lista Pro e usuários.
// Login: e-mail + senha + código de 6 dígitos por e-mail; "confiar neste computador" por 14 dias (api/_auth.php).
// Enquanto ninguém tiver criado a senha pelo convite, vale a senha única antiga (admin_password_hash no config.php).
declare(strict_types=1);
require __DIR__ . '/../api/_auth.php';
require_once __DIR__ . '/../api/_busca.php';

header('X-Robots-Tag: noindex, nofollow');
header('Cache-Control: no-store');
header("Content-Security-Policy: default-src 'self'; style-src 'self' 'unsafe-inline'; script-src 'self' 'unsafe-inline'; img-src 'self' data:; frame-ancestors 'none'; form-action 'self'");
header('X-Frame-Options: DENY');
header('Referrer-Policy: no-referrer'); // os links de convite e de senha não vazam para outros sites

// Sessão do PHP só para mensagens rápidas e o CSRF das telas de entrada; o login fica em admin_sessao (SQLite).
session_name('smdadm');
session_set_cookie_params(['lifetime' => 0, 'path' => '/admin/', 'secure' => auth_https(), 'httponly' => true, 'samesite' => 'Lax']);
session_start();

const TZ = '-3 hours'; // Brasília (sem horário de verão)
const RP_FILE = '#^\d{4}-\d{2}/[a-f0-9]{24}\.(jpg|png|webp)$#'; // prints dos reportes

function h(mixed $v): string { return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8'); }
function n(mixed $v): string { return number_format((float)$v, 0, ',', '.'); }
function pct(float $a, float $b): string { return $b > 0 ? number_format(100 * $a / $b, 1, ',', '.') . '%' : '—'; }
function csrf(): string {
    global $U;
    if (!empty($U['csrf'])) return (string)$U['csrf'];
    return $_SESSION['csrf'] ??= bin2hex(random_bytes(16));
}
function check_csrf(): void {
    if (!hash_equals(csrf(), (string)($_POST['csrf'] ?? ''))) { http_response_code(400); exit('Sessão expirada. Recarregue a página.'); }
}
function go(string $to): never { header('Location: ' . $to, true, 303); exit; }
function flash(string $m): void { $_SESSION['msg'] = $m; }

$pdo = auth_db();
$post = ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST';

// ---- API para a linha de comando (npm run admin:convidar, npm run reportes) ----
// Autenticada pelo cabeçalho X-Admin-Token (admin_token do config.php, só por HTTPS). Sem token válido: 404.
if (isset($_GET['api'])) {
    $tok = (string)($CONFIG['admin_token'] ?? '');
    if (strlen($tok) < 24 || !hash_equals($tok, (string)($_SERVER['HTTP_X_ADMIN_TOKEN'] ?? ''))) { http_response_code(404); exit; }
    $api = (string)$_GET['api'];
    $in = $post ? (json_decode((string)file_get_contents('php://input', false, null, 0, 8192), true) ?: []) : [];
    if ($api === 'convidar' && $post) {
        json_out(200, ['email' => (string)($in['email'] ?? ''), 'resultado' => auth_convidar((string)($in['email'] ?? ''), (string)($in['nome'] ?? ''))]);
    }
    if ($api === 'reiniciar_acessos' && $post) {
        // Depois de trocar segredos (scripts/segredos-trocar.mjs): todos configuram o app autenticador de novo
        // e entram outra vez em todos os aparelhos. Senhas e usuários continuam.
        $pdo = auth_db();
        $ids = $pdo->query('SELECT id FROM admin_usuario')->fetchAll(PDO::FETCH_COLUMN);
        foreach ($ids as $uid) auth_totp_remover((int)$uid);
        foreach (['admin_sessao', 'admin_dispositivo', 'admin_desafio'] as $t) $pdo->exec("DELETE FROM $t");
        json_out(200, ['ok' => true, 'usuarios' => count($ids)]);
    }
    if ($api === 'pauta_adicionar' && $post) {
        // Lote: enfileira códigos (origem "lote") e, se vier, ajusta páginas por dia. Só entra o que ainda não tem página.
        require_once __DIR__ . '/../api/_conteudo.php';
        $res = [];
        foreach (array_slice((array)($in['codes'] ?? []), 0, 200) as $c) $res[(string)$c] = ct_enfileirar((string)$c, 'lote', (int)($in['prioridade'] ?? 30));
        if (isset($in['por_dia'])) ct_ajustar(['por_dia' => (string)max(1, min(48, (int)$in['por_dia']))]);
        json_out(200, ['resultado' => array_count_values($res), 'por_dia' => ct_ajustes()['por_dia']]);
    }
    if ($api === 'pauta_remover' && $post) {
        // Tira um código da fila de geração (só se ainda estiver na fila): evita gastar IA com códigos de teste.
        $code = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', (string)($in['code'] ?? '')));
        $st = db()->prepare("DELETE FROM pauta WHERE code = ? AND status = 'fila'");
        $st->execute([$code]);
        json_out(200, ['removidos' => $st->rowCount()]);
    }
    if ($api === 'conteudo') {
        // Diagnóstico só de leitura: últimas execuções do conteúdo automático e o estado de um código (?code=RS1M).
        $pdo = db();
        $code = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', (string)($_GET['code'] ?? '')));
        $exec = $pdo->query('SELECT created_at, etapa, status, code, custo_usd, ms, substr(msg,1,300) AS msg FROM execucao ORDER BY id DESC LIMIT 15')->fetchAll(PDO::FETCH_ASSOC);
        $pa = $pdo->prepare('SELECT code, origem, prioridade, status, tentativas, substr(erro,1,300) AS erro FROM pauta WHERE code = ?'); $pa->execute([$code]);
        $pg = $pdo->prepare('SELECT slug, status, verificado, substr(verificacao,1,400) AS verificacao, custo_usd FROM pagina WHERE code = ?'); $pg->execute([$code]);
        json_out(200, ['execucoes' => $exec, 'pauta' => $pa->fetch(PDO::FETCH_ASSOC) ?: null, 'pagina' => $pg->fetch(PDO::FETCH_ASSOC) ?: null]);
    }
    if ($api === 'reportes') {
        // Só o necessário para triagem; ?todos=1 inclui resolvidos e descartados.
        $where = !empty($_GET['todos']) ? '' : "WHERE status IN ('novo','analise')";
        $rows = $pdo->query("SELECT id, created_at, tipo, status, pagina, tela, aparelho, mensagem, nota, print_file IS NOT NULL AND print_file != '' AS print FROM reporte $where ORDER BY id")->fetchAll(PDO::FETCH_ASSOC);
        json_out(200, ['reportes' => $rows]);
    }
    if ($api === 'reporte' && $post) {
        $status = in_array($in['status'] ?? '', ['novo', 'analise', 'resolvido', 'descartado'], true) ? $in['status'] : null;
        if (!$status) json_out(400, ['erro' => 'status inválido']);
        $nota = trim(mb_substr((string)($in['nota'] ?? ''), 0, 1000));
        $st = $pdo->prepare('UPDATE reporte SET status = ?, nota = COALESCE(?, nota), updated_at = ? WHERE id = ?');
        $st->execute([$status, $nota !== '' ? $nota : null, now(), (int)($in['id'] ?? 0)]);
        json_out(200, ['ok' => $st->rowCount() === 1]);
    }
    if ($api === 'print') {
        $st = $pdo->prepare('SELECT print_file FROM reporte WHERE id = ?');
        $st->execute([(int)($_GET['id'] ?? 0)]);
        $file = (string)($st->fetchColumn() ?: '');
        $dir = ($CONFIG['data_dir'] ?? (__DIR__ . '/../api/data')) . '/reportes/';
        if ($file === '' || !preg_match(RP_FILE, $file) || !is_file($dir . $file)) { http_response_code(404); exit; }
        header('Content-Type: ' . ['jpg' => 'image/jpeg', 'png' => 'image/png', 'webp' => 'image/webp'][pathinfo($file, PATHINFO_EXTENSION)]);
        readfile($dir . $file);
        exit;
    }
    if ($api === 'ocr') {
        // Acerto da leitura grátis da foto nos últimos N dias.
        $since = gmdate('Y-m-d\TH:i:s\Z', time() - 86400 * max(1, min(365, (int)($_GET['dias'] ?? 30))));
        $st = $pdo->prepare('SELECT COUNT(*) AS total, COALESCE(SUM(lida = confirmada),0) AS sem_correcao, COALESCE(SUM(length(lida) = 0),0) AS nada_lido,
            COALESCE(SUM(achou),0) AS achou, CAST(COALESCE(AVG(ms),0) AS INTEGER) AS ms_medio FROM ocr_log WHERE created_at >= ?');
        $st->execute([$since]);
        $ex = $pdo->prepare('SELECT lida, confirmada, achou FROM ocr_log WHERE created_at >= ? AND lida != confirmada ORDER BY id DESC LIMIT 30');
        $ex->execute([$since]);
        json_out(200, ['resumo' => $st->fetch(PDO::FETCH_ASSOC), 'corrigidas' => $ex->fetchAll(PDO::FETCH_ASSOC)]);
    }
    if ($api === 'avisar' && $post) {
        // Aviso operacional por e-mail (ex.: painel local da coleta terminou e publicou). Até 5 destinatários e
        // 20 avisos por dia; o texto vem de quem tem o admin_token. Sai pelo SMTP do site (nao-responda@).
        $para = array_values(array_filter(array_map('trim', (array)($in['para'] ?? [])), fn($e) => (bool)filter_var($e, FILTER_VALIDATE_EMAIL)));
        $assunto = substr(trim((string)($in['assunto'] ?? '')), 0, 120);
        $linhas = array_slice(array_map(fn($l) => substr((string)$l, 0, 400), (array)($in['linhas'] ?? [])), 0, 30);
        if (!$para || count($para) > 5 || $assunto === '' || !$linhas) json_out(400, ['erro' => 'para (1 a 5 e-mails), assunto e linhas são obrigatórios']);
        $pdo->exec('CREATE TABLE IF NOT EXISTS aviso_log (id INTEGER PRIMARY KEY, assunto TEXT NOT NULL, created_at TEXT NOT NULL)');
        $reserva = $pdo->prepare('INSERT INTO aviso_log (assunto, created_at)
            SELECT ?, ? WHERE (SELECT COUNT(*) FROM aviso_log WHERE created_at >= ?) < 20');
        $reserva->execute([$assunto, now(), gmdate('Y-m-d\TH:i:s\Z', time() - 86400)]);
        if ($reserva->rowCount() !== 1) json_out(429, ['erro' => 'limite de 20 avisos por dia']);
        $ok = [];
        foreach ($para as $e) $ok[$e] = enviar_email($e, $assunto, implode("\n\n", $linhas), email_html($assunto, $linhas));
        json_out(200, ['enviado' => $ok]);
    }
    if ($api === 'fila') {
        // Peças buscadas no site sem resultado (api/datasheet.php): o painel local da coleta baixa esta lista.
        try {
            $rows = $pdo->query('SELECT q, url, fabricante, vezes, updated_at FROM fila_coleta ORDER BY vezes DESC, updated_at DESC LIMIT 5000')->fetchAll(PDO::FETCH_ASSOC);
        } catch (Throwable) { $rows = []; } // tabela ainda não criada: ninguém buscou nada novo
        json_out(200, $rows);
    }
    if ($api === 'avisos_legados') {
        $tabela = $pdo->query("SELECT 1 FROM sqlite_master WHERE type = 'table' AND name = 'aviso_busca'")->fetchColumn();
        $linhas = $tabela ? $pdo->query("SELECT q AS codigo, COUNT(*) AS pedidos, SUM(notificado_em IS NULL) AS pendentes
            FROM aviso_busca WHERE length(q) > 8 GROUP BY q ORDER BY pendentes DESC, q")->fetchAll(PDO::FETCH_ASSOC) : [];
        json_out(200, $linhas);
    }
    if ($api === 'buscas') {
        busca_preparar($pdo);
        // Buscas dos últimos N dias (só o código digitado e quantos resultados; sem IP nem dado pessoal).
        $since = gmdate('Y-m-d\TH:i:s\Z', time() - 86400 * max(1, min(365, (int)($_GET['dias'] ?? 30))));
        $st = $pdo->prepare('SELECT query_norm AS q, COUNT(*) AS n, SUM(ausente) AS zero, SUM(base) AS base, SUM(fabricante) AS fabricante, SUM(temporario) AS temporario, SUM(historico) AS historico, MAX(created_at) AS ultima
            FROM busca_resultado WHERE created_at >= ? GROUP BY query_norm ORDER BY zero DESC, n DESC LIMIT 300');
        $st->execute([$since]);
        json_out(200, $st->fetchAll(PDO::FETCH_ASSOC));
    }
    json_out(404, ['erro' => 'api desconhecida']);
}

if (($_GET['v'] ?? '') === 'sair') { auth_sair(); $_SESSION = []; session_destroy(); go('/admin/'); }

// ---- Quem está logado ----
$U = auth_atual();
$legado = !auth_tem_usuarios();
if (!$U && $legado && !empty($_SESSION['ok']) && (time() - ($_SESSION['seen'] ?? 0)) < AUTH_SESSAO_CURTA) {
    $U = ['id' => 0, 'nome' => 'Administrador', 'email' => '', 'csrf' => csrf(), 'confiavel' => 0, 'expira' => time() + AUTH_SESSAO_CURTA];
    $_SESSION['seen'] = time();
}

if (!$U) {
    $erro = '';
    $info = $_SESSION['msg'] ?? ''; unset($_SESSION['msg']);
    $tela = 'entrar';
    $tokenLink = (string)($_GET['convite'] ?? $_GET['senha'] ?? '');
    $d = auth_desafio();

    if ($tokenLink !== '') {
        // Criar senha (convite) ou nova senha (esqueci).
        $t = auth_token($tokenLink);
        $tela = $t ? 'definir' : 'link_invalido';
        if ($t && $post) {
            check_csrf();
            $senha = (string)($_POST['senha'] ?? '');
            $erro = auth_validar_senha($senha, (string)($_POST['senha2'] ?? ''), (string)$t['email']) ?? '';
            if ($erro === '') {
                if (auth_definir_senha($t, $senha)) {
                    $_SESSION = [];
                    flash('Senha criada. Agora entre com seu e-mail e a senha.');
                    go('/admin/');
                }
                $erro = 'Este link expirou ou já foi usado. Solicite outro.';
            }
        }
    } elseif (($_GET['v'] ?? '') === 'esqueci') {
        $tela = 'esqueci';
        if ($post) {
            check_csrf();
            $u = auth_usuario_por_email((string)($_POST['email'] ?? ''));
            if ($u && (int)$u['ativo'] === 1) {
                // No máximo 3 links por usuário a cada 15 min.
                $st = $pdo->prepare('SELECT COUNT(*) FROM admin_token WHERE usuario_id = ? AND criado_em >= ?');
                $st->execute([$u['id'], gmdate('Y-m-d\TH:i:s\Z', time() - 900)]);
                if ((int)$st->fetchColumn() < 3) auth_enviar_link($u, $u['senha_hash'] ? 'senha' : 'convite');
            }
            usleep(300000);
            flash('Se o e-mail tiver acesso ao painel, chega em instantes um link para criar a senha. Ele vale por 1 hora.');
            go('/admin/?v=esqueci');
        }
    } elseif ($d && ($_GET['v'] ?? '') === 'codigo') {
        $tela = 'codigo';
        if ($post) {
            check_csrf();
            if (($_POST['acao'] ?? '') === 'reenviar') {
                $u = auth_usuario_por_email((string)$d['email']);
                $enviado = $u && auth_iniciar_desafio($u);
                if ($enviado) $_SESSION['2fa_email'] = true;
                flash($enviado ? 'Enviamos um código para o seu e-mail.' : 'Não foi possível emitir um novo código. Tente de novo em alguns minutos.');
                go('/admin/?v=codigo');
            }
            $ok = auth_conferir_codigo($d, (string)($_POST['codigo'] ?? ''));
            if ($ok === true) {
                $confiar = !empty($_POST['confiar']);
                $exp = $confiar ? auth_confiar_dispositivo((int)$d['usuario_id']) : time() + AUTH_SESSAO_CURTA;
                session_regenerate_id(true);
                auth_criar_sessao((int)$d['usuario_id'], $confiar, $exp);
                go('/admin/');
            }
            auth_falhou();
            $erro = $ok;
            $d = auth_desafio();
            if (!$d) { flash($erro); go('/admin/'); }
        }
    } elseif ($post) {
        check_csrf();
        if (auth_bloqueado()) $erro = 'Muitas tentativas. Aguarde 15 minutos.';
        elseif ($legado && ($CONFIG['admin_password_hash'] ?? '') !== '' && (string)($_POST['email'] ?? '') === '') {
            // Senha única antiga (só até o primeiro usuário criar a senha pelo convite).
            if (password_verify((string)($_POST['senha'] ?? ''), (string)$CONFIG['admin_password_hash'])) {
                session_regenerate_id(true);
                $_SESSION = ['ok' => true, 'seen' => time()];
                $pdo->exec('DELETE FROM admin_fail');
                go('/admin/');
            }
            auth_falhou();
            $erro = 'Senha incorreta.';
        } else {
            $u = auth_usuario_por_email((string)($_POST['email'] ?? ''));
            $senhaOk = password_verify((string)($_POST['senha'] ?? ''), (string)($u['senha_hash'] ?? password_hash('tempo-igual', PASSWORD_DEFAULT)));
            if ($u && $u['senha_hash'] && (int)$u['ativo'] === 1 && $senhaOk) {
                $pdo->exec('DELETE FROM admin_fail');
                $exp = auth_dispositivo_confiavel((int)$u['id']);
                if ($exp) { // computador confiável: entra sem código até o fim dos 14 dias
                    session_regenerate_id(true);
                    auth_criar_sessao((int)$u['id'], true, $exp);
                    go('/admin/');
                }
                $app = (int)$u['totp_ativo'] === 1; // com o app, o código vem dele (sem e-mail)
                $_SESSION['2fa_email'] = !$app;
                if (!auth_iniciar_desafio($u, !$app)) $erro = 'Não foi possível emitir um novo código. Tente de novo em alguns minutos.';
                else go('/admin/?v=codigo');
            } else {
                auth_falhou();
                $erro = 'E-mail ou senha incorretos.';
            }
        }
    }
    if ($tela === 'entrar' && ($_GET['v'] ?? '') === 'codigo' && !$d) $info = $info ?: 'O código expirou. Entre de novo.';

    page_head(['definir' => 'Criar senha', 'link_invalido' => 'Link expirado', 'esqueci' => 'Esqueci a senha', 'codigo' => 'Código de acesso'][$tela] ?? 'Entrar');
    ?>
    <main class="login">
      <form method="post" class="card" autocomplete="on">
        <div class="brand">Consult<span>CI</span>BR</div>
        <input type="hidden" name="csrf" value="<?= h(csrf()) ?>">
        <?php if ($tela === 'definir'): ?>
          <h1><?= isset($_GET['convite']) ? 'Criar sua senha' : 'Nova senha' ?></h1>
          <p class="hint">Para <b><?= h($t['email']) ?></b>. Use pelo menos <?= AUTH_SENHA_MIN ?> caracteres; uma frase curta é fácil de lembrar e difícil de adivinhar.</p>
          <?php if ($erro): ?><p class="err" role="alert"><?= h($erro) ?></p><?php endif; ?>
          <input type="email" name="usuario" value="<?= h($t['email']) ?>" autocomplete="username" hidden aria-hidden="true">
          <label>Senha<input type="password" name="senha" autocomplete="new-password" minlength="<?= AUTH_SENHA_MIN ?>" required autofocus></label>
          <label>Repita a senha<input type="password" name="senha2" autocomplete="new-password" minlength="<?= AUTH_SENHA_MIN ?>" required></label>
          <button type="submit">Salvar senha</button>
        <?php elseif ($tela === 'link_invalido'): ?>
          <h1>Link expirado</h1>
          <p class="hint">Este link já foi usado ou passou da validade. Peça um novo em "Esqueci a senha" ou a quem convidou você.</p>
          <p><a class="linkbtn" href="/admin/?v=esqueci">Pedir um link novo</a></p>
        <?php elseif ($tela === 'esqueci'): ?>
          <h1>Esqueci a senha</h1>
          <?php if ($info): ?><p class="ok" role="status"><?= h($info) ?></p><?php endif; ?>
          <p class="hint">Digite seu e-mail. Se ele tiver acesso ao painel, você recebe um link para criar uma senha nova.</p>
          <label>E-mail<input type="email" name="email" autocomplete="username" required autofocus></label>
          <button type="submit">Enviar link</button>
          <p class="alt"><a href="/admin/">Voltar para entrar</a></p>
        <?php elseif ($tela === 'codigo'): ?>
          <h1>Código de acesso</h1>
          <?php if ($info): ?><p class="ok" role="status"><?= h($info) ?></p><?php endif; ?>
          <?php $app = (int)$d['totp_ativo'] === 1; $porEmail = !empty($_SESSION['2fa_email']); $mascara = preg_replace('/(?<=.).(?=[^@]*@)/u', '•', (string)$d['email']); ?>
          <?php if ($app && !$porEmail): ?>
            <p class="hint">Abra o <b>Google Authenticator</b> (ou o app que você configurou) e digite o código de 6 dígitos de <b>ConsultCIBR</b>.</p>
          <?php elseif ($app): ?>
            <p class="hint">Digite o código que enviamos para <b><?= h($mascara) ?></b> (vale 10 minutos) ou o código do app autenticador.</p>
          <?php else: ?>
            <p class="hint">Enviamos um código de 6 dígitos para <b><?= h($mascara) ?></b>. Ele vale por 10 minutos.</p>
          <?php endif; ?>
          <?php if ($erro): ?><p class="err" role="alert"><?= h($erro) ?></p><?php endif; ?>
          <label>Código<input type="text" name="codigo" inputmode="<?= $app ? 'text' : 'numeric' ?>" autocomplete="one-time-code" pattern="<?= $app ? '[0-9A-Za-z \-]{6,12}' : '[0-9 ]{6,7}' ?>" maxlength="<?= $app ? 12 : 7 ?>" required autofocus class="code"></label>
          <?php if ($app): ?><p class="hint small">Sem o celular? Use um dos códigos de recuperação (formato XXXXX-XXXXX) ou receba o código por e-mail.</p><?php endif; ?>
          <label class="check"><input type="checkbox" name="confiar" value="1"> Confiar neste computador por 14 dias</label>
          <p class="hint small">Marcado: você não precisa de código neste navegador por 14 dias. Sem marcar: o acesso expira em até 12 horas. Não marque em computador compartilhado.</p>
          <button type="submit">Entrar</button>
          <p class="alt"><button type="submit" name="acao" value="reenviar" class="link" formnovalidate><?= $app && !$porEmail ? 'Receber código por e-mail' : 'Reenviar código' ?></button> · <a href="/admin/">Usar outra conta</a></p>
        <?php else: ?>
          <h1>Painel</h1>
          <?php if ($info): ?><p class="ok" role="status"><?= h($info) ?></p><?php endif; ?>
          <?php if ($erro): ?><p class="err" role="alert"><?= h($erro) ?></p><?php endif; ?>
          <?php if ($legado && ($CONFIG['admin_password_hash'] ?? '') === ''): ?><p class="err">Painel sem usuários. Convide alguém com <code>npm run admin:convidar</code> (ver docs/PAINEL.md).</p><?php endif; ?>
          <label>E-mail<input type="email" name="email" autocomplete="username" <?= $legado ? '' : 'required' ?> autofocus></label>
          <label>Senha<input type="password" name="senha" autocomplete="current-password" required></label>
          <?php if ($legado): ?><p class="hint small">Enquanto os convites não forem aceitos, a senha única antiga funciona com o e-mail em branco.</p><?php endif; ?>
          <button type="submit">Continuar</button>
          <p class="alt"><a href="/admin/?v=esqueci">Esqueci a senha</a></p>
        <?php endif; ?>
      </form>
    </main>
    <?php
    page_foot();
    exit;
}

// ---- Período ----
$days = in_array((int)($_GET['d'] ?? 30), [7, 30, 90, 365], true) ? (int)($_GET['d'] ?? 30) : 30;
$since = gmdate('Y-m-d\TH:i:s\Z', time() - $days * 86400);
$view = in_array($_GET['v'] ?? '', ['painel', 'espera', 'ia', 'conteudo', 'reportes', 'custos', 'usuarios', 'seguranca'], true) ? $_GET['v'] : 'painel';

// ---- Verificação em 2 etapas pelo app autenticador ----
// Quem ainda não configurou é levado ao passo a passo depois de entrar (pode adiar só nesta sessão).
if ((int)$U['id'] > 0 && (int)($U['totp_ativo'] ?? 0) !== 1 && empty($_SESSION['totp_depois']) && $view !== 'seguranca' && !$post && !isset($_GET['csv'])) go('/admin/?v=seguranca');
if ($view === 'seguranca' && (int)$U['id'] > 0 && $post && str_starts_with((string)($_POST['acao'] ?? ''), 'totp_')) {
    check_csrf();
    $acao = (string)$_POST['acao'];
    if ($acao === 'totp_depois') { $_SESSION['totp_depois'] = true; go('/admin/'); }
    if ($acao === 'totp_ativar') {
        $cods = auth_totp_ativar((int)$U['id'], (string)($_POST['codigo'] ?? ''));
        if ($cods) { $_SESSION['totp_cods'] = $cods; flash('Pronto: a verificação em 2 etapas pelo app está ativa.'); }
        else flash('Código não confere. Confira se o relógio do celular está certo e digite o código que aparece agora no app.');
    }
    if (in_array($acao, ['totp_novos', 'totp_remover'], true)) {
        $passo = totp_conferir((string)$U['totp_secret'], preg_replace('/\D/', '', (string)($_POST['codigo'] ?? '')) ?? '', (int)$U['totp_passo']);
        if ($passo === null) flash('Código do app não confere.');
        elseif ($acao === 'totp_remover') { auth_totp_remover((int)$U['id']); flash('App removido. Até configurar de novo, o código chega por e-mail.'); $_SESSION['totp_depois'] = true; }
        else { $pdo->prepare('UPDATE admin_usuario SET totp_passo = ? WHERE id = ?')->execute([$passo, $U['id']]); $_SESSION['totp_cods'] = auth_totp_ativar_codigos((int)$U['id']); flash('Novos códigos de recuperação gerados. Os antigos não valem mais.'); }
    }
    go('/admin/?v=seguranca');
}

busca_preparar($pdo);

// ---- Exportar CSV ----
$exports = [
    'visitas' => "SELECT date(created_at, '" . TZ . "') AS dia, SUM(new_visit) AS visitas, COUNT(*) AS paginas_vistas, SUM(new_visit = 1 AND device = 'celular') AS visitas_celular FROM pageview WHERE created_at >= :s GROUP BY dia ORDER BY dia",
    'paginas' => 'SELECT path AS pagina, COUNT(*) AS vistas, SUM(new_visit) AS entradas FROM pageview WHERE created_at >= :s GROUP BY path ORDER BY vistas DESC',
    'origens' => "SELECT COALESCE(utm, ref, '(direto)') AS origem, COUNT(*) AS visitas FROM pageview WHERE new_visit = 1 AND created_at >= :s GROUP BY origem ORDER BY visitas DESC",
    'buscas'  => 'SELECT query_norm AS codigo, COUNT(*) AS buscas, SUM(ausente) AS sem_resultado, SUM(base) AS base, SUM(fabricante) AS fabricante, SUM(temporario) AS temporario, SUM(historico) AS historico, MAX(created_at) AS ultima FROM busca_resultado WHERE created_at >= :s GROUP BY query_norm ORDER BY sem_resultado DESC, buscas DESC',
    'cliques' => 'SELECT code AS codigo, store AS loja, part AS peca, COUNT(*) AS cliques FROM outbound_click WHERE created_at >= :s GROUP BY code, store, part ORDER BY cliques DESC',
    'espera'  => 'SELECT email, profile AS perfil, consent_at AS consentimento, source_page AS origem, created_at AS criado FROM waitlist WHERE created_at >= :s ORDER BY id',
];
if (isset($_GET['csv'], $exports[$_GET['csv']])) {
    $tipo = $_GET['csv'];
    $st = $pdo->prepare($exports[$tipo]);
    $st->execute([':s' => $tipo === 'espera' && ($_GET['tudo'] ?? '') ? '0' : $since]);
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="smdcode-' . $tipo . '-' . gmdate('Y-m-d') . '.csv"');
    $out = fopen('php://output', 'w');
    fwrite($out, "\xEF\xBB\xBF");
    $first = true;
    while ($r = $st->fetch(PDO::FETCH_ASSOC)) {
        if ($first) { fputcsv($out, array_keys($r), ';', '"', ''); $first = false; }
        fputcsv($out, array_map(fn($v) => is_string($v) && preg_match('/^[=+\-@\t\r]/', $v) ? "'" . $v : $v, $r), ';', '"', '');
    }
    exit;
}

// ---- Ações da lista de espera ----
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' && ($_POST['acao'] ?? '') === 'excluir') {
    check_csrf();
    $pdo->prepare('DELETE FROM waitlist WHERE id = ?')->execute([(int)($_POST['id'] ?? 0)]);
    $_SESSION['msg'] = 'E-mail excluído da lista.';
    go('/admin/?v=espera');
}
$msg = $_SESSION['msg'] ?? ''; unset($_SESSION['msg']);

// ---- Foto autorizada de uma identificação (só logado) ----
if (isset($_GET['foto'])) {
    $st = $pdo->prepare('SELECT photo_file FROM ia_consulta WHERE id = ?');
    $st->execute([(int)$_GET['foto']]);
    $file = (string)($st->fetchColumn() ?: '');
    $path = ($CONFIG['data_dir'] ?? (__DIR__ . '/../api/data')) . '/fotos/' . $file;
    if ($file === '' || !preg_match('#^\d{4}-\d{2}/[a-f0-9]{24}\.(jpg|png|webp)$#', $file) || !is_file($path)) { http_response_code(404); exit('Foto não encontrada.'); }
    header('Content-Type: ' . (mime_content_type($path) ?: 'image/jpeg'));
    header('Content-Length: ' . filesize($path));
    readfile($path);
    exit;
}
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' && ($_POST['acao'] ?? '') === 'excluir_foto') {
    check_csrf();
    $st = $pdo->prepare('SELECT photo_file FROM ia_consulta WHERE id = ?');
    $st->execute([(int)($_POST['id'] ?? 0)]);
    $file = (string)($st->fetchColumn() ?: '');
    if ($file !== '' && preg_match('#^\d{4}-\d{2}/[a-f0-9]{24}\.(jpg|png|webp)$#', $file)) {
        @unlink(($CONFIG['data_dir'] ?? (__DIR__ . '/../api/data')) . '/fotos/' . $file);
        $pdo->prepare('UPDATE ia_consulta SET photo_file = NULL WHERE id = ?')->execute([(int)$_POST['id']]);
        $_SESSION['msg'] = 'Foto excluída.';
    }
    go('/admin/?v=ia');
}

// ---- Reportes dos visitantes: print (só logado), situação, nota e exclusão ----
$rpDir = ($CONFIG['data_dir'] ?? (__DIR__ . '/../api/data')) . '/reportes/';
if (isset($_GET['print'])) {
    $st = $pdo->prepare('SELECT print_file FROM reporte WHERE id = ?');
    $st->execute([(int)$_GET['print']]);
    $file = (string)($st->fetchColumn() ?: '');
    if ($file === '' || !preg_match(RP_FILE, $file) || !is_file($rpDir . $file)) { http_response_code(404); exit('Print não encontrado.'); }
    header('Content-Type: ' . (mime_content_type($rpDir . $file) ?: 'image/jpeg'));
    header('Content-Length: ' . filesize($rpDir . $file));
    readfile($rpDir . $file);
    exit;
}
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' && str_starts_with((string)($_POST['acao'] ?? ''), 'rp_')) {
    check_csrf();
    $id = (int)($_POST['id'] ?? 0);
    $acao = (string)$_POST['acao'];
    if ($acao === 'rp_salvar') {
        $status = in_array($_POST['status'] ?? '', ['novo', 'analise', 'resolvido', 'descartado'], true) ? $_POST['status'] : 'novo';
        $nota = trim(mb_substr((string)($_POST['nota'] ?? ''), 0, 1000));
        $pdo->prepare('UPDATE reporte SET status = ?, nota = ?, updated_at = ? WHERE id = ?')->execute([$status, $nota !== '' ? $nota : null, now(), $id]);
        $_SESSION['msg'] = 'Reporte atualizado.';
    } elseif ($acao === 'rp_excluir') {
        $st = $pdo->prepare('SELECT print_file FROM reporte WHERE id = ?');
        $st->execute([$id]);
        $file = (string)($st->fetchColumn() ?: '');
        if ($file !== '' && preg_match(RP_FILE, $file)) @unlink($rpDir . $file);
        $pdo->prepare('DELETE FROM reporte WHERE id = ?')->execute([$id]);
        $_SESSION['msg'] = 'Reporte excluído (com o print, se havia).';
    }
    go('/admin/?v=reportes' . (isset($_POST['f']) ? '&f=' . urlencode((string)$_POST['f']) : ''));
}
// ---- Usuários do painel: convidar, reenviar, desativar, desconectar ----
if ($post && str_starts_with((string)($_POST['acao'] ?? ''), 'us_')) {
    check_csrf();
    $acao = (string)$_POST['acao'];
    $uid = (int)($_POST['id'] ?? 0);
    if ($acao === 'us_convidar') {
        $r = auth_convidar((string)($_POST['email'] ?? ''), (string)($_POST['nome'] ?? ''));
        flash(['ok' => 'Convite enviado para ' . trim((string)$_POST['email']) . '. O link vale por 7 dias.', 'existe' => 'Esse e-mail já tem acesso.',
            'invalido' => 'E-mail inválido.', 'falha_email' => 'Usuário criado, mas o e-mail não saiu. Tente reenviar.'][$r]);
    } elseif ($acao === 'us_reenviar') {
        $st = $pdo->prepare('SELECT * FROM admin_usuario WHERE id = ?'); $st->execute([$uid]); $u = $st->fetch(PDO::FETCH_ASSOC);
        flash($u && !$u['senha_hash'] && auth_enviar_link($u, 'convite') ? 'Convite reenviado.' : 'Não foi possível reenviar.');
    } elseif (in_array($acao, ['us_desativar', 'us_ativar'], true) && $uid !== (int)$U['id']) {
        $pdo->prepare('UPDATE admin_usuario SET ativo = ? WHERE id = ?')->execute([$acao === 'us_ativar' ? 1 : 0, $uid]);
        if ($acao === 'us_desativar') { $pdo->prepare('DELETE FROM admin_sessao WHERE usuario_id = ?')->execute([$uid]); $pdo->prepare('DELETE FROM admin_dispositivo WHERE usuario_id = ?')->execute([$uid]); }
        flash($acao === 'us_ativar' ? 'Acesso reativado.' : 'Acesso desativado e sessões encerradas.');
    } elseif ($acao === 'us_totp' && $uid !== (int)$U['id']) {
        auth_totp_remover($uid);
        flash('App autenticador reiniciado: no próximo acesso a pessoa recebe o código por e-mail e configura o app de novo.');
    } elseif ($acao === 'us_desconectar') {
        $pdo->prepare('DELETE FROM admin_dispositivo WHERE usuario_id = ?')->execute([$uid]);
        $pdo->prepare('DELETE FROM admin_sessao WHERE usuario_id = ? AND id != ?')->execute([$uid, (int)($U['sessao_id'] ?? 0)]);
        flash('Os outros aparelhos foram desconectados e vão pedir código de novo.');
    }
    go('/admin/?v=usuarios');
}

$rpNovos = (int)$pdo->query("SELECT COUNT(*) FROM reporte WHERE status = 'novo'")->fetchColumn();

// ---- Conteúdo automático: ajustes, fila, aprovação e prévia ----
require_once __DIR__ . '/../api/_render.php';
if (isset($_GET['previa'])) {
    $st = $pdo->prepare('SELECT json, status, verificacao FROM pagina WHERE id = ?');
    $st->execute([(int)$_GET['previa']]);
    $row = $st->fetch(PDO::FETCH_ASSOC);
    if (!$row) { http_response_code(404); exit('Página não encontrada.'); }
    header('Content-Type: text/html; charset=utf-8');
    // A prévia usa o CSS do site: libera a folha de estilos e o script inline de medição (que aqui não envia nada).
    header("Content-Security-Policy: default-src 'self'; style-src 'self' 'unsafe-inline'; script-src 'none'; img-src 'self' data:; frame-ancestors 'none'");
    echo rd_pagina(json_decode($row['json'], true), true, 'Status: ' . $row['status'] . '. ' . str_replace("\n", ' · ', (string)$row['verificacao']));
    exit;
}
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' && str_starts_with((string)($_POST['acao'] ?? ''), 'ct_')) {
    check_csrf();
    $acao = (string)$_POST['acao'];
    if ($acao === 'ct_ajustes') {
        ct_ajustar([
            'ativo' => !empty($_POST['ativo']) ? '1' : '0',
            'modo' => ($_POST['modo'] ?? '') === 'revisao' ? 'revisao' : 'auto',
            'por_dia' => (string)max(1, min(48, (int)($_POST['por_dia'] ?? 3))),
            'hora_inicio' => (string)max(0, min(23, (int)($_POST['hora_inicio'] ?? 6))),
            'hora_fim' => (string)max(1, min(24, (int)($_POST['hora_fim'] ?? 22))),
        ]);
        $_SESSION['msg'] = 'Agenda salva.';
    } elseif ($acao === 'ct_agora') {
        ct_ajustar(['gerar_agora' => '1']);
        // Dispara o cron em segundo plano (não espera a geração terminar).
        $tok = (string)($CONFIG['admin_token'] ?? '');
        if (strlen($tok) >= 24 && function_exists('curl_init')) {
            $self = (($_SERVER['HTTPS'] ?? '') !== '' ? 'https' : 'http') . '://' . ($_SERVER['HTTP_HOST'] ?? 'localhost') . '/api/cron.php';
            $ch = curl_init($self);
            curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT_MS => 1500, CURLOPT_NOSIGNAL => true, CURLOPT_HTTPHEADER => ['X-Cron-Token: ' . $tok]]);
            curl_exec($ch);
            curl_close($ch);
        }
        $_SESSION['msg'] = 'Pedido enviado: a próxima página começa a ser criada agora e aparece aqui em alguns minutos.';
    } elseif ($acao === 'ct_pauta') {
        $res = [];
        foreach (preg_split('/[\s,;]+/', (string)($_POST['codigos'] ?? '')) ?: [] as $c) if (trim($c) !== '') $res[] = strtoupper($c) . ': ' . ['ok' => 'na fila', 'existe' => 'já tem página', 'invalido' => 'inválido'][ct_enfileirar($c, 'painel', 1000)];
        $_SESSION['msg'] = $res ? implode(' · ', array_slice($res, 0, 20)) : 'Nenhum código informado.';
    } elseif ($acao === 'ct_tirar') {
        $pdo->prepare("DELETE FROM pauta WHERE id = ? AND status != 'gerando'")->execute([(int)($_POST['id'] ?? 0)]);
        $_SESSION['msg'] = 'Pauta removida.';
    } elseif ($acao === 'ct_refazer') {
        $pdo->prepare("UPDATE pauta SET status = 'fila', tentativas = 0, erro = NULL, updated_at = ? WHERE id = ?")->execute([now(), (int)($_POST['id'] ?? 0)]);
        $_SESSION['msg'] = 'Pauta de volta à fila.';
    } elseif (in_array($acao, ['ct_publicar', 'ct_despublicar', 'ct_rejeitar'], true)) {
        $novo = ['ct_publicar' => 'publicada', 'ct_despublicar' => 'rascunho', 'ct_rejeitar' => 'rejeitada'][$acao];
        $ok = ct_mudar_status((int)($_POST['id'] ?? 0), $novo);
        $_SESSION['msg'] = $ok ? ['publicada' => 'Página publicada.', 'rascunho' => 'Página tirada do ar (virou rascunho).', 'rejeitada' => 'Página rejeitada.'][$novo]
            : 'Não dá para publicar: a página não tem candidato de confiança alta com fonte. Veja a verificação.';
    }
    go('/admin/?v=conteudo');
}

function q(PDO $pdo, string $sql, array $p = []): array { $st = $pdo->prepare($sql); $st->execute($p); return $st->fetchAll(PDO::FETCH_ASSOC); }
function one(PDO $pdo, string $sql, array $p = []): array { return q($pdo, $sql, $p)[0] ?? []; }
$s = [':s' => $since];

$titulos = ['espera' => 'Lista de espera do Pro', 'ia' => 'Identificações por IA', 'conteudo' => 'Conteúdo automático', 'reportes' => 'Reportes dos visitantes', 'custos' => 'IA e custos', 'usuarios' => 'Usuários do painel', 'seguranca' => 'Verificação em 2 etapas'];
page_head(['espera' => 'Lista de espera', 'ia' => 'Identificações', 'conteudo' => 'Conteúdo', 'reportes' => 'Reportes', 'custos' => 'IA e custos', 'usuarios' => 'Usuários', 'seguranca' => 'Verificação em 2 etapas'][$view] ?? 'Visão geral');
?>
<header class="bar">
  <div class="wrap row">
    <a class="brand" href="/admin/">Consult<span>CI</span>BR <small>painel</small></a>
    <nav>
      <a href="/admin/?d=<?= $days ?>" <?= $view === 'painel' ? 'aria-current="page"' : '' ?>>Visão geral</a>
      <a href="/admin/?v=ia&d=<?= $days ?>" <?= $view === 'ia' ? 'aria-current="page"' : '' ?>>Identificações</a>
      <a href="/admin/?v=conteudo&d=<?= $days ?>" <?= $view === 'conteudo' ? 'aria-current="page"' : '' ?>>Conteúdo</a>
      <a href="/admin/?v=reportes&d=<?= $days ?>" <?= $view === 'reportes' ? 'aria-current="page"' : '' ?>>Reportes<?= $rpNovos ? ' <span class="count" aria-label="' . $rpNovos . ' novos">' . $rpNovos . '</span>' : '' ?></a>
      <a href="/admin/?v=espera&d=<?= $days ?>" <?= $view === 'espera' ? 'aria-current="page"' : '' ?>>Lista de espera</a>
      <a href="/admin/?v=custos&d=<?= $days ?>" <?= $view === 'custos' ? 'aria-current="page"' : '' ?>>IA e custos</a>
      <a href="/" target="_blank" rel="noopener">Ver site</a>
      <a href="/admin/?v=usuarios&d=<?= $days ?>" <?= $view === 'usuarios' ? 'aria-current="page"' : '' ?>>Usuários</a>
      <?php if ((int)$U['id'] > 0): ?><a href="/admin/?v=seguranca" <?= $view === 'seguranca' ? 'aria-current="page"' : '' ?>>2 etapas</a><?php endif; ?>
      <a href="/admin/?v=sair" title="<?= h($U['email'] ?: $U['nome']) ?>">Sair</a>
    </nav>
  </div>
</header>
<main class="wrap">
  <div class="row head">
    <h1><?= $titulos[$view] ?? 'Visão geral' ?></h1>
    <?php if (!in_array($view, ['custos', 'usuarios', 'seguranca'], true)): ?><div class="seg" role="group" aria-label="Período">
      <?php foreach ([7 => '7 dias', 30 => '30 dias', 90 => '90 dias', 365 => '12 meses'] as $k => $l): ?>
        <a href="/admin/?v=<?= $view ?>&d=<?= $k ?>" <?= $k === $days ? 'aria-current="true"' : '' ?>><?= $l ?></a>
      <?php endforeach; ?>
    </div><?php endif; ?>
  </div>
  <?php if ($msg): ?><p class="ok"><?= h($msg) ?></p><?php endif; ?>

<?php if ($view === 'painel'):
    $v = one($pdo, "SELECT COALESCE(SUM(new_visit),0) AS visitas, COUNT(*) AS pv, COALESCE(SUM(new_visit = 1 AND device = 'celular'),0) AS cel FROM pageview WHERE created_at >= :s", $s);
    $b = one($pdo, 'SELECT COUNT(*) AS total, COALESCE(SUM(ausente),0) AS zero FROM busca_resultado WHERE created_at >= :s', $s);
    $c = (int)(one($pdo, 'SELECT COUNT(*) AS c FROM outbound_click WHERE created_at >= :s', $s)['c'] ?? 0);
    $w = (int)(one($pdo, 'SELECT COUNT(*) AS c FROM waitlist WHERE created_at >= :s', $s)['c'] ?? 0);
    $visitas = (int)$v['visitas'];
    $porMes = $days > 0 ? $visitas / $days * 30 : 0;

    // série diária (dias sem dado = 0)
    $rows = q($pdo, "SELECT date(created_at, '" . TZ . "') AS d, SUM(new_visit) AS v, COUNT(*) AS pv FROM pageview WHERE created_at >= :s GROUP BY d", $s);
    $map = array_column($rows, null, 'd');
    $serie = [];
    $span = min($days, 90);
    for ($i = $span - 1; $i >= 0; $i--) {
        $d = gmdate('Y-m-d', time() - 3 * 3600 - $i * 86400);
        $serie[] = ['d' => $d, 'v' => (int)($map[$d]['v'] ?? 0), 'pv' => (int)($map[$d]['pv'] ?? 0)];
    }
    $max = max(1, ...array_column($serie, 'pv'));

    $kpis = [
        ['Visitas', n($visitas), 'Projeção: ' . n($porMes) . '/mês · meta 500/mês no 6º mês', $porMes >= 500 ? 'good' : ''],
        ['Páginas vistas', n($v['pv']), $visitas ? number_format($v['pv'] / $visitas, 1, ',', '.') . ' por visita' : '—', ''],
        ['No celular', pct((float)$v['cel'], (float)$visitas), 'das visitas', ''],
        ['Buscas', n($b['total']), n($b['zero']) . ' sem resultado (' . pct((float)$b['zero'], (float)$b['total']) . ')', (int)$b['zero'] > 0 ? 'warn' : ''],
        ['Cliques em "onde comprar"', n($c), 'CTR ' . pct($c, (float)$visitas) . ' · meta ≥ 15%', $visitas && $c / $visitas >= 0.15 ? 'good' : ''],
        ['Inscrições no Pro', n($w), 'Conversão ' . pct($w, (float)$visitas) . ' · meta ≥ 3%', $visitas && $w / $visitas >= 0.03 ? 'good' : ''],
    ];
?>
  <section class="kpis">
    <?php foreach ($kpis as [$label, $value, $sub, $tone]): ?>
      <div class="card kpi <?= $tone ?>"><span><?= h($label) ?></span><strong><?= $value ?></strong><small><?= h($sub) ?></small></div>
    <?php endforeach; ?>
  </section>

  <section class="card">
    <div class="row"><h2>Visitas por dia</h2><a class="csv" href="/admin/?csv=visitas&d=<?= $days ?>">CSV</a></div>
    <p class="legend"><i class="sw pv"></i> páginas vistas <i class="sw v"></i> visitas<?= $days > 90 ? ' · últimos 90 dias' : '' ?></p>
    <svg class="chart" viewBox="0 0 <?= count($serie) * 10 ?> 120" preserveAspectRatio="none" role="img" aria-label="Visitas por dia">
      <?php foreach ($serie as $i => $p):
        $hp = $p['pv'] / $max * 110; $hv = $p['v'] / $max * 110; ?>
        <g><title><?= h(date('d/m', strtotime($p['d']))) ?>: <?= $p['v'] ?> visitas, <?= $p['pv'] ?> páginas</title>
          <rect class="pv" x="<?= $i * 10 + 1 ?>" y="<?= 120 - $hp ?>" width="8" height="<?= $hp ?>" rx="1.5"/>
          <rect class="v" x="<?= $i * 10 + 1 ?>" y="<?= 120 - $hv ?>" width="8" height="<?= $hv ?>" rx="1.5"/></g>
      <?php endforeach; ?>
    </svg>
    <div class="axis"><span><?= h(date('d/m', strtotime($serie[0]['d']))) ?></span><span>máx. <?= n($max) ?> páginas/dia</span><span><?= h(date('d/m', strtotime(end($serie)['d']))) ?></span></div>
  </section>

  <div class="grid2">
    <?php
    $tables = [
        ['Desfechos das consultas', 'Consultas anteriores à medição aparecem como histórico.', 'buscas',
            q($pdo, "SELECT CASE desfecho WHEN 'base' THEN 'Na base' WHEN 'fabricante' THEN 'No fabricante' WHEN 'ausente' THEN 'Ausência confirmada' WHEN 'temporario' THEN 'Falha temporária' ELSE 'Histórico sem desfecho' END AS a,
                COUNT(*) AS b FROM busca_resultado WHERE created_at >= :s GROUP BY desfecho ORDER BY b DESC", $s), ['Desfecho', 'Buscas'], false],
        ['Buscas sem resultado', 'Consultas concluídas com ausência confirmada.', 'buscas',
            q($pdo, 'SELECT query_norm AS a, COUNT(*) AS b FROM busca_resultado WHERE ausente = 1 AND created_at >= :s GROUP BY query_norm ORDER BY b DESC LIMIT 12', $s), ['Código', 'Buscas'], true],
        ['Mais buscados', '', 'buscas',
            q($pdo, 'SELECT query_norm AS a, COUNT(*) AS b FROM busca_resultado WHERE created_at >= :s GROUP BY query_norm ORDER BY b DESC LIMIT 12', $s), ['Código', 'Buscas'], true],
        ['Páginas mais vistas', '', 'paginas',
            q($pdo, 'SELECT path AS a, COUNT(*) AS b FROM pageview WHERE created_at >= :s GROUP BY path ORDER BY b DESC LIMIT 12', $s), ['Página', 'Vistas'], false],
        ['De onde vêm as visitas', 'Domínio de origem ou utm_source.', 'origens',
            q($pdo, "SELECT COALESCE(utm, ref, '(direto)') AS a, COUNT(*) AS b FROM pageview WHERE new_visit = 1 AND created_at >= :s GROUP BY a ORDER BY b DESC LIMIT 12", $s), ['Origem', 'Visitas'], false],
        ['Cliques por código e loja', '', 'cliques',
            q($pdo, "SELECT code || ' · ' || store AS a, COUNT(*) AS b FROM outbound_click WHERE created_at >= :s GROUP BY code, store ORDER BY b DESC LIMIT 12", $s), ['Código · loja', 'Cliques'], false],
        ['Aparelho', '', 'visitas',
            q($pdo, "SELECT COALESCE(device, 'desconhecido') AS a, COUNT(*) AS b FROM pageview WHERE new_visit = 1 AND created_at >= :s GROUP BY a ORDER BY b DESC", $s), ['Aparelho', 'Visitas'], false],
    ];
    foreach ($tables as [$title, $hint, $csv, $rows, $cols, $isCode]):
        $top = max(1, ...array_map(fn($r) => (int)$r['b'], $rows ?: [['b' => 1]])); ?>
      <section class="card">
        <div class="row"><h2><?= h($title) ?></h2><a class="csv" href="/admin/?csv=<?= $csv ?>&d=<?= $days ?>">CSV</a></div>
        <?php if ($hint): ?><p class="hint"><?= h($hint) ?></p><?php endif; ?>
        <?php if (!$rows): ?><p class="empty">Sem dados no período.</p><?php else: ?>
        <table>
          <thead><tr><th><?= h($cols[0]) ?></th><th class="num"><?= h($cols[1]) ?></th></tr></thead>
          <tbody>
          <?php foreach ($rows as $r): ?>
            <tr><td><?php if ($isCode): ?><a href="/buscar/?q=<?= urlencode((string)$r['a']) ?>" target="_blank" rel="noopener"><code><?= h($r['a']) ?></code></a><?php else: ?><?= h($r['a']) ?><?php endif; ?>
              <span class="bar-in" style="width:<?= round((int)$r['b'] / $top * 100) ?>%"></span></td>
              <td class="num"><?= n($r['b']) ?></td></tr>
          <?php endforeach; ?>
          </tbody>
        </table>
        <?php endif; ?>
      </section>
    <?php endforeach; ?>
  </div>

  <section class="card tools">
    <h2>Este navegador</h2>
    <p class="hint">Marque para que as suas próprias visitas ao site não entrem nos números.</p>
    <label class="check"><input type="checkbox" id="ignorar"> Não contar minhas visitas neste navegador</label>
  </section>
  <script>
    (function () {
      var c = document.getElementById('ignorar');
      try { c.checked = localStorage.getItem('smd_ignorar') === '1'; } catch (e) { c.disabled = true; }
      c.addEventListener('change', function () {
        try { c.checked ? localStorage.setItem('smd_ignorar', '1') : localStorage.removeItem('smd_ignorar'); } catch (e) {}
      });
    })();
  </script>

<?php elseif ($view === 'ia'):
    $k = one($pdo, "SELECT COUNT(*) AS total, COALESCE(SUM(has_photo),0) AS fotos, COALESCE(SUM(status = 'identificado'),0) AS ok,
        COALESCE(SUM(status = 'precisa_info'),0) AS perg, COALESCE(SUM(error IS NOT NULL),0) AS erros, COALESCE(SUM(cost_usd),0) AS custo,
        COALESCE(AVG(ms),0) AS ms, COALESCE(SUM(photo_file IS NOT NULL),0) AS guardadas FROM ia_consulta WHERE created_at >= :s", $s);
    $mes = (float)(one($pdo, "SELECT COALESCE(SUM(cost_usd),0) AS c FROM ia_consulta WHERE created_at >= :m", [':m' => gmdate('Y-m-01\T00:00:00\Z')])['c'] ?? 0);
    $teto = (float)($CONFIG['ia_limite_mensal_usd'] ?? 100);
    $ativa = !empty($CONFIG['anthropic_api_key']) && is_file(__DIR__ . '/../api/vendor/autoload.php');
    $total = (int)$k['total'];
    $iaKpis = [
        ['Identificações', n($total), n($k['fotos']) . ' com foto', ''],
        ['Identificadas', pct((float)$k['ok'], (float)$total), n($k['perg']) . ' pediram mais informação', ''],
        ['Erros', n($k['erros']), 'falha da IA ou da conexão', (int)$k['erros'] > 0 ? 'warn' : ''],
        ['Tempo médio', number_format($k['ms'] / 1000, 1, ',', '.') . ' s', 'por identificação', ''],
        ['Custo no período', 'US$ ' . number_format((float)$k['custo'], 2, ',', '.'), $total ? 'US$ ' . number_format($k['custo'] / $total, 3, ',', '.') . ' por consulta' : '—', ''],
        ['Custo do mês', 'US$ ' . number_format($mes, 2, ',', '.'), 'teto US$ ' . number_format($teto, 0, ',', '.') . ' (' . pct($mes, $teto) . ')', $mes >= $teto * 0.8 ? 'warn' : ''],
    ];
    $lista = q($pdo, 'SELECT id, created_at, has_photo, text_in, status, reading, part, confidence, photo_file, cost_usd, ms, error
        FROM ia_consulta WHERE created_at >= :s ORDER BY id DESC LIMIT 200', $s);
    $nomeStatus = ['identificado' => 'Identificado', 'precisa_info' => 'Pediu mais info', 'nao_identificado' => 'Não identificado'];
?>
  <?php if (!$ativa): ?><p class="err card">A identificação por IA está <b>desligada</b> (sem chave da API, custo zero). O que isso muda, quanto custa ligar e o passo a passo estão em <a href="/admin/?v=custos">IA e custos</a>.</p><?php endif; ?>
  <section class="kpis">
    <?php foreach ($iaKpis as [$label, $value, $sub, $tone]): ?>
      <div class="card kpi <?= $tone ?>"><span><?= h($label) ?></span><strong><?= $value ?></strong><small><?= h($sub) ?></small></div>
    <?php endforeach; ?>
  </section>
  <section class="card">
    <div class="row"><h2>Últimas identificações</h2><span class="hint"><?= n($k['guardadas']) ?> <?= (int)$k['guardadas'] === 1 ? 'foto guardada' : 'fotos guardadas' ?> com autorização</span></div>
    <?php if (!$lista): ?><p class="empty">Nenhuma identificação no período.</p><?php else: ?>
    <div class="scroll"><table>
      <thead><tr><th>Data</th><th>Entrada</th><th>Leitura</th><th>Peça</th><th>Resultado</th><th class="num">Custo</th><th>Foto</th></tr></thead>
      <tbody>
      <?php foreach ($lista as $r): ?>
        <tr>
          <td data-l="Data"><?= h(date('d/m H:i', strtotime($r['created_at']) - 3 * 3600)) ?></td>
          <td data-l="Entrada"><?= $r['has_photo'] ? '<span class="tag">foto</span> ' : '' ?><?= h($r['text_in'] ?? '') ?></td>
          <td data-l="Leitura"><code><?= h($r['reading'] ?? '') ?></code></td>
          <td data-l="Peça"><b><?= h($r['part'] ?? '') ?></b></td>
          <td data-l="Resultado"><?= $r['error'] ? '<span class="err">erro: ' . h($r['error']) . '</span>' : h(($nomeStatus[$r['status']] ?? $r['status']) . ($r['confidence'] ? ' · ' . $r['confidence'] : '')) ?></td>
          <td class="num" data-l="Custo"><?= number_format((float)$r['cost_usd'], 3, ',', '.') ?></td>
          <td data-l="Foto"><?php if ($r['photo_file']): ?>
            <a href="/admin/?foto=<?= (int)$r['id'] ?>" target="_blank" rel="noopener">ver</a>
            <form method="post" style="display:inline" onsubmit="return confirm('Excluir esta foto? Não dá para desfazer.')">
              <input type="hidden" name="csrf" value="<?= csrf() ?>"><input type="hidden" name="acao" value="excluir_foto"><input type="hidden" name="id" value="<?= (int)$r['id'] ?>">
              <button class="danger" type="submit">excluir</button></form>
          <?php else: ?>—<?php endif; ?></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table></div>
    <?php endif; ?>
  </section>

<?php elseif ($view === 'conteudo'):
    $aj = ct_ajustes();
    [$vaiRodar, $motivo] = ct_deve_rodar($aj);
    $cronUlt = $aj['cron_ultimo'] !== '' ? strtotime($aj['cron_ultimo']) : 0;
    $cronOk = $cronUlt && time() - $cronUlt < 20 * 60;
    $gastoCt = ia_gasto_mes($pdo, 'conteudo');
    $limCt = ct_limite_mensal();
    $cont = one($pdo, "SELECT COALESCE(SUM(status = 'publicada'),0) AS pub, COALESCE(SUM(status = 'rascunho'),0) AS rasc, COUNT(*) AS total FROM pagina");
    $pub30 = (int)(one($pdo, "SELECT COUNT(*) AS c FROM pagina WHERE status = 'publicada' AND published_at >= :s", $s)['c'] ?? 0);
    $fila = q($pdo, "SELECT * FROM pauta WHERE status IN ('fila','gerando','falhou','sem_fonte') ORDER BY status = 'gerando' DESC, status = 'fila' DESC, prioridade DESC, created_at LIMIT 100");
    $paginas = q($pdo, "SELECT id, slug, code, status, verificado, verificacao, custo_usd, created_at, published_at FROM pagina WHERE status != 'rejeitada' ORDER BY id DESC LIMIT 100");
    $log = q($pdo, 'SELECT * FROM execucao ORDER BY id DESC LIMIT 30');
    $fmtData = fn($t) => $t ? date('d/m H:i', strtotime($t) - 3 * 3600) : '—';
    $nomePauta = ['fila' => 'na fila', 'gerando' => 'criando agora', 'falhou' => 'falhou 3 vezes', 'sem_fonte' => 'sem fonte primária'];
    $origem = ['demanda' => 'busca no Google', 'busca' => 'busca no site', 'foto' => 'identificação', 'painel' => 'você'];
    $aguardando = (int)(one($pdo, "SELECT COUNT(*) AS c FROM pauta WHERE status = 'fila'")['c'] ?? 0);
?>
  <?php if (!ct_ia_pronta()): ?><p class="err card">A criação automática está pronta, mas <b>parada sem a chave da IA</b> (custo zero). Enquanto isso, as páginas novas são feitas nas sessões com o Claude Code e publicadas pelo deploy. Detalhes em <a href="/admin/?v=custos">IA e custos</a>.</p><?php endif; ?>
  <?php if (!$cronOk && ct_ia_pronta()): ?><p class="err card">O agendador do servidor ainda não rodou<?= $cronUlt ? ' desde ' . h($fmtData($aj['cron_ultimo'])) : '' ?>. Ele é instalado por <code>npm run cron:instalar</code> (roda a cada 5 minutos). Enquanto isso, use "Criar a próxima agora".</p><?php endif; ?>
  <section class="kpis">
    <div class="card kpi <?= $aj['ativo'] === '1' ? 'good' : 'warn' ?>"><span>Automação</span><strong><?= $aj['ativo'] === '1' ? 'Ligada' : 'Pausada' ?></strong><small><?= h($motivo) ?></small></div>
    <div class="card kpi"><span>Páginas no ar</span><strong><?= n($cont['pub']) ?></strong><small><?= n($pub30) ?> no período · <?= n($cont['rasc']) ?> em revisão</small></div>
    <div class="card kpi"><span>Na fila</span><strong><?= n($aguardando) ?></strong><small><?= n($aj['por_dia']) ?> por dia, das <?= (int)$aj['hora_inicio'] ?> h às <?= (int)$aj['hora_fim'] ?> h</small></div>
    <div class="card kpi <?= $gastoCt >= $limCt * 0.8 ? 'warn' : '' ?>"><span>Custo do mês</span><strong>US$ <?= number_format($gastoCt, 2, ',', '.') ?></strong><small>limite US$ <?= number_format($limCt, 0, ',', '.') ?> (<?= pct($gastoCt, $limCt) ?>)</small></div>
  </section>

  <section class="card">
    <div class="row"><h2>Agenda</h2>
      <form method="post"><input type="hidden" name="csrf" value="<?= csrf() ?>"><input type="hidden" name="acao" value="ct_agora"><button type="submit" <?= ct_ia_pronta() ? '' : 'disabled' ?>>Criar a próxima agora</button></form>
    </div>
    <p class="hint">Cada página nova é pesquisada em datasheets de fabricantes, conferida no PDF original (o servidor baixa o PDF e a IA cita o trecho com a marcação) e só então publicada. Sem confirmação, vira rascunho para você revisar.</p>
    <form method="post" class="ajustes">
      <input type="hidden" name="csrf" value="<?= csrf() ?>"><input type="hidden" name="acao" value="ct_ajustes">
      <label class="check"><input type="checkbox" name="ativo" value="1" <?= $aj['ativo'] === '1' ? 'checked' : '' ?>> Criar páginas sozinho</label>
      <label>Páginas por dia <input type="number" name="por_dia" min="1" max="48" value="<?= (int)$aj['por_dia'] ?>"></label>
      <label>Das <input type="number" name="hora_inicio" min="0" max="23" value="<?= (int)$aj['hora_inicio'] ?>"> h</label>
      <label>às <input type="number" name="hora_fim" min="1" max="24" value="<?= (int)$aj['hora_fim'] ?>"> h</label>
      <label>Ao terminar <select name="modo"><option value="auto" <?= $aj['modo'] === 'auto' ? 'selected' : '' ?>>publicar se a verificação passar</option><option value="revisao" <?= $aj['modo'] === 'revisao' ? 'selected' : '' ?>>guardar como rascunho para eu revisar</option></select></label>
      <button type="submit">Salvar agenda</button>
    </form>
  </section>

  <section class="card">
    <div class="row"><h2>Páginas criadas</h2><span class="hint">As publicadas entram no sitemap e são avisadas ao Bing (IndexNow).</span></div>
    <?php if (!$paginas): ?><p class="empty">Nenhuma página criada ainda. A primeira sai no próximo horário da agenda.</p><?php else: ?>
    <div class="scroll"><table>
      <thead><tr><th>Código</th><th>Situação</th><th>Verificação</th><th class="num">Custo</th><th>Data</th><th></th></tr></thead>
      <tbody>
      <?php foreach ($paginas as $p): ?>
        <tr>
          <td data-l="Código"><b><code><?= h($p['code']) ?></code></b></td>
          <td data-l="Situação"><?= $p['status'] === 'publicada' ? '<a href="/codigo-smd/' . h($p['slug']) . '/" target="_blank" rel="noopener">no ar</a>' : 'rascunho' ?> <?= $p['verificado'] ? '<span class="tag">conferida</span>' : '' ?></td>
          <td data-l="Verificação" class="small"><?= nl2br(h(mb_substr((string)$p['verificacao'], 0, 400))) ?></td>
          <td class="num" data-l="Custo"><?= number_format((float)$p['custo_usd'], 2, ',', '.') ?></td>
          <td data-l="Data"><?= h($fmtData($p['published_at'] ?? $p['created_at'])) ?></td>
          <td class="acoes">
            <a href="/admin/?previa=<?= (int)$p['id'] ?>" target="_blank" rel="noopener">prévia</a>
            <form method="post"><input type="hidden" name="csrf" value="<?= csrf() ?>"><input type="hidden" name="id" value="<?= (int)$p['id'] ?>">
            <?php if ($p['status'] === 'publicada'): ?><button class="danger" name="acao" value="ct_despublicar">tirar do ar</button>
            <?php else: ?><button class="mini" name="acao" value="ct_publicar">publicar</button> <button class="danger" name="acao" value="ct_rejeitar" onclick="return confirm('Rejeitar esta página? Ela sai da lista.')">rejeitar</button><?php endif; ?>
            </form>
          </td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table></div>
    <?php endif; ?>
  </section>

  <div class="grid2">
  <section class="card">
    <div class="row"><h2>Fila de pautas</h2></div>
    <p class="hint">Entram sozinhas: códigos com busca no Google, buscas sem resultado no site e leituras das identificações. Você também pode pedir:</p>
    <form method="post" class="search"><input type="hidden" name="csrf" value="<?= csrf() ?>"><input type="hidden" name="acao" value="ct_pauta">
      <input type="search" name="codigos" placeholder="Ex.: A4, 2X, SS16" aria-label="Códigos para a fila"><button type="submit">Pôr na frente da fila</button></form>
    <?php if (!$fila): ?><p class="empty">Fila vazia.</p><?php else: ?>
    <div class="scroll"><table>
      <thead><tr><th>Código</th><th>Origem</th><th>Situação</th><th></th></tr></thead>
      <tbody>
      <?php foreach ($fila as $p): ?>
        <tr>
          <td data-l="Código"><b><code><?= h($p['code']) ?></code></b></td>
          <td data-l="Origem" class="small"><?= h($origem[$p['origem']] ?? $p['origem']) ?></td>
          <td data-l="Situação" class="small"><?= h($nomePauta[$p['status']] ?? $p['status']) ?><?= $p['erro'] ? '<br><span class="muted">' . h(mb_substr($p['erro'], 0, 140)) . '</span>' : '' ?></td>
          <td class="acoes"><form method="post"><input type="hidden" name="csrf" value="<?= csrf() ?>"><input type="hidden" name="id" value="<?= (int)$p['id'] ?>">
            <?php if (in_array($p['status'], ['falhou', 'sem_fonte'], true)): ?><button class="mini" name="acao" value="ct_refazer">tentar de novo</button><?php endif; ?>
            <?php if ($p['status'] !== 'gerando'): ?><button class="danger" name="acao" value="ct_tirar">tirar</button><?php endif; ?></form></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table></div>
    <?php endif; ?>
  </section>
  <section class="card">
    <div class="row"><h2>Histórico</h2></div>
    <?php if (!$log): ?><p class="empty">Nada rodou ainda.</p><?php else: ?>
    <div class="scroll"><table>
      <thead><tr><th>Quando</th><th>Etapa</th><th>Resultado</th><th class="num">Custo</th></tr></thead>
      <tbody>
      <?php foreach ($log as $l): ?>
        <tr>
          <td data-l="Quando"><?= h($fmtData($l['created_at'])) ?></td>
          <td data-l="Etapa"><?= h(['gerar' => 'pesquisar e escrever', 'verificar' => 'conferir no PDF', 'indexnow' => 'avisar buscadores'][$l['etapa']] ?? $l['etapa']) ?> <code><?= h($l['code'] ?? '') ?></code></td>
          <td data-l="Resultado" class="small"><?= $l['status'] === 'ok' ? 'ok' : '<span class="err">falhou</span>' ?><?= $l['msg'] ? ' · ' . h(mb_substr($l['msg'], 0, 160)) : '' ?></td>
          <td class="num" data-l="Custo"><?= number_format((float)$l['custo_usd'], 2, ',', '.') ?></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table></div>
    <?php endif; ?>
  </section>
  </div>

<?php elseif ($view === 'reportes'):
    $filtro = in_array($_GET['f'] ?? '', ['novo', 'analise', 'resolvido', 'descartado', 'todos'], true) ? $_GET['f'] : 'abertos';
    $nomeRp = ['novo' => 'Novo', 'analise' => 'Em análise', 'resolvido' => 'Resolvido', 'descartado' => 'Descartado'];
    $tipoRp = ['melhoria' => 'Melhoria', 'comparacao' => 'Outro site faz melhor', 'informacao' => 'Informação errada', 'defeito' => 'Algo não funciona', 'identificacao' => 'Identificação errou', 'sugestao' => 'Sugestão / código que falta', 'outro' => 'Outro'];
    $whereRp = ['abertos' => "status IN ('novo','analise')", 'todos' => '1=1'][$filtro] ?? 'status = :f';
    $pRp = in_array($filtro, ['abertos', 'todos'], true) ? [] : [':f' => $filtro];
    $rps = q($pdo, "SELECT * FROM reporte WHERE $whereRp ORDER BY status = 'novo' DESC, id DESC LIMIT 200", $pRp);
    $kr = one($pdo, "SELECT COALESCE(SUM(status = 'novo'),0) AS novo, COALESCE(SUM(status = 'analise'),0) AS analise,
        COALESCE(SUM(status = 'resolvido' AND created_at >= :s),0) AS resolvido, COUNT(*) AS total, COALESCE(SUM(print_file IS NOT NULL),0) AS prints FROM reporte", $s);
    $porTipo = q($pdo, 'SELECT tipo AS a, COUNT(*) AS b FROM reporte WHERE created_at >= :s GROUP BY tipo ORDER BY b DESC', $s);
    $porPagina = q($pdo, "SELECT COALESCE(pagina, '(sem página)') AS a, COUNT(*) AS b FROM reporte WHERE created_at >= :s GROUP BY a ORDER BY b DESC LIMIT 8", $s);
?>
  <section class="kpis">
    <div class="card kpi <?= (int)$kr['novo'] > 0 ? 'warn' : '' ?>"><span>Novos</span><strong><?= n($kr['novo']) ?></strong><small>ainda não lidos</small></div>
    <div class="card kpi"><span>Em análise</span><strong><?= n($kr['analise']) ?></strong><small>marcados por você</small></div>
    <div class="card kpi <?= (int)$kr['resolvido'] > 0 ? 'good' : '' ?>"><span>Resolvidos</span><strong><?= n($kr['resolvido']) ?></strong><small>no período</small></div>
    <div class="card kpi"><span>Total recebido</span><strong><?= n($kr['total']) ?></strong><small><?= n($kr['prints']) ?> com print guardado</small></div>
  </section>

  <section class="card">
    <div class="row"><h2>Reportes</h2>
      <div class="seg" role="group" aria-label="Filtro">
        <?php foreach (['abertos' => 'Abertos', 'novo' => 'Novos', 'resolvido' => 'Resolvidos', 'descartado' => 'Descartados', 'todos' => 'Todos'] as $k => $l): ?>
          <a href="/admin/?v=reportes&f=<?= $k ?>&d=<?= $days ?>" <?= $k === $filtro ? 'aria-current="true"' : '' ?>><?= $l ?></a>
        <?php endforeach; ?>
      </div>
    </div>
    <p class="hint">Chegam pelo link "Reportar um problema" do rodapé e de cada página de código. Erro de dado: confira no datasheet, corrija em <code>data/codigos</code> (ou na aba Conteúdo) e marque como resolvido. Os prints são apagados sozinhos depois de 90 dias.</p>
    <?php if (!$rps): ?><p class="empty">Nenhum reporte <?= $filtro === 'todos' ? 'ainda' : 'neste filtro' ?>.</p><?php else: ?>
    <div class="rps">
      <?php foreach ($rps as $r): ?>
        <article class="rp <?= $r['status'] === 'novo' ? 'is-new' : '' ?>">
          <div class="rp-meta">
            <span class="tag"><?= h($nomeRp[$r['status']] ?? $r['status']) ?></span>
            <b><?= h($tipoRp[$r['tipo']] ?? $r['tipo']) ?></b>
            <span class="muted small"><?= h(date('d/m/Y H:i', strtotime($r['created_at']) - 3 * 3600)) ?> · <?= h($r['aparelho'] ?? '—') ?><?= $r['tela'] ? ' · tela ' . h($r['tela']) : '' ?></span>
          </div>
          <p class="rp-msg"><?= nl2br(h($r['mensagem'])) ?></p>
          <p class="small">
            <?php if ($r['pagina']): ?>Página: <a href="<?= h($r['pagina']) ?>" target="_blank" rel="noopener"><code><?= h($r['pagina']) ?></code></a><?php else: ?><span class="muted">Sem página</span><?php endif; ?>
            <?php if ($r['email']): ?> · Responder: <a href="mailto:<?= h($r['email']) ?>?subject=<?= rawurlencode('Seu reporte no ConsultCIBR') ?>"><?= h($r['email']) ?></a><?php endif; ?>
          </p>
          <?php if ($r['print_file']): ?>
            <a class="rp-print" href="/admin/?print=<?= (int)$r['id'] ?>" target="_blank" rel="noopener"><img src="/admin/?print=<?= (int)$r['id'] ?>" alt="Print enviado com o reporte <?= (int)$r['id'] ?>" loading="lazy"></a>
          <?php endif; ?>
          <form method="post" class="rp-form">
            <input type="hidden" name="csrf" value="<?= csrf() ?>"><input type="hidden" name="id" value="<?= (int)$r['id'] ?>"><input type="hidden" name="f" value="<?= h($filtro) ?>">
            <label>Situação <select name="status">
              <?php foreach ($nomeRp as $k => $l): ?><option value="<?= $k ?>" <?= $r['status'] === $k ? 'selected' : '' ?>><?= $l ?></option><?php endforeach; ?>
            </select></label>
            <label class="grow">Nota interna <input type="text" name="nota" value="<?= h($r['nota'] ?? '') ?>" maxlength="1000" aria-label="Nota interna"></label>
            <button type="submit" name="acao" value="rp_salvar" class="mini">Salvar</button>
            <button type="submit" name="acao" value="rp_excluir" class="danger" onclick="return confirm('Excluir este reporte e o print? Não dá para desfazer.')">Excluir</button>
          </form>
        </article>
      <?php endforeach; ?>
    </div>
    <?php endif; ?>
  </section>

  <div class="grid2">
    <?php foreach ([['Por assunto', $porTipo, $tipoRp], ['Páginas mais reportadas', $porPagina, []]] as [$titulo, $rows, $map]):
        $top = max(1, ...array_map(fn($r) => (int)$r['b'], $rows ?: [['b' => 1]])); ?>
      <section class="card">
        <h2><?= h($titulo) ?></h2>
        <?php if (!$rows): ?><p class="empty">Sem reportes no período.</p><?php else: ?>
        <table><tbody>
          <?php foreach ($rows as $r): ?>
            <tr><td><?= h($map[$r['a']] ?? $r['a']) ?><span class="bar-in" style="width:<?= round((int)$r['b'] / $top * 100) ?>%"></span></td><td class="num"><?= n($r['b']) ?></td></tr>
          <?php endforeach; ?>
        </tbody></table>
        <?php endif; ?>
      </section>
    <?php endforeach; ?>
  </div>

<?php elseif ($view === 'custos'):
    $temChave = ($CONFIG['anthropic_api_key'] ?? '') !== '';
    $temSdk = is_file(__DIR__ . '/../api/vendor/autoload.php');
    $teto = (float)($CONFIG['ia_limite_mensal_usd'] ?? 100);
    $limCt = ct_limite_mensal();
    $gId = ia_gasto_mes($pdo, 'identificacao');
    $gCt = ia_gasto_mes($pdo, 'conteudo');
    $mId = one($pdo, "SELECT COUNT(*) AS n, COALESCE(AVG(cost_usd),0) AS m FROM ia_consulta WHERE cost_usd > 0");
    $mCt = one($pdo, "SELECT COUNT(*) AS n, COALESCE(AVG(custo_usd),0) AS m FROM pagina WHERE custo_usd > 0");
    $usd = fn($v, $d = 2) => 'US$ ' . number_format((float)$v, $d, ',', '.');
?>
  <section class="kpis">
    <div class="card kpi <?= $temChave && $temSdk ? 'good' : 'warn' ?>"><span>IA</span><strong><?= $temChave && $temSdk ? 'Ligada' : 'Desligada' ?></strong><small><?= $temChave ? ($temSdk ? 'chave e SDK instalados' : 'falta o SDK no deploy') : 'sem chave da API · custo zero' ?></small></div>
    <div class="card kpi"><span>Gasto do mês</span><strong><?= $usd($gId + $gCt) ?></strong><small>teto geral <?= $usd($teto, 0) ?></small></div>
    <div class="card kpi"><span>Custo real por foto</span><strong><?= (int)$mId['n'] ? $usd($mId['m'], 3) : '—' ?></strong><small><?= (int)$mId['n'] ? 'média de ' . n($mId['n']) . ' identificações' : 'aparece depois do 1º uso' ?></small></div>
    <div class="card kpi"><span>Custo real por página</span><strong><?= (int)$mCt['n'] ? $usd($mCt['m']) : '—' ?></strong><small><?= (int)$mCt['n'] ? 'média de ' . n($mCt['n']) . ' páginas' : 'aparece depois da 1ª página' ?></small></div>
  </section>

  <div class="guide">
  <section class="card">
    <h2>Situação agora</h2>
    <?php if (!$temChave): ?>
      <p>A IA está <b>desligada de propósito</b> para não gastar nada na fase de teste. A API da Anthropic é paga por uso, não tem plano gratuito e só funciona com crédito pré-pago na conta.</p>
    <?php else: ?>
      <p>A IA está ligada. O gasto aparece aqui e nas abas Identificações e Conteúdo; ao chegar no teto, ela para sozinha até o mês seguinte.</p>
    <?php endif; ?>
    <table class="kv"><tbody>
      <tr><th>Funciona sem IA</th><td>Busca por código, páginas de código, calculadoras de resistor e capacitor, lista do Pro, reportes e este painel.</td></tr>
      <tr><th>Fica parado sem IA</th><td><b>Identificar pela foto</b> (o site avisa que ainda não foi ativada e oferece a busca) e a <b>criação automática</b> de páginas (o agendador roda, vê que não há chave e não faz nada).</td></tr>
      <tr><th>Como o conteúdo cresce agora</th><td>As páginas novas são feitas nas sessões com o Claude Code, com a mesma regra: marcação conferida no datasheet do fabricante antes de publicar. Custo zero além da assinatura. Peça "faz mais N códigos" e use a lista de buscas sem resultado da Visão geral.</td></tr>
    </tbody></table>
  </section>

  <section class="card">
    <h2>Quanto custa ligar</h2>
    <p class="hint">Estimativas: a foto usa <code><?= h(ia_modelo()) ?></code><?= ia_busca_web() ? ' com busca na web' : ', sem busca na web' ?>; o conteúdo automático usa <code><?= h(IA_MODEL) ?></code>. Os valores reais aparecem nos cartões acima depois dos primeiros usos. Não há mensalidade: paga só o que usar.</p>
    <table>
      <thead><tr><th>Uso</th><th>O que acontece</th><th class="num">Custo estimado</th></tr></thead>
      <tbody>
        <tr><td><b>1 foto identificada</b></td><td class="small">O Haiku 5.5 lê o recorte da foto, sem busca na web.</td><td class="num">≈ US$ 0,001</td></tr>
        <tr><td><b>1 página criada sozinha</b></td><td class="small">Pesquisa, escreve, baixa o PDF e confere a marcação nele.</td><td class="num">US$ 0,30 a 1,00</td></tr>
        <tr><td>100 fotos por dia</td><td class="small">~3.000 fotos por mês.</td><td class="num">≈ US$ 3</td></tr>
        <tr><td>1 página por dia</td><td class="small">~30 páginas por mês.</td><td class="num">US$ 9 a 30</td></tr>
        <tr><td>3 páginas por dia</td><td class="small">~90 páginas por mês (padrão da agenda).</td><td class="num">US$ 27 a 90</td></tr>
      </tbody>
    </table>
    <p class="hint">Na fatura do cartão: US$ 1 ≈ R$ 6,30 (dólar de 24/11/2026 a R$ 5,83, mais spread do banco e IOF de 3,5%).</p>
  </section>

  <section class="card">
    <h2>Travas de gasto que já existem</h2>
    <table class="kv"><tbody>
      <tr><th>Teto geral do site</th><td><b><?= $usd($teto, 0) ?>/mês</b> somando fotos e páginas. Ao atingir, tudo de IA para até o mês seguinte. Muda com <code>npm run ia:chave -- 10</code> (exemplo: US$ 10).</td></tr>
      <tr><th>Limite só do conteúdo</th><td><b><?= $usd($limCt, 0) ?>/mês</b>, para sobrar verba às fotos dos técnicos (<code>conteudo_limite_mensal_usd</code> em <code>api/config.php</code>).</td></tr>
      <tr><th>Freio por minuto</th><td><?= n($CONFIG['ia_limite_por_minuto'] ?? 20) ?> identificações por minuto no site inteiro, contra abuso.</td></tr>
      <tr><th>Na conta da Anthropic</th><td>Crédito pré-pago: se acabar, a IA para; não há cobrança surpresa. Em <b>Settings → Limits</b> dá para pôr um limite mensal extra.</td></tr>
    </tbody></table>
  </section>

  <section class="card">
    <h2>Passo a passo para ligar (quando decidir)</h2>
    <ol class="steps">
      <li>Em <a href="https://console.anthropic.com/settings/billing" target="_blank" rel="noopener">console.anthropic.com → Billing</a>, coloque crédito. <b>US$ 5 a 10</b> bastam para testar.</li>
      <li>Em <b>Settings → Limits</b>, ponha o mesmo valor como limite mensal (trava extra).</li>
      <li>Em <a href="https://console.anthropic.com/settings/keys" target="_blank" rel="noopener">API Keys</a>, clique em <b>Create Key</b> (nome <code>codigo-smd-br</code>) e copie a chave <code>sk-ant-…</code>. Ela só aparece uma vez.</li>
      <li>No computador do projeto, cole a chave no arquivo <code>ia-chave.local.txt</code> (fica fora do git) e rode <code>npm run ia:chave -- 10</code> para gravar com teto de US$ 10/mês.</li>
      <li>Na aba <a href="/admin/?v=conteudo">Conteúdo</a>, comece com <b>1 página por dia</b> e "guardar como rascunho para eu revisar"; aumente quando os custos reais estiverem claros.</li>
    </ol>
  </section>

  <section class="card">
    <h2>Como gastar menos</h2>
    <ul class="steps">
      <li><b>Ligue primeiro só a foto</b> e deixe o conteúdo com o Claude Code: a foto é o que o técnico usa; as páginas dá para fazer sem a API.</li>
      <li><b>Modelo da foto:</b> o padrão é o Haiku 5.5 sem busca na web (cerca de US$ 0,001 por foto). Para trocar, use <code>'ia_modelo'</code> e <code>'ia_busca_web'</code> em <code>api/config.php</code>.</li>
      <li><b>Teto baixo no começo:</b> com US$ 10/mês o pior caso é conhecido. Quando passar perto do teto, o cartão de gasto fica laranja.</li>
      <li><b>Acompanhe aqui:</b> com 20 a 30 usos reais, os cartões de custo real mostram se a estimativa acima está alta ou baixa.</li>
    </ul>
  </section>
  </div>

<?php elseif ($view === 'seguranca'):
    $ativo = (int)($U['totp_ativo'] ?? 0) === 1;
    $segredo = (string)($U['totp_secret'] ?? '');
    if (!$ativo && (int)$U['id'] > 0 && $segredo === '') $segredo = auth_totp_preparar((int)$U['id']);
    $cods = $_SESSION['totp_cods'] ?? null; unset($_SESSION['totp_cods']);
?>
  <?php if ((int)$U['id'] === 0): ?>
    <section class="card"><p>Entre com o seu usuário (e-mail e senha do convite) para configurar a verificação em 2 etapas. A senha única antiga não tem essa opção.</p></section>
  <?php elseif ($cods): ?>
    <section class="card">
      <h2>Guarde seus códigos de recuperação</h2>
      <p class="hint">Se perder o celular, cada código abaixo entra no painel uma vez, no lugar do código do app. Anote ou imprima e guarde fora do computador. Eles não aparecem de novo.</p>
      <ol class="rec" id="rec"><?php foreach ($cods as $c): ?><li><code><?= h($c) ?></code></li><?php endforeach; ?></ol>
      <div class="rec-acoes noprint">
        <button type="button" id="recBaixar">Baixar (.txt)</button>
        <button type="button" id="recCopiar">Copiar</button>
        <button type="button" id="recImprimir">Imprimir</button>
        <span id="recMsg" class="hint" role="status"></span>
      </div>
      <p class="noprint"><a class="btnlink" href="/admin/">Já guardei, ir para o painel</a></p>
      <script>
        (function () {
          var cods = [].map.call(document.querySelectorAll('#rec code'), function (c) { return c.textContent; });
          var hoje = new Date().toLocaleDateString('pt-BR');
          var txt = 'ConsultCIBR · códigos de recuperação do painel\nConta: <?= h((string)$U['email']) ?>\nGerados em: ' + hoje +
            '\n\nCada código entra uma vez no lugar do código do app autenticador.\nGuarde fora do computador. Gerar novos invalida estes.\n\n' + cods.join('\n') + '\n';
          var msg = document.getElementById('recMsg');
          document.getElementById('recBaixar').onclick = function () {
            var a = document.createElement('a');
            a.href = URL.createObjectURL(new Blob([txt], { type: 'text/plain;charset=utf-8' }));
            a.download = 'consultcibr-codigos-recuperacao.txt';
            document.body.appendChild(a); a.click(); a.remove();
            setTimeout(function () { URL.revokeObjectURL(a.href); }, 1000);
            msg.textContent = 'Arquivo baixado.';
          };
          document.getElementById('recCopiar').onclick = function () {
            if (!navigator.clipboard) { msg.textContent = 'Selecione os códigos e copie com Ctrl+C.'; return; }
            navigator.clipboard.writeText(txt).then(function () { msg.textContent = 'Copiado.'; }, function () { msg.textContent = 'Não consegui copiar; selecione e use Ctrl+C.'; });
          };
          document.getElementById('recImprimir').onclick = function () { window.print(); };
        })();
      </script>
    </section>
  <?php elseif (!$ativo): ?>
    <section class="card">
      <h2>Proteja o painel com o app autenticador</h2>
      <p class="hint">Leva 2 minutos. Depois disso, o código de entrada vem do app no seu celular, sem esperar e-mail. O código por e-mail continua como reserva.</p>
      <ol class="steps">
        <li><b>Instale o Google Authenticator</b> no celular:
          <a href="https://play.google.com/store/apps/details?id=com.google.android.apps.authenticator2" target="_blank" rel="noopener">Android (Play Store)</a> ·
          <a href="https://apps.apple.com/app/google-authenticator/id388497605" target="_blank" rel="noopener">iPhone (App Store)</a>.
          Serve também o Microsoft Authenticator ou outro app de código.</li>
        <li><b>No app, toque em "+" e em "Ler código QR"</b> e aponte a câmera para o quadrado abaixo.
          <div class="qr" id="qr" data-uri="<?= h(totp_uri((string)$U['email'], $segredo)) ?>" role="img" aria-label="QR code para o app autenticador"></div>
          <p class="hint small">Está abrindo o painel no próprio celular? <a href="<?= h(totp_uri((string)$U['email'], $segredo)) ?>">Toque aqui para abrir no app</a>.</p>
          <details><summary>Não consegue ler o QR? Digite a chave</summary>
            <p class="hint">No app, escolha "Inserir chave de configuração", conta <b><?= h($U['email']) ?></b>, chave:</p>
            <p><code class="key"><?= h(trim(chunk_split($segredo, 4, ' '))) ?></code></p>
          </details></li>
        <li><b>Digite o código de 6 dígitos</b> que aparece no app para confirmar:
          <form method="post" class="invite">
            <input type="hidden" name="csrf" value="<?= h(csrf()) ?>"><input type="hidden" name="acao" value="totp_ativar">
            <label>Código do app <input type="text" name="codigo" inputmode="numeric" autocomplete="one-time-code" pattern="[0-9 ]{6,7}" maxlength="7" required class="code-in"></label>
            <button type="submit">Ativar</button>
          </form></li>
      </ol>
      <form method="post"><input type="hidden" name="csrf" value="<?= h(csrf()) ?>"><button type="submit" name="acao" value="totp_depois" class="link">Configurar depois</button></form>
    </section>
    <script src="/admin/qrcode.js"></script>
    <script>
      (function () {
        var el = document.getElementById('qr');
        if (!el || typeof qrcode !== 'function') return;
        var q = qrcode(0, 'M'); q.addData(el.getAttribute('data-uri')); q.make();
        el.innerHTML = q.createSvgTag(5, 4);
      })();
    </script>
  <?php else: ?>
    <section class="card">
      <h2>Verificação em 2 etapas ativa</h2>
      <p>Para entrar: e-mail, senha e o código do app autenticador. Sem o celular, use um código de recuperação ou peça o código por e-mail na tela de entrada.</p>
      <p class="hint">Códigos de recuperação que ainda valem: <b><?= n(auth_recuperacao_restantes((int)$U['id'])) ?></b> de 8.</p>
      <form method="post" class="invite">
        <input type="hidden" name="csrf" value="<?= h(csrf()) ?>">
        <label>Código do app <input type="text" name="codigo" inputmode="numeric" autocomplete="one-time-code" pattern="[0-9 ]{6,7}" maxlength="7" required class="code-in"></label>
        <button type="submit" name="acao" value="totp_novos" class="mini">Gerar novos códigos de recuperação</button>
        <button type="submit" name="acao" value="totp_remover" class="danger" onclick="return confirm('Tirar o app autenticador? O código volta a chegar por e-mail.')">Tirar o app</button>
      </form>
      <p class="hint small">Trocou de celular? Tire o app aqui (com um código do celular antigo) e configure de novo. Perdeu o celular? Entre com um código de recuperação ou peça a outro administrador para "reiniciar app" na aba Usuários.</p>
    </section>
  <?php endif; ?>

<?php elseif ($view === 'usuarios'):
    $usuarios = q($pdo, "SELECT u.*, (SELECT COUNT(*) FROM admin_dispositivo d WHERE d.usuario_id = u.id AND d.expira > :t) AS aparelhos,
        (SELECT MAX(t.expira) FROM admin_token t WHERE t.usuario_id = u.id AND t.tipo = 'convite' AND t.usado_em IS NULL) AS convite_expira
        FROM admin_usuario u ORDER BY u.ativo DESC, u.nome", [':t' => time()]);
    $fmt = fn($t) => $t ? date('d/m/Y H:i', strtotime((string)$t) - 3 * 3600) : '—';
?>
  <?php if ($legado): ?><p class="err card">Ninguém criou a senha pelo convite ainda, então a <b>senha única antiga</b> continua valendo. Ela deixa de funcionar assim que o primeiro convidado criar a senha.</p><?php endif; ?>
  <section class="card">
    <h2>Convidar</h2>
    <p class="hint">A pessoa recebe um e-mail com um link para criar a senha (vale 7 dias). Para entrar: e-mail, senha e um código de 6 dígitos que chega por e-mail. Quem marca "confiar neste computador" fica 14 dias sem pedir código naquele navegador; sem marcar, o acesso expira em 12 horas.</p>
    <form method="post" class="invite">
      <input type="hidden" name="csrf" value="<?= h(csrf()) ?>"><input type="hidden" name="acao" value="us_convidar">
      <label>Nome <input type="text" name="nome" maxlength="80" required autocomplete="off"></label>
      <label class="grow">E-mail <input type="email" name="email" maxlength="254" required autocomplete="off"></label>
      <button type="submit">Enviar convite</button>
    </form>
  </section>
  <section class="card">
    <h2>Quem tem acesso</h2>
    <?php if (!$usuarios): ?><p class="empty">Nenhum usuário ainda.</p><?php else: ?>
    <div class="scroll"><table>
      <thead><tr><th>Nome</th><th>E-mail</th><th>Situação</th><th>Último acesso</th><th></th></tr></thead>
      <tbody>
      <?php foreach ($usuarios as $u):
          $eu = (int)$u['id'] === (int)$U['id'];
          $sit = !(int)$u['ativo'] ? 'desativado' : ($u['senha_hash'] ? 'ativo' : ((int)$u['convite_expira'] > time() ? 'convite enviado' : 'convite expirado')); ?>
        <tr>
          <td data-l="Nome"><b><?= h($u['nome']) ?></b><?= $eu ? ' <span class="tag">você</span>' : '' ?></td>
          <td data-l="E-mail"><?= h($u['email']) ?></td>
          <td data-l="Situação" class="small"><?= h($sit) ?><?= $u['senha_hash'] ? ' · ' . ((int)$u['totp_ativo'] ? 'app autenticador' : 'código por e-mail') : '' ?><?= (int)$u['aparelhos'] ? ' · ' . n($u['aparelhos']) . ' ' . ((int)$u['aparelhos'] === 1 ? 'computador confiável' : 'computadores confiáveis') : '' ?></td>
          <td data-l="Último acesso" class="small"><?= h($fmt($u['ultimo_login'])) ?></td>
          <td class="acoes"><form method="post"><input type="hidden" name="csrf" value="<?= h(csrf()) ?>"><input type="hidden" name="id" value="<?= (int)$u['id'] ?>">
            <?php if (!$u['senha_hash'] && (int)$u['ativo']): ?><button class="mini" name="acao" value="us_reenviar">reenviar convite</button><?php endif; ?>
            <?php if (!$eu && (int)$u['totp_ativo']): ?><button class="mini" name="acao" value="us_totp" onclick="return confirm('Reiniciar o app autenticador de <?= h($u['nome']) ?>? Use quando a pessoa perder o celular.')">reiniciar app</button><?php endif; ?>
            <?php if ((int)$u['aparelhos'] || $eu): ?><button class="danger" name="acao" value="us_desconectar" onclick="return confirm('Desconectar os outros aparelhos desta pessoa? Eles vão pedir código de novo.')">desconectar aparelhos</button><?php endif; ?>
            <?php if (!$eu): ?><?php if ((int)$u['ativo']): ?><button class="danger" name="acao" value="us_desativar" onclick="return confirm('Tirar o acesso de <?= h($u['nome']) ?>?')">desativar</button><?php else: ?><button class="mini" name="acao" value="us_ativar">reativar</button><?php endif; ?><?php endif; ?>
          </form></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table></div>
    <?php endif; ?>
  </section>

<?php else:
    $busca = strtolower(trim((string)($_GET['q'] ?? '')));
    $p = $s;
    $where = 'created_at >= :s';
    if ($busca !== '') { $where .= ' AND email LIKE :q'; $p[':q'] = '%' . $busca . '%'; }
    $lista = q($pdo, "SELECT id, email, profile, source_page, created_at FROM waitlist WHERE $where ORDER BY id DESC LIMIT 500", $p);
    $perfis = q($pdo, 'SELECT profile AS a, COUNT(*) AS b FROM waitlist WHERE created_at >= :s GROUP BY profile ORDER BY b DESC', $s);
    $total = (int)(one($pdo, 'SELECT COUNT(*) AS c FROM waitlist')['c'] ?? 0);
    $nomes = ['tecnico' => 'Técnico', 'loja' => 'Loja', 'hobby' => 'Hobby'];
?>
  <section class="kpis">
    <div class="card kpi"><span>Total na lista</span><strong><?= n($total) ?></strong><small>desde o início</small></div>
    <?php foreach ($perfis as $r): ?>
      <div class="card kpi"><span><?= h($nomes[$r['a']] ?? $r['a']) ?></span><strong><?= n($r['b']) ?></strong><small>no período</small></div>
    <?php endforeach; ?>
  </section>
  <section class="card">
    <div class="row">
      <form class="search" method="get"><input type="hidden" name="v" value="espera"><input type="hidden" name="d" value="<?= $days ?>">
        <input type="search" name="q" value="<?= h($busca) ?>" placeholder="Procurar e-mail" aria-label="Procurar e-mail"><button type="submit">Procurar</button></form>
      <span class="csvs"><a class="csv" href="/admin/?csv=espera&d=<?= $days ?>">CSV do período</a> <a class="csv" href="/admin/?csv=espera&tudo=1">CSV completo</a></span>
    </div>
    <p class="hint">Pedido de exclusão (LGPD): procure o e-mail e clique em Excluir. A exclusão é definitiva.</p>
    <?php if (!$lista): ?><p class="empty">Nenhuma inscrição no período.</p><?php else: ?>
    <div class="scroll"><table>
      <thead><tr><th>E-mail</th><th>Perfil</th><th>Origem</th><th>Data</th><th></th></tr></thead>
      <tbody>
      <?php foreach ($lista as $r): ?>
        <tr>
          <td data-l="E-mail"><?= h($r['email']) ?></td>
          <td data-l="Perfil"><?= h($nomes[$r['profile']] ?? $r['profile']) ?></td>
          <td data-l="Origem"><?= h($r['source_page'] ?: '—') ?></td>
          <td data-l="Data"><?= h(date('d/m/Y H:i', strtotime($r['created_at']) - 3 * 3600)) ?></td>
          <td><form method="post" onsubmit="return confirm('Excluir <?= h($r['email']) ?> da lista? Não dá para desfazer.')">
            <input type="hidden" name="csrf" value="<?= csrf() ?>"><input type="hidden" name="acao" value="excluir"><input type="hidden" name="id" value="<?= (int)$r['id'] ?>">
            <button class="danger" type="submit">Excluir</button></form></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table></div>
    <?php endif; ?>
  </section>
<?php endif; ?>
  <p class="foot">Horários de Brasília. Sem IP nem cookie de visitante: veja a <a href="/privacidade/" target="_blank" rel="noopener">política de privacidade</a>.</p>
</main>
<?php
page_foot();

// ---------------------------------------------------------------------------
function page_head(string $title): void { ?>
<!doctype html>
<html lang="pt-BR">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow">
<title><?= h($title) ?> · Painel ConsultCIBR</title>
<link rel="icon" href="/icon.svg" type="image/svg+xml">
<script src="/tema.js"></script>
<style>
/* Cores da identidade (Arbeltec): azul #2563EB e marinho #0B1220. Tema: o mesmo escolhido no site (/tema.js). */
:root { --bg:#f5f7fb; --surface:#fff; --text:#0b1220; --muted:#55627a; --border:#dde4ee; --brand:#2563eb; --brand-soft:#c7d7fb; --accent:#2563eb; --ok:#15803d; --ok-soft:#e6f4ea; --warn:#b45309; --bad:#b91c1c; --r:12px; color-scheme:light; }
@media (prefers-color-scheme: dark) { :root:not([data-theme="light"]) { --bg:#0b1220; --surface:#111a2c; --text:#e8eef8; --muted:#a0aec4; --border:#23314a; --brand:#6f9bff; --brand-soft:#1d2d55; --accent:#6f9bff; --ok:#4ade80; --ok-soft:#0f2a1b; --warn:#f5a524; --bad:#f87171; color-scheme:dark; } }
:root[data-theme="dark"] { --bg:#0b1220; --surface:#111a2c; --text:#e8eef8; --muted:#a0aec4; --border:#23314a; --brand:#6f9bff; --brand-soft:#1d2d55; --accent:#6f9bff; --ok:#4ade80; --ok-soft:#0f2a1b; --warn:#f5a524; --bad:#f87171; color-scheme:dark; }
* { box-sizing:border-box; }
body { margin:0; background:var(--bg); color:var(--text); font:15px/1.5 Inter,system-ui,-apple-system,"Segoe UI",Roboto,Arial,sans-serif; }
a { color:var(--brand); }
code { font-family:ui-monospace,Consolas,monospace; }
.wrap { max-width:1120px; margin:0 auto; padding:0 16px; }
.row { display:flex; align-items:center; justify-content:space-between; gap:12px; flex-wrap:wrap; }
.brand { font-weight:800; color:var(--text); text-decoration:none; }
.brand span { color:var(--accent); }
.brand small { font-weight:500; color:var(--muted); margin-left:6px; }
.bar { background:var(--surface); border-bottom:1px solid var(--border); }
.bar .row { min-height:56px; padding-top:8px; padding-bottom:8px; }
.bar nav { display:flex; gap:4px; flex-wrap:wrap; }
.bar nav a { color:var(--muted); text-decoration:none; padding:6px 10px; border-radius:8px; }
.bar nav a:hover, .bar nav a[aria-current] { color:var(--text); background:var(--bg); }
main.wrap { padding-top:24px; padding-bottom:40px; }
.head { margin-bottom:16px; }
h1 { font-size:1.5rem; margin:0; letter-spacing:-0.01em; }
h2 { font-size:1rem; margin:0; }
.seg { display:flex; background:var(--surface); border:1px solid var(--border); border-radius:10px; padding:3px; }
.seg a { padding:5px 10px; border-radius:7px; text-decoration:none; color:var(--muted); font-size:0.9rem; }
.seg a[aria-current] { background:var(--brand); color:var(--surface); }
.card { background:var(--surface); border:1px solid var(--border); border-radius:var(--r); padding:16px; margin-bottom:16px; }
.kpis { display:grid; grid-template-columns:repeat(auto-fill,minmax(170px,1fr)); gap:12px; margin-bottom:16px; }
.kpis .card { margin:0; }
.kpi span { display:block; color:var(--muted); font-size:0.85rem; }
.kpi strong { display:block; font-size:1.8rem; line-height:1.2; margin:4px 0; font-variant-numeric:tabular-nums; }
.kpi small { color:var(--muted); font-size:0.8rem; }
.kpi.good { border-color:var(--ok); } .kpi.good strong { color:var(--ok); }
.kpi.warn strong { color:var(--warn); }
.legend { color:var(--muted); font-size:0.82rem; margin:6px 0 10px; }
.sw { display:inline-block; width:10px; height:10px; border-radius:3px; vertical-align:-1px; margin:0 4px 0 10px; }
.sw.pv, .chart .pv { fill:var(--brand-soft); background:var(--brand-soft); }
.sw.v, .chart .v { fill:var(--brand); background:var(--brand); }
.sw.pv { margin-left:0; }
.chart { width:100%; height:180px; display:block; }
.axis { display:flex; justify-content:space-between; color:var(--muted); font-size:0.78rem; margin-top:6px; }
.grid2 { display:grid; grid-template-columns:repeat(auto-fit,minmax(320px,1fr)); gap:0 16px; }
.hint { color:var(--muted); font-size:0.85rem; margin:4px 0 10px; }
.empty { color:var(--muted); margin:12px 0 4px; }
.csv { font-size:0.82rem; color:var(--muted); border:1px solid var(--border); border-radius:6px; padding:2px 8px; text-decoration:none; }
.csv:hover { color:var(--text); }
table { width:100%; border-collapse:collapse; margin-top:8px; }
th, td { text-align:left; padding:7px 4px; border-bottom:1px solid var(--border); font-size:0.9rem; vertical-align:middle; }
th { color:var(--muted); font-weight:600; font-size:0.78rem; text-transform:uppercase; letter-spacing:0.04em; }
tbody tr:last-child td { border-bottom:0; }
td { position:relative; word-break:break-word; }
.num { text-align:right; font-variant-numeric:tabular-nums; width:80px; }
.bar-in { position:absolute; left:0; top:4px; bottom:4px; background:var(--brand); opacity:0.1; border-radius:6px; pointer-events:none; } /* barra de proporção atrás do texto */
.tag { font-size:0.75rem; font-weight:600; color:var(--muted); border:1px solid var(--border); border-radius:99px; padding:0 6px; }
.scroll { overflow-x:auto; }
.small { font-size:0.85rem; } .muted { color:var(--muted); }
.acoes { white-space:nowrap; } .acoes form { display:inline; }
button.mini { padding:5px 10px; font-size:0.85rem; }
button:disabled { opacity:0.5; cursor:not-allowed; }
.ajustes { display:flex; flex-wrap:wrap; gap:10px 18px; align-items:center; }
.ajustes label { display:flex; gap:6px; align-items:center; font-size:0.9rem; }
.ajustes input[type=number] { width:64px; }
input[type=number], select { font:inherit; padding:7px 9px; border:1px solid var(--border); border-radius:8px; background:var(--surface); color:var(--text); }
input[type=password], input[type=search] { font:inherit; padding:9px 11px; border:1px solid var(--border); border-radius:8px; background:var(--surface); color:var(--text); }
button { font:inherit; font-weight:600; padding:9px 14px; border:0; border-radius:8px; background:var(--brand); color:var(--surface); cursor:pointer; }
button.danger { background:transparent; color:var(--bad); border:1px solid var(--border); padding:5px 10px; font-size:0.85rem; }
button.danger:hover { border-color:var(--bad); }
.search { display:flex; gap:8px; flex:1; min-width:240px; }
.search input { flex:1; }
.csvs { display:flex; gap:6px; }
.check { display:flex; gap:8px; align-items:center; }
.ok { background:var(--ok-soft); color:var(--ok); padding:10px 14px; border-radius:10px; }
.err { color:var(--bad); margin:0 0 12px; }
.foot { color:var(--muted); font-size:0.8rem; text-align:center; margin-top:24px; }
.login { min-height:100vh; display:grid; place-items:center; padding:16px; }
.login .card { width:100%; max-width:360px; padding:28px; }
.login h1 { margin:6px 0 18px; }
.login label { display:grid; gap:6px; font-weight:600; font-size:0.9rem; margin-bottom:16px; }
.login button { width:100%; padding:11px; }
.login .hint { margin:0 0 14px; } .login .small { font-size:0.82rem; margin-top:-6px; }
.login .check { display:flex; gap:8px; align-items:center; font-weight:400; margin:4px 0 8px; } .login .check input { width:18px; height:18px; }
.login input.code { font:600 1.4rem/1.2 ui-monospace,Consolas,monospace; letter-spacing:0.3em; text-align:center; }
.login input[type=email], .login input[type=text] { font:inherit; padding:9px 11px; border:1px solid var(--border); border-radius:8px; background:var(--surface); color:var(--text); }
.login .alt { text-align:center; margin:14px 0 0; font-size:0.9rem; color:var(--muted); }
.login button.link { width:auto; padding:0; background:none; color:var(--brand); font-weight:400; text-decoration:underline; }
.login .linkbtn { display:block; text-align:center; padding:11px; border-radius:8px; background:var(--brand); color:var(--surface); font-weight:600; text-decoration:none; }
.login .ok { margin:0 0 14px; }
.invite { display:flex; flex-wrap:wrap; gap:10px 14px; align-items:flex-end; }
.invite label { display:grid; gap:4px; font-size:0.88rem; font-weight:600; }
.invite .grow { flex:1; min-width:220px; }
.qr { margin:12px 0; width:max-content; padding:8px; background:#fff; border-radius:8px; } .qr svg { display:block; width:200px; height:200px; }
.steps > li { margin-bottom:14px; } code.key { font-size:1.05rem; letter-spacing:0.06em; user-select:all; }
.rec-acoes { display:flex; flex-wrap:wrap; gap:8px; align-items:center; margin:4px 0 16px; }
@media print { nav, header, footer, .noprint, .top { display:none !important; } body { background:#fff; color:#000; } .card { border:0; box-shadow:none; } }
ol.rec { display:grid; grid-template-columns:repeat(2, max-content); gap:6px 28px; font-size:1.05rem; }
.btnlink { display:inline-block; padding:9px 16px; border-radius:8px; background:var(--brand); color:var(--surface); font-weight:600; text-decoration:none; }
button.link { background:none; border:0; padding:0; color:var(--brand); text-decoration:underline; cursor:pointer; font:inherit; }
.code-in { width:9ch; letter-spacing:0.2em; font-family:ui-monospace,Consolas,monospace !important; }
.invite input { font:inherit; font-weight:400; padding:9px 11px; border:1px solid var(--border); border-radius:8px; background:var(--surface); color:var(--text); }
/* Reportes e guia de IA. Dentro do card (raio 12, padding 16) os blocos usam raio 6. */
.count { display:inline-block; min-width:20px; padding:0 6px; margin-left:4px; border-radius:99px; background:var(--accent); color:var(--surface); font-size:0.75rem; font-weight:700; text-align:center; font-variant-numeric:tabular-nums; }
.rps { display:grid; gap:10px; margin-top:8px; }
.rp { border:1px solid var(--border); border-radius:6px; padding:12px; }
.rp.is-new { border-color:var(--accent); background:color-mix(in srgb, var(--accent) 5%, var(--surface)); }
.rp-meta { display:flex; flex-wrap:wrap; gap:6px 10px; align-items:center; }
.rp-msg { margin:8px 0; white-space:normal; max-width:75ch; }
.rp p.small { margin:4px 0 8px; }
.rp-print img { display:block; max-width:min(100%, 420px); max-height:260px; border:1px solid var(--border); border-radius:4px; }
.rp-form { display:flex; flex-wrap:wrap; gap:8px 12px; align-items:center; margin-top:10px; }
.rp-form label { display:flex; gap:6px; align-items:center; font-size:0.88rem; }
.rp-form .grow { flex:1; min-width:200px; }
.rp-form .grow input { flex:1; min-width:0; }
input[type=text] { font:inherit; padding:7px 9px; border:1px solid var(--border); border-radius:8px; background:var(--surface); color:var(--text); }
.guide .card p, .guide .card li { max-width:75ch; }
.kv th { width:190px; text-transform:none; letter-spacing:0; font-size:0.88rem; color:var(--text); vertical-align:top; }
.kv td { vertical-align:top; }
.steps { padding-left:20px; margin:8px 0 0; display:grid; gap:8px; }
.guide td.num { white-space:nowrap; width:auto; }
:focus-visible { outline:2px solid var(--brand); outline-offset:2px; }
@media (max-width:640px) {
  .kv tr { display:grid; padding:8px 0; border-bottom:1px solid var(--border); } .kv th, .kv td { border:0; padding:2px 0; width:auto; }
  .bar nav a { padding:8px 10px; }
  .head { align-items:flex-start; flex-direction:column; }
  .seg { width:100%; } .seg a { flex:1; text-align:center; padding:6px 4px; }
  .kpis { grid-template-columns:1fr 1fr; }
  .kpi strong { font-size:1.4rem; }
  .scroll thead { display:none; }
  .scroll tr { display:grid; grid-template-columns:1fr auto; gap:2px 8px; padding:10px 0; border-bottom:1px solid var(--border); }
  .scroll td { border:0; padding:0; }
  .scroll td[data-l="E-mail"] { grid-column:1 / -1; font-weight:600; }
  .scroll td[data-l="Origem"] { display:none; }
}
</style>
</head>
<body>
<?php }

function page_foot(): void { ?>
</body>
</html>
<?php }
