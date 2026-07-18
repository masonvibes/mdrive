<?php
/**
 * mdrive boot config.
 *
 * Copy to config.php and edit. This file holds ONLY what's needed to boot and
 * what must never touch the database: where the data lives, and mail credentials.
 *
 * Everything else — wordmark, accent, file size cap, default expiry — is edited
 * in the browser from god mode and stored in the database. That's the point of
 * the split: an admin rebrands without SSH, but a stolen database yields no
 * mail password.
 */

declare(strict_types=1);

return [
    // Where the SQLite file and the uploaded files live.
    //
    // Keep this OUTSIDE the webroot. Not as belt-and-braces — as the whole
    // security model. Every access rule in this app (key, expiry, burn, revoke)
    // is enforced by PHP, and PHP only gets a say if Apache can't reach the
    // bytes on its own. Inside the webroot, one missing .htaccess serves every
    // file you host to anyone who guesses a filename.
    //
    // Default: a sibling of the webroot. On DreamHost, if the app is at
    // ~/yourdomain.com/drive/ this resolves to ~/mdrive-data/.
    'data_dir' => dirname($_SERVER['DOCUMENT_ROOT'] ?? __DIR__) . '/mdrive-data',

    // URL path the app is served from, no trailing slash. '' if at the domain root.
    'base_path' => '/drive',

    // Absolute base URL of the app (scheme + host + base_path), used for anything
    // that leaves the server: the emailed ?k= key link and the SMTP EHLO name.
    // Leave '' to derive it from the request. SET IT if you're behind a proxy/CDN
    // or want to pin the domain — the request's Host header is attacker-supplied,
    // so pinning here closes a host-header injection on emailed key links.
    //   e.g. 'https://yourdomain.com/drive'
    'canonical_url' => '',

    // Show internal error detail (paths, SQL) in the browser when something fails
    // to boot. Leave false in production — detail goes to the PHP error log
    // instead. Turn on only while diagnosing a broken deploy.
    'debug' => false,

    // ---- Mail -------------------------------------------------------------
    // Used to send a share key to a recipient. Leave 'transport' as 'none' and
    // the email button simply doesn't appear — you copy keys and send them
    // yourself, which is a perfectly good way to run this.
    //
    // 'mail' uses PHP's built-in mail(). No password needed, but on shared
    // hosting it lands in spam often enough that your recipient may never see
    // the key. Fine for testing, risky for real sends.
    //
    // 'smtp' is the reliable option. The password lives here rather than in the
    // settings table on purpose: the database is full of other people's files,
    // and a copy of it shouldn't also hand over your mail account.
    'mail' => [
        'transport' => 'none',       // 'none' | 'mail' | 'smtp'
        'host'      => 'smtp.example.com',
        'port'      => 587,
        'secure'    => 'tls',        // 'tls' | 'ssl' | ''
        'username'  => '',
        'password'  => '',
    ],
];
