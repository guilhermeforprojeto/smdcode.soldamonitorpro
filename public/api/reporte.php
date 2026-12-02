<?php
// POST {tipo, mensagem, pagina?, tela?, aparelho?, email?, print?: base64 JPEG/PNG/WebP, autoriza_print?: bool, site?: honeypot}
// → {ok, id}. Recebe o reporte de problema do visitante e mostra no painel (/admin/?v=reportes).
// Sem IP e sem navegador. O print só é guardado com a autorização marcada e é apagado depois de 90 dias.
declare(strict_types=1);
require __DIR__ . '/_db.php';

header('X-Robots-Tag: noindex');
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') json_out(405, ['erro' => 'Use POST.']);
$raw = file_get_contents('php://input', false, null, 0, 7_000_000) ?: '';
$in = json_decode($raw, true);
if (!is_array($in)) json_out(400, ['erro' => 'Pedido inválido.']);
if (!empty($in['site'])) json_out(200, ['ok' => true]); // honeypot: robô

const REPORTE_TIPOS = ['melhoria', 'comparacao', 'informacao', 'defeito', 'identificacao', 'sugestao', 'outro'];
const REPORTE_DIAS_PRINT = 90;

$tipo = in_array($in['tipo'] ?? '', REPORTE_TIPOS, true) ? $in['tipo'] : 'outro';
$mensagem = trim(mb_substr(str_replace("\r", '', (string)($in['mensagem'] ?? '')), 0, 2000));
if (mb_strlen($mensagem) < 5) json_out(422, ['erro' => 'Conte em poucas palavras o que aconteceu.']);
$pagina = clean($in['pagina'] ?? '', 200, '/[^A-Za-z0-9_\-\/\.\?=&%]/');
$tela = clean($in['tela'] ?? '', 20, '/[^0-9x]/');
$aparelho = in_array($in['aparelho'] ?? '', ['celular', 'tablet', 'desktop'], true) ? $in['aparelho'] : null;
$email = strtolower(trim((string)($in['email'] ?? '')));
if ($email !== '' && (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 254)) json_out(422, ['erro' => 'E-mail inválido. Deixe em branco se não quiser resposta.']);

$img = null; $ext = null;
if (!empty($in['print']) && ($in['autoriza_print'] ?? false) === true) {
    $img = is_string($in['print']) ? base64_decode($in['print'], true) : false;
    if ($img === false || $img === '' || strlen($img) > 5_000_000) json_out(422, ['erro' => 'Imagem inválida ou grande demais (máx. 5 MB).']);
    $mime = (@getimagesizefromstring($img))['mime'] ?? '';
    $ext = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'][$mime] ?? null;
    if ($ext === null) json_out(422, ['erro' => 'Envie a imagem em JPG, PNG ou WebP.']);
}

try {
    $pdo = db();
    // Freio contra abuso sem guardar IP: no máximo 30 reportes por hora no site inteiro.
    $hora = gmdate('Y-m-d\TH:i:s\Z', time() - 3600);
    $base = ($CONFIG['data_dir'] ?? (__DIR__ . '/data')) . '/reportes';
    $file = $img !== null ? gmdate('Y-m') . '/' . bin2hex(random_bytes(12)) . '.' . $ext : null;
    $t = now();
    $pdo->beginTransaction();
    $inserir = $pdo->prepare("INSERT INTO reporte (created_at, tipo, mensagem, pagina, tela, aparelho, email, print_file, status, updated_at)
        SELECT ?, ?, ?, ?, ?, ?, ?, ?, 'novo', ? WHERE (SELECT COUNT(*) FROM reporte WHERE created_at >= ?) < 30");
    $inserir->execute([$t, $tipo, $mensagem, $pagina ?: null, $tela ?: null, $aparelho, $email ?: null, $file, $t, $hora]);
    if ($inserir->rowCount() !== 1) {
        $pdo->rollBack();
        json_out(429, ['erro' => 'Recebemos muitos reportes agora. Tente de novo em alguns minutos.']);
    }
    $id = (int)$pdo->lastInsertId();
    if ($file !== null) {
        $dir = dirname("$base/$file");
        if (!is_dir($dir)) mkdir($dir, 0750, true);
        if (file_put_contents("$base/$file", $img, LOCK_EX) !== strlen($img)) {
            throw new RuntimeException('Não foi possível guardar o anexo.');
        }
    }
    $pdo->commit();

    // Limpeza: prints com mais de 90 dias são apagados (o texto do reporte fica).
    $velho = gmdate('Y-m-d\TH:i:s\Z', time() - REPORTE_DIAS_PRINT * 86400);
    $st = $pdo->prepare('SELECT id, print_file FROM reporte WHERE print_file IS NOT NULL AND created_at < ? LIMIT 50');
    $st->execute([$velho]);
    foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
        if (!preg_match('#^\d{4}-\d{2}/[a-f0-9]{24}\.(jpg|png|webp)$#D', (string)$r['print_file'])) continue;
        $antigo = "$base/{$r['print_file']}";
        if (file_exists($antigo) && !unlink($antigo)) continue;
        $pdo->prepare('UPDATE reporte SET print_file = NULL WHERE id = ?')->execute([(int)$r['id']]);
    }
} catch (Throwable $e) {
    if (isset($pdo) && $pdo->inTransaction()) {
        $pdo->rollBack();
        if (isset($base, $file)) @unlink("$base/$file");
    }
    error_log('reporte.php: ' . $e->getMessage());
    json_out(500, ['erro' => 'Não conseguimos salvar agora. Tente de novo.']);
}
json_out(200, ['ok' => true, 'id' => $id]);
