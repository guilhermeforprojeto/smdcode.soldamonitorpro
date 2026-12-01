<?php
// Funções compartilhadas da busca de datasheet nos sites dos fabricantes (usadas por datasheet.php e pelo conteúdo automático).
declare(strict_types=1);

if (basename($_SERVER['SCRIPT_FILENAME'] ?? '') === '_datasheet.php') { http_response_code(404); exit; }
require_once __DIR__ . '/_db.php';
require_once __DIR__ . '/_ia.php';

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

