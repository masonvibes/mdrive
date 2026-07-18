<?php
/**
 * God mode: settings. Everything here lives in the database, so an admin
 * rebrands and re-tunes without ever opening a terminal. The two things that
 * aren't here — data_dir and the mail password — are in config.php on purpose.
 */

require __DIR__ . '/lib/bootstrap.php';
require __DIR__ . '/lib/shares.php';
require __DIR__ . '/lib/mail.php';

mdrive_require_admin();

$notice = '';
$error  = '';
$new_master = null;

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    mdrive_check_csrf();

    if (isset($_POST['save'])) {
        $wordmark = trim((string) ($_POST['wordmark'] ?? ''));
        $num      = (float) ($_POST['max_file_size_num'] ?? 0);
        $unit     = ($_POST['max_file_size_unit'] ?? 'GB') === 'MB' ? 1048576 : 1073741824;
        $size     = (int) round($num * $unit);

        if ($wordmark === '') {
            $error = 'The drive needs a name.';
        } elseif ($num <= 0 || $size < 1048576) {
            $error = 'Max file size must be a positive number.';
        } else {
            // Custom footer: plain text only. strip_tags + control-char removal on
            // the way in, h() on the way out — no HTML, CSS, or JS can ever render.
            $footer_text = strip_tags((string) ($_POST['footer_text'] ?? ''));
            $footer_text = preg_replace('/[\x00-\x1F\x7F]/', '', $footer_text);

            mdrive_set_setting('wordmark', mb_substr($wordmark, 0, 40));
            mdrive_set_setting('accent', mdrive_accent_safe((string) ($_POST['accent'] ?? '#E0A24E')));
            mdrive_set_setting('max_file_size', (string) $size);
            mdrive_set_setting('default_expiry', array_key_exists((string) ($_POST['default_expiry'] ?? ''), mdrive_expiry_options())
                ? (string) $_POST['default_expiry'] : 'never');
            mdrive_set_setting('mail_from', trim((string) ($_POST['mail_from'] ?? '')));
            mdrive_set_setting('footer_text', mb_substr(trim((string) $footer_text), 0, 200));
            mdrive_set_setting('show_footer', empty($_POST['show_footer']) ? '0' : '1');
            $notice = 'Saved.';
        }
    }

    if (isset($_POST['new_master'])) {
        $new_master = mdrive_random_key(24);
        mdrive_set_setting('master_hash', mdrive_hash_key($new_master));
        // Our own session survives; any other admin session dies on next request.
        $_SESSION['admin'] = true;
        $_SESSION['seen']  = time();
    }

    if (isset($_POST['wipe'])) {
        // Retyping the master key is the whole guard here. A stolen session, a
        // borrowed laptop, or a mis-click shouldn't be able to destroy every
        // file on the drive — so the one destructive action in the UI asks for
        // the one thing an attacker with a live session might not have.
        $typed = (string) ($_POST['confirm_key'] ?? '');
        if (mdrive_resolve_key($typed) !== 'admin') {
            $error = 'That isn\'t the master key. Nothing was deleted.';
        } else {
            $db = mdrive_db();
            foreach ($db->query('SELECT * FROM shares')->fetchAll() as $share) {
                mdrive_delete_share($share);
            }
            $notice = 'Every share and file is gone.';
        }
    }
}

