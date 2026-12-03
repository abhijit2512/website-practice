<?php
/* DigitTech Portal — WhatsApp webhook (Meta WhatsApp Cloud API).
   The admin sends a voice note or a text to the DigitTech WhatsApp number, e.g.
   "রাহুল আজকে হোমপেজ শেষ করেছে, প্রিয়া শুক্রবারের মধ্যে দুটো ব্লগ লিখবে".
   The portal understands it with AI and replies with what it will change.
   Admin replies OK → saved (or saved straight away if wa_task_confirm is false). NO → cancelled.
   Only numbers in wa_task_senders (default: wa_admin_to) are obeyed. Everyone else is ignored. */
require __DIR__ . '/lib/app.php';

// 1) Meta checks the webhook once when you connect it
if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    $vt = (string) cfg('wa_verify_token', '');
    if ($vt !== '' && ($_GET['hub_mode'] ?? '') === 'subscribe' && hash_equals($vt, (string) ($_GET['hub_verify_token'] ?? ''))) {
        header('Content-Type: text/plain');
        exit((string) ($_GET['hub_challenge'] ?? ''));
    }
    http_response_code(403);
    exit('Forbidden');
}

// 2) Every message must be signed by Meta with your App Secret
$raw = (string) file_get_contents('php://input');
$secret = (string) cfg('wa_app_secret', '');
$sig = (string) ($_SERVER['HTTP_X_HUB_SIGNATURE_256'] ?? '');
if ($secret === '' || !hash_equals('sha256=' . hash_hmac('sha256', $raw, $secret), $sig)) {
    http_response_code(403);
    exit('Bad signature');
}

// 3) Reply 200 to Meta at once, then do the slow work (speech-to-text + AI)
$data = json_decode($raw, true) ?: [];
http_response_code(200);
header('Content-Type: text/plain');
header('Content-Length: 2');
header('Connection: close');
echo 'OK';
if (function_exists('litespeed_finish_request')) litespeed_finish_request();
elseif (function_exists('fastcgi_finish_request')) fastcgi_finish_request();
else { @ob_end_flush(); flush(); }
ignore_user_abort(true);
@set_time_limit(180);

$allowed = wa_task_senders();
foreach ((array) ($data['entry'] ?? []) as $entry) {
    foreach ((array) ($entry['changes'] ?? []) as $change) {
        foreach ((array) ($change['value']['messages'] ?? []) as $msg) {
            try {
                wa_handle_message($msg, $allowed);
            } catch (Throwable $ex) {
                error_log('WhatsApp webhook: ' . $ex->getMessage());
                if (in_array(wa_digits((string) ($msg['from'] ?? '')), $allowed, true)) send_whatsapp_text((string) $msg['from'], '⚠️ ' . $ex->getMessage());
            }
        }
    }
}
exit;

