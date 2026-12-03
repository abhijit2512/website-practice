<?php
/* DigitTech Portal — core: config, database, session, security helpers */
declare(strict_types=1);
date_default_timezone_set('Asia/Kolkata');

define('PORTAL_DIR', dirname(__DIR__));
define('SITE_DIR', dirname(PORTAL_DIR));

$cfgFile = PORTAL_DIR . '/config.php';
if (!is_file($cfgFile)) {
    http_response_code(503);
    exit('<h2 style="font-family:sans-serif">Portal is not set up yet.</h2><p style="font-family:sans-serif">Copy <b>portal/config.sample.php</b> to <b>portal/config.php</b>, fill in your database details, then open <b>/portal/install.php</b>. See PORTAL-SETUP.txt.</p>');
}
$GLOBALS['CFG'] = require $cfgFile;

function cfg(string $key, $default = null)
{
    return $GLOBALS['CFG'][$key] ?? $default;
}

if (!cfg('debug', false)) {
    ini_set('display_errors', '0');
    /* Friendly page instead of a blank screen if something goes wrong (details go to the error log) */
    set_exception_handler(function (Throwable $ex) {
        error_log('DigitTech portal: ' . $ex->getMessage() . ' in ' . $ex->getFile() . ':' . $ex->getLine());
        http_response_code(500);
        $db = $ex instanceof PDOException && stripos($ex->getMessage(), 'SQLSTATE[HY000] [') !== false;
        echo '<div style="font-family:sans-serif;max-width:520px;margin:60px auto;padding:0 16px"><h2>'
            . ($db ? 'Database connection failed' : 'Something went wrong') . '</h2><p>'
            . ($db ? 'Please check db_name, db_user and db_pass in portal/config.php (on Hostinger use the full name, e.g. u123456789_digittech).'
                   : 'Please try again in a minute. If it keeps happening, tell the admin.') . '</p></div>';
    });
}

/* ---------- URLs ---------- */
function site_url(string $path = ''): string
{
    return rtrim((string) cfg('site_url', ''), '/') . '/' . ltrim($path, '/');
}
function post_url(string $slug): string
{
    return cfg('pretty_urls', true) ? site_url('blog/' . rawurlencode($slug)) : site_url('post.php?slug=' . rawurlencode($slug));
}
function redirect(string $path): void
{
    header('Location: ' . (preg_match('~^https?://~', $path) ? $path : site_url($path)));
    exit;
}

/* ---------- Database ---------- */
function db(): PDO
{
    static $pdo = null;
    if ($pdo) return $pdo;
    $opts = [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC, PDO::ATTR_EMULATE_PREPARES => false];
    if (cfg('db_driver', 'mysql') === 'sqlite') {
        $pdo = new PDO('sqlite:' . cfg('db_path'), null, null, $opts);
        $pdo->exec('PRAGMA foreign_keys = ON');
    } else {
        $dsn = 'mysql:host=' . cfg('db_host', 'localhost') . ';dbname=' . cfg('db_name') . ';charset=utf8mb4';
        $pdo = new PDO($dsn, (string) cfg('db_user'), (string) cfg('db_pass'), $opts);
        $pdo->exec("SET time_zone = '+05:30'");
    }
    return $pdo;
}
function q(string $sql, array $params = []): PDOStatement
{
    $st = db()->prepare($sql);
    $st->execute($params);
    return $st;
}
function now(): string
{
    return date('Y-m-d H:i:s');
}
function today(): string
{
    return date('Y-m-d');
}
function client_ip(): string
{
    return substr((string) ($_SERVER['REMOTE_ADDR'] ?? ''), 0, 45);
}

/* ---------- Output helpers ---------- */
function e($s): string
{
    return htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8');
}
function fmt_dt(?string $dt, string $f = 'd M Y, h:i A'): string
{
    return $dt ? date($f, strtotime($dt)) : '—';
}
function fmt_d(?string $d): string
{
    return $d ? date('d M Y', strtotime($d)) : '—';
}
function badge(string $status): string
{
    $labels = ['pending' => 'Pending', 'in_progress' => 'In progress', 'done' => 'Done', 'approved' => 'Approved', 'rejected' => 'Rejected', 'published' => 'Published', 'draft' => 'Draft'];
    return '<span class="badge badge--' . e($status) . '">' . e($labels[$status] ?? ucfirst($status)) . '</span>';
}

