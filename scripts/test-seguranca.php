<?php
// php scripts/test-seguranca.php — autenticação, configuração e correio em SQLite e diretório temporários.
declare(strict_types=1);

$interna = isset($argv[1]);
$base = $interna ? $argv[1] : sys_get_temp_dir() . '/consultcibr-test-' . bin2hex(random_bytes(8));
$api = "$base/site/api";
$privada = "$base/site.private";
function verificar(bool $ok, string $msg): void {
    if (!$ok) throw new RuntimeException($msg);
}
function limpar(string $dir): void {
    foreach (new FilesystemIterator($dir, FilesystemIterator::SKIP_DOTS) as $f) {
        if ($f->isDir()) limpar($f->getPathname());
        else unlink($f->getPathname());
    }
    rmdir($dir);
}
if (!$interna) {
    mkdir($base, 0700);
    try {
        $processo = proc_open([PHP_BINARY, __FILE__, $base], [STDIN, STDOUT, STDERR], $pipes);
        if (!is_resource($processo)) throw new RuntimeException('Falha ao iniciar o teste');
        $status = proc_close($processo);
    } finally {
        limpar($base);
    }
    exit($status);
}
mkdir($api, 0700, true);
foreach (['_db.php', '_auth.php', '_mail.php'] as $file) copy(__DIR__ . '/../public/api/' . $file, "$api/$file");
file_put_contents("$api/config.php", "<?php return ['data_dir'=>__DIR__.'/legacy'];");
mkdir($privada, 0700);
file_put_contents("$privada/config.php", "<?php return ['data_dir'=>__DIR__.'/data', 'mail_log'=>__DIR__.'/mail.log'];");
require "$api/_auth.php";
$pdo = auth_db();
verificar(is_file("$privada/data/smdcode.sqlite") && !is_dir("$api/legacy"), 'Local do SQLite');
$pdo->prepare('INSERT INTO admin_usuario (email, nome, criado_em) VALUES (?,?,?)')
    ->execute(['fixture@example.test', 'Fixture', now()]);
$uid = (int)$pdo->lastInsertId();
$user = auth_usuario_por_email('fixture@example.test');
$_SERVER['HTTP_HOST'] = 'cabecalho-fixture.example.test';
$_SERVER['HTTP_X_FORWARDED_PROTO'] = 'http';
$canonico = 'https://consultcibr.arbeltec.com.br';
verificar(site_base() === $canonico, 'Origem padrão independente dos cabeçalhos');
verificar(auth_enviar_link($user, 'senha'), 'Link de senha na caixa de teste');
$CONFIG['site_url'] = 'https://homologacao.example.test:8443/';
verificar(auth_enviar_link($user, 'convite'), 'Convite de ambiente configurado');
$mensagens = file_get_contents("$privada/mail.log");
verificar(str_contains($mensagens, "$canonico/admin/?senha="), 'Origem do link de senha');
verificar(str_contains($mensagens, 'https://homologacao.example.test:8443/admin/?convite='), 'Origem do convite');
verificar(!str_contains($mensagens, $_SERVER['HTTP_HOST']), 'Cabeçalho ausente das mensagens');
foreach (['http://homologacao.example.test','https://nome@homologacao.example.test','https://homologacao.example.test/?rota=1'] as $invalida) {
    $CONFIG['site_url'] = $invalida;
    verificar(site_base() === $canonico, 'Rejeição de origem inválida');
}
$CONFIG['site_url'] = 'http://127.0.0.1:8080/';
verificar(site_base() === 'http://127.0.0.1:8080', 'Origem explícita de teste local');
unset($CONFIG['site_url']);
$cookie = auth_aleatorio();
$st = $pdo->prepare('INSERT INTO admin_desafio (usuario_id,hash,codigo_hash,expira,criado_em) VALUES (?,?,?,?,?)');
$st->execute([$uid, auth_hash($cookie), auth_hash($cookie . '123456'), time()+60, now()]);
$_COOKIE['smdadm_2fa'] = $cookie;
$desafio = auth_desafio();
verificar(auth_conferir_codigo($desafio, '123456') === true, 'Consumo do desafio');
verificar(auth_conferir_codigo($desafio, '123456') !== true, 'Desafio consumido');
$token = auth_aleatorio();
$pdo->prepare('INSERT INTO admin_token (usuario_id,tipo,hash,expira,criado_em) VALUES (?,?,?,?,?)')
    ->execute([$uid, 'senha', auth_hash($token), time()+60, now()]);
$st->execute([$uid, auth_hash($cookie), auth_hash($cookie . '123456'), time()+60, now()]);
auth_criar_sessao($uid, false, time()+60);
auth_confiar_dispositivo($uid);
$link = auth_token($token);
verificar(auth_definir_senha($link, 'senha de fixture longa'), 'Redefinição de senha');
verificar(!auth_definir_senha($link, 'outra senha de fixture'), 'Link consumido');
foreach (['admin_sessao', 'admin_dispositivo', 'admin_desafio'] as $tabela) {
    verificar((int)$pdo->query("SELECT COUNT(*) FROM $tabela")->fetchColumn() === 0, 'Revogação de ' . $tabela);
}
verificar(password_verify('senha de fixture longa', auth_usuario_por_email('fixture@example.test')['senha_hash']), 'Senha gravada');
verificar(auth_iniciar_desafio($user, true) && is_file("$privada/mail.log"), 'Transporte de teste');
$CONFIG['mail_log'] = "$privada/ausente/mail.log";
set_error_handler(static fn() => true, E_WARNING);
try {
    verificar(!auth_iniciar_desafio($user, true), 'Falha de entrega reconhecida');
} finally {
    restore_error_handler();
}
$bloqueado = $pdo->query('SELECT tentativas FROM admin_desafio ORDER BY id DESC LIMIT 1')->fetchColumn();
verificar((int)$bloqueado === AUTH_CODIGO_TENTATIVAS, 'Desafio sem entrega invalidado');
echo "OK: configuração privada, SQLite, desafio, revogação, redefinição e falha de entrega em arquivo.\n";