function wa_handle_message(array $msg, array $allowed): void
{
    $from = wa_digits((string) ($msg['from'] ?? ''));
    $type = (string) ($msg['type'] ?? '');
    $id = (string) ($msg['id'] ?? '');
    if ($id === '' || !in_array($from, $allowed, true) || !in_array($type, ['text', 'audio'], true)) return;
    try {
        q('INSERT INTO wa_inbox (msg_id, sender, kind, status, created_at) VALUES (?,?,?,?,?)', [$id, $from, $type, 'new', now()]);
    } catch (PDOException $ex) {
        return; // Meta sent the same message again: already handled
    }
    $rowId = (int) db()->lastInsertId();
    $admin = q("SELECT * FROM users WHERE role = 'admin' AND active = 1 ORDER BY id")->fetchAll();
    $adminId = (int) ($admin[0]['id'] ?? 0);
    foreach ($admin as $a) if ($a['phone'] && str_ends_with($from, substr(wa_digits($a['phone']), -10))) { $adminId = (int) $a['id']; break; }

    $text = $type === 'text' ? trim((string) ($msg['text']['body'] ?? '')) : '';
    $word = mb_strtolower(trim($text, " .!\t\n"));

    // OK / NO answers to the last suggestion
    if ($type === 'text' && in_array($word, ['ok', 'yes', 'y', 'হ্যাঁ', 'হ্যা', 'ঠিক আছে', 'haan', 'ha', 'save', 'no', 'n', 'না', 'cancel', 'নাহ'], true)) {
        $pend = q("SELECT * FROM wa_inbox WHERE sender = ? AND status = 'awaiting' AND created_at >= ? ORDER BY id DESC LIMIT 1", [$from, date('Y-m-d H:i:s', time() - 3600)])->fetch();
        q("UPDATE wa_inbox SET status = 'reply' WHERE id = ?", [$rowId]);
        if (!$pend) { send_whatsapp_text($from, 'কিছু সেভ করার বাকি নেই। কাজের আপডেট ভয়েস বা লেখা হিসেবে পাঠান।'); return; }
        if (in_array($word, ['no', 'n', 'না', 'cancel', 'নাহ'], true)) {
            q("UPDATE wa_inbox SET status = 'cancelled' WHERE id = ?", [$pend['id']]);
            send_whatsapp_text($from, '❌ বাতিল করা হল। কিছুই সেভ হয়নি।');
            return;
        }
        $n = wa_apply($pend, $adminId);
        send_whatsapp_text($from, "✅ সেভ হয়েছে ($n টা পরিবর্তন)। এমপ্লয়িরা নিজেদের ড্যাশবোর্ডে দেখতে পাবে।");
        return;
    }

    // New update: voice note → text, then AI
    if ($type === 'audio') {
        [$bytes, $mime] = wa_download_media((string) ($msg['audio']['id'] ?? ''));
        $text = ai_transcribe($bytes, $mime);
    }
    if (mb_strlen($text) < 3) { q("UPDATE wa_inbox SET status = 'ignored' WHERE id = ?", [$rowId]); return; }
    $res = ai_parse_tasks(mb_substr($text, 0, 4000));
    q('UPDATE wa_inbox SET transcript = ?, result = ? WHERE id = ?', [$text, json_encode($res, JSON_UNESCAPED_UNICODE), $rowId]);
    q('INSERT INTO voice_logs (admin_id, transcript, result, applied, created_at) VALUES (?,?,?,0,?)', [$adminId, '[WhatsApp] ' . $text, json_encode($res, JSON_UNESCAPED_UNICODE), now()]);

    $lines = [];
    foreach ($res['actions'] as $i => $a) {
        $st = ['pending' => 'Pending', 'in_progress' => 'In progress', 'done' => 'Done'][$a['status']] ?? $a['status'];
        $lines[] = ($i + 1) . '. ' . ($a['type'] === 'add_task'
            ? "➕ {$a['employee']}: {$a['title']}" . ($a['due_date'] ? ' (due ' . date('d M', strtotime($a['due_date'])) . ')' : '') . " → $st"
            : "🔄 {$a['employee']}: {$a['title']} → $st");
    }
    $reply = ($type === 'audio' ? "🎙️ শুনেছি: \"$text\"\n\n" : '');
    if (!$res['actions']) {
        q("UPDATE wa_inbox SET status = 'empty' WHERE id = ?", [$rowId]);
        $reply .= "কোনো কাজ বুঝতে পারিনি।" . ($res['questions'] ? "\n❓ " . implode("\n❓ ", $res['questions']) : '') . "\nএমপ্লয়ির নাম আর কাজটা পরিষ্কার করে আবার বলুন।";
        send_whatsapp_text($from, $reply);
        return;
    }
    $reply .= "যা আপডেট হবে:\n" . implode("\n", $lines);
    if ($res['questions']) $reply .= "\n\n❓ " . implode("\n❓ ", $res['questions']);
    if (cfg('wa_task_confirm', true)) {
        q("UPDATE wa_inbox SET status = 'awaiting' WHERE id = ?", [$rowId]);
        $reply .= "\n\nসেভ করতে *OK* লিখুন, বাতিল করতে *NO* লিখুন।";
    } else {
        $n = wa_apply(q('SELECT * FROM wa_inbox WHERE id = ?', [$rowId])->fetch(), $adminId);
        $reply .= "\n\n✅ সেভ হয়েছে ($n টা পরিবর্তন)।";
    }
    send_whatsapp_text($from, $reply);
}

function wa_apply(array $row, int $adminId): int
{
    $saved = json_decode((string) $row['result'], true) ?: [];
    $clean = validate_task_actions(['actions' => $saved['actions'] ?? []]); // re-check against today's data
    $n = apply_task_actions($clean['actions'], $adminId);
    q("UPDATE wa_inbox SET status = 'saved' WHERE id = ?", [$row['id']]);
    q("UPDATE voice_logs SET applied = ? WHERE id = (SELECT id FROM (SELECT MAX(id) AS id FROM voice_logs WHERE admin_id = ? AND transcript = ?) x)", [$n, $adminId, '[WhatsApp] ' . $row['transcript']]);
    return $n;
}
