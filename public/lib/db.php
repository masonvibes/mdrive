<?php
/**
 * SQLite connection + migration runner.
 *
 * Migrations are applied on first request. Step 1 is schema.sql; later schema
 * changes get their own numbered step here rather than being edited into
 * schema.sql, which would never reach a database that already exists.
 */

declare(strict_types=1);

function mdrive_db(): PDO
{
    static $pdo = null;
    if ($pdo instanceof PDO) {
        return $pdo;
    }

    $file = cfg('db_file');

    try {
        $pdo = new PDO('sqlite:' . $file, null, null, [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false,
        ]);
    } catch (PDOException $e) {
        mdrive_fail('The database is unavailable.', 'open failed (' . dirname($file) . ' must exist and be writable): ' . $e->getMessage());
    }

    $pdo->exec('PRAGMA foreign_keys = ON');
    // Uploads hold a write transaction while chunks land; WAL keeps a guest's
    // download from blocking behind an admin's upload.
    $pdo->exec('PRAGMA journal_mode = WAL');
    $pdo->exec('PRAGMA busy_timeout = 5000');

    mdrive_migrate($pdo);

    return $pdo;
}

function mdrive_migrations(): array
{
    return [
        1 => function (PDO $pdo): void {
            // Ships inside lib/ so it survives a deploy that copies only the
            // app directory. .htaccess denies *.sql and 404s lib/ besides.
            $sql = @file_get_contents(__DIR__ . '/schema.sql');
            if ($sql === false) {
                throw new RuntimeException('lib/schema.sql not found');
            }
            $pdo->exec($sql);
        },
    ];
}

function mdrive_migrate(PDO $pdo): void
{
    $have = (int) $pdo->query('PRAGMA user_version')->fetchColumn();
    $migrations = mdrive_migrations();
    ksort($migrations);

    foreach ($migrations as $version => $fn) {
        if ($version <= $have) {
            continue;
        }
        $pdo->beginTransaction();
        try {
            $fn($pdo);
            // PRAGMA won't take a bound parameter; $version is an int key from
            // our own array, never user input.
            $pdo->exec('PRAGMA user_version = ' . (int) $version);
            $pdo->commit();
        } catch (Throwable $e) {
            $pdo->rollBack();
            mdrive_fail('The database could not be set up.', 'migration ' . (int) $version . ': ' . $e->getMessage());
        }
    }
}
