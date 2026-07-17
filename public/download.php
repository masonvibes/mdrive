<?php
/**
 * The only way bytes ever leave this app.
 *
 * Files live outside the webroot, so Apache can't serve them and every rule —
 * key, expiry, revocation — gets enforced here or not at all.
 *
 * Range requests are honoured. That isn't a nicety: without it a 1.2GB mp4
 * can't be seeked and a download that dies at 90% restarts from zero.
 */

require __DIR__ . '/lib/bootstrap.php';
require __DIR__ . '/lib/shares.php';

$file_id = (int) ($_GET['f'] ?? 0);

$stmt = mdrive_db()->prepare('SELECT * FROM files WHERE id = ?');
$stmt->execute([$file_id]);
$file = $stmt->fetch();

if (!$file) {
    http_response_code(404);
    exit('Not found.');
}

// Admins reach any file; a guest reaches only the share their key opened.
$share = null;
if (mdrive_is_admin()) {
    $share = mdrive_find_share((int) $file['share_id']);
} else {
    $current = mdrive_current_share();
    if ($current && (int) $current['id'] === (int) $file['share_id']) {
        $share = $current;
    }
}

if (!$share) {
    http_response_code(404); // 404, not 403 — a wrong key learns nothing about what exists
    exit('Not found.');
}

$path = mdrive_share_dir($share) . '/' . $file['disk_name'];
if (!is_file($path)) {
    http_response_code(404);
    exit('Not found.');
}

$size = (int) filesize($path);
$name = (string) $file['orig_name'];

// Count the fetch once, when the whole file is asked for. Range requests are
// the same download continued, and counting them would turn one resumed video
// into fifty.
if (empty($_SERVER['HTTP_RANGE']) && !mdrive_is_admin()) {
    $stmt = mdrive_db()->prepare('UPDATE shares SET downloads = downloads + 1 WHERE id = ?');
    $stmt->execute([(int) $share['id']]);
}

// ---- Range --------------------------------------------------------------
$start = 0;
$end   = $size - 1;
$partial = false;

if (!empty($_SERVER['HTTP_RANGE'])) {
    if (!preg_match('/^bytes=(\d*)-(\d*)$/', (string) $_SERVER['HTTP_RANGE'], $m)) {
        header('Content-Range: bytes */' . $size);
        http_response_code(416);
        exit;
    }

    if ($m[1] === '' && $m[2] !== '') {
        // "bytes=-500" — the last 500 bytes.
        $start = max(0, $size - (int) $m[2]);
    } else {
        $start = (int) $m[1];
        if ($m[2] !== '') {
            $end = min((int) $m[2], $size - 1);
        }
    }

    if ($start > $end || $start >= $size) {
        header('Content-Range: bytes */' . $size);
        http_response_code(416);
        exit;
    }
    $partial = true;
}

$length = $end - $start + 1;

// Buffering a 1.2GB file into memory would kill the request; hand it out in
// pieces instead, and don't let PHP hold any of it.
while (ob_get_level() > 0) {
    ob_end_clean();
}

http_response_code($partial ? 206 : 200);
header('Content-Type: application/octet-stream');
header('Content-Disposition: attachment; filename="' . str_replace('"', '', $name) . '"; '
     . "filename*=UTF-8''" . rawurlencode($name));
header('Content-Length: ' . $length);
header('Accept-Ranges: bytes');
header('X-Content-Type-Options: nosniff');
header('Cache-Control: private, no-store');
if ($partial) {
    header('Content-Range: bytes ' . $start . '-' . $end . '/' . $size);
}

// A dropped connection should stop the read, not keep a worker busy pushing
// bytes into a closed socket.
ignore_user_abort(false);
@set_time_limit(0);

$fp = @fopen($path, 'rb');
if (!$fp) {
    http_response_code(500);
    exit;
}
fseek($fp, $start);

$chunk = 262144; // 256KB
$left  = $length;
while ($left > 0 && !feof($fp) && !connection_aborted()) {
    $read = fread($fp, (int) min($chunk, $left));
    if ($read === false || $read === '') {
        break;
    }
    echo $read;
    flush();
    $left -= strlen($read);
}
fclose($fp);
exit;
