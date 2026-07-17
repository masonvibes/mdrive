<?php
/**
 * Auth. There is one input box and no username, so the key alone decides
 * everything: master key => admin, share key => that one share, anything else
 * => nothing.
 */

declare(strict_types=1);

const MDRIVE_ADMIN_IDLE_SECONDS = 86400;  // god mode goes cold after a day idle
const MDRIVE_GUEST_IDLE_SECONDS = 21600;  // a guest session outlives a retried 1GB download
const MDRIVE_MAX_ATTEMPTS       = 10;     // per IP
const MDRIVE_ATTEMPT_WINDOW     = 600;    // seconds

function mdrive_client_ip(): string
{
    return (string) ($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0');
}

function mdrive_recent_attempts(): int
{
    $stmt = mdrive_db()->prepare(
        "SELECT COUNT(*) FROM attempts WHERE ip = ? AND at > datetime('now', ?)"
    );
    $stmt->execute([mdrive_client_ip(), '-' . MDRIVE_ATTEMPT_WINDOW . ' seconds']);
    return (int) $stmt->fetchColumn();
}

function mdrive_is_rate_limited(): bool
{
    return mdrive_recent_attempts() >= MDRIVE_MAX_ATTEMPTS;
}

function mdrive_log_attempt(): void
{
    $stmt = mdrive_db()->prepare('INSERT INTO attempts (ip) VALUES (?)');
    $stmt->execute([mdrive_client_ip()]);
}

function mdrive_clear_attempts(): void
{
    $stmt = mdrive_db()->prepare('DELETE FROM attempts WHERE ip = ?');
    $stmt->execute([mdrive_client_ip()]);
}

/**
 * Resolve a typed key.
 *
 * Returns 'admin', a share row, or null. The master check runs first and uses
 * hash_equals so a wrong key can't be narrowed down a byte at a time; the share
 * lookup is an indexed hit on key_hash — see schema.sql on why SHA-256 rather
 * than password_hash().
 */
function mdrive_resolve_key(string $key)
{
    $key = trim($key);
    if ($key === '') {
        return null;
    }

    $hash = mdrive_hash_key($key);

    $master = (string) setting('master_hash', '');
    if ($master !== '' && hash_equals($master, $hash)) {
        return 'admin';
    }

    $stmt = mdrive_db()->prepare('SELECT * FROM shares WHERE key_hash = ?');
    $stmt->execute([$hash]);
    $share = $stmt->fetch();

    return $share ?: null;
}

function mdrive_share_is_live(array $share): bool
{
    return !$share['expires_at'] || strtotime($share['expires_at']) > time();
}

/**
 * Can this key still open a door? Expiry plus the one-time burn.
 *
 * Distinct from mdrive_share_is_live(): burning kills the *key*, not the
 * session it already opened. A guest mid-download must survive their own burn.
 */
function mdrive_share_is_open(array $share): bool
{
    if (!mdrive_share_is_live($share)) {
        return false;
    }
    return !((int) $share['one_time'] === 1 && $share['burned_at']);
}

/**
 * Log in with a key. Returns 'admin', 'share', 'locked', 'expired', or 'bad'.
 */
function mdrive_login(string $key): string
{
    if (mdrive_is_rate_limited()) {
        return 'locked';
    }

    $result = mdrive_resolve_key($key);

    if ($result === null) {
        mdrive_log_attempt();
        return 'bad';
    }

    session_regenerate_id(true);
    mdrive_clear_attempts();

    if ($result === 'admin') {
        $_SESSION['admin'] = true;
        $_SESSION['seen']  = time();
        return 'admin';
    }

    if (!mdrive_share_is_open($result)) {
        return 'expired';
    }

    $_SESSION['share_id'] = (int) $result['id'];
    $_SESSION['seen']     = time();
    return 'share';
}

function mdrive_logout(): void
{
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $p = session_get_cookie_params();
        setcookie(session_name(), '', time() - 42000, $p['path'], $p['domain'], $p['secure'], $p['httponly']);
    }
    session_destroy();
}

function mdrive_session_fresh(int $max_idle): bool
{
    $seen = (int) ($_SESSION['seen'] ?? 0);
    if ($seen === 0 || (time() - $seen) > $max_idle) {
        return false;
    }
    $_SESSION['seen'] = time();
    return true;
}

function mdrive_is_admin(): bool
{
    if (empty($_SESSION['admin'])) {
        return false;
    }
    if (!mdrive_session_fresh(MDRIVE_ADMIN_IDLE_SECONDS)) {
        mdrive_logout();
        return false;
    }
    return true;
}

/** The share this session unlocked, re-checked against expiry on every request. */
function mdrive_current_share(): ?array
{
    $id = (int) ($_SESSION['share_id'] ?? 0);
    if ($id === 0) {
        return null;
    }
    if (!mdrive_session_fresh(MDRIVE_GUEST_IDLE_SECONDS)) {
        mdrive_logout();
        return null;
    }

    $stmt = mdrive_db()->prepare('SELECT * FROM shares WHERE id = ?');
    $stmt->execute([$id]);
    $share = $stmt->fetch();

    // Deleted, revoked, or expired since they got in — the session doesn't
    // outlive the share it was minted for. Burn state is deliberately not
    // checked: that kills the key, not this session.
    if (!$share || !mdrive_share_is_live($share)) {
        mdrive_logout();
        return null;
    }

    return $share;
}

function mdrive_require_admin(): void
{
    if (!mdrive_is_admin()) {
        header('Location: ' . url('/'));
        exit;
    }
}

function mdrive_is_first_run(): bool
{
    return (string) setting('master_hash', '') === '';
}

/**
 * Burn a one-time share.
 *
 * Called on an explicit guest action, never on page load. Mail scanners —
 * Outlook Safe Links and friends — fetch every URL in an email before the
 * recipient ever sees it, so a link that burns on GET is routinely dead on
 * arrival. Burning here, behind a POST, is what keeps that from happening.
 *
 * Burning marks the key spent but leaves this session alive, so a 1GB download
 * that drops at 90% can be retried. The key is gone; the session isn't.
 */
function mdrive_burn_share(int $share_id): void
{
    $stmt = mdrive_db()->prepare(
        'UPDATE shares SET burned_at = ? WHERE id = ? AND one_time = 1 AND burned_at IS NULL'
    );
    $stmt->execute([mdrive_now(), $share_id]);
}
