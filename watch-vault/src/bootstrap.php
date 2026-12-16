<?php
declare(strict_types=1);
defined('WV') or exit;

define('WV_ROOT', dirname(__DIR__));
define('WV_VERSION', '1.0.0');

require __DIR__ . '/fields.php';
require __DIR__ . '/schema.php';
require __DIR__ . '/images.php';
require __DIR__ . '/markdown.php';
require __DIR__ . '/transfer.php';
require __DIR__ . '/folders.php';

/* ---------- configuration and database ---------- */

function config(): array
{
    static $c = null;
    if ($c === null) {
        $c = require WV_ROOT . '/config.sample.php';
        $own = WV_ROOT . '/config.php';
        if (is_file($own)) {
            $c = array_replace_recursive($c, require $own);
        }
    }
    return $c;
}

function driver(): string
{
    return config()['db']['driver'] === 'mysql' ? 'mysql' : 'sqlite';
}

function db(): PDO
{
    static $pdo = null;
    if ($pdo !== null) {
        return $pdo;
    }
    $d = config()['db'];
    $opts = [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES   => false,
    ];
    if (driver() === 'mysql') {
        $dsn = sprintf('mysql:host=%s;port=%d;dbname=%s;charset=%s', $d['host'], $d['port'], $d['name'], $d['charset']);
        $conn = new PDO($dsn, $d['user'], $d['pass'], $opts);
    } else {
        $path = $d['sqlite_path'];
        $dir = dirname($path);
        if (!is_dir($dir)) {
            @mkdir($dir, 0775, true);
        }
        if (!is_dir($dir) || !is_writable($dir)) {
            throw new RuntimeException("The folder \"$dir\" must exist and be writable by the web server, so the database can be stored there.");
        }
        $conn = new PDO('sqlite:' . $path, null, null, $opts);
        $conn->exec('PRAGMA foreign_keys = ON');
        $conn->exec('PRAGMA busy_timeout = 5000');
    }
    migrate($conn);
    $pdo = $conn;
    return $pdo;
}

function q(string $sql, array $args = []): PDOStatement
{
    $st = db()->prepare($sql);
    $i = 1;
    foreach ($args as $v) {
        $type = is_int($v) ? PDO::PARAM_INT : ($v === null ? PDO::PARAM_NULL : PDO::PARAM_STR);
        $st->bindValue($i++, $v, $type);
    }
    $st->execute();
    return $st;
}

function one(string $sql, array $args = []): ?array
{
    $r = q($sql, $args)->fetch();
    return $r === false ? null : $r;
}

function all(string $sql, array $args = []): array
{
    return q($sql, $args)->fetchAll();
}

function val(string $sql, array $args = [])
{
    $r = q($sql, $args)->fetchColumn();
    return $r === false ? null : $r;
}

function setting(string $k): ?string
{
    $v = val('SELECT v FROM settings WHERE k = ?', [$k]);
    return $v === null ? null : (string)$v;
}

function set_setting(string $k, string $v): void
{
    if (val('SELECT COUNT(*) FROM settings WHERE k = ?', [$k])) {
        q('UPDATE settings SET v = ? WHERE k = ?', [$v, $k]);
    } else {
        q('INSERT INTO settings (k, v) VALUES (?, ?)', [$k, $v]);
    }
}

function now(): string
{
    return date('Y-m-d H:i:s');
}

function new_uid(): string
{
    $b = random_bytes(16);
    $b[6] = chr((ord($b[6]) & 0x0f) | 0x40);
    $b[8] = chr((ord($b[8]) & 0x3f) | 0x80);
    return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($b), 4));
}

/** Escape a term for LIKE ... ESCAPE '!' (works the same in SQLite and MySQL). */
function like(string $term): string
{
    return '%' . str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $term) . '%';
}

/* ---------- brands and tags ---------- */

