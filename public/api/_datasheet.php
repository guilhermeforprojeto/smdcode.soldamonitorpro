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

/** Executa uma rodada de GETs limitados. Valida e fixa o endereço de cada destino antes de conectar. */
function ds_ler(array $urls, int $limite, int $timeout, bool $faixa, ?callable $permitir = null, int $saltos = 4): array {
    global $CONFIG;
    $fim = microtime(true) + $timeout;
    $respostas = [];
    $ips = [];
    for ($salto = 0; $urls && $salto <= $saltos; $salto++) {
        $mh = curl_multi_init();
        $hs = $buf = [];
        foreach ($urls as $i => $url) {
            $host = strtolower((string)parse_url($url, PHP_URL_HOST));
            if (!ia_host_allowed($url) || parse_url($url, PHP_URL_USER) !== null || (parse_url($url, PHP_URL_PORT) ?? 443) !== 443) continue;
            $ips[$host] ??= gethostbyname($host);
            $ip = $ips[$host];
            if (!filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) continue;
            if ($permitir && $permitir($url) !== true) continue;
            $ms = (int)(($fim - microtime(true)) * 1000);
            if ($ms <= 0) continue;
            $ch = curl_init($url);
            $buf[$i] = '';
            curl_setopt_array($ch, [
                CURLOPT_PROTOCOLS => CURLPROTO_HTTPS, CURLOPT_FOLLOWLOCATION => false,
                // Conexão direta para que o IP verificado também seja o endereço usado pelo transporte.
                CURLOPT_PROXY => '',
                CURLOPT_RESOLVE => ["$host:443:$ip"], CURLOPT_TIMEOUT_MS => $ms,
                CURLOPT_CONNECTTIMEOUT_MS => min(4000, $ms), CURLOPT_USERAGENT => DS_UA,
                CURLOPT_WRITEFUNCTION => function ($c, string $chunk) use (&$buf, $i, $limite): int {
                    $resta = $limite - strlen($buf[$i]);
                    $buf[$i] .= substr($chunk, 0, $resta);
                    return strlen($chunk) > $resta ? 0 : strlen($chunk);
                },
            ]);
            if ($faixa) curl_setopt($ch, CURLOPT_RANGE, '0-' . ($limite - 1));
            if (!empty($CONFIG['ca_bundle'])) curl_setopt($ch, CURLOPT_CAINFO, (string)$CONFIG['ca_bundle']);
            curl_multi_add_handle($mh, $ch);
            $hs[spl_object_id($ch)] = $i;
        }
        $urls = [];
        do {
            $st = curl_multi_exec($mh, $ativos);
            if ($ativos) curl_multi_select($mh, 1.0);
        } while ($ativos && $st === CURLM_OK);
        while ($info = curl_multi_info_read($mh)) {
            $ch = $info['handle'];
            $i = $hs[spl_object_id($ch)];
            $status = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
            $truncado = $info['result'] === CURLE_WRITE_ERROR && strlen($buf[$i]) === $limite;
            if (in_array($status, [301, 302, 303, 307, 308], true)) {
                $redireciona = (string)curl_getinfo($ch, CURLINFO_REDIRECT_URL);
                if ($redireciona !== '') $urls[$i] = $redireciona;
            } elseif ($info['result'] === CURLE_OK || ($faixa && $truncado)) {
                $respostas[$i] = [$status, $buf[$i]];
            }
            curl_multi_remove_handle($mh, $ch);
        }
        curl_multi_close($mh);
    }
    return $respostas;
}

/** robots.txt (regras de "User-agent: *"), guardado por 7 dias. Site sem robots.txt = permitido. */
function ds_permitido(PDO $pdo, string $url): ?bool {
    $host = (string)parse_url($url, PHP_URL_HOST);
    $path = strtolower((string)parse_url($url, PHP_URL_PATH));
    $st = $pdo->prepare('SELECT regras, checked_at FROM robots_cache WHERE host = ?');
    $st->execute([$host]);
    $r = $st->fetch(PDO::FETCH_ASSOC);
    $st->closeCursor(); // leitura aberta impede escrever depois na mesma conexão ("database is locked")
    if (!$r || strtotime($r['checked_at']) < time() - 7 * 86400) {
        [$cod, $txt] = ds_ler(["https://$host/robots.txt"], 512000, 6, false)[0] ?? [0, ''];
        if (!in_array($cod, [200, 404, 410], true)) return null;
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
function ds_procurar(PDO $pdo, array $candidatos, ?bool &$incompleta = null): ?array {
    // Regras dos hosts iniciais costumam estar no cache. Prepare-as antes de iniciar o prazo dos PDFs.
    $urls = [];
    $incompleta = false;
    $indisponiveis = [];
    foreach ($candidatos as $i => [$fab, $url]) {
        $host = parse_url($url, PHP_URL_HOST);
        if (isset($indisponiveis[$host])) continue;
        $ok = ds_permitido($pdo, $url);
        if ($ok === true) $urls[$i] = $url;
        elseif ($ok === null) {
            $indisponiveis[$host] = true;
            $incompleta = true;
        }
    }
    if (!$urls) { $incompleta = true; return null; }
    $respostas = ds_ler($urls, 1024, 8, true, fn($url) => ds_permitido($pdo, $url));
    foreach ($urls as $i => $url) {
        [$status, $buf] = $respostas[$i] ?? [0, ''];
        if (in_array($status, [200, 206], true) && str_starts_with($buf, '%PDF')) return ['fabricante' => $candidatos[$i][0], 'url' => $url];
        if ($status === 0 || in_array($status, [401, 403, 408, 429], true) || $status >= 500) $incompleta = true;
    }
    return null;
}