/* ---------- Shifts, work log-in labels, late detection ---------- */
function shifts(): array
{
    return cfg('shifts', [
        'S1' => ['name' => 'Shift 1', 'start' => '11:00', 'end' => '20:00'],
        'S2' => ['name' => 'Shift 2', 'start' => '14:00', 'end' => '23:00'],
    ]);
}
function shift_label(?string $key): string
{
    $s = shifts()[$key ?? ''] ?? null;
    if (!$s) return 'No shift set';
    return $s['name'] . ' (' . date('g A', strtotime($s['start'])) . ' – ' . date('g A', strtotime($s['end'])) . ')';
}
function kind_label(string $kind, bool $urgent = false): string
{
    return $kind === 'in' ? 'Log In' : ($urgent ? '⚠ Urgent Log Out' : 'Log Out');
}
/* When the normal Log Out button unlocks today (shift end). null = no shift set, so any time. */
function logout_opens_at(?string $shiftKey, ?string $date = null): ?int
{
    $s = shifts()[$shiftKey ?? ''] ?? null;
    if (!$s) return null;
    return strtotime(($date ?? today()) . ' ' . $s['end']);
}
/* Minutes late for a log-in at $at for someone on $shiftKey (0 if on time or no shift). */
function minutes_late(?string $shiftKey, string $at): int
{
    $s = shifts()[$shiftKey ?? ''] ?? null;
    if (!$s) return 0;
    $start = strtotime(date('Y-m-d', strtotime($at)) . ' ' . $s['start']);
    $late = (int) floor((strtotime($at) - $start) / 60);
    return $late > (int) cfg('late_grace_minutes', 15) ? $late : 0;
}
/* Minutes left early for a log-out at $at (0 if on time). */
function minutes_early(?string $shiftKey, string $at): int
{
    $s = shifts()[$shiftKey ?? ''] ?? null;
    if (!$s) return 0;
    $end = strtotime(date('Y-m-d', strtotime($at)) . ' ' . $s['end']);
    $early = (int) floor(($end - strtotime($at)) / 60);
    return $early > (int) cfg('late_grace_minutes', 15) ? $early : 0;
}
function fmt_minutes(int $m): string
{
    return $m >= 60 ? intdiv($m, 60) . 'h ' . ($m % 60) . 'm' : $m . 'm';
}
function late_tag(?string $shiftKey, string $kind, string $at): string
{
    if ($kind === 'in' && ($m = minutes_late($shiftKey, $at))) return ' <span class="badge badge--rejected" title="After shift start">Late ' . fmt_minutes($m) . '</span>';
    if ($kind === 'out' && ($m = minutes_early($shiftKey, $at))) return ' <span class="badge badge--pending" title="Before shift end">Early ' . fmt_minutes($m) . '</span>';
    return '';
}
function leave_days(string $from, string $to): int
{
    return (int) ((strtotime($to) - strtotime($from)) / 86400) + 1;
}
function leave_types(): array
{
    return ['casual' => 'Casual leave', 'sick' => 'Sick leave', 'emergency' => 'Emergency leave', 'half_day' => 'Half day', 'other' => 'Other'];
}

/* ---------- Session + CSRF ---------- */
function start_session(): void
{
    if (session_status() === PHP_SESSION_ACTIVE) return;
    $secure = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || str_starts_with((string) cfg('site_url', ''), 'https://');
    session_name('dt_portal');
    session_set_cookie_params(['lifetime' => 0, 'path' => '/', 'httponly' => true, 'samesite' => 'Lax', 'secure' => $secure]);
    session_start();
    // idle timeout: 10 hours
    if (!empty($_SESSION['seen']) && time() - $_SESSION['seen'] > 36000) {
        $_SESSION = [];
        session_regenerate_id(true);
    }
    $_SESSION['seen'] = time();
}
function csrf_token(): string
{
    start_session();
    if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(32));
    return $_SESSION['csrf'];
}
function csrf_field(): string
{
    return '<input type="hidden" name="csrf" value="' . e(csrf_token()) . '">';
}
function check_csrf(): void
{
    start_session();
    $sent = (string) ($_POST['csrf'] ?? $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '');
    if (empty($_SESSION['csrf']) || !hash_equals($_SESSION['csrf'], $sent)) {
        http_response_code(400);
        exit('Security check failed. Please go back, refresh the page and try again.');
    }
}
function flash(?string $msg = null, string $type = 'ok')
{
    start_session();
    if ($msg !== null) {
        $_SESSION['flash'][] = [$type, $msg];
        return null;
    }
    $all = $_SESSION['flash'] ?? [];
    unset($_SESSION['flash']);
    return $all;
}

