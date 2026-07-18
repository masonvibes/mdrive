<?php
/**
 * Delete expired shares, reap abandoned upload temp files, prune old rate-limit
 * rows. Cron.
 *
 *   0 4 * * * /usr/bin/php /home/USER/mdrive/bin/cleanup.php
 *
 * All of this also runs opportunistically whenever an admin opens god mode (see
 * mdrive_sweep_expired), so a drive without cron still self-heals — this just
 * does it on a clock. Expiry is enforced at the door regardless of either.
 */

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require __DIR__ . '/_cli.php';

$tmp    = mdrive_sweep_tmp();       // count the temp files reaped, for the log
$shares = mdrive_sweep_expired();   // expired shares (+ a now-empty tmp rescan) + attempts

fwrite(STDOUT, "swept {$shares} expired share(s), {$tmp} stale upload(s); rate-limit rows pruned\n");
