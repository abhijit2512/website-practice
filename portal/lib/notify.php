<?php
/* DigitTech Portal — email + WhatsApp notifications for attendance approval */
declare(strict_types=1);

function send_mail(string $to, string $subject, string $html): bool
{
    if ($to === '') return false;
    // Test mode: write the email to a file instead of sending it
    if ($log = cfg('mail_log')) {
        file_put_contents($log, "TO: $to\nSUBJECT: $subject\n$html\n-----\n", FILE_APPEND);
        return true;
    }
    $from = (string) cfg('mail_from', 'no-reply@' . ($_SERVER['HTTP_HOST'] ?? 'localhost'));
    $headers = [
        'MIME-Version: 1.0',
        'Content-Type: text/html; charset=UTF-8',
        'From: DigitTech Portal <' . $from . '>',
        'Reply-To: ' . $from,
        'X-Mailer: DigitTech-Portal',
    ];
    return @mail($to, '=?UTF-8?B?' . base64_encode($subject) . '?=', $html, implode("\r\n", $headers), '-f' . $from);
}

/* WhatsApp Cloud API (Meta). Needs an approved message template with 4 body variables:
   {{1}} employee name, {{2}} Log In/Log Out, {{3}} time, {{4}} approval link */
function send_whatsapp_template(string $to, array $vars): bool
{
    $token = (string) cfg('wa_token', '');
    $phoneId = (string) cfg('wa_phone_id', '');
    if ($token === '' || $phoneId === '' || $to === '') return false;
    $payload = [
        'messaging_product' => 'whatsapp',
        'to' => preg_replace('/\D/', '', $to),
        'type' => 'template',
        'template' => [
            'name' => cfg('wa_template', 'attendance_approval'),
            'language' => ['code' => cfg('wa_template_lang', 'en')],
            'components' => [[
                'type' => 'body',
                'parameters' => array_map(fn($v) => ['type' => 'text', 'text' => (string) $v], $vars),
            ]],
        ],
    ];
    $ch = curl_init(rtrim((string) cfg('wa_api_base', 'https://graph.facebook.com'), '/') . '/' . cfg('wa_api_version', 'v21.0') . '/' . rawurlencode($phoneId) . '/messages');
    curl_setopt_array($ch, [
        CURLOPT_POST => true,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => 20,
        CURLOPT_HTTPHEADER => ['Authorization: Bearer ' . $token, 'Content-Type: application/json'],
        CURLOPT_POSTFIELDS => json_encode($payload),
    ]);
    $res = curl_exec($ch);
    $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    if ($code < 200 || $code >= 300) error_log('WhatsApp send failed (' . $code . '): ' . substr((string) $res, 0, 500));
    return $code >= 200 && $code < 300;
}

