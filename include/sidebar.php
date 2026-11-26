<?php
require_once __DIR__ . '/web-config.php';
?>
<aside class="sidebar" id="appSidebar" aria-label="Main navigation" data-navigation="permission-controlled">
    <div class="sidebar-brand">
        <div class="brand-mark" id="sidebarBrandMark" aria-hidden="true"><i data-lucide="droplets"></i></div>
        <div class="app-brand-text">
            <div class="brand-title"><?php echo web_h(app_name()); ?></div>
            <div class="app-brand-subtitle"><?php echo web_h(app_subtitle()); ?></div>
        </div>
    </div>
    <nav class="sidebar-nav" id="appSidebarMenu" aria-label="Permitted application menus" aria-live="polite"><div class="sidebar-loading" role="status">Loading permitted menus...</div></nav>
    <div class="sidebar-mini-footer"><?php echo web_h(app_short_name()); ?> · ERP</div>
</aside>
<div class="sidebar-flyout" id="sidebarFlyout" hidden></div>
<div class="sidebar-overlay" id="sidebarOverlay"></div>
