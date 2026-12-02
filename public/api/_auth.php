<?php
// Autenticação do painel (/admin/): usuários convidados por e-mail, senha própria, código de 6 dígitos
// por e-mail a cada login e "confiar neste computador" por 14 dias. Ver docs/PAINEL.md.
// Tokens e códigos ficam só como hash (sha256) no SQLite; os cookies levam o valor aleatório.
declare(strict_types=1);

if (basename($_SERVER['SCRIPT_FILENAME'] ?? '') === '_auth.php') { http_response_code(404); exit; }
require_once __DIR__ . '/_db.php';
require_once __DIR__ . '/_mail.php';

const AUTH_SESSAO_CURTA = 12 * 3600;        // sem "confiar": expira em 12 h (menos de 24 h)
const AUTH_CONFIAVEL = 14 * 86400;          // "confiar neste computador": 14 dias sem pedir código
const AUTH_CODIGO_VALIDADE = 10 * 60;       // código por e-mail vale 10 min
const AUTH_CODIGO_TENTATIVAS = 5;
const AUTH_CONVITE_VALIDADE = 7 * 86400;    // link de convite: 7 dias
const AUTH_SENHA_VALIDADE = 3600;           // link de "esqueci a senha": 1 h
const AUTH_SENHA_MIN = 10;

function auth_db(): PDO {
    static $pdo = null;
    if ($pdo) return $pdo;
    $pdo = db();
    $pdo->exec('CREATE TABLE IF NOT EXISTS admin_usuario (
        id INTEGER PRIMARY KEY, email TEXT UNIQUE NOT NULL, nome TEXT NOT NULL, senha_hash TEXT,
        ativo INTEGER NOT NULL DEFAULT 1, criado_em TEXT NOT NULL, ultimo_login TEXT)');
    $pdo->exec('CREATE TABLE IF NOT EXISTS admin_token (
        id INTEGER PRIMARY KEY, usuario_id INTEGER NOT NULL, tipo TEXT NOT NULL, hash TEXT UNIQUE NOT NULL,
        expira INTEGER NOT NULL, usado_em TEXT, criado_em TEXT NOT NULL)');
    $pdo->exec('CREATE TABLE IF NOT EXISTS admin_desafio (
        id INTEGER PRIMARY KEY, usuario_id INTEGER NOT NULL, hash TEXT UNIQUE NOT NULL, codigo_hash TEXT NOT NULL,
        expira INTEGER NOT NULL, tentativas INTEGER NOT NULL DEFAULT 0, criado_em TEXT NOT NULL)');
    $pdo->exec('CREATE TABLE IF NOT EXISTS admin_sessao (
        id INTEGER PRIMARY KEY, usuario_id INTEGER NOT NULL, hash TEXT UNIQUE NOT NULL, csrf TEXT NOT NULL,
        expira INTEGER NOT NULL, confiavel INTEGER NOT NULL DEFAULT 0, criado_em TEXT NOT NULL)');
    $pdo->exec('CREATE TABLE IF NOT EXISTS admin_dispositivo (
        id INTEGER PRIMARY KEY, usuario_id INTEGER NOT NULL, hash TEXT UNIQUE NOT NULL, expira INTEGER NOT NULL, criado_em TEXT NOT NULL)');
    $pdo->exec('CREATE TABLE IF NOT EXISTS admin_fail (id INTEGER PRIMARY KEY, created_at TEXT NOT NULL)');
    // App autenticador (Google Authenticator etc.): segredo TOTP por usuário e códigos de recuperação (só hash).
    $pdo->exec('CREATE TABLE IF NOT EXISTS admin_recuperacao (id INTEGER PRIMARY KEY, usuario_id INTEGER NOT NULL, hash TEXT NOT NULL, usado_em TEXT)');
    $cols = array_column($pdo->query('PRAGMA table_info(admin_usuario)')->fetchAll(PDO::FETCH_ASSOC), 'name');
    if (!in_array('totp_secret', $cols, true)) {
        $pdo->exec('ALTER TABLE admin_usuario ADD COLUMN totp_secret TEXT');
        $pdo->exec('ALTER TABLE admin_usuario ADD COLUMN totp_ativo INTEGER NOT NULL DEFAULT 0');
        $pdo->exec('ALTER TABLE admin_usuario ADD COLUMN totp_passo INTEGER NOT NULL DEFAULT 0');
    }
    // Limpeza do que já expirou.
    $t = time();
    $pdo->exec("DELETE FROM admin_desafio WHERE expira < $t");
    $pdo->exec("DELETE FROM admin_sessao WHERE expira < $t");
    $pdo->exec("DELETE FROM admin_dispositivo WHERE expira < $t");
    return $pdo;
}

