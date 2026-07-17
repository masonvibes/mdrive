<?php
/**
 * Reset the master key. SSH only.
 *
 *   php bin/reset-master.php
 *
 * This resets the key and NOTHING else. Shares, files, and guest keys all
 * survive — losing your password is an authentication problem, and destroying
 * every live share wouldn't fix it. Anyone who can run this already has shell
 * on the box and could read the database directly, so a wipe here would punish
 * you and no one else. If you want the drive emptied, that's bin/wipe.php, and
 * it's a separate command precisely so you can't do it by accident.
 */

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require __DIR__ . '/_cli.php';

$key = mdrive_random_key(24);
mdrive_set_setting('master_hash', mdrive_hash_key($key));

$count = (int) mdrive_db()->query('SELECT COUNT(*) FROM shares')->fetchColumn();

fwrite(STDOUT, "\n  New master key:\n\n      {$key}\n\n");
fwrite(STDOUT, "  Save it now — it isn't stored anywhere readable.\n");
fwrite(STDOUT, "  {$count} share" . ($count === 1 ? '' : 's') . " left untouched.\n\n");
