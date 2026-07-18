<?php
/**
 * Small shared helpers: escaping, URLs, keys, formatting.
 */

declare(strict_types=1);

function cfg(string $key, $default = null)
{
    return $GLOBALS['MDRIVE'][$key] ?? $default;
}

function h(?string $s): string
{
    return htmlspecialchars((string) $s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function url(string $path = '/'): string
{
    return cfg('base_path') . $path;
}

/** Cache-bust bundled assets by mtime, so a deploy doesn't serve stale CSS. */
function asset_url(string $path): string
{
    $file = MDRIVE_PUBLIC_DIR . $path;
    $v    = is_file($file) ? (string) filemtime($file) : '0';
    return url($path) . '?v=' . $v;
}

/**
 * Abort with a visitor-safe message. Internal detail (paths, SQL, exceptions)
 * goes to the PHP error log and is shown in the response only when config's
 * `debug` is on — so a broken deploy doesn't leak its innards to every visitor.
 */
function mdrive_fail(string $public, string $detail = '', int $status = 500): void
{
    if ($detail !== '') {
        error_log('mdrive: ' . $public . ' — ' . $detail);
    }
    http_response_code($status);
    exit(h($public . (cfg('debug') && $detail !== '' ? ' [' . $detail . ']' : '')));
}

function mdrive_ensure_data_dirs(): void
{
    foreach ([cfg('data_dir'), cfg('files_dir'), cfg('tmp_dir')] as $dir) {
        if (!is_dir($dir) && !@mkdir($dir, 0770, true) && !is_dir($dir)) {
            mdrive_fail('Storage is unavailable.', 'cannot create data dir: ' . $dir);
        }
    }
}

/**
 * Key alphabet. No 0/O/I/l — a key gets read aloud, retyped off a screenshot,
 * and pasted out of a mangled email, and those four cost more in support than
 * the entropy they add. 16 chars of this alphabet is ~93 bits, which is far
 * past anything guessable at HTTP speed.
 */
const MDRIVE_KEY_ALPHABET = '23456789ABCDEFGHJKLMNPQRSTUVWXYZabcdefghijkmnopqrstuvwxyz';

function mdrive_random_key(int $len = 16): string
{
    $alpha = MDRIVE_KEY_ALPHABET;
    $max   = strlen($alpha) - 1;
    $out   = '';
    for ($i = 0; $i < $len; $i++) {
        $out .= $alpha[random_int(0, $max)];
    }
    return $out;
}

function mdrive_hash_key(string $key): string
{
    return hash('sha256', $key);
}

function mdrive_now(): string
{
    return gmdate('Y-m-d\TH:i:s\Z');
}

function mdrive_format_bytes(int $bytes): string
{
    if ($bytes < 1024) {
        return $bytes . ' B';
    }
    $units = ['KB', 'MB', 'GB', 'TB'];
    $n     = (float) $bytes;
    $i     = -1;
    do {
        $n /= 1024;
        $i++;
    } while ($n >= 1024 && $i < count($units) - 1);

    return ($n >= 10 ? round($n) : round($n, 1)) . ' ' . $units[$i];
}

/** Parse "1 GB", "500mb", "1024" into bytes. Returns null if unparseable. */
function mdrive_parse_bytes(string $s): ?int
{
    if (!preg_match('/^\s*([0-9]*\.?[0-9]+)\s*(b|kb|mb|gb|tb)?\s*$/i', $s, $m)) {
        return null;
    }
    $mult = ['b' => 1, 'kb' => 1024, 'mb' => 1048576, 'gb' => 1073741824, 'tb' => 1099511627776];
    $unit = strtolower($m[2] ?? 'b');
    return (int) round((float) $m[1] * $mult[$unit]);
}

/** "6d left", "3h left", "expired", or null for shares that never expire. */
function mdrive_expiry_label(?string $expires_at): ?string
{
    if (!$expires_at) {
        return null;
    }
    $secs = strtotime($expires_at) - time();
    if ($secs <= 0) {
        return 'expired';
    }
    if ($secs < 3600) {
        return max(1, (int) round($secs / 60)) . 'm left';
    }
    if ($secs < 86400) {
        return (int) round($secs / 3600) . 'h left';
    }
    return (int) round($secs / 86400) . 'd left';
}

function mdrive_json(array $data, int $status = 200): void
{
    http_response_code($status);
    header('Content-Type: application/json');
    echo json_encode($data);
    exit;
}

function mdrive_csrf_token(): string
{
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(16));
    }
    return $_SESSION['csrf'];
}

function mdrive_check_csrf(): void
{
    $sent  = $_POST['csrf'] ?? ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? '');
    $token = (string) ($_SESSION['csrf'] ?? '');
    // Fail closed when the session has no token yet: hash_equals('', '') is true,
    // so comparing against an empty stored token would let an empty csrf field
    // pass. A missing token means "no legitimate form was ever rendered" — reject.
    if ($token === '' || !hash_equals($token, (string) $sent)) {
        http_response_code(400);
        exit('Bad request.');
    }
}
