<?php
/**
 * First run. Reachable only while no master key exists — the moment one does,
 * this page is a redirect forever after.
 *
 * It's unauthenticated by definition: there's no credential to check because
 * we're about to create the only one. Whoever loads this first owns the drive,
 * so the window between uploading the app and visiting the URL is the one
 * genuinely exposed moment in its life. Visit it immediately after install.
 */

require __DIR__ . '/lib/bootstrap.php';

if (!mdrive_is_first_run()) {
    header('Location: ' . url('/'));
    exit;
}

$error = '';
$key   = null;

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    $wordmark = trim((string) ($_POST['wordmark'] ?? ''));
    $accent   = trim((string) ($_POST['accent'] ?? '#5B8DD9'));

    if ($wordmark === '') {
        $error = 'Give the drive a name.';
    } else {
        // Re-check under the write, so two people hitting setup at the same
        // instant can't both mint a master key.
        $db = mdrive_db();
        $db->beginTransaction();
        $existing = (string) $db->query("SELECT v FROM settings WHERE k = 'master_hash'")->fetchColumn();
        if ($existing !== '') {
            $db->rollBack();
            header('Location: ' . url('/'));
            exit;
        }

        $key = mdrive_random_key(24); // longer than a share key; it's the whole app
        mdrive_set_setting('master_hash', mdrive_hash_key($key));
        mdrive_set_setting('wordmark', mb_substr($wordmark, 0, 40));
        mdrive_set_setting('accent', mdrive_accent_safe($accent));
        $db->commit();

        session_regenerate_id(true);
        $_SESSION['admin'] = true;
        $_SESSION['seen']  = time();
    }
}

$page_title = 'Set up';
$topbar     = false;
require __DIR__ . '/lib/header.php';
?>
<main class="gate-body">
    <div class="gate-card" style="max-width:400px;">
        <div class="gate-accent"></div>
        <div class="gate-inner">

        <?php if ($key !== null): ?>
            <div class="gate-brand" style="margin-bottom:18px;">
                <?= icon('lock') ?>
                <div>
                    <div class="name">Master key</div>
                    <div class="sub">Shown once</div>
                </div>
            </div>
            <div class="key-value" id="mkey"><?= h($key) ?></div>
            <button type="button" class="btn btn-block" data-copy="#mkey" style="margin-bottom:14px;">
                <?= icon('copy') ?>Copy
            </button>
            <p class="key-warn">
                <b>Save this in your password manager now.</b> It isn't stored anywhere
                you can read it back — only a hash of it lives in the database. Lose it
                and the only way back in is <code class="mono">bin/reset-master.php</code>
                over SSH.
            </p>
            <a class="btn-ghost btn-block" href="<?= h(url('/admin.php')) ?>" style="margin-top:14px;">
                I've saved it — continue
            </a>

        <?php else: ?>
            <div class="gate-brand">
                <?= icon('mark') ?>
                <div>
                    <div class="name">Set up</div>
                    <div class="sub">First run</div>
                </div>
            </div>

            <?php if ($error): ?>
                <p class="gate-error" role="alert"><?= h($error) ?></p>
            <?php endif; ?>

            <form method="post" action="<?= h(url('/setup.php')) ?>">
                <div class="field">
                    <label for="wordmark">Drive name</label>
                    <input type="text" id="wordmark" name="wordmark" class="mono"
                           value="<?= h($_POST['wordmark'] ?? '') ?>" maxlength="40"
                           placeholder="ANTHONY ROLLE" required autofocus>
                </div>
                <div class="field">
                    <label>Accent</label>
                    <div class="swatches">
                        <?php foreach (['#5B8DD9', '#5DCAA5', '#E08A50', '#9B8AE0', '#C9CEDB'] as $i => $sw): ?>
                            <button type="button" class="swatch<?= $i === 0 ? ' is-on' : '' ?>"
                                    style="background:<?= h($sw) ?>" data-swatch="<?= h($sw) ?>"
                                    aria-label="Accent <?= h($sw) ?>"></button>
                        <?php endforeach; ?>
                        <input type="text" name="accent" id="accent" class="mono"
                               value="#5B8DD9" style="width:100px;" maxlength="7" aria-label="Accent hex">
                    </div>
                </div>
                <button type="submit" class="btn btn-block" style="margin-top:6px;">
                    <?= icon('check') ?>Create drive
                </button>
            </form>
            <div class="gate-foot">Both are editable later</div>
        <?php endif; ?>

        </div>
    </div>
</main>
<script src="<?= h(asset_url('/assets/app.js')) ?>"></script>
<?php require __DIR__ . '/lib/footer.php'; ?>
