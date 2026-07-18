<?php
/**
 * What the guest sees. Included by index.php once a session holds a share.
 * Expects $share.
 */

declare(strict_types=1);

$stmt = mdrive_db()->prepare('SELECT * FROM files WHERE share_id = ? ORDER BY id');
$stmt->execute([(int) $share['id']]);
$files = $stmt->fetchAll();

$total = 0;
foreach ($files as $f) {
    $total += (int) $f['size'];
}

$one_time    = (int) $share['one_time'] === 1;
$burned      = $one_time && $share['burned_at'];
$page_title  = setting('wordmark', 'MDRIVE');
$topbar      = 'guest';
$topbar_meta = mdrive_expiry_label($share['expires_at']);

require __DIR__ . '/header.php';
?>
<main class="wrap">
    <?php if ($one_time && !$burned): ?>
        <div class="notice">
            <b>This key works once.</b> Download what you need now — once you start,
            the key stops opening the door. You'll have <?= (int) (MDRIVE_GUEST_IDLE_SECONDS / 3600) ?> hours
            in this browser to retry if a download fails.
        </div>
        <form method="post" action="<?= h(url('/burn.php')) ?>" style="margin-bottom:18px;">
            <input type="hidden" name="csrf" value="<?= h(mdrive_csrf_token()) ?>">
            <button type="submit" class="btn btn-block"><?= icon('check') ?>Show my files</button>
        </form>
        <?php require __DIR__ . '/footer.php'; return; ?>
    <?php endif; ?>

    <div class="label" style="margin-bottom:12px;">
        <?= count($files) ?> File<?= count($files) === 1 ? '' : 's' ?> &middot; <?= h(mdrive_format_bytes($total)) ?>
    </div>

    <div class="list">
        <?php if (!$files): ?>
            <div class="list-empty">This share is empty.</div>
        <?php endif; ?>
        <?php foreach ($files as $f): ?>
            <div class="list-row file-row">
                <div class="file-main">
                    <?= icon('file') ?>
                    <div style="min-width:0;">
                        <div class="file-name" title="<?= h($f['orig_name']) ?>"><?= h($f['orig_name']) ?></div>
                        <div class="file-size"><?= h(mdrive_format_bytes((int) $f['size'])) ?></div>
                    </div>
                </div>
                <a class="btn-ghost" href="<?= h(url('/download.php?f=' . (int) $f['id'])) ?>">
                    <?= icon('download') ?>Get
                </a>
            </div>
        <?php endforeach; ?>
    </div>
</main>
<?php require __DIR__ . '/footer.php'; ?>
