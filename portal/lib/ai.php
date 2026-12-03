<?php
/* DigitTech Portal — AI (OpenRouter or OpenAI, both use the same "chat completions" format) */
declare(strict_types=1);

function ai_chat(array $messages, bool $wantJson = true): array|string
{
    $key = (string) cfg('ai_api_key', '');
    if ($key === '') throw new RuntimeException('AI is not set up: add your API key as ai_api_key in portal/config.php.');
    $base = rtrim((string) cfg('ai_base_url', 'https://openrouter.ai/api/v1'), '/');
    $body = ['model' => cfg('ai_model', 'openai/gpt-4o-mini'), 'messages' => $messages, 'temperature' => 0.1];
    if ($wantJson) $body['response_format'] = ['type' => 'json_object'];

    $ch = curl_init($base . '/chat/completions');
    curl_setopt_array($ch, [
        CURLOPT_POST => true,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => 90,
        CURLOPT_HTTPHEADER => [
            'Authorization: Bearer ' . $key,
            'Content-Type: application/json',
            'HTTP-Referer: ' . site_url(),
            'X-Title: DigitTech Portal',
        ],
        CURLOPT_POSTFIELDS => json_encode($body, JSON_UNESCAPED_UNICODE),
    ]);
    $raw = curl_exec($ch);
    $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $err = curl_error($ch);
    curl_close($ch);
    if ($raw === false) throw new RuntimeException('Could not reach the AI service: ' . $err);
    $res = json_decode((string) $raw, true);
    if ($code >= 400 || !isset($res['choices'][0]['message']['content'])) {
        $msg = $res['error']['message'] ?? substr((string) $raw, 0, 300);
        throw new RuntimeException("AI service error ($code): $msg");
    }
    $content = trim((string) $res['choices'][0]['message']['content']);
    if (!$wantJson) return $content;
    $content = preg_replace('/^```(?:json)?\s*|\s*```$/', '', $content);
    $data = json_decode($content, true);
    if (!is_array($data)) throw new RuntimeException('The AI reply was not in the expected format. Please try again.');
    return $data;
}