function auth_hash(string $v): string { return hash('sha256', $v); }
function auth_aleatorio(): string { return bin2hex(random_bytes(32)); }
function auth_https(): bool { return ($_SERVER['HTTPS'] ?? '') !== '' || ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https'; }

function auth_cookie(string $nome, string $valor, int $expira): void {
    setcookie($nome, $valor, ['expires' => $expira, 'path' => '/admin/', 'secure' => auth_https(), 'httponly' => true, 'samesite' => 'Lax']);
}

/** Há pelo menos um usuário com senha? Enquanto não houver, vale a senha única antiga do config.php. */
function auth_tem_usuarios(): bool {
    return (bool)auth_db()->query('SELECT 1 FROM admin_usuario WHERE senha_hash IS NOT NULL AND ativo = 1 LIMIT 1')->fetchColumn();
}

function auth_usuario_por_email(string $email): ?array {
    $st = auth_db()->prepare('SELECT * FROM admin_usuario WHERE email = ?');
    $st->execute([strtolower(trim($email))]);
    return $st->fetch(PDO::FETCH_ASSOC) ?: null;
}

/** Usuário logado (ou null). Também devolve o token CSRF da sessão. */
function auth_atual(): ?array {
    $c = (string)($_COOKIE['smdadm_s'] ?? '');
    if (strlen($c) !== 64) return null;
    $st = auth_db()->prepare('SELECT s.id AS sessao_id, s.csrf, s.expira, s.confiavel, u.* FROM admin_sessao s JOIN admin_usuario u ON u.id = s.usuario_id
        WHERE s.hash = ? AND s.expira > ? AND u.ativo = 1');
    $st->execute([auth_hash($c), time()]);
    return $st->fetch(PDO::FETCH_ASSOC) ?: null;
}

function auth_criar_sessao(int $usuarioId, bool $confiavel, int $expira): void {
    $tok = auth_aleatorio();
    auth_db()->prepare('INSERT INTO admin_sessao (usuario_id, hash, csrf, expira, confiavel, criado_em) VALUES (?,?,?,?,?,?)')
        ->execute([$usuarioId, auth_hash($tok), bin2hex(random_bytes(16)), $expira, $confiavel ? 1 : 0, now()]);
    // Sem "confiar": cookie de sessão do navegador (some ao fechar) e validade de 12 h no servidor.
    auth_cookie('smdadm_s', $tok, $confiavel ? $expira : 0);
    auth_db()->prepare('UPDATE admin_usuario SET ultimo_login = ? WHERE id = ?')->execute([now(), $usuarioId]);
}

function auth_sair(): void {
    $c = (string)($_COOKIE['smdadm_s'] ?? '');
    if ($c !== '') auth_db()->prepare('DELETE FROM admin_sessao WHERE hash = ?')->execute([auth_hash($c)]);
    auth_cookie('smdadm_s', '', time() - 3600);
}

/** Este navegador foi marcado como confiável por este usuário (e ainda vale)? Devolve a validade. */
function auth_dispositivo_confiavel(int $usuarioId): ?int {
    $c = (string)($_COOKIE['smdadm_d'] ?? '');
    if (strlen($c) !== 64) return null;
    $st = auth_db()->prepare('SELECT expira FROM admin_dispositivo WHERE hash = ? AND usuario_id = ? AND expira > ?');
    $st->execute([auth_hash($c), $usuarioId, time()]);
    $exp = $st->fetchColumn();
    return $exp ? (int)$exp : null;
}

function auth_confiar_dispositivo(int $usuarioId): int {
    $tok = auth_aleatorio();
    $exp = time() + AUTH_CONFIAVEL;
    auth_db()->prepare('INSERT INTO admin_dispositivo (usuario_id, hash, expira, criado_em) VALUES (?,?,?,?)')->execute([$usuarioId, auth_hash($tok), $exp, now()]);
    auth_cookie('smdadm_d', $tok, $exp);
    return $exp;
}

/** Limite global de erros (sem guardar IP): 8 erros em 15 min bloqueiam por 15 min. */
function auth_bloqueado(): bool {
    $since = gmdate('Y-m-d\TH:i:s\Z', time() - 900);
    return (int)auth_db()->query("SELECT COUNT(*) FROM admin_fail WHERE created_at >= '$since'")->fetchColumn() >= 8;
}
function auth_falhou(): void { auth_db()->prepare('INSERT INTO admin_fail (created_at) VALUES (?)')->execute([now()]); usleep(500000); }

/**
 * Senha certa: cria o desafio e guarda o cookie dele. Com o app autenticador ativo, não manda e-mail
 * (o código vem do app); $porEmail = true manda o código por e-mail (padrão, ou reserva de quem tem o app).
 */
function auth_iniciar_desafio(array $u, bool $porEmail = true): bool {
    $pdo = auth_db();
    // No máximo 5 códigos por usuário a cada 15 min.
    $st = $pdo->prepare('SELECT COUNT(*) FROM admin_desafio WHERE usuario_id = ? AND criado_em >= ?');
    $st->execute([$u['id'], gmdate('Y-m-d\TH:i:s\Z', time() - 900)]);
    if ((int)$st->fetchColumn() >= 5) return false;
    $tok = auth_aleatorio();
    $codigo = $porEmail ? str_pad((string)random_int(0, 999999), 6, '0', STR_PAD_LEFT) : bin2hex(random_bytes(16)); // sem e-mail: código inutilizável
    // Os desafios antigos continuam até expirar (contam no limite), mas só o cookie novo vale neste navegador.
    $pdo->prepare('INSERT INTO admin_desafio (usuario_id, hash, codigo_hash, expira, criado_em) VALUES (?,?,?,?,?)')
        ->execute([$u['id'], auth_hash($tok), auth_hash($tok . $codigo), time() + AUTH_CODIGO_VALIDADE, now()]);
    if (!$porEmail) {
        auth_cookie('smdadm_2fa', $tok, time() + AUTH_CODIGO_VALIDADE);
        return true;
    }
    $primeiro = explode(' ', trim((string)$u['nome']))[0];
    $enviado = enviar_email((string)$u['email'], "Seu código de acesso: $codigo",
        "Olá, $primeiro.\n\nSeu código para entrar no painel do ConsultCIBR é: $codigo\n\nEle vale por 10 minutos. Se não foi você, ignore este e-mail e troque sua senha.",
        email_html('Seu código de acesso', ["Olá, $primeiro. Use este código para entrar no painel do ConsultCIBR. Ele vale por 10 minutos.", 'Se não foi você, ignore este e-mail e troque sua senha.'], null, null, $codigo));
    if (!$enviado) {
        // Mantém a tentativa no limite de emissão, sem substituir o desafio anterior do navegador.
        $pdo->prepare('UPDATE admin_desafio SET tentativas = ? WHERE hash = ?')->execute([AUTH_CODIGO_TENTATIVAS, auth_hash($tok)]);
        return false;
    }
    auth_cookie('smdadm_2fa', $tok, time() + AUTH_CODIGO_VALIDADE);
    return true;
}

/** Desafio pendente deste navegador (usuário + validade) ou null. */
function auth_desafio(): ?array {
    $c = (string)($_COOKIE['smdadm_2fa'] ?? '');
    if (strlen($c) !== 64) return null;
    $st = auth_db()->prepare('SELECT d.*, u.email, u.nome, u.totp_secret, u.totp_ativo, u.totp_passo FROM admin_desafio d JOIN admin_usuario u ON u.id = d.usuario_id WHERE d.hash = ? AND d.expira > ? AND u.ativo = 1');
    $st->execute([auth_hash($c), time()]);
    $d = $st->fetch(PDO::FETCH_ASSOC);
    return $d ? $d + ['cookie' => $c] : null;
}

/** Confere o código (do app, do e-mail ou de recuperação). true = certo (desafio apagado); string = erro. */
function auth_conferir_codigo(array $d, string $codigo): bool|string {
    $pdo = auth_db();
    $bruto = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $codigo) ?? '');
    $codigo = preg_replace('/\D/', '', $codigo) ?? '';
    $attempt = $pdo->prepare('UPDATE admin_desafio SET tentativas = tentativas + 1 WHERE id = ? AND hash = ? AND expira > ? AND tentativas < ?');
    $attempt->execute([$d['id'], auth_hash($d['cookie']), time(), AUTH_CODIGO_TENTATIVAS]);
    if ($attempt->rowCount() !== 1) return 'Muitas tentativas. Entre de novo para receber outro código.';
    $ok = strlen($codigo) === 6 && hash_equals((string)$d['codigo_hash'], auth_hash($d['cookie'] . $codigo));
    if (!$ok && (int)$d['totp_ativo'] === 1 && strlen($codigo) === 6) {
        $passo = totp_conferir((string)$d['totp_secret'], $codigo, (int)$d['totp_passo']);
        if ($passo !== null) {
            $claim = $pdo->prepare('UPDATE admin_usuario SET totp_passo = ? WHERE id = ? AND ativo = 1 AND totp_ativo = 1 AND totp_secret = ? AND totp_passo < ?');
            $claim->execute([$passo, $d['usuario_id'], $d['totp_secret'], $passo]);
            $ok = $claim->rowCount() === 1;
        }
    }
    if (!$ok && (int)$d['totp_ativo'] === 1 && strlen($bruto) === 10) $ok = auth_usar_recuperacao((int)$d['usuario_id'], $bruto);
    if ($ok) {
        $claim = $pdo->prepare('DELETE FROM admin_desafio WHERE id = ? AND hash = ? AND expira > ?');
        $claim->execute([$d['id'], auth_hash($d['cookie']), time()]);
        if ($claim->rowCount() !== 1) return 'Este código expirou. Entre novamente.';
        auth_cookie('smdadm_2fa', '', time() - 3600);
        return true;
    }
    $resta = AUTH_CODIGO_TENTATIVAS - (int)$d['tentativas'] - 1;
    return $resta > 0 ? "Código incorreto. Restam $resta tentativas." : 'Muitas tentativas. Entre de novo para receber outro código.';
}