function brand_id_for(string $name): ?int
{
    $name = trim(preg_replace('/\s+/', ' ', $name));
    if ($name === '') {
        return null;
    }
    $id = val('SELECT id FROM brands WHERE LOWER(name) = LOWER(?)', [$name]);
    if ($id) {
        return (int)$id;
    }
    q('INSERT INTO brands (name, created_at, updated_at) VALUES (?, ?, ?)', [$name, now(), now()]);
    return (int)db()->lastInsertId();
}

function parse_tags(string $s): array
{
    $out = [];
    foreach (preg_split('/[,;\n]+/', $s) as $t) {
        $t = trim(preg_replace('/\s+/', ' ', $t));
        if ($t !== '' && !in_array(mb_strtolower($t), array_map('mb_strtolower', $out), true)) {
            $out[] = mb_substr($t, 0, 60);
        }
    }
    return $out;
}

function set_watch_tags(int $watchId, array $names): void
{
    q('DELETE FROM watch_tags WHERE watch_id = ?', [$watchId]);
    foreach ($names as $name) {
        $tid = val('SELECT id FROM tags WHERE LOWER(name) = LOWER(?)', [$name]);
        if (!$tid) {
            q('INSERT INTO tags (name) VALUES (?)', [$name]);
            $tid = db()->lastInsertId();
        }
        q('INSERT INTO watch_tags (watch_id, tag_id) VALUES (?, ?)', [$watchId, (int)$tid]);
    }
    // Forget tags that no watch uses any more.
    q('DELETE FROM tags WHERE id NOT IN (SELECT tag_id FROM watch_tags)');
}

function watch_tags(int $watchId): array
{
    return array_column(all('SELECT t.name FROM tags t JOIN watch_tags wt ON wt.tag_id = t.id WHERE wt.watch_id = ? ORDER BY t.name', [$watchId]), 'name');
}

function touch_watch(int $id): void
{
    q('UPDATE watches SET updated_at = ? WHERE id = ?', [now(), $id]);
}

/* ---------- web helpers ---------- */

function h($s): string
{
    return htmlspecialchars((string)$s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function redirect(string $to): never
{
    header('Location: ' . $to, true, 303);
    exit;
}

function flash(string $msg, string $kind = 'ok'): void
{
    $_SESSION['flash'][] = [$kind, $msg];
}

function take_flash(): array
{
    $f = $_SESSION['flash'] ?? [];
    unset($_SESSION['flash']);
    return $f;
}

function is_https(): bool
{
    return (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
}

function start_session(): void
{
    session_name(config()['session_name']);
    session_set_cookie_params([
        'lifetime' => 0,
        'path'     => '',
        'secure'   => is_https(),
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_start();
}

function csrf_token(): string
{
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf'];
}

function csrf_field(): string
{
    return '<input type="hidden" name="csrf" value="' . h(csrf_token()) . '">';
}

function csrf_ok(): bool
{
    return isset($_POST['csrf'], $_SESSION['csrf']) && hash_equals($_SESSION['csrf'], (string)$_POST['csrf']);
}

function logged_in(): bool
{
    return !empty($_SESSION['auth']);
}

function post(string $k, string $default = ''): string
{
    $v = $_POST[$k] ?? $default;
    return is_string($v) ? trim($v) : $default;
}

function ini_bytes(string $key): int
{
    $v = trim((string)ini_get($key));
    if ($v === '') {
        return 0;
    }
    $n = (int)$v;
    switch (strtolower(substr($v, -1))) {
        case 'g': $n *= 1024;
        // no break
        case 'm': $n *= 1024;
        // no break
        case 'k': $n *= 1024;
    }
    return $n;
}

function human_bytes(int $b): string
{
    $u = ['bytes', 'KB', 'MB', 'GB', 'TB'];
    $i = 0;
    $n = (float)$b;
    while ($n >= 1024 && $i < count($u) - 1) {
        $n /= 1024;
        $i++;
    }
    return ($i === 0 ? (string)$b : number_format($n, $n < 10 ? 1 : 0)) . ' ' . $u[$i];
}
