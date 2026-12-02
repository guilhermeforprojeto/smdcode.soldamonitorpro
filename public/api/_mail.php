<?php
// Envio de e-mail transacional pelo servidor (mail() do cPanel, com SPF e DKIM do domínio).
// Remetente: $CONFIG['mail_from'] ou nao-responda@<domínio do site>. Nada aqui depende do domínio temporário.
declare(strict_types=1);

if (basename($_SERVER['SCRIPT_FILENAME'] ?? '') === '_mail.php') { http_response_code(404); exit; }

function site_base(): string {
    global $CONFIG;
    $padrao = 'https://consultcibr.arbeltec.com.br';
    $url = $CONFIG['site_url'] ?? null;
    if (!is_string($url) || !filter_var($url, FILTER_VALIDATE_URL)) return $padrao;
    $origem = parse_url($url);
    if (!$origem || !isset($origem['host']) || array_intersect(['user', 'pass', 'query', 'fragment'], array_keys($origem))) return $padrao;
    if (($origem['path'] ?? '/') !== '/') return $padrao;
    $esquema = strtolower($origem['scheme'] ?? '');
    $local = in_array(strtolower($origem['host']), ['localhost', '127.0.0.1', '[::1]'], true);
    if ($esquema !== 'https' && !($esquema === 'http' && $local)) return $padrao;
    return rtrim($url, '/');
}

function mail_from(): string {
    global $CONFIG;
    if (!empty($CONFIG['mail_from'])) return (string)$CONFIG['mail_from'];
    $host = parse_url(site_base(), PHP_URL_HOST) ?: 'localhost';
    return 'nao-responda@' . preg_replace('/^www\./', '', $host);
}

/** Envia um e-mail simples (texto + HTML). Em teste local ($CONFIG['mail_log']), grava num arquivo em vez de enviar. */
function enviar_email(string $para, string $assunto, string $texto, string $html, string $descadastro = ''): bool {
    global $CONFIG;
    if (!filter_var($para, FILTER_VALIDATE_EMAIL)) return false;
    $from = mail_from();
    $nome = 'ConsultCIBR';
    if (!empty($CONFIG['mail_log'])) {
        return file_put_contents((string)$CONFIG['mail_log'], "PARA: $para\nASSUNTO: $assunto\n$texto\n-----\n", FILE_APPEND | LOCK_EX) !== false;
    }
    $b = 'b' . bin2hex(random_bytes(12));
    $headers = implode("\r\n", [
        'From: =?UTF-8?B?' . base64_encode($nome) . '?= <' . $from . '>',
        'Reply-To: ' . $from,
        'MIME-Version: 1.0',
        'Content-Type: multipart/alternative; boundary="' . $b . '"',
        'Auto-Submitted: auto-generated',
        ...($descadastro !== '' ? ['List-Unsubscribe: <' . $descadastro . '>', 'List-Unsubscribe-Post: List-Unsubscribe=One-Click'] : []),
        'X-Auto-Response-Suppress: All',
    ]);
    $corpo = "--$b\r\nContent-Type: text/plain; charset=UTF-8\r\nContent-Transfer-Encoding: base64\r\n\r\n" . chunk_split(base64_encode($texto))
        . "--$b\r\nContent-Type: text/html; charset=UTF-8\r\nContent-Transfer-Encoding: base64\r\n\r\n" . chunk_split(base64_encode($html))
        . "--$b--\r\n";
    $assuntoCod = '=?UTF-8?B?' . base64_encode($assunto) . '?=';
    // Na hospedagem atual o mail() do PHP está desativado: envia por SMTP com a conta configurada em $CONFIG['smtp'].
    if (!empty($CONFIG['smtp']['user'])) {
        $ok = smtp_enviar((array)$CONFIG['smtp'], $from, $para, $assuntoCod, $headers, $corpo);
    } else {
        $ok = function_exists('mail') && @mail($para, $assuntoCod, $corpo, $headers, '-f' . $from);
    }
    if (!$ok) error_log('mail: falha na entrega transacional.');
    return $ok;
}

/**
 * Cliente SMTP mínimo (TLS implícito na 465 ou STARTTLS na 587, AUTH LOGIN). Sem dependências.
 * $cfg: host (padrão localhost), port (465), user, pass. Em localhost o certificado não bate com o nome:
 * a conexão fica na própria máquina, então a verificação de nome é desligada só nesse caso.
 */
