<?php
/**
 * Admin-only JSON mutations. Everything here is a POST with a CSRF token.
 */

require __DIR__ . '/lib/bootstrap.php';
require __DIR__ . '/lib/shares.php';

if (!mdrive_is_admin()) {
    mdrive_json(['error' => 'Not authorised.'], 403);
}
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
    mdrive_json(['error' => 'POST only.'], 405);
}
mdrive_check_csrf();

$action = (string) ($_POST['action'] ?? '');

switch ($action) {
    case 'regenerate_key':
        $share = mdrive_find_share((int) ($_POST['id'] ?? 0));
        if (!$share) {
            mdrive_json(['error' => 'No such share.'], 404);
        }
        // Shown once — hand it off through the same one-render reveal the mint
        // flow uses (copy key, copy link, email), not a bare browser prompt.
        // The old key is dead as of this call.
        $key = mdrive_regenerate_key((int) $share['id']);
        $_SESSION['minted_key'] = $key;
        mdrive_json(['redirect' => url('/share.php?id=' . (int) $share['id'])]);
        // no break — mdrive_json() exits

    case 'delete_share':
        $share = mdrive_find_share((int) ($_POST['id'] ?? 0));
        if (!$share) {
            mdrive_json(['error' => 'No such share.'], 404);
        }
        mdrive_delete_share($share);
        mdrive_json(['ok' => true]);

    case 'delete_file':
        $stmt = mdrive_db()->prepare('SELECT * FROM files WHERE id = ?');
        $stmt->execute([(int) ($_POST['id'] ?? 0)]);
        $file = $stmt->fetch();
        if (!$file) {
            mdrive_json(['error' => 'No such file.'], 404);
        }
        mdrive_delete_file($file);
        mdrive_json(['ok' => true]);

    default:
        mdrive_json(['error' => 'Unknown action.'], 400);
}
