-- mdrive schema. Single SQLite file, lives outside the webroot.
-- This is migration v1 (the baseline), loaded by mdrive_migrations() in
-- lib/db.php and applied automatically on first request.
-- DO NOT add columns here to change a live schema — that won't apply to
-- existing databases. Add a new migration step in lib/db.php instead.

-- Admin-editable config. Everything the settings screen writes lands here, so
-- an admin can rebrand without touching a file. Boot-critical values (data
-- path, SMTP password) live in config.php instead — see config.sample.php.
CREATE TABLE IF NOT EXISTS settings (
    k TEXT PRIMARY KEY,
    v TEXT NOT NULL
);

-- A share is the unit of everything: one key, one or more files.
--
-- key_hash is SHA-256, not password_hash(). That is deliberate: these keys are
-- 96 bits of CSPRNG output, not human-chosen passwords, so there is nothing for
-- bcrypt's slowness to defend against — no dictionary, no reuse, no guessing at
-- any feasible rate. In exchange we get an indexed O(1) lookup on the way in,
-- which is what makes "type a key into one box" resolve without bcrypt-checking
-- every share in the table on every attempt.
--
-- key_prefix is the first few characters, stored plainly, purely so god mode can
-- show which key a row belongs to. The key itself is unrecoverable by design.
CREATE TABLE IF NOT EXISTS shares (
    id         INTEGER PRIMARY KEY AUTOINCREMENT,
    slug       TEXT    NOT NULL UNIQUE,
    name       TEXT    NOT NULL DEFAULT '',
    key_hash   TEXT    NOT NULL UNIQUE,
    key_prefix TEXT    NOT NULL DEFAULT '',
    expires_at TEXT,
    one_time   INTEGER NOT NULL DEFAULT 0,
    burned_at  TEXT,
    downloads  INTEGER NOT NULL DEFAULT 0,
    created_at TEXT    NOT NULL DEFAULT (strftime('%Y-%m-%dT%H:%M:%SZ','now'))
);

CREATE INDEX IF NOT EXISTS idx_shares_created ON shares(created_at DESC);
CREATE INDEX IF NOT EXISTS idx_shares_expires ON shares(expires_at);

-- disk_name is a random opaque filename. orig_name is what the guest sees and
-- what the download is named. Never join the two on disk — a share called
-- "tax docs" must not produce a guessable path.
CREATE TABLE IF NOT EXISTS files (
    id         INTEGER PRIMARY KEY AUTOINCREMENT,
    share_id   INTEGER NOT NULL REFERENCES shares(id) ON DELETE CASCADE,
    orig_name  TEXT    NOT NULL,
    disk_name  TEXT    NOT NULL,
    size       INTEGER NOT NULL DEFAULT 0,
    mime       TEXT    NOT NULL DEFAULT 'application/octet-stream',
    created_at TEXT    NOT NULL DEFAULT (strftime('%Y-%m-%dT%H:%M:%SZ','now'))
);

CREATE INDEX IF NOT EXISTS idx_files_share ON files(share_id);

-- Failed key attempts, for rate limiting. The door is a public oracle with no
-- username in front of it, so this is the only thing standing between us and
-- someone grinding keys at HTTP speed. Swept by bin/cleanup.php.
CREATE TABLE IF NOT EXISTS attempts (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    ip TEXT NOT NULL,
    at TEXT NOT NULL DEFAULT (strftime('%Y-%m-%dT%H:%M:%SZ','now'))
);

CREATE INDEX IF NOT EXISTS idx_attempts_ip ON attempts(ip, at);
