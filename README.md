# mdrive

Self-hosted file sharing with no accounts. PHP + SQLite, no framework, no build
step. One text box: type the master key and you're the admin, type a share key
and you get exactly that share. Guests never sign up, and a lost key is a dead
end by design.

```
you  ─ master key ──→ god mode ─→ make a share, drop files in, mint a key
                                          │
guest ─ share key ───→ that share only ────┘  (no account, no password)
```

## How it works

A **share** is the unit of everything: a name, one or more files, and exactly
one key. Shares don't know about each other. There is no folder tree, no
sharing between guests, no "my files" — each share is an independent
transaction that ends when the key expires, gets used up, or gets deleted.

**Keys are shown once.** At mint time, on one page render. What's stored is a
SHA-256 and a four-character display prefix, so nothing — not god mode, not the
database, not you — can recover a key afterwards. If a guest loses theirs, you
mint a new one and the old one dies.

**Files live outside the webroot.** That isn't belt-and-braces, it's the whole
model: every rule this app has (key, expiry, burn, revoke) is enforced by PHP,
and PHP only gets a say if the web server can't reach the bytes on its own.

## What's here

```
public/                ← deploy this as the /drive directory
  index.php              the door: first-run, key box, and the guest share view
  setup.php              first run only — names the drive, mints the master key
  admin.php              god mode: stats, new share, share list
  share.php              one share: key reveal, uploads, expiry, delete
  settings.php           wordmark, accent, limits, email, master key, wipe
  download.php           the only way bytes leave — Range-aware
  upload.php             chunked upload endpoint
  burn.php  api.php  logout.php
  config.sample.php      copy to config.php and edit
  .htaccess              denies config.php and lib/ (Apache; see Requirements)
  lib/                   bootstrap, db, schema.sql, settings, auth, shares,
                         helpers, mail, header/footer, share_view
  assets/                app.css  app.js  fonts/*.woff2
bin/
  _cli.php               shared CLI bootstrap for the three scripts below
  reset-master.php       new master key, shares untouched   (SSH)
  wipe.php               delete everything                  (SSH)
  cleanup.php            sweep expired shares               (cron)
```

`lib/share_view.php` is what a guest sees once their key resolves — `index.php`
includes it rather than redirecting, so a share never gets its own URL to leak.
`bin/_cli.php` exists because the web bootstrap assumes a request; it fakes just
enough of one for the SSH and cron scripts to reuse the same config and database.

## Requirements

- PHP 8.0+ with **PDO SQLite** (standard on DreamHost).
- Write access to a data directory outside the webroot.
- **HTTPS.** The auth model is a secret typed into a box and carried in a cookie;
  over plain HTTP both travel in cleartext. Serve it over TLS.
- Apache with `.htaccess` (the bundled one denies `config.php` and `lib/`). On
  Nginx or Caddy the app still works — the real protection is data living
  *outside* the webroot, not `.htaccess` — but add the equivalent `location`
  denies for `config.php` and `lib/` yourself.

No Composer, no npm, no build. Copy the files up and visit the URL.

## Install

1. Upload `public/` to the directory you want to serve, e.g.
   `~/yourdomain.com/drive/`. Put `bin/` somewhere outside the webroot.
2. `cp config.sample.php config.php` and edit `data_dir` and `base_path`.
   `data_dir` **must** be outside the webroot — the default resolves to a
   sibling of it.
3. Visit `https://yourdomain.com/drive/` **immediately**. See the warning below.
4. Name the drive, pick an accent, and save the master key it shows you.
5. Optional: `0 4 * * * /usr/bin/php ~/mdrive/bin/cleanup.php`

### The one exposed moment

First-run setup is unauthenticated — it has to be, since it exists to create the
only credential there is. Whoever loads it first owns the drive. The window is
the minute between uploading the files and visiting the URL, and nobody knows
the URL exists yet, but don't upload the app on Friday and set it up on Monday.

If it happens: `php bin/wipe.php --yes --all` clears the master key and returns
the app to first run.

## Configuration

Split in two, on purpose.

**`config.php`** holds only what's needed to boot and what must never touch the
database: `data_dir`, `base_path`, mail credentials, and two optional keys —
`canonical_url` and `debug`. The database is full of other people's files; a copy
of it shouldn't also hand over your mail password.