$stats      = mdrive_stats();
$accent     = mdrive_accent_safe((string) setting('accent', '#E0A24E'));
$maxbytes   = (int) setting('max_file_size', '1073741824');
if ($maxbytes % 1073741824 === 0) { $maxnum = intdiv($maxbytes, 1073741824); $maxunit = 'GB'; }
else { $maxnum = max(1, (int) round($maxbytes / 1048576)); $maxunit = 'MB'; }
$page_title = setting('wordmark', 'MDRIVE') . ' — Settings';
$topbar     = 'admin';
require __DIR__ . '/lib/header.php';
?>
<main class="wrap">
    <a class="back-link" href="<?= h(url('/admin.php')) ?>"><?= icon('back') ?>All shares</a>

    <?php if ($notice): ?><div class="notice"><b><?= h($notice) ?></b></div><?php endif; ?>
    <?php if ($error): ?><div class="notice is-danger"><b><?= h($error) ?></b></div><?php endif; ?>

    <?php if ($new_master !== null): ?>
        <div class="key-reveal">
            <div class="section-label" style="margin-bottom:4px;">New master key — shown once</div>
            <div class="key-value" id="mkey"><?= h($new_master) ?></div>
            <button type="button" class="btn-ghost" data-copy="#mkey"><?= icon('copy') ?>Copy</button>
            <p class="key-warn" style="margin-top:12px;">
                <b>The old master key is dead.</b> Save this one before you leave the page.
            </p>
        </div>
    <?php endif; ?>

    <form method="post" action="<?= h(url('/settings.php')) ?>">
        <input type="hidden" name="csrf" value="<?= h(mdrive_csrf_token()) ?>">

        <div class="section-label">Identity</div>
        <div class="field">
            <label for="wordmark">Drive name</label>
            <input type="text" id="wordmark" name="wordmark" class="mono" maxlength="40"
                   value="<?= h(setting('wordmark', 'MDRIVE')) ?>">
        </div>
        <div class="field">
            <label>Accent</label>
            <div class="swatches">
                <?php foreach (['#E0A24E', '#5DCAA5', '#D9695A', '#8A9BE0', '#C9CEDB'] as $sw): ?>
                    <button type="button" class="swatch<?= strcasecmp($sw, $accent) === 0 ? ' is-on' : '' ?>"
                            style="background:<?= h($sw) ?>" data-swatch="<?= h($sw) ?>"
                            aria-label="Accent <?= h($sw) ?>"></button>
                <?php endforeach; ?>
                <input type="text" name="accent" id="accent" class="mono" style="width:100px;"
                       maxlength="7" value="<?= h($accent) ?>" aria-label="Accent hex">
            </div>
            <div class="label" style="margin-top:7px;">
                Dark colors are lightened to stay readable.
            </div>
        </div>

        <div class="hr"></div>
        <div class="section-label">Limits</div>
        <div class="row">
            <div class="field">
                <label for="max_file_size_num">Max file size</label>
                <div style="display:flex; gap:8px;">
                    <input type="number" id="max_file_size_num" name="max_file_size_num" class="mono"
                           min="1" step="1" value="<?= (int) $maxnum ?>" style="flex:1; min-width:0;">
                    <select name="max_file_size_unit" style="flex:none; width:82px;">
                        <option value="MB"<?= $maxunit === 'MB' ? ' selected' : '' ?>>MB</option>
                        <option value="GB"<?= $maxunit === 'GB' ? ' selected' : '' ?>>GB</option>
                    </select>
                </div>
            </div>
            <div class="field">
                <label for="default_expiry">Default expiry</label>
                <select name="default_expiry" id="default_expiry">
                    <?php foreach (mdrive_expiry_options() as $val => $lbl): ?>
                        <option value="<?= h($val) ?>"<?= setting('default_expiry') === $val ? ' selected' : '' ?>>
                            <?= h($lbl) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
        </div>
        <div class="label" style="margin:-4px 0 4px;">
            The cap per file. Uploads are chunked, so disk space is the real limit.
        </div>

        <div class="hr"></div>
        <div class="section-label">Email</div>
        <?php if (($GLOBALS['MDRIVE']['mail']['transport'] ?? 'none') === 'none'): ?>
            <div class="label" style="margin-bottom:10px;">
                Email is off. Set <code class="mono">mail.transport</code> in
                <code class="mono">config.php</code> to send keys from here. Otherwise, copy and send them yourself.
            </div>
        <?php endif; ?>
        <div class="field">
            <label for="mail_from">Send keys from</label>
            <input type="email" id="mail_from" name="mail_from"
                   value="<?= h(setting('mail_from', '')) ?>" placeholder="drive@example.com">
            <div class="label" style="margin-top:7px;">
                The password goes in <code class="mono">config.php</code>, not here.
            </div>
        </div>

        <div class="hr"></div>
        <div class="section-label">Footer</div>
        <div class="field">
            <label for="footer_text">Custom footer text</label>
            <input type="text" id="footer_text" name="footer_text" maxlength="200"
                   value="<?= h(setting('footer_text', '')) ?>" placeholder="&copy; 2026 Acme Inc.">
            <div class="label" style="margin-top:7px;">
                Plain text only. Shown at the bottom of every page.
            </div>
        </div>
        <div class="field">
            <label>
                <input type="checkbox" name="show_footer" value="1" style="width:auto;"
                       <?= setting('show_footer', '1') === '1' ? 'checked' : '' ?>>
                Show the mdrive software tag
            </label>
        </div>

        <button type="submit" name="save" value="1" class="btn"><?= icon('check') ?>Save settings</button>
    </form>

    <div class="hr"></div>
    <div class="section-label">Security</div>
    <form method="post" action="<?= h(url('/settings.php')) ?>">
        <input type="hidden" name="csrf" value="<?= h(mdrive_csrf_token()) ?>">
        <button type="submit" name="new_master" value="1" class="btn-ghost"
                data-confirm="Replace the master key? The current one stops working immediately.">
            <?= icon('refresh') ?>New master key
        </button>
    </form>

    <div class="danger-zone">
        <div class="section-label">Danger</div>
        <p class="key-warn" style="margin-bottom:10px;">
            Delete all <?= (int) $stats['shares'] ?> shares and
            <?= (int) $stats['files'] ?> files
            (<?= h(mdrive_format_bytes((int) $stats['bytes'])) ?>). Every key stops working.
            This can't be undone. Type the master key to confirm.
        </p>
        <form method="post" action="<?= h(url('/settings.php')) ?>">
            <input type="hidden" name="csrf" value="<?= h(mdrive_csrf_token()) ?>">
            <div class="row" style="gap:8px;">
                <input type="password" name="confirm_key" class="mono" placeholder="Master key"
                       autocomplete="off" required>
                <button type="submit" name="wipe" value="1" class="btn-ghost btn-danger" style="flex:none;"
                        data-confirm="Delete everything on this drive? There is no undo.">
                    <?= icon('trash') ?>Wipe
                </button>
            </div>
        </form>
    </div>
</main>
<script src="<?= h(asset_url('/assets/app.js')) ?>"></script>
<?php require __DIR__ . '/lib/footer.php'; ?>
