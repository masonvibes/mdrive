<?php
/**
 * Shared CLI bootstrap. The web bootstrap assumes a request — sessions,
 * DOCUMENT_ROOT, headers — so the scripts in here fake just enough of one to
 * reuse the same config, db, and helpers.
 */

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

$public = dirname(__DIR__) . '/public';

// config.sample.php derives data_dir from DOCUMENT_ROOT. There isn't one on the
// command line, so point it at the webroot the app actually lives in.
if (empty($_SERVER['DOCUMENT_ROOT'])) {
    $_SERVER['DOCUMENT_ROOT'] = dirname($public) === '/' ? $public : dirname($public);
}
$_SERVER['HTTP_HOST'] = $_SERVER['HTTP_HOST'] ?? 'localhost';

require $public . '/lib/bootstrap.php';
require $public . '/lib/shares.php';
