<?php
// Conteúdo automático: fila de pautas → geração com IA → verificação no PDF do fabricante → publicação.
// Usado pelo cron (api/cron.php) e pelo painel (admin/). Ver docs/CONTEUDO.md.
declare(strict_types=1);

if (basename($_SERVER['SCRIPT_FILENAME'] ?? '') === '_conteudo.php') { http_response_code(404); exit; }

require_once __DIR__ . '/_db.php';
require_once __DIR__ . '/_busca.php';
require_once __DIR__ . '/_ia.php';
require_once __DIR__ . '/_mail.php';
require_once __DIR__ . '/_datasheet.php';

const CT_TIPOS = ['transistor', 'diodo', 'regulador', 'ci', 'outro'];
const CT_PADRAO = [
    'ativo' => '1',          // automação ligada
    'modo' => 'auto',        // auto = publica sozinho se a verificação passar; revisao = sempre rascunho
    'por_dia' => '12',       // páginas novas por dia (teto mensal de IA limita o gasto)
    'hora_inicio' => '6',    // janela de trabalho (horário de Brasília)
    'hora_fim' => '22',
    'gerar_agora' => '0',    // pedido do painel para rodar já (ignora o espaçamento)
    'cron_ultimo' => '',     // última vez que o cron rodou
];

// ---------------------------------------------------------------- ajustes

function ct_ajustes(?PDO $pdo = null): array {
    $a = CT_PADRAO;
    foreach (($pdo ?? db())->query('SELECT chave, valor FROM ajuste') as $r) $a[$r['chave']] = $r['valor'];
    return $a;
}

function ct_ajustar(array $kv): void {
    $st = db()->prepare('INSERT INTO ajuste (chave, valor) VALUES (?, ?) ON CONFLICT(chave) DO UPDATE SET valor = excluded.valor');
    foreach ($kv as $k => $v) if (array_key_exists($k, CT_PADRAO)) $st->execute([$k, (string)$v]);
}

function ct_log(string $etapa, string $status, ?string $code = null, float $custo = 0, ?int $ms = null, string $msg = ''): void {
    db()->prepare('INSERT INTO execucao (created_at, code, etapa, status, custo_usd, ms, msg) VALUES (?,?,?,?,?,?,?)')
        ->execute([now(), $code, $etapa, $status, round($custo, 5), $ms, mb_substr($msg, 0, 500)]);
}

/** Limite mensal só do conteúdo (para sobrar verba para as identificações dos técnicos). */
function ct_limite_mensal(): float {
    global $CONFIG;
    return (float)($CONFIG['conteudo_limite_mensal_usd'] ?? 40);
}

function ct_ia_pronta(): bool {
    global $CONFIG;
    return ($CONFIG['anthropic_api_key'] ?? '') !== '' && is_file(__DIR__ . '/vendor/autoload.php');
}

// ---------------------------------------------------------------- base existente

/** Códigos e variantes das páginas estáticas do build, normalizados. */
function ct_codigos_estaticos(): array {
    $set = [];
    $f = __DIR__ . '/data/base-codigos.json';
    foreach ((is_file($f) ? json_decode((string)file_get_contents($f), true) : []) ?: [] as $c) {
        $set[norm_code($c['code'])] = $c['slug'];
        foreach ($c['variants'] ?? [] as $v) $set[norm_code($v)] = $c['slug'];
    }
    return $set;
}

/** Códigos que já têm página (estática do build ou gerada aqui), normalizados. */
function ct_codigos_existentes(?PDO $pdo = null): array {
    $set = ct_codigos_estaticos();
    foreach (($pdo ?? db())->query("SELECT code, slug FROM pagina WHERE status != 'rejeitada'") as $r) $set[norm_code($r['code'])] = $r['slug'];
    return $set;
}

/** Slugs publicados (estáticos + dinâmicos), para filtrar "códigos relacionados". */
function ct_slugs_publicados(): array {
    $s = [];
    $f = __DIR__ . '/data/base-codigos.json';
    foreach ((is_file($f) ? json_decode((string)file_get_contents($f), true) : []) ?: [] as $c) $s[$c['slug']] = $c['code'];
    foreach (db()->query("SELECT slug, code FROM pagina WHERE status = 'publicada'") as $r) $s[$r['slug']] = $r['code'];
    return $s;
}

// ---------------------------------------------------------------- fila

/** Marcação válida para virar página: 1 a 8 letras/números, com pelo menos um caractere. */
function ct_codigo_valido(string $c): bool { return (bool)preg_match('/^[A-Z0-9]{1,8}$/', $c); }

/** Aprovação editorial, demanda medida fora do site ou marcação conferida no PDF. */
function ct_pauta_qualificada(string $code, string $origem): bool {
    return in_array($origem, ['painel', 'lote', 'demanda'], true)
        || isset(CT_SEMENTE[$code])
        || ct_prova_local($code) !== [];
}

