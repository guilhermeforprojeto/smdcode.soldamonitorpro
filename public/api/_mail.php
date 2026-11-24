<?php
// Envio de e-mail transacional pelo servidor (mail() do cPanel, com SPF e DKIM do domínio).
// Remetente: $CONFIG['mail_from'] ou nao-responda@<domínio do site>. Nada aqui depende do domínio temporário.
declare(strict_types=1);

if (basename($_SERVER['SCRIPT_FILENAME'] ?? '') === '_mail.php') { http_response_code(404); exit; }

function site_base(): string {
    global $CONFIG;
    if (!empty($CONFIG['site_url'])) return rtrim((string)$CONFIG['site_url'], '/');
    $host = preg_replace('/[^A-Za-z0-9.\-:]/', '', (string)($_SERVER['HTTP_HOST'] ?? 'localhost'));
    $https = ($_SERVER['HTTPS'] ?? '') !== '' || ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https';
    return ($https ? 'https' : 'http') . '://' . $host;
}

function mail_from(): string {
    global $CONFIG;
    if (!empty($CONFIG['mail_from'])) return (string)$CONFIG['mail_from'];
    $host = parse_url(site_base(), PHP_URL_HOST) ?: 'localhost';
    return 'nao-responda@' . preg_replace('/^www\./', '', $host);
}

/** Envia um e-mail simples (texto + HTML). Em teste local ($CONFIG['mail_log']), grava num arquivo em vez de enviar. */
function enviar_email(string $para, string $assunto, string $texto, string $html): bool {
    global $CONFIG;
    if (!filter_var($para, FILTER_VALIDATE_EMAIL)) return false;
    $from = mail_from();
    $nome = 'Código SMD BR';
    if (!empty($CONFIG['mail_log'])) {
        file_put_contents((string)$CONFIG['mail_log'], "PARA: $para\nASSUNTO: $assunto\n$texto\n-----\n", FILE_APPEND);
        return true;
    }
    $b = 'b' . bin2hex(random_bytes(12));
    $headers = implode("\r\n", [
        'From: =?UTF-8?B?' . base64_encode($nome) . '?= <' . $from . '>',
        'Reply-To: ' . $from,
        'MIME-Version: 1.0',
        'Content-Type: multipart/alternative; boundary="' . $b . '"',
        'Auto-Submitted: auto-generated',
        'X-Auto-Response-Suppress: All',
    ]);
    $corpo = "--$b\r\nContent-Type: text/plain; charset=UTF-8\r\nContent-Transfer-Encoding: base64\r\n\r\n" . chunk_split(base64_encode($texto))
        . "--$b\r\nContent-Type: text/html; charset=UTF-8\r\nContent-Transfer-Encoding: base64\r\n\r\n" . chunk_split(base64_encode($html))
        . "--$b--\r\n";
    $ok = @mail($para, '=?UTF-8?B?' . base64_encode($assunto) . '?=', $corpo, $headers, '-f' . $from);
    if (!$ok) error_log("mail: falhou para $para ($assunto)");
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
        . '<p style="margin:16px 0 0;color:#64748b;font-size:12px">E-mail automático do painel do Código SMD BR. Não responda a esta mensagem.</p>'
        . '</div></body></html>';
}