/* ---------- Auth ---------- */
function current_user(): ?array
{
    static $cache = [];
    start_session();
    $uid = (int) ($_SESSION['uid'] ?? 0);
    if (!$uid) return null;
    if (!array_key_exists($uid, $cache)) {
        $cache[$uid] = q('SELECT * FROM users WHERE id = ? AND active = 1', [$uid])->fetch() ?: null;
    }
    return $cache[$uid];
}
function require_login(?string $role = null): array
{
    $u = current_user();
    if (!$u) redirect('portal/index.php');
    if ($role && $u['role'] !== $role) {
        http_response_code(403);
        exit('You do not have access to this page.');
    }
    return $u;
}
function login_blocked(string $ident): bool
{
    $since = date('Y-m-d H:i:s', time() - 900);
    $byIp = (int) q('SELECT COUNT(*) FROM login_attempts WHERE ip = ? AND at > ?', [client_ip(), $since])->fetchColumn();
    $byId = (int) q('SELECT COUNT(*) FROM login_attempts WHERE ident = ? AND at > ?', [$ident, $since])->fetchColumn();
    return $byIp >= 15 || $byId >= 6;
}
/* Step 1 of sign-in: check username + password (also counts wrong attempts). Does not sign in yet. */
function check_credentials(string $ident, string $password): ?array
{
    $ident = strtolower(trim($ident));
    if ($ident === '' || login_blocked($ident)) return null;
    $u = q('SELECT * FROM users WHERE (LOWER(username) = ? OR LOWER(email) = ?) AND active = 1', [$ident, $ident])->fetch();
    if (!$u || !password_verify($password, $u['password_hash'])) {
        q('INSERT INTO login_attempts (ident, ip, at) VALUES (?, ?, ?)', [$ident, client_ip(), now()]);
        return null;
    }
    q('DELETE FROM login_attempts WHERE ident = ?', [$ident]);
    if (password_needs_rehash($u['password_hash'], PASSWORD_DEFAULT)) {
        q('UPDATE users SET password_hash = ? WHERE id = ?', [password_hash($password, PASSWORD_DEFAULT), $u['id']]);
    }
    return $u;
}
/* Step 2: start the signed-in session */
function complete_login(array $u): void
{
    start_session();
    session_regenerate_id(true);
    unset($_SESSION['otp_uid'], $_SESSION['otp_sent']);
    $_SESSION['uid'] = (int) $u['id'];
    $_SESSION['csrf'] = bin2hex(random_bytes(32));
    q('UPDATE users SET last_login_at = ?, otp_hash = NULL, otp_expires = NULL, otp_tries = 0 WHERE id = ?', [now(), $u['id']]);
}
function needs_otp(array $u): bool
{
    return $u['role'] === 'admin' && cfg('admin_otp', true);
}

/* ---------- Admin OTP (6-digit code by email, valid 10 minutes, 5 tries) ---------- */
function otp_send(array $u): bool
{
    $code = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
    q('UPDATE users SET otp_hash = ?, otp_expires = ?, otp_tries = 0 WHERE id = ?', [hash('sha256', $u['id'] . '|' . $code), date('Y-m-d H:i:s', time() + 600), $u['id']]);
    start_session();
    $_SESSION['otp_uid'] = (int) $u['id'];
    $_SESSION['otp_sent'] = time();
    $to = (string) ($u['email'] ?: cfg('admin_email', ''));
    $html = '<div style="font-family:Arial,sans-serif;max-width:460px;margin:auto;border:1px solid #e3e8f0;border-radius:14px;overflow:hidden">'
        . '<div style="background:#06416f;color:#fff;padding:16px 22px;font-size:17px;font-weight:bold">DigitTech admin sign-in code</div>'
        . '<div style="padding:22px;color:#1d2433;font-size:15px;line-height:1.6"><p>Your one-time code is:</p>'
        . '<p style="font-size:34px;letter-spacing:8px;font-weight:bold;margin:6px 0 16px;color:#06416f">' . $code . '</p>'
        . '<p>It expires in 10 minutes. Sign-in attempt from IP ' . e(client_ip()) . ' at ' . e(fmt_dt(now())) . '.</p>'
        . '<p style="font-size:12px;color:#8a94a8">If this was not you, change your admin password now.</p></div></div>';
    require_once __DIR__ . '/notify.php';
    return send_mail($to, "DigitTech admin code: $code", $html);
}
/* Returns: 'ok' | 'wrong' | 'expired' | 'locked' */
function otp_verify(string $code): string
{
    start_session();
    $uid = (int) ($_SESSION['otp_uid'] ?? 0);
    $u = $uid ? q('SELECT * FROM users WHERE id = ? AND active = 1', [$uid])->fetch() : null;
    if (!$u || !$u['otp_hash'] || strtotime((string) $u['otp_expires']) < time()) return 'expired';
    if ((int) $u['otp_tries'] >= 5) return 'locked';
    $code = preg_replace('/\D/', '', $code);
    if (!hash_equals($u['otp_hash'], hash('sha256', $u['id'] . '|' . $code))) {
        q('UPDATE users SET otp_tries = otp_tries + 1 WHERE id = ?', [$u['id']]);
        return (int) $u['otp_tries'] + 1 >= 5 ? 'locked' : 'wrong';
    }
    complete_login($u);
    return 'ok';
}

