<?php
/**
 * DB-backed settings — everything an admin can change from the browser.
 *
 * Boot-critical values (data_dir, mail password) live in config.php instead;
 * see config.sample.php for why the split exists.
 */

declare(strict_types=1);

function mdrive_settings_defaults(): array
{
    return [
        'wordmark'       => 'MDRIVE',
        'accent'         => '#E0A24E',
        'max_file_size'  => (string) (1024 * 1024 * 1024), // 1 GB
        'default_expiry' => 'never',                        // never|1h|1d|1m
        'mail_from'      => '',
        'master_hash'    => '',                             // empty => first run
        'footer_text'    => '',                             // optional admin footer line (plain text)
        'show_footer'    => '1',
    ];
}

function mdrive_settings(): array
{
    if (isset($GLOBALS['MDRIVE_SETTINGS'])) {
        return $GLOBALS['MDRIVE_SETTINGS'];
    }

    $all  = mdrive_settings_defaults();
    $rows = mdrive_db()->query('SELECT k, v FROM settings')->fetchAll();
    foreach ($rows as $row) {
        $all[$row['k']] = $row['v'];
    }

    $GLOBALS['MDRIVE_SETTINGS'] = $all;
    return $all;
}

function setting(string $key, ?string $default = null): ?string
{
    $all = mdrive_settings();
    return $all[$key] ?? $default;
}

function mdrive_set_setting(string $key, string $value): void
{
    $stmt = mdrive_db()->prepare(
        'INSERT INTO settings (k, v) VALUES (?, ?)
         ON CONFLICT(k) DO UPDATE SET v = excluded.v'
    );
    $stmt->execute([$key, $value]);

    $all = mdrive_settings();
    $all[$key] = $value;
    $GLOBALS['MDRIVE_SETTINGS'] = $all;
}

/**
 * An accent that's too dark vanishes into a dark ground — the button is still
 * there, it's just invisible. Rather than police the admin's colour picker,
 * lighten whatever they choose until it clears a relative-luminance floor.
 * Their hue survives; their mistake doesn't.
 */
function mdrive_accent_safe(string $hex): string
{
    $hex = ltrim(trim($hex), '#');
    if (!preg_match('/^[0-9a-fA-F]{6}$/', $hex)) {
        return '#E0A24E';
    }

    [$r, $g, $b] = [hexdec(substr($hex, 0, 2)), hexdec(substr($hex, 2, 2)), hexdec(substr($hex, 4, 2))];

    $lum = static function (int $r, int $g, int $b): float {
        $c = static function (int $v): float {
            $v = $v / 255;
            return $v <= 0.03928 ? $v / 12.92 : pow(($v + 0.055) / 1.055, 2.4);
        };
        return 0.2126 * $c($r) + 0.7152 * $c($g) + 0.0722 * $c($b);
    };

    // Nudge toward white until it reads against the #101623 ground.
    $guard = 0;
    while ($lum($r, $g, $b) < 0.22 && $guard++ < 40) {
        $r = min(255, (int) round($r + (255 - $r) * 0.08) + 1);
        $g = min(255, (int) round($g + (255 - $g) * 0.08) + 1);
        $b = min(255, (int) round($b + (255 - $b) * 0.08) + 1);
    }

    return sprintf('#%02X%02X%02X', $r, $g, $b);
}

function mdrive_expiry_options(): array
{
    return [
        'never' => 'Never',
        '1h'    => '1 hour',
        '1d'    => '1 day',
        '1m'    => '1 month',
    ];
}

/** Turn an expiry choice into a stored timestamp, or null for "never". */
function mdrive_expiry_to_timestamp(string $choice): ?string
{
    $map = ['1h' => '+1 hour', '1d' => '+1 day', '1m' => '+1 month'];
    if (!isset($map[$choice])) {
        return null;
    }
    return gmdate('Y-m-d\TH:i:s\Z', strtotime($map[$choice]));
}
