<?php
/**
 * God mode: what exists, and a button to make more of it.
 */

require __DIR__ . '/lib/bootstrap.php';
require __DIR__ . '/lib/shares.php';

mdrive_require_admin();

// Expired shares are unreachable at the door already; this is what reclaims the
// disk. Cheap when there's nothing to do, and it means a drive that never gets
// a cron installed still cleans up whenever its owner looks at it.
mdrive_sweep_expired();

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    mdrive_check_csrf();
    $name = trim((string) ($_POST['name'] ?? ''));
    if ($name === '') {
        $name = 'Untitled share';
    }
    [$id, $key] = mdrive_create_share(
        $name,
        (string) ($_POST['expiry'] ?? setting('default_expiry', 'never')),
        !empty($_POST['one_time'])
    );

    // The plaintext key rides in the session exactly as far as the next page
    // render, which shows it once and clears it. It is never written to disk.
    $_SESSION['minted_key'] = $key;
    header('Location: ' . url('/share.php?id=' . $id));
    exit;
}

$stats  = mdrive_stats();
$shares = mdrive_db()->query(
    'SELECT s.*,
            (SELECT COUNT(*) FROM files f WHERE f.share_id = s.id)             AS file_count,
            (SELECT COALESCE(SUM(f.size), 0) FROM files f WHERE f.share_id = s.id) AS bytes
     FROM shares s ORDER BY s.created_at DESC'
)->fetchAll();

$page_title = setting('wordmark', 'MDRIVE') . ' — Shares';
$topbar     = 'admin';
require __DIR__ . '/lib/header.php';
?>
<main class="wrap">
    <div class="stat-grid">
        <div class="stat">
            <div class="stat-num"><?= (int) $stats['shares'] ?></div>
            <div class="stat-label">Shares</div>
        </div>
        <div class="stat">
            <div class="stat-num"><?= (int) $stats['files'] ?></div>
            <div class="stat-label">Files</div>
        </div>
        <div class="stat">
            <?php
            $b = mdrive_format_bytes((int) $stats['bytes']);
            [$num, $unit] = explode(' ', $b, 2);
            ?>
            <div class="stat-num"><?= h($num) ?><small><?= h($unit) ?></small></div>
            <div class="stat-label">On disk</div>
        </div>
    </div>

    <div class="hr"></div>

    <div class="panel">
        <div class="section-label panel-title"><?= icon('plus') ?>Create New Share</div>
        <form method="post" action="<?= h(url('/admin.php')) ?>">
            <input type="hidden" name="csrf" value="<?= h(mdrive_csrf_token()) ?>">
            <div class="field">
                <input type="text" name="name" placeholder="Client photos" maxlength="80" required>
            </div>
            <div class="row">
                <div class="field">
                    <label for="expiry">Expires</label>
                    <select name="expiry" id="expiry">
                        <?php foreach (mdrive_expiry_options() as $val => $lbl): ?>
                            <option value="<?= h($val) ?>"<?= setting('default_expiry') === $val ? ' selected' : '' ?>>
                                <?= h($lbl) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="field">
                    <label for="one_time">Key use</label>
                    <select name="one_time" id="one_time">
                        <option value="">Until it expires</option>
                        <option value="1">Once only</option>
                    </select>
                </div>
            </div>
            <button type="submit" class="btn btn-block"><?= icon('plus') ?>Create share</button>
        </form>
    </div>

    <div class="section-label">Active Shares (<?= count($shares) ?>)</div>
    <div class="list">
        <?php if (!$shares): ?>
            <div class="list-empty">Nothing shared yet.</div>
        <?php endif; ?>
        <?php foreach ($shares as $s):
            $expiry  = mdrive_expiry_label($s['expires_at']);
            $burned  = (int) $s['one_time'] === 1 && $s['burned_at'];
            $meta    = [$s['key_prefix'] . '············'];
            $meta[]  = $burned ? 'used up' : ($expiry ?? 'no expiry');
            $meta[]  = (int) $s['downloads'] . ' gets';
        ?>
            <div class="list-row" data-share="<?= (int) $s['id'] ?>">
                <div class="share-top">
                    <a class="share-name" href="<?= h(url('/share.php?id=' . (int) $s['id'])) ?>"
                       style="color:var(--ink);"><?= h($s['name']) ?></a>
                    <span class="share-count">
                        <?= (int) $s['file_count'] ?> &middot; <?= h(mdrive_format_bytes((int) $s['bytes'])) ?>
                    </span>
                </div>
                <div class="share-bottom">
                    <span class="share-meta<?= $burned ? ' is-expired' : '' ?>"><?= h(implode(' · ', $meta)) ?></span>
                    <div class="share-actions">
                        <?php /* No copy-key button here, and there can't be one: the key exists in
                                 readable form for exactly one page render, at mint time. All this
                                 row can offer is a fresh key — which kills the old one. */ ?>
                        <button type="button" data-regen="<?= (int) $s['id'] ?>"
                                data-name="<?= h($s['name']) ?>" title="New key"><?= icon('refresh') ?></button>
                        <button type="button" class="danger" data-delete="<?= (int) $s['id'] ?>"
                                data-name="<?= h($s['name']) ?>" title="Delete"><?= icon('trash') ?></button>
                    </div>
                </div>
            </div>
        <?php endforeach; ?>
    </div>
</main>
<script src="<?= h(asset_url('/assets/app.js')) ?>"></script>
<?php require __DIR__ . '/lib/footer.php'; ?>
