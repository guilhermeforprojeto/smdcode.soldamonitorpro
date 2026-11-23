<?php
// POST {email, perfil, consentimento, origem} → entra na lista de espera do Pro.
declare(strict_types=1);
require __DIR__ . '/_db.php';

$in = read_json();
if (!empty($in['site'])) json_out(200, ['ok' => true]); // honeypot: robô
$email = strtolower(trim((string)($in['email'] ?? '')));
if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 254) json_out(422, ['erro' => 'E-mail inválido.']);
if (($in['consentimento'] ?? false) !== true) json_out(422, ['erro' => 'É preciso aceitar o recebimento de e-mails.']);
$profile = in_array($in['perfil'] ?? '', ['tecnico', 'loja', 'hobby'], true) ? $in['perfil'] : 'tecnico';

try {
    $st = db()->prepare('INSERT INTO waitlist (email, profile, consent_at, source_page, created_at) VALUES (?,?,?,?,?)
                         ON CONFLICT(email) DO UPDATE SET profile = excluded.profile, consent_at = excluded.consent_at');
    $t = now();
    $st->execute([$email, $profile, $t, clean($in['origem'] ?? '', 120), $t]);
} catch (Throwable $e) {
    error_log('espera.php: ' . $e->getMessage());
    json_out(500, ['erro' => 'Erro ao salvar. Tente de novo.']);
}
json_out(200, ['ok' => true]);