function smtp_enviar(array $cfg, string $from, string $para, string $assunto, string $headers, string $corpo): bool {
    $host = (string)($cfg['host'] ?? 'localhost');
    $port = (int)($cfg['port'] ?? 465);
    $local = in_array($host, ['localhost', '127.0.0.1'], true);
    $ctx = stream_context_create(['ssl' => ['verify_peer' => !$local, 'verify_peer_name' => !$local, 'allow_self_signed' => $local]]);
    $s = @stream_socket_client(($port === 465 ? 'ssl://' : 'tcp://') . "$host:$port", $errno, $errstr, 15, STREAM_CLIENT_CONNECT, $ctx);
    if (!$s) { error_log("smtp: conexão falhou ($errstr)"); return false; }
    stream_set_timeout($s, 20);
    $ler = function () use ($s): string {
        $r = '';
        while (($l = fgets($s, 1024)) !== false) { $r .= $l; if (strlen($l) < 4 || $l[3] === ' ') break; }
        return $r;
    };
    $cmd = function (string $c, array $esperado) use ($s, $ler): bool {
        if ($c !== '') fwrite($s, $c . "\r\n");
        $r = $ler();
        if (!in_array(substr($r, 0, 3), $esperado, true)) { error_log('smtp: resposta inesperada (código ' . (int)substr($r, 0, 3) . ').'); return false; }
        return true;
    };
    $ehlo = preg_replace('/[^A-Za-z0-9.\-]/', '', explode('@', $from)[1] ?? 'localhost');
    $ok = $cmd('', ['220']) && $cmd("EHLO $ehlo", ['250']);
    if ($ok && $port !== 465) {
        $ok = $cmd('STARTTLS', ['220']) && stream_socket_enable_crypto($s, true, STREAM_CRYPTO_METHOD_TLS_CLIENT) && $cmd("EHLO $ehlo", ['250']);
    }
    $ok = $ok && $cmd('AUTH LOGIN', ['334']) && $cmd(base64_encode((string)$cfg['user']), ['334']) && $cmd(base64_encode((string)$cfg['pass']), ['235'])
        && $cmd("MAIL FROM:<$from>", ['250']) && $cmd("RCPT TO:<$para>", ['250', '251']) && $cmd('DATA', ['354']);
    if ($ok) {
        $msg = 'To: <' . $para . ">\r\nSubject: $assunto\r\nDate: " . date('r') . "\r\nMessage-ID: <" . bin2hex(random_bytes(12)) . '@' . $ehlo . ">\r\n" . $headers . "\r\n\r\n" . $corpo;
        $msg = preg_replace('/^\./m', '..', str_replace(["\r\n", "\n"], ["\n", "\r\n"], $msg)) ?? $msg; // dot-stuffing
        $ok = $cmd($msg . "\r\n.", ['250']);
    }
    @fwrite($s, "QUIT\r\n");
    fclose($s);
    return $ok;
}

/** Monta o HTML padrão dos e-mails do painel (marca, parágrafos, botão opcional, rodapé). */
function email_html(string $titulo, array $paragrafos, ?string $botao = null, ?string $link = null, ?string $destaque = null): string {
    $e = fn($s) => htmlspecialchars($s, ENT_QUOTES, 'UTF-8');
    $ps = implode('', array_map(fn($p) => '<p style="margin:0 0 14px;color:#334155;font-size:15px;line-height:1.55">' . $e($p) . '</p>', $paragrafos));
    $dest = $destaque ? '<p style="margin:8px 0 18px;font:700 30px/1.2 ui-monospace,Consolas,monospace;letter-spacing:6px;color:#0b1220">' . $e($destaque) . '</p>' : '';
    $btn = $botao && $link ? '<p style="margin:8px 0 18px"><a href="' . $e($link) . '" style="display:inline-block;background:#2563eb;color:#ffffff;text-decoration:none;font-weight:700;padding:12px 20px;border-radius:8px">' . $e($botao) . '</a></p>'
        . '<p style="margin:0 0 14px;color:#64748b;font-size:13px">Se o botão não abrir, copie este endereço: <br>' . $e($link) . '</p>' : '';
    return '<!doctype html><html lang="pt-BR"><body style="margin:0;background:#f5f7fb;font-family:Inter,Segoe UI,Arial,sans-serif">'
        . '<div style="max-width:520px;margin:0 auto;padding:28px 16px">'
        . '<p style="margin:0 0 16px;font-weight:800;color:#0b1220">Código <span style="color:#2563eb">SMD</span> BR</p>'
        . '<div style="background:#ffffff;border:1px solid #dde4ee;border-radius:16px;padding:24px">'
        . '<h1 style="margin:0 0 14px;font-size:20px;color:#0b1220">' . $e($titulo) . '</h1>' . $ps . $dest . $btn . '</div>'
        . '<p style="margin:16px 0 0;color:#64748b;font-size:12px">E-mail automático do painel do ConsultCIBR. Não responda a esta mensagem.</p>'
        . '</div></body></html>';
}
