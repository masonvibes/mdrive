<?php
/**
 * The one door. Four states, in order:
 *
 *   1. First run  — no master key exists yet, so there's nothing to unlock.
 *   2. Admin      — session says god mode; go there.
 *   3. Share      — session holds a share; show its files.
 *   4. The door   — a single key box.
 *
 * Also handles ?k=KEY, the emailed link: it swaps the key for a session and
 * redirects to a clean URL immediately, so the key doesn't sit in the address
 * bar, browser history, or any proxy log between here and the recipient.
 */

require __DIR__ . '/lib/bootstrap.php';

// ---- 1. First run ---------------------------------------------------------
if (mdrive_is_first_run()) {
    header('Location: ' . url('/setup.php'));
    exit;
}

// ---- Emailed link: exchange key for session, then drop it from the URL -----
if (isset($_GET['k'])) {
    $result = mdrive_login((string) $_GET['k']);
    header('Location: ' . url($result === 'admin' ? '/admin.php' : '/') . ($result === 'expired' ? '?e=expired' : ''));
    exit;
}

// ---- 2. Admin -------------------------------------------------------------
if (mdrive_is_admin()) {
    header('Location: ' . url('/admin.php'));
    exit;
}

$error = '';
$codes = [
    'bad'     => 'That key doesn\'t open anything.',
    'locked'  => 'Too many attempts. Try again in a few minutes.',
    'expired' => 'That key has expired or has already been used.',
];

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    $result = mdrive_login((string) ($_POST['key'] ?? ''));
    if ($result === 'admin') {
        header('Location: ' . url('/admin.php'));
        exit;
    }
    if ($result === 'share') {
        header('Location: ' . url('/'));
        exit;
    }
    $error = $codes[$result] ?? $codes['bad'];
} elseif (isset($_GET['e'])) {
    $error = $codes[$_GET['e']] ?? '';
}

// ---- 3. Share -------------------------------------------------------------
$share = mdrive_current_share();
if ($share) {
    require __DIR__ . '/lib/share_view.php';
    exit;
}

// ---- 4. The door ----------------------------------------------------------
// No file count, no share name, no hint the key is even close. Someone who
// finds this URL without a key learns only whose drive it is.
$page_title = setting('wordmark', 'MDRIVE') . ' — Access';
$topbar     = false;
http_response_code($error ? 401 : 200);
require __DIR__ . '/lib/header.php';
?>
<main class="gate-body">
    <div class="gate-card">
        <div class="gate-accent"></div>
        <div class="gate-inner">
            <div class="gate-brand">
                <?= icon('mark') ?>
                <div>
                    <div class="name"><?= h(setting('wordmark', 'MDRIVE')) ?></div>
                    <div class="sub">Drive Access</div>
                </div>
            </div>

            <form method="post" action="<?= h(url('/')) ?>">
                <?php if ($error): ?>
                    <p class="gate-error" role="alert"><?= h($error) ?></p>
                <?php endif; ?>
                <div class="label" style="margin-bottom:7px;">Enter key</div>
                <input class="key-input" type="text" name="key" autocomplete="off"
                       autocapitalize="none" autocorrect="off" spellcheck="false"
                       required autofocus aria-label="Key">
                <button type="submit" class="btn btn-block" style="margin-top:10px;">
                    <?= icon('lock') ?>Unlock
                </button>
            </form>
            <div class="gate-foot">One key opens one share</div>
        </div>
    </div>
</main>
<?php require __DIR__ . '/lib/footer.php'; ?>