/** Cria um link de convite ou de nova senha e manda por e-mail. */
function auth_enviar_link(array $u, string $tipo): bool {
    $tok = auth_aleatorio();
    $validade = $tipo === 'convite' ? AUTH_CONVITE_VALIDADE : AUTH_SENHA_VALIDADE;
    $pdo = auth_db();
    $pdo->prepare('UPDATE admin_token SET usado_em = ? WHERE usuario_id = ? AND tipo = ? AND usado_em IS NULL')->execute(['substituído', $u['id'], $tipo]);
    $pdo->prepare('INSERT INTO admin_token (usuario_id, tipo, hash, expira, criado_em) VALUES (?,?,?,?,?)')
        ->execute([$u['id'], $tipo, auth_hash($tok), time() + $validade, now()]);
    $link = site_base() . '/admin/?' . ($tipo === 'convite' ? 'convite' : 'senha') . '=' . $tok;
    $primeiro = explode(' ', trim((string)$u['nome']))[0];
    if ($tipo === 'convite') {
        return enviar_email((string)$u['email'], 'Convite para o painel do ConsultCIBR',
            "Olá, $primeiro.\n\nVocê foi convidado para o painel de gestão do ConsultCIBR.\nCrie sua senha por este link (vale por 7 dias):\n$link\n\nDepois, para entrar, use seu e-mail, a senha e um código que chega por e-mail.",
            email_html('Você foi convidado para o painel', [
                "Olá, $primeiro. Você foi convidado para o painel de gestão do ConsultCIBR, onde ficam as visitas, as buscas, os reportes dos visitantes e o conteúdo.",
                'Crie sua senha pelo botão abaixo. O link vale por 7 dias e só pode ser usado uma vez.',
                'Para entrar depois: seu e-mail, a senha e um código de 6 dígitos que chega por e-mail.',
            ], 'Criar minha senha', $link));
    }
    return enviar_email((string)$u['email'], 'Redefinir sua senha do painel',
        "Olá, $primeiro.\n\nRecebemos um pedido para redefinir sua senha do painel do ConsultCIBR.\nUse este link (vale por 1 hora):\n$link\n\nSe não foi você, ignore este e-mail: sua senha continua a mesma.",
        email_html('Redefinir sua senha', [
            "Olá, $primeiro. Recebemos um pedido para redefinir sua senha do painel do ConsultCIBR.",
            'O link vale por 1 hora e só pode ser usado uma vez. Se não foi você, ignore este e-mail: sua senha continua a mesma.',
        ], 'Criar nova senha', $link));
}

