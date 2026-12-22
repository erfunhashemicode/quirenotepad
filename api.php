<?php
// Quire backend: PHP 7.4+ with pdo_sqlite
declare(strict_types=1);
ini_set('display_errors', '0');
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');

function out(array $data, int $code = 200): void { http_response_code($code); echo json_encode($data); exit; }
function fail(string $msg, int $code = 400): void { out(['error' => $msg], $code); }
set_exception_handler(function ($e) { error_log('Quire: ' . $e->getMessage()); fail('Server error. Check the PHP error log.', 500); });

// Keep the database outside the public folder when possible.
function data_dir(): string {
    $root = rtrim($_SERVER['DOCUMENT_ROOT'] ?? '', '/');
    if ($root !== '') {
        $dir = dirname($root) . '/quire_data_' . substr(md5(__DIR__), 0, 8);
        if ((@is_dir($dir) || @mkdir($dir, 0700)) && @is_writable($dir)) return $dir;
    }
    $dir = __DIR__ . '/data';
    if (!is_dir($dir) && !mkdir($dir, 0700)) throw new RuntimeException('Cannot create data folder');
    if (!file_exists("$dir/.htaccess")) file_put_contents("$dir/.htaccess", "Require all denied\n");
    return $dir;
}
// In the fallback folder the file name is random, so it cannot be guessed.
function db_file(string $dir): string {
    $key = "$dir/key.php";
    if (!file_exists($key)) {
        $h = @fopen($key, 'x');
        if ($h) { fwrite($h, "<?php return 'db_" . bin2hex(random_bytes(16)) . ".sqlite';\n"); fclose($h); }
    }
    return $dir . '/' . (require $key);
}

if (($_SERVER['HTTP_X_QUIRE'] ?? '') !== '1') fail('Forbidden', 403); // blocks cross-site requests

$dir = data_dir();
$db = new PDO('sqlite:' . db_file($dir), null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
$db->exec('PRAGMA busy_timeout = 5000; PRAGMA foreign_keys = ON;
CREATE TABLE IF NOT EXISTS users (id INTEGER PRIMARY KEY, username TEXT NOT NULL UNIQUE, email TEXT, password TEXT NOT NULL, created_at TEXT DEFAULT CURRENT_TIMESTAMP, last_login TEXT);
CREATE TABLE IF NOT EXISTS notes (user_id INTEGER NOT NULL REFERENCES users(id) ON DELETE CASCADE, id TEXT NOT NULL, title TEXT, html TEXT, font TEXT, size TEXT, paper TEXT, at INTEGER, PRIMARY KEY (user_id, id));
CREATE TABLE IF NOT EXISTS attempts (ip TEXT, at INTEGER);');

function q(string $sql, array $p = []): PDOStatement { global $db; $s = $db->prepare($sql); $s->execute($p); return $s; }

$sessions = "$dir/sessions";
if (!is_dir($sessions)) mkdir($sessions, 0700);
$month = 60 * 60 * 24 * 30;
ini_set('session.gc_maxlifetime', (string)$month);
ini_set('session.gc_probability', '1');
ini_set('session.use_strict_mode', '1');
session_save_path($sessions);
session_name('quire');
$https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https';
session_set_cookie_params(['lifetime' => $month, 'path' => '/', 'secure' => $https, 'httponly' => true, 'samesite' => 'Lax']);
session_start();

$action = $_GET['a'] ?? '';
$post = $_SERVER['REQUEST_METHOD'] === 'POST';
$in = [];
if ($post) {
    $raw = file_get_contents('php://input', false, null, 0, 1100000);
    if (strlen($raw) > 1000000) fail('That note is too large.', 413);
    $in = json_decode($raw, true);
    if (!is_array($in)) $in = [];
}
function str(string $k): string { global $in; return isset($in[$k]) && is_scalar($in[$k]) ? (string)$in[$k] : ''; }

if ($action === 'signup' && $post || $action === 'login' && $post) {
    $ip = $_SERVER['REMOTE_ADDR'] ?? '';
    q('DELETE FROM attempts WHERE at < ?', [time() - 900]);
    if (q('SELECT COUNT(*) FROM attempts WHERE ip = ?', [$ip])->fetchColumn() >= 10) fail('Too many attempts. Try again in 15 minutes.', 429);
    $u = strtolower(trim(str('username')));
    $p = str('password');
    if ($action === 'signup') {
        $email = trim(str('email'));
        if (!preg_match('/^[a-z0-9_.-]{3,30}$/', $u)) fail('Username: 3 to 30 letters, numbers, dots, dashes or underscores.');
        if (strlen($p) < 8 || strlen($p) > 72) fail('Password must be 8 to 72 characters.');
        if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) fail('That email address is not valid.');
        q('INSERT INTO attempts VALUES (?, ?)', [$ip, time()]);
        if (q('SELECT 1 FROM users WHERE username = ?', [$u])->fetch()) fail('That username is taken.', 409);
        q('INSERT INTO users (username, email, password) VALUES (?, ?, ?)', [$u, $email, password_hash($p, PASSWORD_DEFAULT)]);
    }
    $row = q('SELECT id, password FROM users WHERE username = ?', [$u])->fetch();
    if (!$row || !password_verify($p, $row['password'])) {
        q('INSERT INTO attempts VALUES (?, ?)', [$ip, time()]);
        fail('Wrong username or password.', 401);
    }
    session_regenerate_id(true);
    $_SESSION['uid'] = (int)$row['id'];
    $_SESSION['user'] = $u;
    q('UPDATE users SET last_login = CURRENT_TIMESTAMP WHERE id = ?', [$row['id']]);
    out(['user' => $u]);
}

if ($action === 'me') out(['user' => $_SESSION['user'] ?? null]);

$uid = $_SESSION['uid'] ?? 0;
if (!$uid) fail('Please log in again.', 401);
// Guards against saving into another account after switching users in a second tab.
if (($_SERVER['HTTP_X_QUIRE_USER'] ?? '') !== $_SESSION['user']) fail('Please log in again.', 401);

if ($action === 'logout' && $post) { $_SESSION = []; session_destroy(); out(['ok' => true]); }
if ($action === 'notes') out(['notes' => q('SELECT id, title, html, font, size, paper, at FROM notes WHERE user_id = ? ORDER BY at DESC', [$uid])->fetchAll()]);
if ($action === 'save' && $post) {
    $id = str('id');
    if (!preg_match('/^[a-z0-9]{4,32}$/', $id)) fail('Bad note id.');
    q('INSERT OR REPLACE INTO notes (user_id, id, title, html, font, size, paper, at) VALUES (?, ?, ?, ?, ?, ?, ?, ?)',
        [$uid, $id, str('title'), str('html'), str('font'), str('size'), str('paper'), (int)str('at')]);
    out(['ok' => true]);
}
if ($action === 'delete' && $post) { q('DELETE FROM notes WHERE user_id = ? AND id = ?', [$uid, str('id')]); out(['ok' => true]); }
fail('Unknown request.', 404);
