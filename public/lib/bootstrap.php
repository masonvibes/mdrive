<?php
/**
 * Bootstrap: load config, resolve paths, start the session, open the DB.
 * Every entry point requires this first, before anything else.
 */

declare(strict_types=1);

const MDRIVE_VERSION = '0.0.0';

function mdrive_find_config(): string
{
    $candidates = [];

    $env = getenv('MDRIVE_CONFIG');
    if ($env) {
        $candidates[] = $env;
    }

    // Default: alongside the app. It's a .php file, so the server executes it
    // rather than printing it, and .htaccess denies it besides. It holds only
    // paths and mail creds — the files themselves live elsewhere.
    $candidates[] = dirname(__DIR__) . '/config.php';

    foreach ($candidates as $path) {
        if ($path && is_file($path)) {
            return $path;
        }
    }

    http_response_code(500);
    exit('Configuration not found. Copy config.sample.php to config.php and edit it.');
}

$MDRIVE = require mdrive_find_config();

define('MDRIVE_PUBLIC_DIR', dirname(__DIR__));

$MDRIVE['data_dir']  = rtrim($MDRIVE['data_dir'] ?? '', '/\\');
$MDRIVE['base_path'] = rtrim($MDRIVE['base_path'] ?? '', '/');
$MDRIVE['db_file']   = $MDRIVE['data_dir'] . '/mdrive.sqlite';
$MDRIVE['files_dir'] = $MDRIVE['data_dir'] . '/files';
$MDRIVE['tmp_dir']   = $MDRIVE['data_dir'] . '/tmp';

$GLOBALS['MDRIVE'] = $MDRIVE;

require __DIR__ . '/helpers.php';
require __DIR__ . '/db.php';
require __DIR__ . '/settings.php';
require __DIR__ . '/auth.php';

mdrive_ensure_data_dirs();

// The CLI scripts in bin/ reuse this file. There's no request to hang a cookie
// on there, and session_start() would only warn.
if (PHP_SAPI !== 'cli' && session_status() !== PHP_SESSION_ACTIVE) {
    session_name('mdrive_sid');
    session_set_cookie_params([
        'lifetime' => 0,
        'path'     => (cfg('base_path') ?: '/'),
        'httponly' => true,
        'samesite' => 'Lax',
        'secure'   => (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off'),
    ]);
    session_start();
}

$MDRIVE_DB = mdrive_db();