/* Create a single-use approval link and notify the admin. Returns channels used, e.g. "email,whatsapp". */
function notify_attendance(array $user, int $attId, string $kind, string $at, bool $urgent = false): string
{
    $token = bin2hex(random_bytes(24));
    q('UPDATE attendance SET token_hash = ? WHERE id = ?', [hash('sha256', $token), $attId]);
    $link = site_url('portal/approve.php?t=' . $token);
    $label = kind_label($kind, $urgent);
    $late = $kind === 'in' ? minutes_late($user['shift'] ?? null, $at) : minutes_early($user['shift'] ?? null, $at);
    $lateText = $late ? ($kind === 'in' ? 'Late by ' : 'Left early by ') . fmt_minutes($late) : 'On time';
    $time = fmt_dt($at);
    $used = [];

    $html = '<div style="font-family:Arial,sans-serif;max-width:520px;margin:auto;border:1px solid #e3e8f0;border-radius:14px;overflow:hidden">'
        . '<div style="background:#06416f;color:#fff;padding:18px 22px;font-size:18px;font-weight:bold">DigitTech — ' . e($label) . ' approval</div>'
        . '<div style="padding:22px;color:#1d2433;font-size:15px;line-height:1.6">'
        . '<p><b>' . e($user['name']) . '</b> (' . e($user['username']) . ') pressed <b>' . e($label) . '</b>' . ($kind === 'in' ? ' (started work)' : ' (finished work)') . '.</p>'
        . ($urgent ? '<p style="background:#fdecea;color:#b71c1c;padding:10px 14px;border-radius:10px"><b>Urgent Log Out before shift end.</b> Reason: ' . e((string) q('SELECT note FROM attendance WHERE id = ?', [$attId])->fetchColumn()) . '</p>' : '')
        . '<table style="font-size:14px;margin:8px 0 18px"><tr><td style="color:#6b7790;padding-right:14px">Time</td><td><b>' . e($time) . '</b></td></tr>'
        . '<tr><td style="color:#6b7790;padding-right:14px">Shift</td><td>' . e(shift_label($user['shift'] ?? null)) . '</td></tr>'
        . '<tr><td style="color:#6b7790;padding-right:14px">Timing</td><td style="color:' . ($late ? '#c62828' : '#16a34a') . '"><b>' . e($lateText) . '</b></td></tr>'
        . '<tr><td style="color:#6b7790;padding-right:14px">Designation</td><td>' . e($user['designation'] ?: '—') . '</td></tr>'
        . '<tr><td style="color:#6b7790;padding-right:14px">IP address</td><td>' . e(client_ip()) . '</td></tr></table>'
        . '<a href="' . e($link) . '" style="display:inline-block;background:#26a6a6;color:#fff;text-decoration:none;padding:12px 22px;border-radius:30px;font-weight:bold">Review &amp; approve</a>'
        . '<p style="font-size:12px;color:#8a94a8;margin-top:20px">This link works once and expires in 7 days. You can also approve from the Admin panel.</p>'
        . '</div></div>';
    if (send_mail((string) cfg('admin_email', ''), "[DigitTech] $label approval: {$user['name']} — $time", $html)) $used[] = 'email';
    if (send_whatsapp_template((string) cfg('wa_admin_to', ''), [$user['name'], $label, $time, $link])) $used[] = 'whatsapp';

    $channels = implode(',', $used);
    q('UPDATE attendance SET notified = ? WHERE id = ?', [$channels ?: 'none', $attId]);
    return $channels;
}

function decide_attendance(int $attId, string $decision, ?int $byUser, string $via): bool
{
    if (!in_array($decision, ['approved', 'rejected'], true)) return false;
    $st = q("UPDATE attendance SET status = ?, decided_at = ?, decided_by = ?, decided_via = ?, token_hash = NULL WHERE id = ? AND status = 'pending'",
        [$decision, now(), $byUser, $via, $attId]);
    return $st->rowCount() > 0;
}

/* Leave request: email (and WhatsApp if set up) to the admin with a one-time review link */
function notify_leave(array $user, int $leaveId): string
{
    $l = q('SELECT * FROM leaves WHERE id = ?', [$leaveId])->fetch();
    $token = bin2hex(random_bytes(24));
    q('UPDATE leaves SET token_hash = ? WHERE id = ?', [hash('sha256', $token), $leaveId]);
    $link = site_url('portal/approve.php?t=' . $token);
    $days = leave_days($l['from_date'], $l['to_date']);
    $when = fmt_d($l['from_date']) . ($days > 1 ? ' → ' . fmt_d($l['to_date']) : '') . " ($days day" . ($days > 1 ? 's' : '') . ')';
    $type = leave_types()[$l['type']] ?? $l['type'];
    $html = '<div style="font-family:Arial,sans-serif;max-width:520px;margin:auto;border:1px solid #e3e8f0;border-radius:14px;overflow:hidden">'
        . '<div style="background:#06416f;color:#fff;padding:18px 22px;font-size:18px;font-weight:bold">DigitTech — Leave request</div>'
        . '<div style="padding:22px;color:#1d2433;font-size:15px;line-height:1.6">'
        . '<p><b>' . e($user['name']) . '</b> has asked for leave.</p>'
        . '<table style="font-size:14px;margin:8px 0 18px"><tr><td style="color:#6b7790;padding-right:14px">Dates</td><td><b>' . e($when) . '</b></td></tr>'
        . '<tr><td style="color:#6b7790;padding-right:14px">Type</td><td>' . e($type) . '</td></tr>'
        . '<tr><td style="color:#6b7790;padding-right:14px;vertical-align:top">Reason</td><td>' . nl2br(e($l['reason'] ?: '—')) . '</td></tr></table>'
        . '<a href="' . e($link) . '" style="display:inline-block;background:#26a6a6;color:#fff;text-decoration:none;padding:12px 22px;border-radius:30px;font-weight:bold">Review &amp; approve</a>'
        . '<p style="font-size:12px;color:#8a94a8;margin-top:20px">This link works once. You can also decide from Admin → Leave.</p></div></div>';
    $used = [];
    if (send_mail((string) cfg('admin_email', ''), "[DigitTech] Leave request: {$user['name']} — $when", $html)) $used[] = 'email';
    if (send_whatsapp_template((string) cfg('wa_admin_to', ''), [$user['name'], 'Leave request (' . $type . ')', $when, $link])) $used[] = 'whatsapp';
    return implode(',', $used);
}

