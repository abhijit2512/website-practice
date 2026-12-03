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
function attempt_login(string $ident, string $password): ?array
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
    start_session();
    session_regenerate_id(true);
    $_SESSION['uid'] = (int) $u['id'];
    $_SESSION['csrf'] = bin2hex(random_bytes(32));
    q('UPDATE users SET last_login_at = ? WHERE id = ?', [now(), $u['id']]);
    return $u;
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
