<?php
/**
 * Destroy every share and file. SSH only.
 *
 *   php bin/wipe.php --yes
 *
 * The panic button. Separate from reset-master.php on purpose: emptying the
 * drive and forgetting your password are different problems, and bundling them
 * means every lost password costs you every live share.
 *
 * The master key survives — you'll still be able to log in, to an empty drive.
 * Pass --all to reset the key too, which returns the app to first-run.
 */

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require __DIR__ . '/_cli.php';

$args = array_slice($argv, 1);
$all  = in_array('--all', $args, true);

$stats = mdrive_stats();

if (!in_array('--yes', $args, true)) {
    fwrite(STDOUT, "\n  This deletes {$stats['shares']} share(s), {$stats['files']} file(s), "
                 . mdrive_format_bytes((int) $stats['bytes']) . ".\n");
    fwrite(STDOUT, "  Every key stops working. There is no undo.\n\n");
    fwrite(STDOUT, "  Re-run with --yes to do it" . ($all ? ", --all also resets the master key" : '') . ".\n\n");
    exit(1);
}

foreach (mdrive_db()->query('SELECT * FROM shares')->fetchAll() as $share) {
    mdrive_delete_share($share);
}

fwrite(STDOUT, "\n  Deleted {$stats['shares']} share(s), {$stats['files']} file(s).\n");

if ($all) {
    mdrive_db()->exec("DELETE FROM settings WHERE k = 'master_hash'");
    fwrite(STDOUT, "  Master key cleared — the next visit will show first-run setup.\n");
}

fwrite(STDOUT, "\n");