function decide_leave(int $leaveId, string $decision, ?int $byUser, string $via, string $note = ''): bool
{
    if (!in_array($decision, ['approved', 'rejected'], true)) return false;
    $st = q("UPDATE leaves SET status = ?, decided_at = ?, decided_by = ?, decided_via = ?, admin_note = ?, token_hash = NULL WHERE id = ? AND status = 'pending'",
        [$decision, now(), $byUser, $via, $note !== '' ? mb_substr($note, 0, 250) : null, $leaveId]);
    if ($st->rowCount() < 1) return false;
    // Let the employee know by email (if they have one)
    $l = q('SELECT l.*, u.name, u.email FROM leaves l JOIN users u ON u.id = l.user_id WHERE l.id = ?', [$leaveId])->fetch();
    if ($l && $l['email']) {
        $when = fmt_d($l['from_date']) . ($l['to_date'] !== $l['from_date'] ? ' → ' . fmt_d($l['to_date']) : '');
        send_mail($l['email'], "[DigitTech] Your leave ($when) was $decision",
            '<div style="font-family:Arial,sans-serif;font-size:15px;line-height:1.6">Hi ' . e($l['name']) . ',<br><br>Your leave request for <b>' . e($when) . '</b> was <b>' . e($decision) . '</b>.'
            . ($note !== '' ? '<br>Note from admin: ' . e($note) : '') . '<br><br>— DigitTech</div>');
    }
    return true;
}

/* ---------- WhatsApp → task updates (admin sends a voice note or text to the business number) ---------- */
function wa_digits(string $n): string
{
    return preg_replace('/\D/', '', $n);
}
/* Numbers allowed to update tasks over WhatsApp (default: the admin number) */
function wa_task_senders(): array
{
    $list = (array) cfg('wa_task_senders', [cfg('wa_admin_to', '')]);
    return array_values(array_filter(array_map(fn($n) => wa_digits((string) $n), $list)));
}
function wa_graph(string $path, ?array $post = null): array
{
    $ch = curl_init(rtrim((string) cfg('wa_api_base', 'https://graph.facebook.com'), '/') . '/' . cfg('wa_api_version', 'v21.0') . '/' . ltrim($path, '/'));
    $opts = [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 30, CURLOPT_HTTPHEADER => ['Authorization: Bearer ' . cfg('wa_token', ''), 'Content-Type: application/json']];
    if ($post !== null) { $opts[CURLOPT_POST] = true; $opts[CURLOPT_POSTFIELDS] = json_encode($post, JSON_UNESCAPED_UNICODE); }
    curl_setopt_array($ch, $opts);
    $res = curl_exec($ch);
    $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    if ($code < 200 || $code >= 300) error_log('WhatsApp API ' . $path . ' failed (' . $code . '): ' . substr((string) $res, 0, 400));
    return json_decode((string) $res, true) ?: [];
}
/* Plain text reply (allowed for 24 h after the admin's own message) */
function send_whatsapp_text(string $to, string $text): bool
{
    if (cfg('wa_token', '') === '' || cfg('wa_phone_id', '') === '') return false;
    $r = wa_graph(rawurlencode((string) cfg('wa_phone_id')) . '/messages', ['messaging_product' => 'whatsapp', 'to' => wa_digits($to), 'type' => 'text', 'text' => ['body' => mb_substr($text, 0, 4000)]]);
    return !empty($r['messages']);
}
/* Download a voice note sent to the business number; returns [bytes, mime] */
function wa_download_media(string $mediaId): array
{
    $meta = wa_graph(rawurlencode($mediaId));
    if (empty($meta['url'])) throw new RuntimeException('Could not find the voice note on WhatsApp.');
    $ch = curl_init($meta['url']);
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 60, CURLOPT_FOLLOWLOCATION => true, CURLOPT_HTTPHEADER => ['Authorization: Bearer ' . cfg('wa_token', '')]]);
    $bytes = curl_exec($ch);
    $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    if ($bytes === false || $code >= 300 || strlen((string) $bytes) > 16 * 1024 * 1024) throw new RuntimeException('Could not download the voice note.');
    return [(string) $bytes, (string) ($meta['mime_type'] ?? 'audio/ogg')];
}