/** Token de convite/senha válido (ou null). */
function auth_token(string $tok): ?array {
    if (!preg_match('/^[a-f0-9]{64}$/', $tok)) return null;
    $st = auth_db()->prepare('SELECT t.*, u.email, u.nome FROM admin_token t JOIN admin_usuario u ON u.id = t.usuario_id
        WHERE t.hash = ? AND t.usado_em IS NULL AND t.expira > ? AND u.ativo = 1');
    $st->execute([auth_hash($tok), time()]);
    return $st->fetch(PDO::FETCH_ASSOC) ?: null;
}

/** Grava a nova senha, consome o token e encerra as sessões e aparelhos confiáveis antigos do usuário. */
function auth_definir_senha(array $t, string $senha): bool {
    $pdo = auth_db();
    $hash = password_hash($senha, PASSWORD_DEFAULT);
    $pdo->beginTransaction();
    try {
        $claim = $pdo->prepare('UPDATE admin_token SET usado_em = ? WHERE id = ? AND hash = ? AND usado_em IS NULL AND expira > ?');
        $claim->execute([now(), $t['id'], $t['hash'], time()]);
        if ($claim->rowCount() !== 1) { $pdo->rollBack(); return false; }
        $uid = $t['usuario_id'];
        $pdo->prepare('UPDATE admin_usuario SET senha_hash = ? WHERE id = ?')->execute([$hash, $uid]);
        $pdo->prepare('UPDATE admin_token SET usado_em = ? WHERE usuario_id = ? AND usado_em IS NULL')->execute([now(), $uid]);
        $pdo->prepare('DELETE FROM admin_sessao WHERE usuario_id = ?')->execute([$uid]);
        $pdo->prepare('DELETE FROM admin_dispositivo WHERE usuario_id = ?')->execute([$uid]);
        $pdo->prepare('DELETE FROM admin_desafio WHERE usuario_id = ?')->execute([$uid]);
        $pdo->commit();
        return true;
    } catch (Throwable $e) {
        $pdo->rollBack();
        throw $e;
    }
}

/** Convida (ou reconvida) um e-mail. Devolve 'ok', 'existe' (já tem senha), 'invalido' ou 'falha_email'. */
function auth_convidar(string $email, string $nome): string {
    $email = strtolower(trim($email));
    $nome = trim(mb_substr(preg_replace('/[\r\n<>]/', '', $nome) ?? '', 0, 80));
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) return 'invalido';
    if ($nome === '') $nome = explode('@', $email)[0];
    $pdo = auth_db();
    $u = auth_usuario_por_email($email);
    if ($u && $u['senha_hash']) return 'existe';
    if (!$u) {
        $pdo->prepare('INSERT INTO admin_usuario (email, nome, criado_em) VALUES (?,?,?)')->execute([$email, $nome, now()]);
        $u = auth_usuario_por_email($email);
    } else {
        $pdo->prepare('UPDATE admin_usuario SET nome = ?, ativo = 1 WHERE id = ?')->execute([$nome, $u['id']]);
        $u['nome'] = $nome;
    }
    return auth_enviar_link($u, 'convite') ? 'ok' : 'falha_email';
}