Set **`canonical_url`** (e.g. `https://yourdomain.com/drive`) when you serve
mdrive behind a proxy/CDN or want to pin the domain. Emailed key links and the
SMTP greeting are built from it; left blank they fall back to the request's
`Host` header, which a client can spoof — so pinning it closes a host-header
injection on the links you email out. Leave **`debug`** off in production; it
only controls whether a boot failure shows detail in the browser or just logs it.

**Everything else** — wordmark, accent, max file size, default expiry,
from-address, footer — lives in the settings table and is edited from god mode.
An admin rebrands without ever opening a terminal.

### White label

Two fields: a wordmark string and an accent hex. The layout, type, and neutrals
are fixed, so it can't be made ugly. An accent too dark to read on the dark
ground is lightened automatically rather than rejected — the admin's hue
survives, their mistake doesn't.

The footer is a software tag, like "built on WordPress". Turn it off in settings,
or delete the markup in `lib/footer.php` and `.footer` in `app.css`.

## File sizes

Set `max_file_size` to whatever your disk can take. The server's
`upload_max_filesize` is **not** the ceiling: the browser slices each file and
posts it 4MB at a time, so PHP only ever sees one chunk. A host with a 64MB PHP
cap still serves 5GB files. Free space is the real limit.

A dropped connection costs one chunk, not the file — the client retries three
times and resumes from the offset the server actually has.

Downloads honour HTTP Range, so a 1.2GB mp4 can be seeked and a failed download
resumes instead of restarting.

## Keys

| | Master | Share |
|---|---|---|
| Length | 24 chars (~140 bits) | 16 chars (~93 bits) |
| Opens | everything | one share |
| Shown | once, at setup or reset | once, at mint |
| Lost? | `bin/reset-master.php` | mint a new one |

Alphabet excludes `0`, `O`, `I`, and `l` — keys get read aloud and retyped off
screenshots, and those four cost more in support than the entropy they add.

Stored as SHA-256 rather than `password_hash()`. These are CSPRNG output, not
human-chosen passwords, so there's no dictionary for bcrypt's slowness to
defend against — and a fast hash is what lets one text box resolve a key without
bcrypt-checking every share in the table. Ten wrong *guesses* per IP per ten
minutes and the door stops answering — but only guesses count: a valid master or
share key always resolves and passes, so someone fat-fingering keys on a shared
IP can't lock the admin out of god mode.

## Expiry and one-time keys

Shares live forever by default, or expire after an hour, a day, or a month.
Expiry is enforced at the door no matter what. Reclaiming disk — deleting expired
shares, sweeping abandoned upload temp files, pruning old rate-limit rows —
happens automatically every time you open god mode, so a drive with no cron still
tidies itself. `cleanup.php` just does the same on a clock, for a drive nobody
signs into.

A share can be marked **once only**. The guest lands on a warning and must click
a button to proceed — the key burns on that POST, never on page load. Mail
scanners (Outlook Safe Links and friends) fetch every URL in an email before the
recipient sees it, so a link that burns on GET is routinely dead on arrival.
Scanners don't click buttons.

Burning kills the key, not the session. Whoever burned it keeps access for six
hours so a download that dies at 90% can be retried.

## Email

Optional. With `mail.transport` set to `none` the email UI never appears and you
copy keys and send them yourself, which is a perfectly good way to run this.

`smtp` is reliable and needs a password in `config.php`. `mail` needs no
password but lands in spam often enough that your recipient may never see the
key.

The emailed link carries the key once, then PHP swaps it for a session cookie and
redirects to a clean URL — so the key doesn't linger in the address bar or
browser history. It does appear in the server's access log for that one request,
though, so for a sensitive drop mark the share **one-time**: the logged key
self-destructs the moment the recipient opens it.

## Backups

The whole app is `data_dir`: one SQLite file and one directory of files.

```sh
sqlite3 ~/mdrive-data/mdrive.sqlite ".backup '/tmp/mdrive-backup.sqlite'"
tar czf mdrive-$(date +%F).tar.gz -C ~ mdrive-data
```
