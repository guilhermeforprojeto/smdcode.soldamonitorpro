<?php
// POST {imagem?: base64 JPEG/PNG/WebP, texto?: string, respostas?: [{pergunta, resposta}], leitura_anterior?: string,
//       consentimento_foto?: bool}
// → {ok, resultado, links_busca, pagina_local, id}. Identifica o componente com a IA (Claude) + busca de datasheet.
// Sem IP. A foto só é guardada com consentimento explícito (LGPD).
declare(strict_types=1);
require __DIR__ . '/_db.php';
require __DIR__ . '/_ia.php';

set_time_limit(170);
header('X-Robots-Tag: noindex');

// GET ?status=1 → {ativa}: o site só oferece a IA quando há chave (sem crédito, fica só a leitura grátis).
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'GET' && isset($_GET['status'])) {
    header('Cache-Control: public, max-age=300');
    json_out(200, ['ativa' => ($CONFIG['anthropic_api_key'] ?? '') !== '' && is_file(__DIR__ . '/vendor/autoload.php')]);
}
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') json_out(405, ['erro' => 'Use POST.']);
$raw = file_get_contents('php://input', false, null, 0, 8_000_000) ?: '';
$in = json_decode($raw, true);
if (!is_array($in)) json_out(400, ['erro' => 'Pedido inválido.']);

$key = $CONFIG['anthropic_api_key'] ?? '';
if ($key === '' || !is_file(__DIR__ . '/vendor/autoload.php')) json_out(503, ['erro' => 'A identificação ainda não foi ativada. Tente de novo mais tarde.']);
require __DIR__ . '/vendor/autoload.php';

// ---- Entrada ----
$texto = trim(mb_substr((string)($in['texto'] ?? ''), 0, 300));
$leituraAnterior = trim(mb_substr((string)($in['leitura_anterior'] ?? ''), 0, 120));
$respostas = [];
foreach (array_slice(is_array($in['respostas'] ?? null) ? $in['respostas'] : [], 0, 8) as $r) {
    if (!is_array($r)) continue;
    $p = trim(mb_substr((string)($r['pergunta'] ?? ''), 0, 200));
    $a = trim(mb_substr((string)($r['resposta'] ?? ''), 0, 200));
    if ($p !== '' && $a !== '') $respostas[] = [$p, $a];
}
$img = null; $mime = null;
if (!empty($in['imagem'])) {
    $img = is_string($in['imagem']) ? base64_decode($in['imagem'], true) : false;
    if ($img === false || $img === '' || strlen($img) > 5_000_000) json_out(422, ['erro' => 'Foto inválida ou grande demais (máx. 5 MB).']);
    $info = @getimagesizefromstring($img);
    $mime = $info['mime'] ?? '';
    if (!in_array($mime, ['image/jpeg', 'image/png', 'image/webp'], true)) json_out(422, ['erro' => 'Envie a foto em JPG, PNG ou WebP.']);
}
if ($img === null && $texto === '') json_out(422, ['erro' => 'Envie uma foto ou digite o código da peça.']);

// ---- Proteções de custo (sem IP: limites globais) ----
$pdo = db();
$cfgLimit = (float)($CONFIG['ia_limite_mensal_usd'] ?? 100);
$spent = ia_gasto_mes($pdo); // identificações + conteúdo automático
if ($spent >= $cfgLimit) json_out(503, ['erro' => 'A identificação por foto atingiu o limite deste mês. Use a busca por código enquanto isso.']);
$perMin = (int)($CONFIG['ia_limite_por_minuto'] ?? 20);
$since = gmdate('Y-m-d\TH:i:s\Z', time() - 60);
if ((int)$pdo->query("SELECT COUNT(*) FROM ia_consulta WHERE created_at >= '$since'")->fetchColumn() >= $perMin) {
    json_out(429, ['erro' => 'Muita gente usando agora. Tente de novo em um minuto.']);
}

// ---- Base verificada do site (gerada no build) ----
$base = [];
$baseFile = __DIR__ . '/data/base-codigos.json';
if (is_file($baseFile)) $base = json_decode((string)file_get_contents($baseFile), true) ?: [];
$baseTxt = implode("\n", array_map(fn($c) => "- {$c['code']}: " . implode(', ', $c['parts']) . " ({$c['package']})", $base)) ?: '- (vazia)';