function auth_validar_senha(string $senha, string $conf, string $email): ?string {
    if (mb_strlen($senha) < AUTH_SENHA_MIN) return 'Use pelo menos ' . AUTH_SENHA_MIN . ' caracteres.';
    if ($senha !== $conf) return 'As duas senhas não são iguais.';
    $nomeEmail = explode('@', $email)[0];
    if (strlen($nomeEmail) >= 4 && stripos($senha, $nomeEmail) !== false) return 'Não use o seu e-mail na senha.';
    return null;
}

// ---------------------------------------------------------------------------------------------------
// App autenticador (TOTP, RFC 6238: 6 dígitos, 30 s, HMAC-SHA1), compatível com Google Authenticator,
// Microsoft Authenticator, Authy etc. O QR é gerado no navegador do painel; o segredo não passa por terceiros.

const TOTP_ALFABETO = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';

function totp_novo_segredo(): string {
    $s = '';
    $bits = ''; // 160 bits
    foreach (str_split(random_bytes(20)) as $c) $bits .= str_pad(decbin(ord($c)), 8, '0', STR_PAD_LEFT);
    foreach (str_split($bits, 5) as $chunk) $s .= TOTP_ALFABETO[bindec(str_pad($chunk, 5, '0'))];
    return $s;
}

function totp_base32(string $s): string {
    $bits = '';
    foreach (str_split(strtoupper(preg_replace('/[^A-Z2-7]/i', '', $s) ?? '')) as $c) $bits .= str_pad(decbin(strpos(TOTP_ALFABETO, $c)), 5, '0', STR_PAD_LEFT);
    $out = '';
    foreach (str_split($bits, 8) as $b) if (strlen($b) === 8) $out .= chr(bindec($b));
    return $out;
}

