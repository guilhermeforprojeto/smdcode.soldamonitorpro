<?php
// Painel de gestão do Código SMD BR: números do site (visitas, buscas, cliques, lista Pro)
// e gestão da lista de espera (LGPD). Login por senha (hash em api/config.php, fora do git).
declare(strict_types=1);
require __DIR__ . '/../api/_db.php';

header('X-Robots-Tag: noindex, nofollow');
header('Cache-Control: no-store');
header("Content-Security-Policy: default-src 'self'; style-src 'self' 'unsafe-inline'; script-src 'self' 'unsafe-inline'; img-src 'self' data:; frame-ancestors 'none'; form-action 'self'");
header('X-Frame-Options: DENY');

session_name('smdadm');
session_set_cookie_params(['lifetime' => 0, 'path' => '/admin/', 'secure' => ($_SERVER['HTTPS'] ?? '') !== '' || ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https', 'httponly' => true, 'samesite' => 'Strict']);
session_start();

const IDLE = 8 * 3600;
const TZ = '-3 hours'; // Brasília (sem horário de verão)

function h(mixed $v): string { return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8'); }
function n(mixed $v): string { return number_format((float)$v, 0, ',', '.'); }
function pct(float $a, float $b): string { return $b > 0 ? number_format(100 * $a / $b, 1, ',', '.') . '%' : '—'; }
function csrf(): string { return $_SESSION['csrf'] ??= bin2hex(random_bytes(16)); }
function check_csrf(): void {
    if (!hash_equals($_SESSION['csrf'] ?? '', (string)($_POST['csrf'] ?? ''))) { http_response_code(400); exit('Sessão expirada. Recarregue a página.'); }
}
function go(string $to): never { header('Location: ' . $to, true, 303); exit; }

// ---- Login (limite global de tentativas: 5 erros em 15 min bloqueiam por 15 min; sem guardar IP) ----
$hash = $CONFIG['admin_password_hash'] ?? '';
$logged = !empty($_SESSION['ok']) && (time() - ($_SESSION['seen'] ?? 0)) < IDLE;

if (($_GET['v'] ?? '') === 'sair') { $_SESSION = []; session_destroy(); go('/admin/'); }

if (!$logged) {
    $erro = '';
    if ($hash === '') $erro = 'Painel não configurado: defina admin_password_hash em api/config.php (ver docs/PAINEL.md).';
    elseif (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
        $pdo = db();
        $pdo->exec('CREATE TABLE IF NOT EXISTS admin_fail (id INTEGER PRIMARY KEY, created_at TEXT NOT NULL)');
        $since = gmdate('Y-m-d\TH:i:s\Z', time() - 900);
        $fails = (int)$pdo->query("SELECT COUNT(*) FROM admin_fail WHERE created_at >= '$since'")->fetchColumn();
        if ($fails >= 5) $erro = 'Muitas tentativas. Aguarde 15 minutos.';
        elseif (password_verify((string)($_POST['senha'] ?? ''), $hash)) {
            session_regenerate_id(true);
            $_SESSION = ['ok' => true, 'seen' => time()];
            $pdo->exec('DELETE FROM admin_fail');
            go('/admin/');
        } else {
            $pdo->prepare('INSERT INTO admin_fail (created_at) VALUES (?)')->execute([now()]);
            usleep(600000);
            $erro = 'Senha incorreta.';
        }
    }
    page_head('Entrar');
    ?>
    <main class="login">
      <form method="post" class="card">
        <div class="brand">Código <span>SMD</span> BR</div>
        <h1>Painel</h1>
        <?php if ($erro): ?><p class="err"><?= h($erro) ?></p><?php endif; ?>
        <input type="text" name="usuario" value="admin" autocomplete="username" hidden aria-hidden="true">
        <label>Senha<input type="password" name="senha" autocomplete="current-password" required autofocus></label>
        <button type="submit">Entrar</button>
      </form>
    </main>
    <?php
    page_foot();
    exit;
}
$_SESSION['seen'] = time();
$pdo = db();

// ---- Período ----
$days = in_array((int)($_GET['d'] ?? 30), [7, 30, 90, 365], true) ? (int)($_GET['d'] ?? 30) : 30;
$since = gmdate('Y-m-d\TH:i:s\Z', time() - $days * 86400);
$view = in_array($_GET['v'] ?? '', ['painel', 'espera', 'ia', 'conteudo'], true) ? $_GET['v'] : 'painel';

// ---- Exportar CSV ----
$exports = [
    'visitas' => "SELECT date(created_at, '" . TZ . "') AS dia, SUM(new_visit) AS visitas, COUNT(*) AS paginas_vistas, SUM(new_visit = 1 AND device = 'celular') AS visitas_celular FROM pageview WHERE created_at >= :s GROUP BY dia ORDER BY dia",
    'paginas' => 'SELECT path AS pagina, COUNT(*) AS vistas, SUM(new_visit) AS entradas FROM pageview WHERE created_at >= :s GROUP BY path ORDER BY vistas DESC',
    'origens' => "SELECT COALESCE(utm, ref, '(direto)') AS origem, COUNT(*) AS visitas FROM pageview WHERE new_visit = 1 AND created_at >= :s GROUP BY origem ORDER BY visitas DESC",
    'buscas'  => 'SELECT query_norm AS codigo, COUNT(*) AS buscas, SUM(results_count = 0) AS sem_resultado, MAX(created_at) AS ultima FROM search_log WHERE created_at >= :s GROUP BY query_norm ORDER BY sem_resultado DESC, buscas DESC',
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
            'por_dia' => (string)max(1, min(24, (int)($_POST['por_dia'] ?? 3))),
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

page_head(['espera' => 'Lista de espera', 'ia' => 'Identificações', 'conteudo' => 'Conteúdo'][$view] ?? 'Visão geral');
?>
<header class="bar">
  <div class="wrap row">
    <a class="brand" href="/admin/">Código <span>SMD</span> BR <small>painel</small></a>
    <nav>
      <a href="/admin/?d=<?= $days ?>" <?= $view === 'painel' ? 'aria-current="page"' : '' ?>>Visão geral</a>
      <a href="/admin/?v=ia&d=<?= $days ?>" <?= $view === 'ia' ? 'aria-current="page"' : '' ?>>Identificações</a>
      <a href="/admin/?v=conteudo&d=<?= $days ?>" <?= $view === 'conteudo' ? 'aria-current="page"' : '' ?>>Conteúdo</a>
      <a href="/admin/?v=espera&d=<?= $days ?>" <?= $view === 'espera' ? 'aria-current="page"' : '' ?>>Lista de espera</a>
      <a href="/" target="_blank" rel="noopener">Ver site</a>
      <a href="/admin/?v=sair">Sair</a>
    </nav>
  </div>
</header>
<main class="wrap">
  <div class="row head">
    <h1><?= ['espera' => 'Lista de espera do Pro', 'ia' => 'Identificações por IA', 'conteudo' => 'Conteúdo automático'][$view] ?? 'Visão geral' ?></h1>
    <div class="seg" role="group" aria-label="Período">
      <?php foreach ([7 => '7 dias', 30 => '30 dias', 90 => '90 dias', 365 => '12 meses'] as $k => $l): ?>
        <a href="/admin/?v=<?= $view ?>&d=<?= $k ?>" <?= $k === $days ? 'aria-current="true"' : '' ?>><?= $l ?></a>
      <?php endforeach; ?>
    </div>
  </div>
  <?php if ($msg): ?><p class="ok"><?= h($msg) ?></p><?php endif; ?>

<?php if ($view === 'painel'):
    $v = one($pdo, "SELECT COALESCE(SUM(new_visit),0) AS visitas, COUNT(*) AS pv, COALESCE(SUM(new_visit = 1 AND device = 'celular'),0) AS cel FROM pageview WHERE created_at >= :s", $s);
    $b = one($pdo, 'SELECT COUNT(*) AS total, COALESCE(SUM(results_count = 0),0) AS zero FROM search_log WHERE created_at >= :s', $s);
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
        ['Buscas sem resultado', 'Fila de curadoria: códigos que faltam na base.', 'buscas',
            q($pdo, 'SELECT query_norm AS a, COUNT(*) AS b FROM search_log WHERE results_count = 0 AND created_at >= :s GROUP BY query_norm ORDER BY b DESC LIMIT 12', $s), ['Código', 'Buscas'], true],
        ['Mais buscados', '', 'buscas',
            q($pdo, 'SELECT query_norm AS a, COUNT(*) AS b FROM search_log WHERE created_at >= :s GROUP BY query_norm ORDER BY b DESC LIMIT 12', $s), ['Código', 'Buscas'], true],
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
  <?php if (!$ativa): ?><p class="err card">A identificação por IA está <b>desativada</b>: falta a chave da API (<code>npm run ia:chave</code>) ou o SDK PHP no deploy (<code>server/vendor</code>). Ver docs/IA.md.</p><?php endif; ?>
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
  <?php if (!ct_ia_pronta()): ?><p class="err card">A criação automática está pronta, mas <b>espera a chave da IA</b> (<code>npm run ativar</code>). Assim que a chave for gravada, ela começa sozinha.</p><?php endif; ?>
  <?php if (!$cronOk): ?><p class="err card">O agendador do servidor ainda não rodou<?= $cronUlt ? ' desde ' . h($fmtData($aj['cron_ultimo'])) : '' ?>. Ele é instalado por <code>npm run cron:instalar</code> (roda a cada 5 minutos). Enquanto isso, use "Criar a próxima agora".</p><?php endif; ?>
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
      <label>Páginas por dia <input type="number" name="por_dia" min="1" max="24" value="<?= (int)$aj['por_dia'] ?>"></label>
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
<title><?= h($title) ?> · Painel Código SMD BR</title>
<link rel="icon" href="/icon.svg" type="image/svg+xml">
<style>
:root { --bg:#f6f7f9; --surface:#fff; --text:#16202e; --muted:#5a6677; --border:#dde2e9; --brand:#1f3a68; --brand-soft:#c9d6ec; --accent:#c76a00; --ok:#16794a; --ok-soft:#e5f4ec; --warn:#a15c00; --bad:#b42318; --r:12px; color-scheme:light; }
@media (prefers-color-scheme: dark) { :root { --bg:#0f141b; --surface:#161d27; --text:#e6ebf2; --muted:#9aa6b6; --border:#2a3442; --brand:#8fb3ef; --brand-soft:#2c3c57; --accent:#f0a040; --ok:#4cc38a; --ok-soft:#12291e; --warn:#f0a040; --bad:#f0786b; color-scheme:dark; } }
* { box-sizing:border-box; }
body { margin:0; background:var(--bg); color:var(--text); font:15px/1.5 system-ui,-apple-system,"Segoe UI",Roboto,Arial,sans-serif; }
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
@media (max-width:640px) {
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