/* Turn the admin's spoken instruction into task actions (not saved until the admin confirms). */
function ai_parse_tasks(string $transcript): array
{
    $emps = q("SELECT id, name, username, designation FROM users WHERE role = 'employee' AND active = 1 ORDER BY name")->fetchAll();
    $open = q("SELECT t.id, t.title, t.status, t.due_date, u.name AS employee FROM tasks t JOIN users u ON u.id = t.user_id
               WHERE t.status <> 'done' AND u.active = 1 ORDER BY t.id DESC LIMIT 200")->fetchAll();
    $system = "You are the task assistant for the admin of DigitTech, a digital agency in Kolkata.\n"
        . "The admin speaks in Bengali, Hindi or English (often mixed). Convert what they say into task actions.\n"
        . 'Today is ' . date('l, Y-m-d') . " (India time).\n\n"
        . "EMPLOYEES (use only these ids):\n" . json_encode($emps, JSON_UNESCAPED_UNICODE) . "\n\n"
        . "OPEN TASKS (use only these ids):\n" . json_encode($open, JSON_UNESCAPED_UNICODE) . "\n\n"
        . "Rules:\n"
        . "- If the admin says an existing open task is finished/started/still pending, use set_status with that task_id. Do not create a duplicate.\n"
        . "- For new work, use add_task. status is \"done\" if the admin says it is already completed, otherwise \"pending\".\n"
        . "- Match employee names loosely (nicknames, Bengali spellings). If you cannot tell who is meant, do not guess: add a question.\n"
        . "- Turn relative dates (today, tomorrow, Friday, আজ, কাল) into YYYY-MM-DD. Leave due_date null if none was said.\n"
        . "- Write each task title short and clear, in the same language the admin used.\n"
        . "- summary: one short line describing all actions, in the admin's language.\n\n"
        . "Reply with JSON only, exactly in this shape:\n"
        . '{"actions":[{"type":"add_task","employee_id":1,"title":"...","details":"","due_date":null,"status":"pending"},'
        . '{"type":"set_status","task_id":5,"status":"done"}],"questions":[],"summary":"..."}' . "\n"
        . 'Allowed status values: "pending", "in_progress", "done".';
    $out = ai_chat([['role' => 'system', 'content' => $system], ['role' => 'user', 'content' => $transcript]]);
    return validate_task_actions($out);
}

/* Never trust AI (or browser) output blindly: keep only actions that point at real, active records. */
function validate_task_actions(array $in): array
{
    $statuses = ['pending', 'in_progress', 'done'];
    $emps = [];
    foreach (q("SELECT id, name FROM users WHERE role = 'employee' AND active = 1")->fetchAll() as $r) $emps[(int) $r['id']] = $r['name'];
    $clean = [];
    foreach ((array) ($in['actions'] ?? []) as $a) {
        if (!is_array($a)) continue;
        $type = $a['type'] ?? '';
        $status = in_array($a['status'] ?? '', $statuses, true) ? $a['status'] : 'pending';
        if ($type === 'add_task') {
            $eid = (int) ($a['employee_id'] ?? 0);
            $title = trim((string) ($a['title'] ?? ''));
            if (!isset($emps[$eid]) || $title === '') continue;
            $due = (string) ($a['due_date'] ?? '');
            $due = preg_match('/^\d{4}-\d{2}-\d{2}$/', $due) ? $due : null;
            $clean[] = ['type' => 'add_task', 'employee_id' => $eid, 'employee' => $emps[$eid], 'title' => mb_substr($title, 0, 250),
                'details' => mb_substr(trim((string) ($a['details'] ?? '')), 0, 2000), 'due_date' => $due, 'status' => $status];
        } elseif ($type === 'set_status') {
            $t = q('SELECT t.id, t.title, t.status, u.name FROM tasks t JOIN users u ON u.id = t.user_id WHERE t.id = ? AND u.active = 1', [(int) ($a['task_id'] ?? 0)])->fetch();
            if (!$t) continue;
            $clean[] = ['type' => 'set_status', 'task_id' => (int) $t['id'], 'title' => $t['title'], 'employee' => $t['name'], 'from' => $t['status'], 'status' => $status];
        }
    }
    return [
        'actions' => $clean,
        'questions' => array_values(array_filter(array_map('strval', (array) ($in['questions'] ?? [])))),
        'summary' => (string) ($in['summary'] ?? ''),
    ];
}

function apply_task_actions(array $actions, int $adminId): int
{
    $n = 0;
    foreach ($actions as $a) {
        if ($a['type'] === 'add_task') {
            q('INSERT INTO tasks (user_id, title, details, due_date, status, source, created_by, created_at, updated_at, completed_at) VALUES (?,?,?,?,?,?,?,?,?,?)',
                [$a['employee_id'], $a['title'], $a['details'], $a['due_date'], $a['status'], 'voice', $adminId, now(), now(), $a['status'] === 'done' ? now() : null]);
            $n++;
        } elseif ($a['type'] === 'set_status') {
            set_task_status($a['task_id'], $a['status']);
            $n++;
        }
    }
    return $n;
}

function set_task_status(int $taskId, string $status): void
{
    if (!in_array($status, ['pending', 'in_progress', 'done'], true)) return;
    q('UPDATE tasks SET status = ?, updated_at = ?, completed_at = ? WHERE id = ?', [$status, now(), $status === 'done' ? now() : null, $taskId]);
}

/* Draft a blog post for SEO; the admin reviews and edits before publishing. */
function ai_draft_post(string $topic): array
{
    $system = "You write SEO blog posts for DigitTech, a Kolkata-based digital solutions company (websites, apps, AI solutions, SEO, digital marketing, advertising, branding, content, ghostwriting, internships).\n"
        . "Write helpful, original, honest content for small businesses and professionals in India. Do not invent statistics, prices, clients or awards.\n"
        . "Format the body with these markers only: '## Heading', '### Sub-heading', '- bullet', '1. step', '**bold**'. Separate blocks with a blank line. 700-1000 words. End with a short call to action to contact DigitTech.\n"
        . 'Reply with JSON only: {"title":"(max 65 chars, includes main keyword)","meta_description":"(max 155 chars)","excerpt":"(1-2 sentences)","body":"..."}';
    $out = ai_chat([['role' => 'system', 'content' => $system], ['role' => 'user', 'content' => 'Topic / keyword: ' . $topic]]);
    return [
        'title' => mb_substr(trim((string) ($out['title'] ?? '')), 0, 200),
        'meta_description' => mb_substr(trim((string) ($out['meta_description'] ?? '')), 0, 300),
        'excerpt' => trim((string) ($out['excerpt'] ?? '')),
        'body' => trim((string) ($out['body'] ?? '')),
    ];
}

/* Speech to text for WhatsApp voice notes (OpenAI-compatible /audio/transcriptions, e.g. OpenAI whisper-1). */
function ai_transcribe(string $bytes, string $mime): string
{
    $key = (string) cfg('stt_api_key', '') ?: (str_contains((string) cfg('ai_base_url', ''), 'api.openai.com') ? (string) cfg('ai_api_key', '') : '');
    if ($key === '') throw new RuntimeException('Voice notes need a speech-to-text key: set stt_api_key in portal/config.php (or send the update as a text message).');
    $base = rtrim((string) cfg('stt_base_url', 'https://api.openai.com/v1'), '/');
    $names = q("SELECT name FROM users WHERE role = 'employee' AND active = 1 ORDER BY name")->fetchAll(PDO::FETCH_COLUMN);
    $tmp = tempnam(sys_get_temp_dir(), 'wa');
    file_put_contents($tmp, $bytes);
    $ext = str_contains($mime, 'mpeg') ? 'mp3' : (str_contains($mime, 'mp4') || str_contains($mime, 'aac') ? 'm4a' : 'ogg');
    $ch = curl_init($base . '/audio/transcriptions');
    curl_setopt_array($ch, [
        CURLOPT_POST => true, CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 120,
        CURLOPT_HTTPHEADER => ['Authorization: Bearer ' . $key],
        CURLOPT_POSTFIELDS => [
            'file' => new CURLFile($tmp, explode(';', $mime)[0], "voice.$ext"),
            'model' => (string) cfg('stt_model', 'whisper-1'),
            'prompt' => 'DigitTech office work update in Bengali, Hindi or English. Employees: ' . implode(', ', $names) . '.',
        ],
    ]);
    $raw = curl_exec($ch);
    $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    @unlink($tmp);
    $res = json_decode((string) $raw, true);
    if ($code >= 400 || !isset($res['text'])) throw new RuntimeException('Speech-to-text error (' . $code . '): ' . ($res['error']['message'] ?? substr((string) $raw, 0, 200)));
    return trim((string) $res['text']);
}