function totp_codigo(string $segredo, int $passo): string {
    $h = hash_hmac('sha1', pack('J', $passo), totp_base32($segredo), true);
    $o = ord($h[19]) & 0xf;
    $n = ((ord($h[$o]) & 0x7f) << 24) | (ord($h[$o + 1]) << 16) | (ord($h[$o + 2]) << 8) | ord($h[$o + 3]);
    return str_pad((string)($n % 1000000), 6, '0', STR_PAD_LEFT);
}

/** Código certo (tolerância de ±30 s) e ainda não usado? Devolve o passo usado (anti-reuso) ou null. */
function totp_conferir(string $segredo, string $codigo, int $ultimoPasso): ?int {
    if ($segredo === '' || !preg_match('/^\d{6}$/', $codigo)) return null;
    $agora = intdiv(time(), 30);
    foreach ([0, -1, 1] as $d) {
        $p = $agora + $d;
        if ($p > $ultimoPasso && hash_equals(totp_codigo($segredo, $p), $codigo)) return $p;
    }
    return null;
}

/** Endereço otpauth:// que o app lê no QR code. */
function totp_uri(string $email, string $segredo): string {
    $emissor = 'ConsultCIBR';
    return 'otpauth://totp/' . rawurlencode($emissor . ':' . $email) . '?secret=' . $segredo . '&issuer=' . rawurlencode($emissor) . '&algorithm=SHA1&digits=6&period=30';
}

/** Começa a configuração: guarda um segredo novo (ainda inativo) e devolve. */
function auth_totp_preparar(int $usuarioId): string {
    $s = totp_novo_segredo();
    auth_db()->prepare('UPDATE admin_usuario SET totp_secret = ?, totp_ativo = 0, totp_passo = 0 WHERE id = ?')->execute([$s, $usuarioId]);
    return $s;
}

/** Confirma com o primeiro código do app. Devolve os 8 códigos de recuperação (mostrados uma vez) ou null. */
function auth_totp_ativar(int $usuarioId, string $codigo): ?array {
    $pdo = auth_db();
    $st = $pdo->prepare('SELECT totp_secret FROM admin_usuario WHERE id = ?');
    $st->execute([$usuarioId]);
    $passo = totp_conferir((string)$st->fetchColumn(), preg_replace('/\D/', '', $codigo) ?? '', 0);
    if ($passo === null) return null;
    $pdo->prepare('UPDATE admin_usuario SET totp_ativo = 1, totp_passo = ? WHERE id = ?')->execute([$passo, $usuarioId]);
    return auth_totp_ativar_codigos($usuarioId);
}

/** Gera 8 códigos de recuperação novos (os antigos deixam de valer) e devolve para mostrar uma vez. */
function auth_totp_ativar_codigos(int $usuarioId): array {
    $pdo = auth_db();
    $pdo->prepare('DELETE FROM admin_recuperacao WHERE usuario_id = ?')->execute([$usuarioId]);
    $codigos = [];
    for ($i = 0; $i < 8; $i++) {
        $c = '';
        for ($j = 0; $j < 10; $j++) $c .= TOTP_ALFABETO[random_int(0, 31)];
        $codigos[] = substr($c, 0, 5) . '-' . substr($c, 5);
        $pdo->prepare('INSERT INTO admin_recuperacao (usuario_id, hash) VALUES (?,?)')->execute([$usuarioId, auth_hash($c)]);
    }
    return $codigos;
}

/** Código de recuperação (10 caracteres, sem o hífen): vale uma vez. */
function auth_usar_recuperacao(int $usuarioId, string $c): bool {
    $st = auth_db()->prepare('UPDATE admin_recuperacao SET usado_em = ? WHERE usuario_id = ? AND hash = ? AND usado_em IS NULL');
    $st->execute([now(), $usuarioId, auth_hash($c)]);
    return $st->rowCount() === 1;
}

/** Tira o app (perdeu o celular): volta para o código por e-mail até configurar de novo. */
function auth_totp_remover(int $usuarioId): void {
    auth_db()->prepare('UPDATE admin_usuario SET totp_secret = NULL, totp_ativo = 0, totp_passo = 0 WHERE id = ?')->execute([$usuarioId]);
    auth_db()->prepare('DELETE FROM admin_recuperacao WHERE usuario_id = ?')->execute([$usuarioId]);
}

function auth_recuperacao_restantes(int $usuarioId): int {
    $st = auth_db()->prepare('SELECT COUNT(*) FROM admin_recuperacao WHERE usuario_id = ? AND usado_em IS NULL');
    $st->execute([$usuarioId]);
    return (int)$st->fetchColumn();
}
