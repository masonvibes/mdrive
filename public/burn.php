<?php
/**
 * Spend a one-time key.
 *
 * POST-only, and that's the entire point. Mail scanners (Outlook Safe Links,
 * corporate filters, link previewers) fetch every URL in an email before the
 * recipient opens it — a one-time link that burns on GET is routinely dead
 * before its recipient ever clicks. Scanners don't POST a form.
 */

require __DIR__ . '/lib/bootstrap.php';

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
    header('Location: ' . url('/'));
    exit;
}

mdrive_check_csrf();

$share = mdrive_current_share();
if (!$share) {
    header('Location: ' . url('/'));
    exit;
}

mdrive_burn_share((int) $share['id']);

header('Location: ' . url('/'));
exit;
