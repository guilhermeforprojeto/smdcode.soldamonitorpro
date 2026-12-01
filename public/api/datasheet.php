<?php
// Procura o datasheet oficial de uma peça que não está na base, direto nos sites dos fabricantes.
// GET ?q=TPS62130 → {achou, url, fabricante, peca}. Sem IA e sem dado pessoal.
// Tenta endereços previsíveis (TI, onsemi, Infineon, AOS) em paralelo, lendo só o começo do arquivo para saber se é
// PDF; respeita o robots.txt de cada site. O resultado fica guardado (30 dias se achou, 7 se não) e a peça entra
// na fila_coleta, que o painel local da coleta (npm run coleta) baixa para ler as marcações. Ver docs/ARQUITETURA.md.
declare(strict_types=1);
require __DIR__ . '/_db.php';
require __DIR__ . '/_ia.php';

const DS_LIMITE_HORA = 150;      // buscas novas nos fabricantes por hora (proteção contra abuso)
const DS_UA = 'Mozilla/5.0 (compatible; ConsultCIBR-datasheet/1.0; +https://consultcibr.arbeltec.com.br/sobre/)';

function ds_db(): PDO {
    $pdo = db();
    $pdo->exec('CREATE TABLE IF NOT EXISTS datasheet_busca (
        q TEXT PRIMARY KEY, url TEXT, fabricante TEXT, peca TEXT, achou INTEGER NOT NULL, created_at TEXT NOT NULL)');
    $pdo->exec('CREATE TABLE IF NOT EXISTS fila_coleta (
        q TEXT PRIMARY KEY, url TEXT, fabricante TEXT, vezes INTEGER NOT NULL DEFAULT 1, created_at TEXT NOT NULL, updated_at TEXT NOT NULL)');
    $pdo->exec('CREATE TABLE IF NOT EXISTS robots_cache (host TEXT PRIMARY KEY, regras TEXT NOT NULL, checked_at TEXT NOT NULL)');
    return $pdo;
}

/** Endereços candidatos, do mais provável ao menos. A peça vem normalizada (A-Z, 0-9). */
function ds_candidatos(string $q): array {
    $l = strtolower($q);
    $bases = [$l];
    // LM358DR → lm358d, lm358; TPS62130RGTR → … tps62130: tira as letras de encapsulamento/rolo do fim, uma a uma
    // (até 5), sem chegar a um nome sem número.
    $b = preg_replace('/\d$/', '', $l) ?? $l;
    for ($k = 0; $k < 5 && preg_match('/^(.*\d.*?)[a-z]$/', $b, $m); $k++) { $b = $m[1]; $bases[] = $b; }
    $bases = array_values(array_unique($bases));
    $out = [];
    foreach ($bases as $b) {
        $out[] = ['Texas Instruments', "https://www.ti.com/lit/ds/symlink/$b.pdf"];
        $out[] = ['onsemi', "https://www.onsemi.com/download/data-sheet/pdf/$b-d.pdf"];
        $out[] = ['Infineon', "https://www.infineon.com/dgdl/{$b}pbf.pdf"];
        $out[] = ['Alpha and Omega Semiconductor', 'https://www.aosmd.com/res/datasheets/' . strtoupper($b) . '.pdf'];
        $out[] = ['STMicroelectronics', "https://www.st.com/resource/en/datasheet/$b.pdf"];
    }
    return $out;
}

/** robots.txt (regras de "User-agent: *"), guardado por 7 dias. Site sem robots.txt = permitido. */
function ds_permitido(PDO $pdo, string $url): bool {
    $host = (string)parse_url($url, PHP_URL_HOST);
    $path = strtolower((string)parse_url($url, PHP_URL_PATH));
    $st = $pdo->prepare('SELECT regras, checked_at FROM robots_cache WHERE host = ?');
    $st->execute([$host]);
    $r = $st->fetch(PDO::FETCH_ASSOC);
    $st->closeCursor(); // leitura aberta impede escrever depois na mesma conexão ("database is locked")
    if (!$r || strtotime($r['checked_at']) < time() - 7 * 86400) {
        global $CONFIG;
        $ch = curl_init("https://$host/robots.txt");
        if (!empty($CONFIG['ca_bundle'])) curl_setopt($ch, CURLOPT_CAINFO, (string)$CONFIG['ca_bundle']);
        curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_FOLLOWLOCATION => true, CURLOPT_MAXREDIRS => 3,
            CURLOPT_TIMEOUT => 6, CURLOPT_CONNECTTIMEOUT => 4, CURLOPT_USERAGENT => DS_UA]);
        $txt = (string)curl_exec($ch);
        $cod = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        curl_close($ch);
        $regras = [];
        $geral = false;
        if ($cod === 200) foreach (preg_split('/\r?\n/', $txt) as $linha) {
            if (!str_contains($linha, ':')) continue;
            [$k, $v] = array_map('trim', explode(':', $linha, 2));
            if (strcasecmp($k, 'user-agent') === 0) $geral = $v === '*';
            elseif ($geral && strcasecmp($k, 'disallow') === 0 && $v !== '') $regras[] = strtolower(str_replace('*', '', $v));
        }
        $pdo->prepare('INSERT OR REPLACE INTO robots_cache (host, regras, checked_at) VALUES (?,?,?)')->execute([$host, json_encode($regras), now()]);
        $r = ['regras' => json_encode($regras)];
    }
    foreach (json_decode($r['regras'], true) ?: [] as $regra) if (str_starts_with($path, $regra)) return false;
    return true;
}