// ---- Mensagem do usuário ----
$content = [];
if ($img !== null) $content[] = ['type' => 'image', 'source' => ['type' => 'base64', 'mediaType' => $mime, 'data' => base64_encode($img)]];
$pedido = $img !== null ? "Identifique o componente da foto." : "Identifique e explique a peça pedida.";
if ($texto !== '') $pedido .= "\nTexto do técnico: \"" . $texto . "\"";
if ($leituraAnterior !== '') $pedido .= "\nSua leitura anterior desta peça: \"" . $leituraAnterior . "\"";
foreach ($respostas as [$p, $a]) $pedido .= "\nVocê perguntou: \"$p\" — o técnico respondeu: \"$a\"";
$content[] = ['type' => 'text', 'text' => $pedido];

$busca = ia_busca_web();
$tools = [
    ...($busca ? [['type' => 'web_search_20260209', 'name' => 'web_search', 'maxUses' => 3, 'allowedDomains' => IA_DATASHEET_DOMAINS]] : []),
    ['name' => 'entregar_resultado', 'description' => 'Entrega o resultado final da identificação para o técnico. Chame exatamente uma vez, no fim.',
     'strict' => true, 'inputSchema' => ia_result_schema()],
];
$system = [['type' => 'text', 'text' => ia_system_prompt($baseTxt, $busca), 'cacheControl' => ['type' => 'ephemeral']]];

$t0 = microtime(true);
$usage = ['in' => 0, 'out' => 0, 'cache_read' => 0, 'cache_write' => 0, 'search' => 0];
$searchUrls = [];
$result = null;
$error = null;

try {
    // Tempo máximo por chamada abaixo do set_time_limit(170); 1 nova tentativa em erro de rede/5xx.
    // ia_base_url: só para teste local com uma API simulada; em produção fica vazio.
    $client = new Anthropic\Client(apiKey: $key, baseUrl: ($CONFIG['ia_base_url'] ?? null) ?: null,
        requestOptions: ['timeout' => 150.0, 'maxRetries' => 1]);
    $messages = [['role' => 'user', 'content' => $content]];
    for ($turn = 0; $turn < 4 && $result === null; $turn++) {
        $msg = $client->messages->create(
            model: ia_modelo(),
            maxTokens: 8000,
            system: $system,
            tools: $tools,
            thinking: ['type' => 'adaptive'],
            outputConfig: ['effort' => 'medium'],
            messages: $messages,
        );
        $u = $msg->usage;
        $usage['in'] += (int)($u->inputTokens ?? 0);
        $usage['out'] += (int)($u->outputTokens ?? 0);
        $usage['cache_read'] += (int)($u->cacheReadInputTokens ?? 0);
        $usage['cache_write'] += (int)($u->cacheCreationInputTokens ?? 0);
        $usage['search'] += (int)($u->serverToolUse->webSearchRequests ?? 0);

        foreach ($msg->content as $block) {
            if ($block->type === 'web_search_tool_result') {
                $arr = json_decode(json_encode($block), true);
                foreach ((array)($arr['content'] ?? []) as $res) if (is_array($res) && !empty($res['url'])) $searchUrls[] = (string)$res['url'];
            } elseif ($block->type === 'tool_use' && $block->name === 'entregar_resultado') {
                $result = is_array($block->input) ? $block->input : json_decode(json_encode($block->input), true);
            }
        }
        if ($result !== null) break;
        if ($msg->stopReason === 'refusal') { $error = 'recusa'; break; }
        // pause_turn (busca longa) ou resposta sem a ferramenta: continua a mesma conversa.
        $messages[] = ['role' => 'assistant', 'content' => $msg->content];
        if ($msg->stopReason !== 'pause_turn') {
            $messages[] = ['role' => 'user', 'content' => 'Agora chame entregar_resultado com o resultado final.'];
        }
    }
    if ($result === null && $error === null) $error = 'sem_resultado';
} catch (Throwable $e) {
    error_log('identificar.php: ' . get_class($e) . ': ' . $e->getMessage());
    $error = 'api';
}

