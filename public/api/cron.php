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
// Quem pediu aviso por e-mail está esperando: esses códigos furam a janela de horário e o espaçamento (não os tetos de gasto
// nem a automação ligada), até 20 páginas extras por dia.
if (!$rodar && preg_match('/^(fora da janela|meta do dia|aguardando)/', $motivo)) {
    $p = ct_proxima_pauta();
    $hoje = gmdate('Y-m-d\TH:i:s\Z', strtotime(gmdate('Y-m-d', time() - 3 * 3600) . ' 00:00:00 UTC') + 3 * 3600);
    $st = db()->prepare("SELECT COUNT(*) FROM execucao WHERE etapa = 'gerar' AND created_at >= ?");
    $st->execute([$hoje]);
    if ($p && $p['origem'] === 'aviso' && (int)$st->fetchColumn() < (int)$a['por_dia'] + 20) { $rodar = true; $motivo = 'pedido de aviso por e-mail'; }
}
echo "fila: +$novas · $motivo\n";
if (!$rodar) exit;

$pauta = ct_proxima_pauta();
if ($a['gerar_agora'] === '1') ct_ajustar(['gerar_agora' => '0']);
if (!$pauta) { echo "fila vazia\n"; exit; }
echo ct_processar($pauta, $a), "\n";