function ct_enfileirar(string $code, string $origem, int $prioridade = 0, ?PDO $pdo = null): string {
    $c = norm_code($code);
    if (!ct_codigo_valido($c)) return 'invalido';
    // Busca e foto só enfileiram marcação curta; nome longo de CI tem datasheet (api/datasheet.php) e não precisa de página gerada.
    if ($origem !== 'aviso' && strlen($c) > 6) return 'invalido';
    $pdo ??= db();
    if (isset(ct_codigos_existentes($pdo)[$c])) return 'existe';
    if (!ct_pauta_qualificada($c, $origem)) {
        $aprovada = $pdo->prepare("SELECT 1 FROM pauta WHERE code = ? AND origem IN ('painel','lote','demanda')");
        $aprovada->execute([$c]);
        if (!$aprovada->fetchColumn()) return 'sem_evidencia';
    }
    $st = $pdo->prepare("INSERT INTO pauta (code, origem, prioridade, status, created_at, updated_at) VALUES (?,?,?, 'fila', ?, ?)
        ON CONFLICT(code) DO UPDATE SET origem = CASE
            WHEN excluded.origem IN ('painel','lote','demanda') THEN excluded.origem
            WHEN pauta.origem IN ('painel','lote','demanda') THEN pauta.origem
            WHEN excluded.origem = 'aviso' THEN 'aviso' ELSE pauta.origem END,
        prioridade = MAX(pauta.prioridade, excluded.prioridade), updated_at = excluded.updated_at");
    $st->execute([$c, $origem, $prioridade, now(), now()]);
    return 'ok';
}

/** Alimenta a fila sozinho: buscas sem resultado (90 dias) e leituras curtas das identificações por foto. */
function ct_alimentar_fila(): int {
    $pdo = db();
    $desde = gmdate('Y-m-d\TH:i:s\Z', time() - 90 * 86400);
    $n = 0;
    busca_preparar($pdo);
    $st = $pdo->prepare("SELECT query_norm AS c, COUNT(*) AS n FROM busca_resultado WHERE ausente = 1 AND length(query_norm) BETWEEN 1 AND 6 AND created_at >= ? GROUP BY query_norm HAVING COUNT(*) >= 2");
    $st->execute([$desde]);
    foreach ($st as $r) if (ct_enfileirar((string)$r['c'], 'busca', (int)$r['n']) === 'ok') $n++;
    $st = $pdo->prepare("SELECT reading AS c, COUNT(*) AS n FROM ia_consulta WHERE status = 'identificado' AND reading IS NOT NULL AND created_at >= ? GROUP BY reading");
    $st->execute([$desde]);
    foreach ($st as $r) {
        $c = norm_code((string)$r['c']);
        if (strlen($c) <= 5 && ct_enfileirar($c, 'foto', (int)$r['n']) === 'ok') $n++;
    }
    return $n;
}

/**
 * Pautas iniciais: marcações com busca medida no Google (Keyword Planner, nov/2025–out/2026, validação de 22/11/2026)
 * que ainda não têm página. Prioridade = buscas/mês. Roda uma vez, quando a fila está vazia.
 */
const CT_SEMENTE = ['RS1M' => 90, 'US1M' => 90, 'SS310' => 30, '1P' => 20, '1A' => 10, '6A' => 10, 'A6' => 10, 'L7' => 10, 'W1' => 10, 'Z3M' => 10,
    'A4' => 5, '1G' => 5, '2X' => 5, '2T' => 5, '2F' => 5, '1D' => 5, '2D' => 5, 'SS16' => 5, 'SS36' => 5, 'S1M' => 5];

function ct_semear(): int {
    if ((int)db()->query('SELECT COUNT(*) FROM pauta')->fetchColumn() > 0) return 0;
    $n = 0;
    foreach (CT_SEMENTE as $c => $p) if (ct_enfileirar($c, 'demanda', $p) === 'ok') $n++;
    return $n;
}

function ct_proxima_pauta(): ?array {
    // Uma pauta "gerando" há mais de 30 min ficou presa (processo interrompido): volta para a fila.
    db()->prepare("UPDATE pauta SET status = 'fila' WHERE status = 'gerando' AND updated_at < ?")->execute([gmdate('Y-m-d\TH:i:s\Z', time() - 1800)]);
    $fila = db()->query("SELECT * FROM pauta WHERE status = 'fila' AND tentativas < 2 ORDER BY prioridade DESC, created_at ASC");
    foreach ($fila as $pauta) {
        if (ct_pauta_qualificada($pauta['code'], $pauta['origem'])) return $pauta;
    }
    return null;
}

// ---------------------------------------------------------------- agendamento

/** Diz se o cron deve gerar uma página agora e por quê. */
function ct_deve_rodar(array $a): array {
    if ($a['ativo'] !== '1') return [false, 'automação desligada'];
    if (!ct_ia_pronta()) return [false, 'IA sem chave ou sem SDK'];
    if (ia_gasto_mes(db(), 'conteudo') >= ct_limite_mensal()) return [false, 'limite mensal do conteúdo atingido'];
    global $CONFIG;
    if (ia_gasto_mes(db()) >= (float)($CONFIG['ia_limite_mensal_usd'] ?? 100)) return [false, 'teto mensal de IA atingido'];

    $agora = time() - 3 * 3600; // horário de Brasília
    $hora = (int)gmdate('G', $agora);
    $ini = max(0, min(23, (int)$a['hora_inicio']));
    $fim = max($ini + 1, min(24, (int)$a['hora_fim']));

    $porDia = max(1, min(48, (int)$a['por_dia']));
    $hojeUtc = gmdate('Y-m-d\TH:i:s\Z', strtotime(gmdate('Y-m-d', $agora) . ' 00:00:00 UTC') + 3 * 3600);
    $st = db()->prepare("SELECT COUNT(*) FROM execucao WHERE etapa = 'gerar' AND created_at >= ?");
    $st->execute([$hojeUtc]);
    $feitas = (int)$st->fetchColumn();
    if ($feitas >= 48) return [false, 'limite diário de 48 atingido'];
    if ($a['gerar_agora'] === '1') return [true, 'pedido do painel'];
    if ($hora < $ini || $hora >= $fim) return [false, "fora da janela ($ini h às $fim h)"];
    if ($feitas >= $porDia) return [false, "meta do dia cumprida ($feitas/$porDia)"];

    // Espalha as páginas ao longo da janela.
    $intervalo = (int)(($fim - $ini) * 3600 / $porDia);
    $ult = db()->query("SELECT created_at FROM execucao WHERE etapa = 'gerar' ORDER BY id DESC LIMIT 1")->fetchColumn();
    if ($ult && time() - strtotime((string)$ult) < $intervalo) return [false, 'aguardando o próximo horário'];
    return [true, 'horário agendado'];
}

// ---------------------------------------------------------------- IA

function ct_cliente(): Anthropic\Client {
    global $CONFIG;
    require_once __DIR__ . '/vendor/autoload.php';
    return new Anthropic\Client(apiKey: (string)$CONFIG['anthropic_api_key'], baseUrl: ($CONFIG['ia_base_url'] ?? null) ?: null,
        requestOptions: ['timeout' => 240.0, 'maxRetries' => 1]);
}

// A conferência no PDF roda no modelo pequeno (leitura de tabela, ~20x mais barata); a escrita da página, no maior.
const CT_MODEL_VERIF = 'claude-haiku-5-5';
function ct_custo(object $u, string $modelo = IA_MODEL): float {
    $p = IA_PRICES[$modelo] ?? IA_PRICE;
    return (int)($u->inputTokens ?? 0) * $p['in'] + (int)($u->outputTokens ?? 0) * $p['out']
        + (int)($u->cacheReadInputTokens ?? 0) * $p['cache_read'] + (int)($u->cacheCreationInputTokens ?? 0) * $p['cache_write']
        + (int)($u->serverToolUse->webSearchRequests ?? 0) * $p['search'];
}

/**
 * Registros "marcação → peça" que o nosso extrator já leu nos PDFs oficiais (m/ no site): prova real, sem custo de IA.
 * Cada registro traz o PDF e a página. Mesma divisão em arquivos do lib/marcacoes.ts (prefixo mais longo que existir).
 */
function ct_prova_local(string $code): array {
    $code = ct_alnum($code);
    if ($code === '') return [];
    $dir = dirname(__DIR__) . '/m';
    static $set = null;
    if ($set === null) {
        $lista = json_decode((string)@file_get_contents("$dir/_partes.json"), true);
        $set = is_array($lista) ? array_flip($lista) : [];
    }
    $nome = null;
    for ($n = 6; $n >= 2; $n--) {
        $c = str_pad(substr($code, 0, $n), $n, '_');
        if (isset($set[$c])) { $nome = $c; break; }
    }
    if ($nome === null) return [];
    $reg = json_decode((string)@file_get_contents("$dir/$nome.json"), true);
    if (!is_array($reg)) return [];
    $out = [];
    foreach ($reg as $r) {
        if (!empty($r['t']) || ($r['m'] ?? '') !== $code) continue;
        $part = ct_alnum((string)($r['p'] ?? ''));
        if ($part === '' || $part === ct_alnum((string)($r['k'] ?? ''))) continue;
        if ((int)($r['g'] ?? 0) < 1 || !str_starts_with((string)($r['u'] ?? ''), 'https://')) continue;
        $out[] = ['p' => (string)$r['p'], 'f' => (string)($r['f'] ?? ''), 'k' => (string)($r['k'] ?? ''), 'u' => (string)$r['u'], 'g' => (int)($r['g'] ?? 0)];
        if (count($out) >= 12) break;
    }
    return $out;
}

function ct_esquema_pagina(): array {
    $s = ['type' => 'string'];
    $obj = fn(array $props) => ['type' => 'object', 'properties' => $props, 'required' => array_keys($props), 'additionalProperties' => false];
    return $obj([
        'encontrado' => ['type' => 'boolean'],
        'motivo' => $s,
        'type_hint' => ['type' => 'string', 'enum' => CT_TIPOS],
        'variants' => ['type' => 'array', 'items' => $s],
        'seo_title' => $s,
        'summary_pt' => $s,
        'candidates' => ['type' => 'array', 'items' => $obj([
            'part_number' => $s, 'manufacturer' => $s, 'type' => $s, 'package' => $s, 'pins' => ['type' => 'integer'],
            'pinout' => $s,
            'specs' => ['type' => 'array', 'items' => $obj(['nome' => $s, 'valor' => $s])],
            'confidence' => ['type' => 'string', 'enum' => ['alta', 'media', 'baixa']],
            'source' => ['type' => 'string', 'enum' => ['datasheet', 'distribuidor']],
            'source_ref' => $s, 'source_note' => $s, 'notes_pt' => $s,
        ])],
        'disambiguation_pt' => $s,
        'substitutes' => ['type' => 'array', 'items' => $obj([
            'part_number' => $s, 'compatibility' => ['type' => 'string', 'enum' => ['direta', 'com_ressalva']], 'notes_pt' => $s, 'source_ref' => $s,
        ])],
        'faq' => ['type' => 'array', 'items' => $obj(['q' => $s, 'a' => $s])],
        'related' => ['type' => 'array', 'items' => $s],
    ]);
}

function ct_prompt_geracao(array $existentes): string {
    $lista = implode(', ', array_slice(array_unique(array_map('strtoupper', array_keys($existentes))), 0, 300));
    return <<<TXT
Você escreve páginas do site "ConsultCIBR", em português do Brasil, para técnicos de assistência que estão com a placa aberta na bancada e querem saber qual peça é uma marcação SMD, o substituto e como desambiguar.

Regras de dados (obrigatórias):
- Só use fonte primária: datasheet do fabricante (PDF oficial) ou de distribuidor que hospede o PDF do fabricante. Use web_search e web_fetch para achar e LER o PDF. Nunca use smdcode, s-manuals, alltransistors, alldatasheet nem fóruns, e nunca copie texto deles.
- Cada candidato precisa de "source_ref" com a URL https do PDF onde a marcação aparece escrita (tabela "Marking", "Device marking" ou "Ordering information"). "source_note" diz onde: ex. "'MARKING: J3Y', p.1 (PDF oficial da JSCJ, S8050 Rev. 2.0)".
- Especificações (Vceo, Ic, Pd, Vrrm, If, Vf, hFE…) copiadas do PDF citado, com unidade. Pinagem no formato "1 = Base, 2 = Emissor, 3 = Coletor".
- confidence "alta" só quando você leu a marcação no PDF citado. Se a marcação é usada por mais de uma peça, liste as que achou (até 4), cada uma com a sua fonte.
- Se não achar nenhum PDF com essa marcação, responda encontrado=false e explique em "motivo". Não invente.
- Substitutos: só peças cuja pinagem, encapsulamento, tensão e corrente você conferiu; "notes_pt" diz o que muda (ex.: ganho menor). source_ref do PDF do substituto, ou "" se não conferiu (nesse caso não inclua o substituto).

Texto (tom de bancada, direto, sem exagero, sem emoji):
- summary_pt: 2 a 4 frases que respondem "qual peça é", com os números principais e a pinagem.
- seo_title: até 45 caracteres, ex. "Código SMD J3Y: transistor S8050 (SOT-23)".
- disambiguation_pt: como saber qual é na placa (encapsulamento, número de pinos, tipo de aparelho e circuito, medição).
- faq: 3 perguntas que um técnico faria (qual peça é, pinagem, substituto), respostas curtas.
- variants: formas de escrever a marcação (maiúsculas, minúsculas, com espaço).
- related: códigos desta lista que têm relação (par complementar, mesma família, mesmo encapsulamento): {$lista}. Pode ficar vazio.
- type_hint: transistor, diodo, regulador, ci ou outro.

Termine chamando a ferramenta salvar_pagina uma única vez.
TXT;
}

/** Gera a página de um código. Devolve ['ok'=>bool, 'dados'=>array|null, 'custo'=>float, 'msg'=>string]. */
function ct_gerar(string $code, array $prova = []): array {
    $existentes = ct_slugs_publicados();
    $client = ct_cliente();
    $salvar = ['name' => 'salvar_pagina', 'description' => 'Entrega a página pronta do código SMD (ou encontrado=false).', 'strict' => true, 'inputSchema' => ct_esquema_pagina()];
    $fetch = ['type' => 'web_fetch_20260209', 'name' => 'web_fetch', 'maxUses' => $prova ? 3 : 4, 'allowedDomains' => IA_DATASHEET_DOMAINS, 'maxContentTokens' => 60000];
    // Com prova local a peça e o PDF já são conhecidos: sem pesquisa na web (a parte cara), só a leitura do PDF.
    $tools = $prova ? [$fetch, $salvar] : [['type' => 'web_search_20260209', 'name' => 'web_search', 'maxUses' => 4, 'allowedDomains' => IA_DATASHEET_DOMAINS], $fetch, $salvar];
    $fatos = '';
    if ($prova) {
        $fatos = "\n\nFatos já confirmados por leitura direta dos PDFs oficiais (use estas peças como candidatos, com estes PDFs em source_ref e confidence alta; leia-os com web_fetch para as especificações e a pinagem):\n"
            . implode("\n", array_map(fn($r) => "- {$r['p']} ({$r['f']}" . ($r['k'] !== '' ? ", {$r['k']}" : '') . "): {$r['u']} (página {$r['g']})", $prova));
    }
    $messages = [['role' => 'user', 'content' => "Escreva a página da marcação SMD \"$code\"." . $fatos]];
    $custo = 0.0;
    $dados = null;
    for ($turno = 0; $turno < 6 && $dados === null; $turno++) {
        $msg = $client->messages->create(
            model: IA_MODEL, maxTokens: 20000,
            system: [['type' => 'text', 'text' => ct_prompt_geracao($existentes), 'cacheControl' => ['type' => 'ephemeral']]],
            tools: $tools, thinking: ['type' => 'adaptive'], outputConfig: ['effort' => $prova ? 'medium' : 'high'], messages: $messages,
        );
        $custo += ct_custo($msg->usage);
        foreach ($msg->content as $b) {
            if ($b->type === 'tool_use' && $b->name === 'salvar_pagina') $dados = is_array($b->input) ? $b->input : json_decode(json_encode($b->input), true);
        }
        if ($dados !== null) break;
        if ($msg->stopReason === 'refusal') return ['ok' => false, 'dados' => null, 'custo' => $custo, 'msg' => 'a IA recusou'];
        $messages[] = ['role' => 'assistant', 'content' => $msg->content];
        if ($msg->stopReason !== 'pause_turn') $messages[] = ['role' => 'user', 'content' => 'Agora chame salvar_pagina com o resultado.'];
    }
    if ($dados === null) return ['ok' => false, 'dados' => null, 'custo' => $custo, 'msg' => 'a IA não entregou a página'];
    if (empty($dados['encontrado'])) return ['ok' => false, 'dados' => $dados, 'custo' => $custo, 'msg' => 'sem fonte primária: ' . ($dados['motivo'] ?? '')];
    return ['ok' => true, 'dados' => $dados, 'custo' => $custo, 'msg' => ''];
}

// ---------------------------------------------------------------- verificação

/** Baixa um PDF de domínio permitido (máx. 20 MB). Devolve os bytes ou null. */
function ct_baixar_pdf(string $url, string &$erro = ''): ?string {
    if (!ia_host_allowed($url)) { $erro = 'domínio fora da lista de fabricantes/distribuidores'; return null; }
    [$status, $pdf] = ds_ler([$url], 20 * 1024 * 1024, 60, false, null, 3)[0] ?? [0, ''];
    if ($status !== 200) {
        $erro = $status ? "HTTP $status" : 'download indisponível, incompleto ou fora dos limites';
        return null;
    }
    if (!str_starts_with($pdf, '%PDF')) { $erro = 'o link não é um PDF'; return null; }
    return $pdf;
}

/** Normaliza para comparar texto do PDF: maiúsculas, só letras e números. */
function ct_alnum(string $s): string { return preg_replace('/[^A-Z0-9]/', '', strtoupper($s)) ?? ''; }

/**
 * Confere cada candidato no PDF real: o servidor baixa o source_ref e uma chamada independente cita o trecho
 * com a marcação. Candidato sem confirmação sai da página. Devolve [dados_filtrados, verificados, notas, custo].
 */
function ct_verificar(string $code, array $dados, array $prova = []): array {
    $client = ct_cliente();
    $notas = [];
    $custo = 0.0;
    $ok = [];
    $cache = [];
    $schema = ['type' => 'object', 'additionalProperties' => false, 'required' => ['contem_marcacao', 'pagina', 'trecho', 'peca_no_trecho'],
        'properties' => ['contem_marcacao' => ['type' => 'boolean'], 'pagina' => ['type' => 'integer'], 'trecho' => ['type' => 'string'], 'peca_no_trecho' => ['type' => 'string']]];
    foreach ($dados['candidates'] ?? [] as $k) {
        $pn = (string)($k['part_number'] ?? '');
        $url = (string)($k['source_ref'] ?? '');
        // Primeiro nome da peça ("TPS62130RGTR / TPS62130RGTT" → TPS62130RGTR), sem parênteses.
        $base = ct_alnum(trim(explode('/', preg_replace('/\s*\(.*?\)/', '', $pn) ?? $pn)[0]));
        $chave = substr($base, 0, max(4, strlen($base) - 3));

        // 1) Prova própria: o extrator já leu esta marcação nesta peça no PDF oficial. Sem IA.
        $achou = null;
        foreach ($prova as $r) {
            $rp = ct_alnum($r['p']);
            if ($chave !== '' && $rp !== '' && (str_contains($rp, $chave) || str_contains($base, substr($rp, 0, max(4, strlen($rp) - 3))))) { $achou = $r; break; }
        }
        if ($achou) {
            $trecho = $achou['p'] . ' · marcação ' . $code . ($achou['k'] !== '' ? ' · ' . $achou['k'] : '');
            $k['source_ref'] = $achou['u'];
            $k['confidence'] = 'alta';
            $k['source_note'] = trim(($k['source_note'] ?? '') !== '' ? $k['source_note'] : "Marcação $code na tabela do datasheet oficial, p." . $achou['g']);
            $k['verificacao'] = ['trecho' => mb_substr($trecho, 0, 300), 'pagina' => $achou['g'], 'em' => gmdate('Y-m-d'), 'origem' => 'extracao'];
            $ok[] = $k;
            $notas[] = "$pn: confirmado na p." . $achou['g'] . ' (leitura direta do PDF oficial)';
            continue;
        }

        // 2) Conferência no PDF citado. Se o link não for um PDF, plano B: endereço previsível nos sites dos fabricantes.
        $erro = '';
        if (!isset($cache[$url])) $cache[$url] = ct_baixar_pdf($url, $erro) ?? $erro;
        $pdf = $cache[$url];
        if (!str_starts_with((string)$pdf, '%PDF') && $base !== '') {
            $alt = ds_procurar(ds_db(), ds_candidatos($base));
            if ($alt) {
                $e2 = '';
                $p2 = ct_baixar_pdf($alt['url'], $e2);
                if ($p2 !== null) { $pdf = $p2; $url = $alt['url']; $k['source_ref'] = $url; $cache[$url] = $p2; }
            }
        }
        if (!str_starts_with((string)$pdf, '%PDF')) { $notas[] = "$pn: não confirmado ($pdf)"; continue; }
        try {
            $msg = $client->messages->create(
                model: CT_MODEL_VERIF, maxTokens: 1500, outputConfig: ['effort' => 'low'],
                tools: [['name' => 'conferir', 'description' => 'Resultado da conferência.', 'strict' => true, 'inputSchema' => $schema]],
                toolChoice: ['type' => 'auto'],
                messages: [['role' => 'user', 'content' => [
                    ['type' => 'document', 'source' => ['type' => 'base64', 'mediaType' => 'application/pdf', 'data' => base64_encode((string)$pdf)]],
                    ['type' => 'text', 'text' => "Este datasheet traz a marcação (marking code) \"$code\" para a peça \"$pn\"? Procure na tabela de marcação, de pedidos ou no desenho do encapsulamento. Copie em \"trecho\" o texto exato do PDF onde a marcação aparece (com o nome da peça, se estiver na mesma linha) e a página. Se não aparecer, contem_marcacao=false. Responda chamando conferir."],
                ]]],
            );
        } catch (Throwable $e) {
            $notas[] = "$pn: erro na conferência (" . get_class($e) . ')';
            continue;
        }
        $custo += ct_custo($msg->usage, CT_MODEL_VERIF);
        $r = null;
        foreach ($msg->content as $b) if ($b->type === 'tool_use' && $b->name === 'conferir') $r = is_array($b->input) ? $b->input : json_decode(json_encode($b->input), true);
        $trecho = (string)($r['trecho'] ?? '');
        // Conferência mecânica: o trecho citado precisa conter a marcação, e a peça precisa aparecer no trecho ou ser indicada.
        $temCodigo = $r && !empty($r['contem_marcacao']) && str_contains(ct_alnum($trecho), ct_alnum($code));
        $temPeca = $chave !== '' && str_contains(ct_alnum($trecho . ' ' . ($r['peca_no_trecho'] ?? '')), $chave);
        if ($temCodigo && $temPeca) {
            $k['confidence'] = $k['confidence'] === 'baixa' ? 'media' : $k['confidence'];
            $k['source_note'] = trim(($k['source_note'] ?? '') !== '' ? $k['source_note'] : "'" . mb_substr($trecho, 0, 120) . "', p." . (int)$r['pagina']);
            $k['verificacao'] = ['trecho' => mb_substr($trecho, 0, 300), 'pagina' => (int)$r['pagina'], 'em' => gmdate('Y-m-d')];
            $ok[] = $k;
            $notas[] = "$pn: confirmado na p." . (int)$r['pagina'] . " (\"" . mb_substr($trecho, 0, 80) . '")';
        } else {
            $notas[] = "$pn: marcação não encontrada no PDF citado";
        }
    }
    $dados['candidates'] = $ok;
    $verificado = (bool)array_filter($ok, fn($k) => $k['confidence'] === 'alta');
    return [$dados, $verificado, $notas, $custo];
}

// ---------------------------------------------------------------- montagem e publicação

/** Converte a saída da IA no formato de data/codigos/*.json (mesmo do build). */
function ct_montar(string $code, array $d, array $slugsExistentes): array {
    $slug = strtolower(ct_alnum($code));
    $variants = array_values(array_unique(array_filter(array_merge([$code, strtolower($code)], array_map('strval', $d['variants'] ?? [])))));
    $cands = [];
    foreach ($d['candidates'] ?? [] as $k) {
        $specs = [];
        foreach ($k['specs'] ?? [] as $s) if (($s['nome'] ?? '') !== '') $specs[(string)$s['nome']] = (string)$s['valor'];
        $c = [
            'part_number' => (string)$k['part_number'], 'manufacturer' => (string)$k['manufacturer'], 'type' => (string)$k['type'],
            'package' => (string)$k['package'], 'pins' => (int)$k['pins'], 'specs' => $specs, 'confidence' => $k['confidence'],
            'source' => $k['source'] === 'distribuidor' ? 'distribuidor' : 'datasheet', 'source_ref' => (string)$k['source_ref'],
            'datasheet_url' => (string)$k['source_ref'],
        ];
        foreach (['pinout', 'source_note', 'notes_pt'] as $o) if (($k[$o] ?? '') !== '') $c[$o] = (string)$k[$o];
        if (isset($k['verificacao'])) $c['verificacao'] = $k['verificacao'];
        $cands[] = $c;
    }
    usort($cands, fn($a, $b) => ['alta' => 0, 'media' => 1, 'baixa' => 2][$a['confidence']] <=> ['alta' => 0, 'media' => 1, 'baixa' => 2][$b['confidence']]);
    $subs = [];
    foreach ($d['substitutes'] ?? [] as $s) {
        if (!str_starts_with((string)($s['source_ref'] ?? ''), 'https://')) continue;
        $subs[] = ['part_number' => (string)$s['part_number'], 'compatibility' => $s['compatibility'], 'notes_pt' => (string)$s['notes_pt'], 'source_ref' => (string)$s['source_ref']];
    }
    $related = [];
    foreach ($d['related'] ?? [] as $r) { $rs = strtolower(ct_alnum((string)$r)); if ($rs !== $slug && isset($slugsExistentes[$rs])) $related[] = $rs; }
    $out = [
        'code' => $code, 'slug' => $slug, 'variants' => $variants, 'search_volume' => 0, 'status' => 'draft',
        'type_hint' => in_array($d['type_hint'] ?? '', CT_TIPOS, true) ? $d['type_hint'] : 'outro',
        'summary_pt' => (string)$d['summary_pt'], 'candidates' => $cands, 'disambiguation_pt' => (string)$d['disambiguation_pt'],
        'substitutes' => $subs, 'faq' => array_values(array_filter($d['faq'] ?? [], fn($f) => ($f['q'] ?? '') !== '')),
        'related' => array_values(array_unique($related)), 'verified_at' => gmdate('Y-m-d'),
        'verified_by' => 'conteúdo automático (IA) com conferência no PDF do fabricante',
    ];
    if (($d['seo_title'] ?? '') !== '') $out['seo_title'] = mb_substr((string)$d['seo_title'], 0, 60);
    return $out;
}

/** Mesmas regras do scripts/check-data.mjs para página publicada. Devolve a lista de problemas. */
function ct_validar(array $c): array {
    $e = [];
    foreach (['code', 'slug', 'type_hint', 'summary_pt', 'candidates', 'faq', 'verified_at'] as $k) if (empty($c[$k])) $e[] = "campo vazio: $k";
    if (!preg_match('/^[a-z0-9]+$/', $c['slug'] ?? '')) $e[] = 'slug inválido';
    foreach ($c['candidates'] ?? [] as $i => $k) {
        if (!str_starts_with($k['source_ref'] ?? '', 'https://')) $e[] = "candidato $i sem source_ref";
        if (!in_array($k['confidence'] ?? '', ['alta', 'media', 'baixa'], true)) $e[] = "candidato $i com confiança inválida";
    }
    if (!array_filter($c['candidates'] ?? [], fn($k) => ($k['confidence'] ?? '') === 'alta')) $e[] = 'nenhum candidato de confiança alta';
    if (mb_strlen($c['summary_pt'] ?? '') < 80) $e[] = 'resumo curto demais';
    return $e;
}

function ct_salvar_pagina(array $c, string $status, bool $verificado, string $verificacao, float $custo): void {
    $agora = now();
    db()->prepare('INSERT INTO pagina (slug, code, json, status, verificado, verificacao, custo_usd, created_at, published_at, updated_at)
        VALUES (?,?,?,?,?,?,?,?,?,?) ON CONFLICT(slug) DO UPDATE SET json = excluded.json, status = excluded.status,
        verificado = excluded.verificado, verificacao = excluded.verificacao, custo_usd = pagina.custo_usd + excluded.custo_usd,
        published_at = COALESCE(excluded.published_at, pagina.published_at), updated_at = excluded.updated_at')
        ->execute([$c['slug'], $c['code'], json_encode($c, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), $status, $verificado ? 1 : 0,
            $verificacao, round($custo, 5), $agora, $status === 'publicada' ? $agora : null, $agora]);
}

function ct_mudar_status(int $id, string $status): bool {
    $p = db()->prepare('SELECT * FROM pagina WHERE id = ?');
    $p->execute([$id]);
    $row = $p->fetch(PDO::FETCH_ASSOC);
    if (!$row) return false;
    if ($status === 'publicada' && ct_validar(json_decode($row['json'], true) ?: [])) return false;
    db()->prepare('UPDATE pagina SET status = ?, published_at = CASE WHEN ? = \'publicada\' THEN COALESCE(published_at, ?) ELSE published_at END, updated_at = ? WHERE id = ?')
        ->execute([$status, $status, now(), now(), $id]);
    if ($status === 'publicada') { ct_avisar_interessados((string)$row['code'], (string)$row['slug']); ct_indexnow(['/codigo-smd/' . $row['slug'] . '/']); }
    return true;
}

/** Avisa Bing/Yandex (IndexNow) das URLs novas. A chave é o arquivo <32 hex>.txt na raiz do site. */
function ct_indexnow(array $paths): void {
    global $CONFIG;
    $root = dirname(__DIR__);
    $key = null;
    foreach (glob($root . '/*.txt') ?: [] as $f) if (preg_match('/^[a-f0-9]{32}$/', basename($f, '.txt'))) $key = basename($f, '.txt');
    $site = rtrim((string)($CONFIG['site_url'] ?? ''), '/');
    if (!$site) { $casca = ct_casca(); $site = rtrim((string)($casca['site'] ?? ''), '/'); }
    if (!$key || !$site || !empty($CONFIG['ia_base_url'])) return; // em teste local não avisa ninguém
    $host = (string)parse_url($site, PHP_URL_HOST);
    $body = json_encode(['host' => $host, 'key' => $key, 'keyLocation' => "$site/$key.txt", 'urlList' => array_map(fn($p) => $site . $p, $paths)]);
    $ch = curl_init('https://api.indexnow.org/indexnow');
    curl_setopt_array($ch, [CURLOPT_POST => true, CURLOPT_POSTFIELDS => $body, CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 15,
        CURLOPT_HTTPHEADER => ['Content-Type: application/json; charset=utf-8']]);
    curl_exec($ch);
    $code = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
    curl_close($ch);
    ct_log('indexnow', $code < 300 ? 'ok' : 'erro', null, 0, null, "HTTP $code · " . implode(' ', $paths));
}

function ct_criar_tabela_avisos(PDO $pdo): void {
    $pdo->exec('CREATE TABLE IF NOT EXISTS aviso_busca (id INTEGER PRIMARY KEY, email TEXT NOT NULL, q TEXT NOT NULL, novidades INTEGER NOT NULL DEFAULT 0,
        consent_at TEXT NOT NULL, notificado_em TEXT, created_at TEXT NOT NULL, UNIQUE(email, q))');
}

/** Manda o aviso de página nova a quem pediu pela busca sem resultado (api/avisar.php). Um e-mail por pessoa e código. */
function ct_avisar_interessados(string $code, string $slug, ?int $pedido = null): int {
    // Pedidos antigos para nomes longos ficam disponíveis no inventário para revisão individual.
    if (!ct_codigo_valido(norm_code($code))) return 0;
    global $CONFIG;
    $lock = null;
    try {
        $pdo = db();
        ct_criar_tabela_avisos($pdo);
        // O painel e o cron podem publicar ao mesmo tempo. Serializa o envio sem segurar a escrita do SQLite durante o SMTP.
        $dir = $CONFIG['data_dir'] ?? (__DIR__ . '/data');
        $lock = fopen($dir . '/avisos.lock', 'c');
        if (!$lock || !flock($lock, LOCK_EX)) throw new RuntimeException('Não foi possível obter o lock dos avisos.');
        $sql = 'SELECT id, email FROM aviso_busca WHERE q = ? AND notificado_em IS NULL';
        $params = [norm_code($code)];
        if ($pedido !== null) {
            $sql .= ' AND id = ?';
            $params[] = $pedido;
        }
        $st = $pdo->prepare($sql);
        $st->execute($params);
        $lista = $st->fetchAll(PDO::FETCH_ASSOC);
        $st->closeCursor();
        $url = site_base() . '/codigo-smd/' . $slug . '/';
        $n = 0;
        foreach ($lista as $r) {
            require_once __DIR__ . '/descadastrar.php';
            $sair = site_base() . '/api/descadastrar.php?i=' . (int)$r['id'] . '&t=' . desc_assinar((int)$r['id']);
            $txt = "Você pediu para ser avisado quando o código $code estivesse no ConsultCIBR. Ele já está no ar:

$url

Confira sempre o encapsulamento e o datasheet antes de trocar a peça.

Você recebeu este e-mail porque pediu o aviso no site. Para não receber mais nada, acesse:
$sair";
            $h = '<p>Você pediu para ser avisado quando o código <b>' . htmlspecialchars($code) . '</b> estivesse no ConsultCIBR. Ele já está no ar:</p><p><a href="' . htmlspecialchars($url) . '">' . htmlspecialchars($url) . '</a></p><p>Confira sempre o encapsulamento e o datasheet antes de trocar a peça.</p><p style="color:#5b6577;font-size:13px">Você recebeu este e-mail porque pediu o aviso no site. <a href="' . htmlspecialchars($sair) . '">Não quero mais receber e-mails</a>.</p>';
            if (enviar_email((string)$r['email'], "Código $code já está no ConsultCIBR", $txt, $h, $sair)) {
                $pdo->prepare('UPDATE aviso_busca SET notificado_em = ? WHERE id = ?')->execute([now(), $r['id']]);
                $n++;
            }
        }
        if ($n) ct_log('aviso', 'ok', $code, 0, null, "$n e-mail(s) enviados");
        return $n;
    } catch (Throwable $e) {
        error_log('ct_avisar_interessados: ' . $e->getMessage());
        return 0;
    } finally {
        if (is_resource($lock)) fclose($lock);
    }
}

/** Casca do site (CSS, cabeçalho, rodapé) extraída do build pelo postbuild. */
function ct_casca(): array {
    static $c = null;
    if ($c === null) { $f = __DIR__ . '/data/casca.json'; $c = is_file($f) ? (json_decode((string)file_get_contents($f), true) ?: []) : []; }
    return $c;
}

// ---------------------------------------------------------------- uma rodada completa

/** Processa uma pauta: gera, verifica, valida e salva. Devolve um resumo para o log/painel. */
function ct_processar(array $pauta, array $ajustes): string {
    $pdo = db();
    $code = (string)$pauta['code'];
    $pdo->prepare("UPDATE pauta SET status = 'gerando', tentativas = tentativas + 1, updated_at = ? WHERE id = ?")->execute([now(), $pauta['id']]);
    $t0 = microtime(true);
    try {
        $prova = ct_prova_local($code);
        $g = ct_gerar($code, $prova);
    } catch (Throwable $e) {
        error_log('conteudo: ' . get_class($e) . ': ' . $e->getMessage());
        $g = ['ok' => false, 'dados' => null, 'custo' => 0.0, 'msg' => 'erro na IA (' . get_class($e) . ')'];
    }
    ct_log('gerar', $g['ok'] ? 'ok' : 'erro', $code, $g['custo'], (int)((microtime(true) - $t0) * 1000), $g['msg']);
    if (!$g['ok']) {
        $sem = str_starts_with($g['msg'], 'sem fonte');
        $pdo->prepare('UPDATE pauta SET status = ?, erro = ?, updated_at = ? WHERE id = ?')
            ->execute([$sem ? 'sem_fonte' : ((int)$pauta['tentativas'] + 1 >= 2 ? 'falhou' : 'fila'), $g['msg'], now(), $pauta['id']]);
        return "$code: " . $g['msg'];
    }

    $t1 = microtime(true);
    [$dados, $verificado, $notas, $custoV] = ct_verificar($code, $g['dados'], $prova);
    ct_log('verificar', $verificado ? 'ok' : 'erro', $code, $custoV, (int)((microtime(true) - $t1) * 1000), implode(' · ', $notas));

    $pagina = ct_montar($code, $dados, ct_slugs_publicados());
    $problemas = ct_validar($pagina);
    $publicar = $verificado && !$problemas && $ajustes['modo'] === 'auto';
    if ($publicar) $pagina['status'] = 'published';
    $verif = implode("\n", array_merge($notas, $problemas ? ['Pendências: ' . implode('; ', $problemas)] : []));
    if (!$pagina['candidates']) {
        $pdo->prepare("UPDATE pauta SET status = 'sem_fonte', erro = ?, updated_at = ? WHERE id = ?")->execute(['nenhum candidato confirmado no PDF', now(), $pauta['id']]);
        return "$code: nenhum candidato confirmado no PDF";
    }
    ct_salvar_pagina($pagina, $publicar ? 'publicada' : 'rascunho', $verificado && !$problemas, $verif, $g['custo'] + $custoV);
    $pdo->prepare("UPDATE pauta SET status = ?, erro = NULL, updated_at = ? WHERE id = ?")->execute([$publicar ? 'publicada' : 'rascunho', now(), $pauta['id']]);
    if ($publicar) { ct_avisar_interessados($code, (string)$pagina['slug']); ct_indexnow(['/codigo-smd/' . $pagina['slug'] . '/']); }
    return "$code: " . ($publicar ? 'publicada' : 'rascunho para revisão');
}
