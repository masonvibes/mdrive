<?php
/**
 * Delete expired shares and abandoned upload temp files. Cron.
 *
 *   0 4 * * * /usr/bin/php /home/USER/mdrive/bin/cleanup.php
 *
 * Expiry is enforced at the door regardless of whether this ever runs — an
 * expired key opens nothing. This is what stops the disk filling with files
 * that are already logically gone.
 */

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require __DIR__ . '/_cli.php';

$shares = mdrive_sweep_expired();

// A browser that closes mid-upload leaves a part-file behind with nothing to
// finish it. Anything untouched for a day isn't coming back.
$tmp_removed = 0;
foreach ((glob(cfg('tmp_dir') . '/*') ?: []) as $path) {
    if (is_file($path) && (time() - filemtime($path)) > 86400) {
        @unlink($path);
        $tmp_removed++;
    }
}

$stmt = mdrive_db()->prepare("DELETE FROM attempts WHERE at < datetime('now', '-1 day')");
$stmt->execute();

fwrite(STDOUT, "swept {$shares} expired share(s), {$tmp_removed} stale upload(s)\n");
