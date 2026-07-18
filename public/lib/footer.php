<?php
/**
 * The page footer: an optional admin-set line, plus the software tag.
 *
 * The custom line is admin-supplied, so it is PLAIN TEXT ONLY — strip_tags on
 * the way in (settings.php) and h() here on the way out. Escaped output can't
 * render a tag, a style, or a script, so nothing an admin types can inject CSS
 * or JS into anyone's page.
 *
 * The software tag is a credit, like "built on WordPress" — delete this markup
 * and .footer in app.css if you'd rather it not be there, or hide it with the
 * "Show the mdrive software tag" toggle in settings.
 */

declare(strict_types=1);

$footer_text = trim((string) setting('footer_text', ''));
$show_tag    = setting('show_footer', '1') === '1';
?>
<?php if ($footer_text !== '' || $show_tag): ?>
<footer class="footer">
    <?php if ($footer_text !== ''): ?>
        <div class="footer-custom"><?= h($footer_text) ?></div>
    <?php endif; ?>
    <?php if ($show_tag): ?>
        <div class="footer-tag">mdrive v<?= h(MDRIVE_VERSION) ?> // <a href="https://github.com/masonvibes/mdrive" rel="noopener">masonvibes</a></div>
    <?php endif; ?>
</footer>
<?php endif; ?>
</body>
</html>
