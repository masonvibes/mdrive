<?php
/**
 * The software tag — "built on mdrive", the same way a theme credits its engine.
 *
 * Any server owner is free to delete the markup below (and .footer in app.css).
 * It's a credit, not a licence hook, and it's how anyone ever finds the project.
 * Hidden without editing anything by setting show_footer = 0.
 */

declare(strict_types=1);
?>
<?php if (setting('show_footer', '1') === '1'): ?>
<footer class="footer">
    mdrive v<?= h(MDRIVE_VERSION) ?> // <a href="https://github.com/masonvibes/mdrive" rel="noopener">masonvibes</a>
</footer>
<?php endif; ?>
</body>
</html>
