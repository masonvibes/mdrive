<?php
/**
 * One share: its key (once), its files, and how to hand it over.
 */

require __DIR__ . '/lib/bootstrap.php';
require __DIR__ . '/lib/shares.php';
require __DIR__ . '/lib/mail.php';

mdrive_require_admin();

$share = mdrive_find_share((int) ($_GET['id'] ?? 0));
if (!$share) {
    header('Location: ' . url('/admin.php'));
    exit;
}

$notice = '';
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    mdrive_check_csrf();

    if (isset($_POST['rename'])) {
        // 'keep' preserves the share's current expiry; any other choice sets it
        // (or clears it, for 'never'). Without a keep option the dropdown
        // defaulted to the first entry, so editing an expiring share silently
        // wiped its expiry to never.
        $choice  = (string) ($_POST['expiry'] ?? 'keep');
        $expires = $choice === 'keep' ? $share['expires_at'] : mdrive_expiry_to_timestamp($choice);
        $stmt = mdrive_db()->prepare('UPDATE shares SET name = ?, expires_at = ?, one_time = ? WHERE id = ?');
        $stmt->execute([
            mb_substr(trim((string) $_POST['name']), 0, 80) ?: 'Untitled share',
            $expires,
            !empty($_POST['one_time']) ? 1 : 0,
            (int) $share['id'],
        ]);
        header('Location: ' . url('/share.php?id=' . (int) $share['id']));
        exit;
    }

    if (isset($_POST['send'])) {
        // Only possible while the key is still on screen — see below.
        $to  = trim((string) ($_POST['to'] ?? ''));
        $key = (string) ($_POST['key'] ?? '');
        if (!filter_var($to, FILTER_VALIDATE_EMAIL)) {
            $notice = 'That email address doesn\'t look right.';
        } elseif ($key === '') {
            $notice = 'The key is gone from this page — generate a new one to send it.';
        } else {
            $sent = mdrive_send_key($to, $key, $share);
            $notice = $sent === true ? 'Key sent to ' . $to . '.' : 'Couldn\'t send: ' . $sent;
        }
    }
}

// The key survives exactly one render. Pull it out of the session and clear it
// in the same breath, so a refresh shows the page without it — which is the
// behaviour we promised, not an accident.
$minted = $_SESSION['minted_key'] ?? null;
unset($_SESSION['minted_key']);

$files = mdrive_share_files((int) $share['id']);
$total = 0;
foreach ($files as $f) {
    $total += (int) $f['size'];
}