$ms = (int)round((microtime(true) - $t0) * 1000);
$P = ia_preco();
$cost = $usage['in'] * $P['in'] + $usage['out'] * $P['out'] + $usage['cache_read'] * $P['cache_read']
      + $usage['cache_write'] * $P['cache_write'] + $usage['search'] * $P['search'];

// ---- Limpeza do resultado ----
if ($result !== null) {
    // Datasheet: só https de fabricante/distribuidor que apareceu na busca (evita link inventado).
    $ok = [];
    foreach ((array)($result['datasheets'] ?? []) as $d) {
        $url = (string)($d['url'] ?? '');
        if (!ia_host_allowed($url)) continue;
        $seen = false;
        foreach ($searchUrls as $s) if (rtrim($s, '/') === rtrim($url, '/')) { $seen = true; break; }
        if ($seen) $ok[] = ['titulo' => mb_substr((string)($d['titulo'] ?? 'Datasheet'), 0, 120), 'url' => $url];
    }
    $result['datasheets'] = array_slice($ok, 0, 4);
}

// ---- Foto (só com consentimento) ----
$photoFile = null;
if ($img !== null && $result !== null && ($in['consentimento_foto'] ?? false) === true) {
    $dir = ($CONFIG['data_dir'] ?? (__DIR__ . '/data')) . '/fotos/' . gmdate('Y-m');
    if (!is_dir($dir)) mkdir($dir, 0750, true);
    $ext = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'][$mime];
    $photoFile = gmdate('Y-m') . '/' . bin2hex(random_bytes(12)) . '.' . $ext;
    $destino = $dir . '/' . basename($photoFile);
    if (file_put_contents($destino, $img, LOCK_EX) !== strlen($img)) {
        @unlink($destino);
        $photoFile = null;
        error_log('identificar.php: falha ao guardar a foto autorizada.');
    }
}

$part = (string)($result['componente']['part_number'] ?? ($result['candidatos'][0]['part_number'] ?? ''));
try {
    $st = $pdo->prepare('INSERT INTO ia_consulta (created_at, has_photo, text_in, status, reading, part, confidence, photo_file,
    input_tokens, output_tokens, searches, cost_usd, ms, error) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?)');
    $st->execute([now(), $img !== null ? 1 : 0, $texto ?: null, $result['status'] ?? null, mb_substr((string)($result['leitura'] ?? ''), 0, 60) ?: null,
        mb_substr($part, 0, 60) ?: null, $result['confianca'] ?? null, $photoFile,
        $usage['in'] + $usage['cache_read'] + $usage['cache_write'], $usage['out'], $usage['search'], round($cost, 5), $ms, $error]);
} catch (Throwable $e) {
    if ($photoFile !== null) @unlink($destino);
    throw $e;
}
$id = (int)$pdo->lastInsertId();

if ($result === null) {
    $msgErro = $error === 'recusa' ? 'Não consegui analisar este pedido. Tente outra foto ou digite o código.'
             : 'Não consegui concluir a identificação agora. Tente de novo em instantes.';
    json_out(502, ['erro' => $msgErro]);
}

// Página do site, se a leitura bater com um código da base verificada.
$local = null;
$reading = norm_code((string)($result['leitura'] ?? ''));
foreach ($base as $c) {
    $forms = array_map('norm_code', array_merge([$c['code']], $c['variants'] ?? [], $c['parts'] ?? []));
    if ($reading !== '' && in_array($reading, $forms, true)) { $local = '/codigo-smd/' . $c['slug'] . '/'; break; }
}

// Links de busca de datasheet em distribuidores (sempre válidos).
$links = [];
if ($part !== '') {
    $q = rawurlencode($part);
    $links = [
        ['titulo' => 'Mouser', 'url' => "https://www.mouser.com/c/?q=$q"],
        ['titulo' => 'Digi-Key', 'url' => "https://www.digikey.com.br/pt/products/result?keywords=$q"],
        ['titulo' => 'LCSC', 'url' => "https://www.lcsc.com/search?q=$q"],
    ];
}

json_out(200, ['ok' => true, 'id' => $id, 'resultado' => $result, 'links_busca' => $links, 'pagina_local' => $local]);
