<?php
// Agendador do conteúdo automático. O cron do cPanel roda a cada 5 minutos:
//   /opt/cpanel/ea-php83/root/usr/bin/php /home/USUARIO/<pasta do site>/api/cron.php
// Cada rodada: registra que rodou, alimenta a fila e, se estiver no horário, gera UMA página.
// Pela web (botão "Criar a próxima agora" do painel) só responde com o cabeçalho X-Cron-Token = admin_token; sem ele, 404.
declare(strict_types=1);

$cli = PHP_SAPI === 'cli';
require __DIR__ . '/_conteudo.php';
if (!$cli) {
    $tok = (string)($_SERVER['HTTP_X_CRON_TOKEN'] ?? '');
    if (strlen($CONFIG['admin_token'] ?? '') < 24 || !hash_equals((string)$CONFIG['admin_token'], $tok)) { http_response_code(404); exit; }
    header('Content-Type: text/plain; charset=utf-8');
}
@set_time_limit(900);
ignore_user_abort(true);

// Uma rodada por vez (a geração pode levar alguns minutos).
$dir = $CONFIG['data_dir'] ?? (__DIR__ . '/data');
if (!is_dir($dir)) mkdir($dir, 0750, true);
$lock = fopen($dir . '/cron.lock', 'c');
if (!$lock || !flock($lock, LOCK_EX | LOCK_NB)) { echo "outra rodada em andamento\n"; exit; }

$a = ct_ajustes();
ct_ajustar(['cron_ultimo' => now()]);
$novas = ct_semear() + ct_alimentar_fila();
[$rodar, $motivo] = ct_deve_rodar($a);
echo "fila: +$novas · $motivo\n";
if (!$rodar) exit;

$pauta = ct_proxima_pauta();
if ($a['gerar_agora'] === '1') ct_ajustar(['gerar_agora' => '0']);
if (!$pauta) { echo "fila vazia\n"; exit; }
echo ct_processar($pauta, $a), "\n";