$max_size    = (int) setting('max_file_size', (string) (1024 * 1024 * 1024));
$expiry_now  = $share['expires_at'] ? 'custom' : 'never';
$page_title  = setting('wordmark', 'MDRIVE') . ' — ' . $share['name'];
$topbar      = 'admin';
require __DIR__ . '/lib/header.php';
?>
<main class="wrap">
    <a class="back-link" href="<?= h(url('/admin.php')) ?>"><?= icon('back') ?>All shares</a>

    <div class="page-title"><?= h($share['name']) ?></div>
    <div class="page-sub">
        <?php $el = mdrive_expiry_label($share['expires_at']); ?>
        <?= $minted ? 'Share created &middot; ' : '' ?><?= count($files) ?> file<?= count($files) === 1 ? '' : 's' ?>
        &middot; <?= h(mdrive_format_bytes($total)) ?> &middot; <?= $el ? h($el) : 'never expires' ?>
    </div>

    <?php if ($notice): ?>
        <div class="notice"><?= h($notice) ?></div>
    <?php endif; ?>

    <?php if ($minted): ?>
        <div class="key-reveal">
            <div class="section-label" style="margin-bottom:4px;">The key — shown once</div>
            <div class="key-value" id="mkey"><?= h($minted) ?></div>
            <div class="row" style="gap:8px;">
                <button type="button" class="btn-ghost" data-copy="#mkey"><?= icon('copy') ?>Copy key</button>
                <button type="button" class="btn-ghost" data-copy-text="<?= h(mdrive_key_link($minted)) ?>"><?= icon('copy') ?>Copy link</button>
            </div>
            <p class="key-warn" style="margin-top:12px;">
                <b>Copy it now.</b> Leave or refresh this page and it's gone — only a hash
                of it is stored. If you lose it, the only fix is a new key, which kills this one.
            </p>

            <?php if (mdrive_mail_enabled()): ?>
                <form method="post" action="<?= h(url('/share.php?id=' . (int) $share['id'])) ?>" style="margin-top:14px;">
                    <input type="hidden" name="csrf" value="<?= h(mdrive_csrf_token()) ?>">
                    <input type="hidden" name="key" value="<?= h($minted) ?>">
                    <div class="row" style="gap:8px;">
                        <input type="email" name="to" placeholder="recipient@example.com" required>
                        <button type="submit" name="send" value="1" class="btn" style="flex:none;">
                            <?= icon('mail') ?>Send
                        </button>
                    </div>
                </form>
            <?php endif; ?>
        </div>
    <?php endif; ?>

    <div class="hr"></div>
    <div class="section-label">Settings</div>
    <form method="post" action="<?= h(url('/share.php?id=' . (int) $share['id'])) ?>" style="margin-bottom:22px;">
        <input type="hidden" name="csrf" value="<?= h(mdrive_csrf_token()) ?>">
        <div class="field">
            <label for="name">Share name</label>
            <input type="text" id="name" name="name" value="<?= h($share['name']) ?>" maxlength="80">
        </div>
        <div class="row">
            <div class="field">
                <label for="expiry">Expires</label>
                <select name="expiry" id="expiry">
                    <?php if ($share['expires_at']): ?>
                        <option value="keep" selected>Keep current &mdash; <?= h(mdrive_expiry_label($share['expires_at']) ?? '') ?></option>
                    <?php endif; ?>
                    <?php foreach (mdrive_expiry_options() as $val => $lbl): ?>
                        <option value="<?= h($val) ?>"<?= ($val === 'never' && !$share['expires_at']) ? ' selected' : '' ?>>
                            <?= h($lbl) ?><?= $val === 'never' ? '' : ' from now' ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="field">
                <label for="one_time">Key use</label>
                <select name="one_time" id="one_time">
                    <option value="">Until it expires</option>
                    <option value="1"<?= (int) $share['one_time'] === 1 ? ' selected' : '' ?>>Once only</option>
                </select>
            </div>
        </div>
        <?php if ($share['expires_at']): ?>
            <div class="label" style="margin:-6px 0 12px;">
                Currently <?= h(mdrive_expiry_label($share['expires_at']) ?? '') ?>.
                Choosing an expiry restarts the clock from now.
            </div>
        <?php endif; ?>
        <button type="submit" name="rename" value="1" class="btn-ghost"><?= icon('check') ?>Save</button>
    </form>

    <div class="section-label">
        Files &mdash; <?= count($files) ?> &middot; <?= h(mdrive_format_bytes($total)) ?>
    </div>

    <div class="drop" id="drop" role="button" tabindex="0">
        <?= icon('plus') ?>
        <div class="drop-hint">Drop files or click &middot; up to <?= h(mdrive_format_bytes($max_size)) ?> each</div>
        <input type="file" id="picker" multiple hidden>
    </div>
    <div class="list" id="uploads" hidden></div>

    <div class="list" style="margin-top:14px;" id="filelist">
        <?php if (!$files): ?>
            <div class="list-empty">No files yet.</div>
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
                <div class="share-actions">
                    <button type="button" class="danger" data-delete-file="<?= (int) $f['id'] ?>"
                            data-name="<?= h($f['orig_name']) ?>" title="Delete"><?= icon('trash') ?></button>
                </div>
            </div>
        <?php endforeach; ?>
    </div>

    <div class="danger-zone">
        <div class="section-label">Danger</div>
        <div class="share-bottom">
            <span class="key-warn">Delete this share, its key, and its files.</span>
            <button type="button" class="btn-ghost btn-danger" data-delete="<?= (int) $share['id'] ?>"
                    data-name="<?= h($share['name']) ?>" style="flex:none;"><?= icon('trash') ?>Delete</button>
        </div>
    </div>
</main>
<script>
window.MDRIVE = {
    shareId:  <?= (int) $share['id'] ?>,
    maxSize:  <?= $max_size ?>,
    csrf:     "<?= h(mdrive_csrf_token()) ?>",
    uploadUrl: "<?= h(url('/upload.php')) ?>",
    apiUrl:    "<?= h(url('/api.php')) ?>",
    adminUrl:  "<?= h(url('/admin.php')) ?>"
};
</script>
<script src="<?= h(asset_url('/assets/app.js')) ?>"></script>
<?php require __DIR__ . '/lib/footer.php'; ?>
