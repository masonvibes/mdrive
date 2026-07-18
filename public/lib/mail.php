<?php
/**
 * Sending a key to a recipient.
 *
 * Credentials come from config.php, never from the settings table — the
 * database holds other people's files, and a copy of it shouldn't also hand
 * over the mail account. The from-address is a setting because it's not a
 * secret.
 *
 * If transport is 'none' the email UI never appears and keys are copied by
 * hand, which is a perfectly good way to run this.
 */

declare(strict_types=1);

function mdrive_mail_enabled(): bool
{
    $m = cfg('mail', []);
    return ($m['transport'] ?? 'none') !== 'none' && trim((string) setting('mail_from', '')) !== '';
}

function mdrive_base_url(): string
{
    // Prefer the pinned canonical URL. The request Host header is attacker-
    // supplied, so deriving an emailed credential link from it is a host-header
    // injection — config's canonical_url closes that and survives proxies.
    $canonical = trim((string) cfg('canonical_url', ''));
    if ($canonical !== '') {
        return rtrim($canonical, '/') . '/';
    }
    $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
    $host   = (string) ($_SERVER['HTTP_HOST'] ?? 'localhost');
    return $scheme . '://' . $host . url('/');
}

/** Hostname for the SMTP EHLO greeting — pinned, never raw request Host. */
function mdrive_ehlo_host(): string
{
    $canonical = trim((string) cfg('canonical_url', ''));
    $host = $canonical !== '' ? (string) parse_url($canonical, PHP_URL_HOST) : (string) ($_SERVER['HTTP_HOST'] ?? 'localhost');
    // Strip port and anything that isn't a hostname character, so nothing can
    // smuggle CRLF or spaces into the SMTP dialogue.
    $host = preg_replace('/[^A-Za-z0-9.\-]/', '', explode(':', $host)[0]);
    return $host !== '' ? $host : 'localhost';
}

/** A one-click link that swaps the key for a session — see index.php. */
function mdrive_key_link(string $key): string
{
    return mdrive_base_url() . '?k=' . rawurlencode($key);
}

/** Returns true, or an error string. */
function mdrive_send_key(string $to, string $key, array $share)
{
    $m    = cfg('mail', []);
    $from = trim((string) setting('mail_from', ''));
    $mark = (string) setting('wordmark', 'MDRIVE');

    if (!mdrive_mail_enabled()) {
        return 'email isn\'t configured on this server.';
    }

    $subject = $mark . ' — files for you';
    $link    = mdrive_key_link($key);
    $body    = "You've been sent files on {$mark}.\n\n"
             . "Open them:\n{$link}\n\n"
             . "Or go to " . mdrive_base_url() . " and enter this key:\n{$key}\n\n";

    if ($share['expires_at']) {
        $body .= "This expires " . mdrive_expiry_label($share['expires_at']) . ".\n";
    }
    if ((int) $share['one_time'] === 1) {
        $body .= "This key works once — download what you need on your first visit.\n";
    }
    $body .= "\nThere's no account and no password. The key is the only way in, so keep it safe.\n";

    $headers = [
        'From: ' . $from,
        'Reply-To: ' . $from,
        'Content-Type: text/plain; charset=UTF-8',
        'X-Mailer: mdrive',
    ];

    if (($m['transport'] ?? '') === 'mail') {
        $ok = @mail($to, $subject, $body, implode("\r\n", $headers));
        return $ok ? true : 'the server rejected the message.';
    }

    return mdrive_smtp_send($m, $from, $to, $subject, $body);
}

/**
 * Minimal SMTP over a socket. No Composer, no PHPMailer — this app has no
 * build step and sends one kind of message, so a dependency would cost more
 * than it saves.
 */
function mdrive_smtp_send(array $m, string $from, string $to, string $subject, string $body)
{
    $host    = (string) ($m['host'] ?? '');
    $port    = (int) ($m['port'] ?? 587);
    $secure  = (string) ($m['secure'] ?? 'tls');
    $prefix  = $secure === 'ssl' ? 'ssl://' : '';

    $fp = @stream_socket_client($prefix . $host . ':' . $port, $errno, $errstr, 15);
    if (!$fp) {
        return 'couldn\'t reach ' . $host . ' (' . $errstr . ').';
    }
    stream_set_timeout($fp, 15);

    $read = static function () use ($fp): string {
        $out = '';
        while (($line = fgets($fp, 515)) !== false) {
            $out .= $line;
            if (strlen($line) < 4 || $line[3] !== '-') {
                break;
            }
        }
        return $out;
    };
    $cmd = static function (string $c) use ($fp, $read): string {
        fwrite($fp, $c . "\r\n");
        return $read();
    };
    $ok = static fn(string $r, string $code): bool => str_starts_with(trim($r), $code);

    $greet = $read();
    if (!$ok($greet, '220')) {
        fclose($fp);
        return 'unexpected greeting from the mail server.';
    }

    $host_name = mdrive_ehlo_host();
    $cmd('EHLO ' . $host_name);

    if ($secure === 'tls') {
        if (!$ok($cmd('STARTTLS'), '220')) {
            fclose($fp);
            return 'the mail server refused STARTTLS.';
        }
        if (!@stream_socket_enable_crypto($fp, true, STREAM_CRYPTO_METHOD_TLS_CLIENT)) {
            fclose($fp);
            return 'TLS negotiation failed.';
        }
        $cmd('EHLO ' . $host_name);
    }

    if (!empty($m['username'])) {
        $cmd('AUTH LOGIN');
        $cmd(base64_encode((string) $m['username']));
        if (!$ok($cmd(base64_encode((string) $m['password'])), '235')) {
            fclose($fp);
            return 'the mail server rejected those credentials.';
        }
    }

    if (!$ok($cmd('MAIL FROM:<' . $from . '>'), '250')) {
        fclose($fp);
        return 'the mail server rejected the from address.';
    }
    if (!$ok($cmd('RCPT TO:<' . $to . '>'), '250')) {
        fclose($fp);
        return 'the mail server rejected the recipient.';
    }
    if (!$ok($cmd('DATA'), '354')) {
        fclose($fp);
        return 'the mail server refused the message.';
    }

    // Dot-stuffing: a line that is just "." would end the message early.
    $safe = preg_replace('/^\./m', '..', $body);
    $data = "From: {$from}\r\nTo: {$to}\r\nSubject: {$subject}\r\n"
          . "Content-Type: text/plain; charset=UTF-8\r\nX-Mailer: mdrive\r\n\r\n"
          . str_replace("\n", "\r\n", $safe);

    if (!$ok($cmd($data . "\r\n."), '250')) {
        fclose($fp);
        return 'the mail server wouldn\'t accept the message body.';
    }

    $cmd('QUIT');
    fclose($fp);
    return true;
}
