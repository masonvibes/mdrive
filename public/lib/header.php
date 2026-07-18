<?php
/**
 * Page shell. Expects $page_title, and optionally $topbar ('admin'|'guest'|false)
 * and $topbar_meta (a short mono string shown on the right).
 *
 * The accent is inlined into <head> rather than living in app.css, because it's
 * per-install config: the admin's colour reaches every rule via one variable.
 * It runs through mdrive_accent_safe() first, which lightens anything too dark
 * to read on the ground rather than letting an admin make their own buttons
 * invisible.
 */

declare(strict_types=1);

$accent   = mdrive_accent_safe((string) setting('accent', '#E0A24E'));
$wordmark = (string) setting('wordmark', 'MDRIVE');

function icon(string $name): string
{
    $paths = [
        'mark'     => '<path d="M12 22v-9"/><path d="M15.17 2.21a1.67 1.67 0 0 1 1.63 0L21 4.57a1.93 1.93 0 0 1 0 3.36L8.82 14.79a1.655 1.655 0 0 1-1.64 0L3 12.43a1.93 1.93 0 0 1 0-3.36z"/><path d="M20 13v3.87a2.06 2.06 0 0 1-1.11 1.83l-6 3.08a1.93 1.93 0 0 1-1.78 0l-6-3.08A2.06 2.06 0 0 1 4 16.87V13"/><path d="M21 12.43a1.93 1.93 0 0 0 0-3.36L8.83 2.2a1.64 1.64 0 0 0-1.63 0L3 4.57a1.93 1.93 0 0 0 0 3.36l12.18 6.86a1.636 1.636 0 0 0 1.63 0z"/>',
        'lock'     => '<rect x="5" y="11" width="14" height="10" rx="1"/><path d="M8 11V7a4 4 0 0 1 8 0v4"/>',
        'file'     => '<path d="M14 3H7a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2V8z"/><path d="M14 3v5h5"/>',
        'download' => '<path d="M12 4v12"/><path d="M7 11l5 5 5-5"/><path d="M4 20h16"/>',
        'settings' => '<circle cx="12" cy="12" r="3"/><path d="M19.4 15a1.6 1.6 0 0 0 .3 1.8l.1.1a2 2 0 1 1-2.8 2.8l-.1-.1a1.6 1.6 0 0 0-2.7 1.1V21a2 2 0 1 1-4 0v-.1A1.6 1.6 0 0 0 7 19.4a1.6 1.6 0 0 0-1.8.3l-.1.1a2 2 0 1 1-2.8-2.8l.1-.1a1.6 1.6 0 0 0-1.1-2.7H1a2 2 0 1 1 0-4h.1A1.6 1.6 0 0 0 2.6 7a1.6 1.6 0 0 0-.3-1.8l-.1-.1a2 2 0 1 1 2.8-2.8l.1.1a1.6 1.6 0 0 0 1.8.3H7a1.6 1.6 0 0 0 1-1.5V1a2 2 0 1 1 4 0v.1a1.6 1.6 0 0 0 2.7 1.1 1.6 1.6 0 0 0 1.8-.3l.1-.1a2 2 0 1 1 2.8 2.8l-.1.1a1.6 1.6 0 0 0-.3 1.8V7a1.6 1.6 0 0 0 1.5 1H23a2 2 0 1 1 0 4h-.1a1.6 1.6 0 0 0-1.5 1z"/>',
        'shares'   => '<rect x="3" y="4" width="18" height="6" rx="1"/><rect x="3" y="14" width="18" height="6" rx="1"/>',
        'copy'     => '<rect x="9" y="9" width="12" height="12" rx="1"/><path d="M15 5H5a1 1 0 0 0-1 1v10"/>',
        'refresh'  => '<path d="M20 11a8 8 0 1 0-.7 4"/><path d="M20 4v7h-7"/>',
        'trash'    => '<path d="M4 7h16"/><path d="M10 11v6M14 11v6"/><path d="M6 7l1 13h10l1-13"/><path d="M9 7V4h6v3"/>',
        'plus'     => '<path d="M12 5v14M5 12h14"/>',
        'back'     => '<path d="M15 18l-6-6 6-6"/>',
        'mail'     => '<rect x="3" y="5" width="18" height="14" rx="1"/><path d="M3 7l9 6 9-6"/>',
        'check'    => '<path d="M5 12l5 5L20 7"/>',
    ];
    $d = $paths[$name] ?? '';
    return '<svg class="ic ic-' . h($name) . '" viewBox="0 0 24 24" fill="none" stroke="currentColor" '
         . 'stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' . $d . '</svg>';
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<meta name="robots" content="noindex, nofollow">
<meta name="color-scheme" content="dark">
<title><?= h($page_title ?? $wordmark) ?></title>
<link rel="stylesheet" href="<?= h(asset_url('/assets/app.css')) ?>">
<style>:root { --accent: <?= h($accent) ?>; }</style>
</head>
<body>
<?php if (!empty($topbar)): ?>
<header class="topbar">
    <a class="topbar-home" href="<?= h(url('/')) ?>">
        <?= icon('mark') ?>
        <b><?= h($wordmark) ?></b>
    </a>
    <div class="topbar-right">
        <?php if ($topbar === 'admin'): ?>
            <span class="topbar-badge">&bull; Admin</span>
            <a class="topbar-link" href="<?= h(url('/settings.php')) ?>" aria-label="Settings">
                <?= icon('settings') ?><span class="topbar-label">Settings</span>
            </a>
        <?php elseif (!empty($topbar_meta)): ?>
            <span class="topbar-meta"><?= h($topbar_meta) ?></span>
        <?php endif; ?>
        <a class="topbar-link" href="<?= h(url('/logout.php')) ?>" aria-label="Lock">
            <?= icon('lock') ?><span class="topbar-label">Lock</span>
        </a>
    </div>
</header>
<?php endif; ?>
