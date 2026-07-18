<?php
/**
 * Share + file operations shared by the admin pages and the API.
 */

declare(strict_types=1);

function mdrive_share_dir(array $share): string
{
    return cfg('files_dir') . '/' . $share['slug'];
}

function mdrive_find_share(int $id): ?array
{
    $stmt = mdrive_db()->prepare('SELECT * FROM shares WHERE id = ?');
    $stmt->execute([$id]);
    return $stmt->fetch() ?: null;
}

function mdrive_share_files(int $share_id): array
{
    $stmt = mdrive_db()->prepare('SELECT * FROM files WHERE share_id = ? ORDER BY id');
    $stmt->execute([$share_id]);
    return $stmt->fetchAll();
}

/**
 * Create a share and mint its key. Returns [share_id, plaintext_key].
 *
 * The plaintext is returned exactly once, here. Nothing stores it — the row
 * gets a SHA-256 and a display prefix, and that's all anyone can ever recover.
 */
function mdrive_create_share(string $name, string $expiry_choice, bool $one_time): array
{
    $db = mdrive_db();

    // A slug is the share's private directory name and its internal id. It is
    // NOT the key and never appears in a URL a guest sees — regenerating a key
    // must not mean moving files on disk.
    do {
        $slug = strtolower(mdrive_random_key(12));
        $stmt = $db->prepare('SELECT 1 FROM shares WHERE slug = ?');
        $stmt->execute([$slug]);
    } while ($stmt->fetchColumn());

    $key = mdrive_random_key(16);

    $stmt = $db->prepare(
        'INSERT INTO shares (slug, name, key_hash, key_prefix, expires_at, one_time)
         VALUES (?, ?, ?, ?, ?, ?)'
    );
    $stmt->execute([
        $slug,
        mb_substr(trim($name), 0, 80),
        mdrive_hash_key($key),
        mb_substr($key, 0, 4),
        mdrive_expiry_to_timestamp($expiry_choice),
        $one_time ? 1 : 0,
    ]);

    $id  = (int) $db->lastInsertId();
    $dir = cfg('files_dir') . '/' . $slug;
    if (!is_dir($dir) && !@mkdir($dir, 0770, true) && !is_dir($dir)) {
        throw new RuntimeException('Could not create the share directory.');
    }

    return [$id, $key];
}

/** Mint a fresh key for an existing share. Returns the plaintext, once. */
function mdrive_regenerate_key(int $share_id): string
{
    $key  = mdrive_random_key(16);
    $stmt = mdrive_db()->prepare(
        'UPDATE shares SET key_hash = ?, key_prefix = ?, burned_at = NULL WHERE id = ?'
    );
    $stmt->execute([mdrive_hash_key($key), mb_substr($key, 0, 4), $share_id]);
    return $key;
}

function mdrive_delete_file(array $file): void
{
    $share = mdrive_find_share((int) $file['share_id']);
    if ($share) {
        @unlink(mdrive_share_dir($share) . '/' . $file['disk_name']);
    }
    $stmt = mdrive_db()->prepare('DELETE FROM files WHERE id = ?');
    $stmt->execute([(int) $file['id']]);
}

/** Delete a share, its rows, and its bytes. */
function mdrive_delete_share(array $share): void
{
    $dir = mdrive_share_dir($share);
    foreach (mdrive_share_files((int) $share['id']) as $f) {
        @unlink($dir . '/' . $f['disk_name']);
    }
    @rmdir($dir);

    // files rows go with it via ON DELETE CASCADE.
    $stmt = mdrive_db()->prepare('DELETE FROM shares WHERE id = ?');
    $stmt->execute([(int) $share['id']]);
}

function mdrive_stats(): array
{
    $db = mdrive_db();
    return [
        'shares' => (int) $db->query('SELECT COUNT(*) FROM shares')->fetchColumn(),
        'files'  => (int) $db->query('SELECT COUNT(*) FROM files')->fetchColumn(),
        'bytes'  => (int) $db->query('SELECT COALESCE(SUM(size), 0) FROM files')->fetchColumn(),
    ];
}

/**
 * Housekeeping: delete expired shares, reap abandoned upload temp files, and
 * prune stale rate-limit rows. Returns the number of shares swept.
 *
 * Called opportunistically from god mode and from bin/cleanup.php on cron.
 * Bundling the tmp/attempts reaping here (not only in cron) means a drive that
 * never gets a cron installed still self-heals whenever its admin looks at it.
 * Expiry is enforced at the door regardless — this only reclaims disk and rows.
 */
function mdrive_sweep_expired(): int
{
    $stmt = mdrive_db()->prepare(
        "SELECT * FROM shares WHERE expires_at IS NOT NULL AND expires_at <= ?"
    );
    $stmt->execute([mdrive_now()]);
    $rows = $stmt->fetchAll();

    foreach ($rows as $share) {
        mdrive_delete_share($share);
    }

    mdrive_sweep_tmp();
    mdrive_prune_attempts();

    return count($rows);
}

/**
 * Remove upload temp files abandoned mid-transfer. A browser that closes
 * partway leaves a part-file with nothing to finish it; anything untouched for
 * a day isn't coming back. Returns how many were removed.
 */
function mdrive_sweep_tmp(): int
{
    $removed = 0;
    foreach ((glob(cfg('tmp_dir') . '/*') ?: []) as $path) {
        if (is_file($path) && (time() - (int) filemtime($path)) > 86400) {
            @unlink($path);
            $removed++;
        }
    }
    return $removed;
}

/** Drop rate-limit rows older than the attempt window ever needs. */
function mdrive_prune_attempts(): void
{
    mdrive_db()->exec("DELETE FROM attempts WHERE at < datetime('now', '-1 day')");
}