/** Testa os candidatos em paralelo lendo só ~1 KB de cada; devolve o primeiro (na ordem da lista) que é PDF. */
function ds_procurar(PDO $pdo, array $candidatos): ?array {
    global $CONFIG;
    $mh = curl_multi_init();
    $hs = [];
    $bufs = [];
    foreach ($candidatos as $i => [$fab, $url]) {
        if (!ia_host_allowed($url) || !ds_permitido($pdo, $url)) continue;
        $ch = curl_init($url);
        $bufs[$i] = '';
        if (!empty($CONFIG['ca_bundle'])) curl_setopt($ch, CURLOPT_CAINFO, (string)$CONFIG['ca_bundle']);
        curl_setopt_array($ch, [
            CURLOPT_FOLLOWLOCATION => true, CURLOPT_MAXREDIRS => 4, CURLOPT_TIMEOUT => 8, CURLOPT_CONNECTTIMEOUT => 4,
            CURLOPT_PROTOCOLS => CURLPROTO_HTTPS, CURLOPT_REDIR_PROTOCOLS => CURLPROTO_HTTPS, CURLOPT_USERAGENT => DS_UA,
            CURLOPT_RANGE => '0-1023',
            // Para de baixar assim que tem 1 KB: basta para ver o "%PDF" do começo.
            CURLOPT_WRITEFUNCTION => function ($c, $chunk) use (&$bufs, $i) { $bufs[$i] .= $chunk; return strlen($bufs[$i]) >= 1024 ? 0 : strlen($chunk); },
        ]);
        curl_multi_add_handle($mh, $ch);
        $hs[$i] = [$ch, $fab, $url];
    }
    do { $st = curl_multi_exec($mh, $ativos); if ($ativos) curl_multi_select($mh, 1.0); } while ($ativos && $st === CURLM_OK);
    $achou = null;
    ksort($hs);
    foreach ($hs as $i => [$ch, $fab, $url]) {
        $buf = $bufs[$i];
        $cod = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        $final = (string)curl_getinfo($ch, CURLINFO_EFFECTIVE_URL);
        if (!$achou && in_array($cod, [200, 206], true) && str_starts_with($buf, '%PDF') && ia_host_allowed($final)) $achou = ['fabricante' => $fab, 'url' => $url];
        curl_multi_remove_handle($mh, $ch);
        curl_close($ch);
    }
    curl_multi_close($mh);
    return $achou;
}

// Erro inesperado vira JSON curto (sem caminho de arquivo) em vez de 500 vazio, para dar para diagnosticar.
set_exception_handler(function (Throwable $e) { error_log('datasheet.php: ' . $e->getMessage()); json_out(500, ['erro' => get_class($e) . ': ' . substr(preg_replace('~/home/S+~', '', $e->getMessage()) ?? '', 0, 160)]); });
$q = norm_code((string)($_GET['q'] ?? ''));
// Só nome de peça (letras e números, com ao menos um número, 4 a 24 caracteres); marcação curta não tem datasheet próprio.
if (!preg_match('/^(?=.*\d)[A-Z0-9]{4,24}$/', $q)) json_out(400, ['erro' => 'nome de peça inválido']);
$pdo = ds_db();

$st = $pdo->prepare('SELECT url, fabricante, peca, achou, created_at FROM datasheet_busca WHERE q = ?');
$st->execute([$q]);
$cache = $st->fetch(PDO::FETCH_ASSOC);
$st->closeCursor(); // sem isto o INSERT abaixo falha na hora se outra requisição escreveu ("database is locked")
$valido = $cache && strtotime($cache['created_at']) > time() - ($cache['achou'] ? 30 : 7) * 86400;

if (!$valido) {
    $n = (int)$pdo->query("SELECT COUNT(*) FROM datasheet_busca WHERE created_at >= '" . gmdate('Y-m-d\TH:i:s\Z', time() - 3600) . "'")->fetchColumn();
    if ($n >= DS_LIMITE_HORA) json_out(429, ['erro' => 'muitas buscas agora; tente em alguns minutos']);
    $r = ds_procurar($pdo, ds_candidatos($q));
    $cache = ['url' => $r['url'] ?? null, 'fabricante' => $r['fabricante'] ?? null, 'peca' => $q, 'achou' => $r ? 1 : 0];
    $pdo->prepare('INSERT OR REPLACE INTO datasheet_busca (q, url, fabricante, peca, achou, created_at) VALUES (?,?,?,?,?,?)')
        ->execute([$q, $cache['url'], $cache['fabricante'], $q, $cache['achou'], now()]);
}

// Fila da coleta: toda peça buscada sem resultado entra (achada ou não), com quantas vezes foi pedida.
$pdo->prepare('INSERT INTO fila_coleta (q, url, fabricante, vezes, created_at, updated_at) VALUES (?,?,?,1,?,?)
    ON CONFLICT(q) DO UPDATE SET vezes = vezes + 1, url = COALESCE(excluded.url, fila_coleta.url),
    fabricante = COALESCE(excluded.fabricante, fila_coleta.fabricante), updated_at = excluded.updated_at')
    ->execute([$q, $cache['url'], $cache['fabricante'], now(), now()]);

json_out(200, ['achou' => (bool)$cache['achou'], 'url' => $cache['url'], 'fabricante' => $cache['fabricante'], 'peca' => $q]);