function logout(): void
{
    start_session();
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $p = session_get_cookie_params();
        setcookie(session_name(), '', time() - 42000, $p['path'], $p['domain'], $p['secure'], $p['httponly']);
    }
    session_destroy();
}
function random_password(int $len = 10): string
{
    $chars = 'ABCDEFGHJKLMNPQRSTUVWXYZabcdefghijkmnpqrstuvwxyz23456789';
    $out = '';
    for ($i = 0; $i < $len; $i++) $out .= $chars[random_int(0, strlen($chars) - 1)];
    return $out;
}
function json_out($data, int $code = 200): void
{
    http_response_code($code);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

/* ---------- Simple, safe text formatting for blog posts ----------
   ## Heading, ### Sub-heading, - bullet, 1. numbered, **bold**, [text](https://link) */
function render_text(string $src): string
{
    $src = str_replace("\r\n", "\n", trim($src));
    $inline = function (string $t): string {
        $t = e($t);
        $t = preg_replace('/\*\*(.+?)\*\*/u', '<strong>$1</strong>', $t);
        $t = preg_replace_callback('/\[([^\]]+)\]\(((?:https?:\/\/|\/|[a-z0-9-]+\.(?:html|php))[^\s)]*)\)/iu', function ($m) {
            $ext = str_starts_with($m[2], 'http') && !str_starts_with($m[2], rtrim((string) cfg('site_url', ''), '/'));
            $href = str_starts_with($m[2], 'http') ? $m[2] : e(site_url($m[2]));
            return '<a href="' . $href . '"' . ($ext ? ' target="_blank" rel="noopener"' : '') . '>' . $m[1] . '</a>';
        }, $t);
        return $t;
    };
    $html = '';
    foreach (preg_split("/\n{2,}/", $src) as $block) {
        $lines = explode("\n", trim($block));
        if (preg_match('/^(#{2,3})\s+(.*)$/', $lines[0], $m) && count($lines) === 1) {
            $tag = strlen($m[1]) === 2 ? 'h2' : 'h3';
            $html .= "<$tag>" . $inline($m[2]) . "</$tag>\n";
        } elseif (preg_match('/^[-*]\s+/', $lines[0])) {
            $html .= "<ul>\n";
            foreach ($lines as $l) $html .= '<li>' . $inline(preg_replace('/^[-*]\s+/', '', $l)) . "</li>\n";
            $html .= "</ul>\n";
        } elseif (preg_match('/^\d+[.)]\s+/', $lines[0])) {
            $html .= "<ol>\n";
            foreach ($lines as $l) $html .= '<li>' . $inline(preg_replace('/^\d+[.)]\s+/', '', $l)) . "</li>\n";
            $html .= "</ol>\n";
        } else {
            $html .= '<p>' . implode("<br>\n", array_map($inline, $lines)) . "</p>\n";
        }
    }
    return $html;
}
function slugify(string $s): string
{
    $s = strtolower(trim(preg_replace('/[^A-Za-z0-9]+/', '-', $s), '-'));
    return substr($s !== '' ? $s : 'post-' . date('YmdHis'), 0, 120);
}
