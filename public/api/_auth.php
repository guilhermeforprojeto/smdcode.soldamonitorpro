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

/** Senha certa: cria o desafio, manda o código por e-mail e guarda o cookie do desafio. */
function auth_iniciar_desafio(array $u): bool {
    $pdo = auth_db();
    // No máximo 5 códigos por usuário a cada 15 min.
    $st = $pdo->prepare('SELECT COUNT(*) FROM admin_desafio WHERE usuario_id = ? AND criado_em >= ?');
    $st->execute([$u['id'], gmdate('Y-m-d\TH:i:s\Z', time() - 900)]);
    if ((int)$st->fetchColumn() >= 5) return false;
    $tok = auth_aleatorio();
    $codigo = str_pad((string)random_int(0, 999999), 6, '0', STR_PAD_LEFT);
    // Os desafios antigos continuam até expirar (contam no limite), mas só o cookie novo vale neste navegador.
    $pdo->prepare('INSERT INTO admin_desafio (usuario_id, hash, codigo_hash, expira, criado_em) VALUES (?,?,?,?,?)')
        ->execute([$u['id'], auth_hash($tok), auth_hash($tok . $codigo), time() + AUTH_CODIGO_VALIDADE, now()]);
    auth_cookie('smdadm_2fa', $tok, time() + AUTH_CODIGO_VALIDADE);
    $primeiro = explode(' ', trim((string)$u['nome']))[0];
    enviar_email((string)$u['email'], "Seu código de acesso: $codigo",
        "Olá, $primeiro.\n\nSeu código para entrar no painel do Código SMD BR é: $codigo\n\nEle vale por 10 minutos. Se não foi você, ignore este e-mail e troque sua senha.",
        email_html('Seu código de acesso', ["Olá, $primeiro. Use este código para entrar no painel do Código SMD BR. Ele vale por 10 minutos.", 'Se não foi você, ignore este e-mail e troque sua senha.'], null, null, $codigo));
    return true;
}

/** Desafio pendente deste navegador (usuário + validade) ou null. */
function auth_desafio(): ?array {
    $c = (string)($_COOKIE['smdadm_2fa'] ?? '');
    if (strlen($c) !== 64) return null;
    $st = auth_db()->prepare('SELECT d.*, u.email, u.nome FROM admin_desafio d JOIN admin_usuario u ON u.id = d.usuario_id WHERE d.hash = ? AND d.expira > ? AND u.ativo = 1');
    $st->execute([auth_hash($c), time()]);
    $d = $st->fetch(PDO::FETCH_ASSOC);
    return $d ? $d + ['cookie' => $c] : null;
}

/** Confere o código. true = certo (desafio apagado); string = mensagem de erro. */
function auth_conferir_codigo(array $d, string $codigo): bool|string {
    $pdo = auth_db();
    $codigo = preg_replace('/\D/', '', $codigo) ?? '';
    if ((int)$d['tentativas'] >= AUTH_CODIGO_TENTATIVAS) return 'Muitas tentativas. Entre de novo para receber outro código.';
    if (strlen($codigo) === 6 && hash_equals((string)$d['codigo_hash'], auth_hash($d['cookie'] . $codigo))) {
        $pdo->prepare('DELETE FROM admin_desafio WHERE id = ?')->execute([$d['id']]);
        auth_cookie('smdadm_2fa', '', time() - 3600);
        return true;
    }
    $pdo->prepare('UPDATE admin_desafio SET tentativas = tentativas + 1 WHERE id = ?')->execute([$d['id']]);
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
        return enviar_email((string)$u['email'], 'Convite para o painel do Código SMD BR',
            "Olá, $primeiro.\n\nVocê foi convidado para o painel de gestão do Código SMD BR.\nCrie sua senha por este link (vale por 7 dias):\n$link\n\nDepois, para entrar, use seu e-mail, a senha e um código que chega por e-mail.",
            email_html('Você foi convidado para o painel', [
                "Olá, $primeiro. Você foi convidado para o painel de gestão do Código SMD BR, onde ficam as visitas, as buscas, os reportes dos visitantes e o conteúdo.",
                'Crie sua senha pelo botão abaixo. O link vale por 7 dias e só pode ser usado uma vez.',
                'Para entrar depois: seu e-mail, a senha e um código de 6 dígitos que chega por e-mail.',
            ], 'Criar minha senha', $link));
    }
    return enviar_email((string)$u['email'], 'Redefinir sua senha do painel',
        "Olá, $primeiro.\n\nRecebemos um pedido para redefinir sua senha do painel do Código SMD BR.\nUse este link (vale por 1 hora):\n$link\n\nSe não foi você, ignore este e-mail: sua senha continua a mesma.",
        email_html('Redefinir sua senha', [
            "Olá, $primeiro. Recebemos um pedido para redefinir sua senha do painel do Código SMD BR.",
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
function auth_definir_senha(array $t, string $senha): void {
    $pdo = auth_db();
    $pdo->prepare('UPDATE admin_usuario SET senha_hash = ? WHERE id = ?')->execute([password_hash($senha, PASSWORD_DEFAULT), $t['usuario_id']]);
    $pdo->prepare('UPDATE admin_token SET usado_em = ? WHERE id = ?')->execute([now(), $t['id']]);
    $pdo->prepare('DELETE FROM admin_sessao WHERE usuario_id = ?')->execute([$t['usuario_id']]);
    $pdo->prepare('DELETE FROM admin_dispositivo WHERE usuario_id = ?')->execute([$t['usuario_id']]);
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
    if (stripos($senha, explode('@', $email)[0]) !== false) return 'Não use o seu e-mail na senha.';
    return null;
}
