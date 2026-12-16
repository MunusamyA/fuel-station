<?php
/** Shared footer. The global modal is included once by the topbar. */
declare(strict_types=1);
require_once __DIR__ . '/web-config.php';
?>
<footer class="app-footer">
    <div class="app-footer-copy">
        &copy; <?= date('Y'); ?> <?= web_h(app_name()); ?>. All rights reserved.
    </div>
    <div class="app-footer-meta">Powered by Ecommer</div>
</footer>
<?php require_once __DIR__ . '/modal.php'; ?>
<script src="assets/js/validation.js" data-numeric-only></script>
