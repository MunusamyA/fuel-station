<?php
declare(strict_types=1);
require_once __DIR__ . '/include/web-config.php';
require_once __DIR__ . '/include/encryption.php';
// This selector identifies a navigation section, NOT a permission or tenant grant.
// Every menu displayed is intersected with api/sidebar.php's authenticated RBAC output.
$selectedModuleId = 0;
if (isset($_GET['section'])) {
    try {
        $selectedModuleId = decrypt_menu_selector((string)$_GET['section']);
    } catch (Throwable $error) {
        http_response_code(400);
        exit('Invalid module link. Open this module from the sidebar.');
    }
} elseif (isset($_GET['menu'])) {
    // Never preserve plaintext menu IDs in public links; old bookmarks go to the home card view.
    header('Location: module-dashboard.php', true, 302);
    exit;
}
$pageTitle = 'Module Menus';
?>
<!doctype html>
<html lang="en" data-module-menu-id="<?php echo (int)$selectedModuleId; ?>">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="<?php echo web_h(app_theme_color()); ?>">
    <title><?php echo web_h($pageTitle); ?> · <?php echo web_h(app_name()); ?></title>
    <?php render_frontend_config_script(); ?>
    <script src="assets/js/runtime.js"></script>
    <link rel="stylesheet" href="assets/css/style.css">
    <style>
/* Compact submenu tiles: consistent light blue, transparent illustrations. */
#moduleDashboard {
    width: 100%;
    height: auto !important;
    min-height: 0 !important;
    max-width: none;
    padding: 12px 16px;
}
#moduleDashboard #moduleShortcutCards {
    display: grid !important;
    grid-template-columns: repeat(auto-fill, minmax(184px, 194px)) !important;
    grid-auto-rows: min-content !important;
    align-items: start !important;
    align-content: start !important;
    justify-content: start !important;
    gap: 12px !important;
    width: 100% !important;
    height: auto !important;
    min-height: 0 !important;
    margin: 0;
    padding: 0;
}
#moduleDashboard #moduleShortcutCards > a.module-menu-tile {
    display: flex !important;
    flex-direction: column !important;
    align-self: start !important;
    justify-content: flex-start !important;
    min-width: 0;
    width: 100%;
    max-width: 194px;
    height: 174px !important;
    min-height: 0 !important;
    max-height: 174px !important;
    margin: 0 !important;
    padding: 0 !important;
    overflow: hidden;
    border: 1px solid #d9e2ed;
    border-radius: 5px;
    background: #eaf1fc;
    text-align: center;
    color: var(--ui-text, #16283d);
    text-decoration: none;
    box-shadow: 0 2px 8px rgba(15, 35, 63, .09);
    transition: transform .16s ease, box-shadow .16s ease, border-color .16s ease;
}
#moduleDashboard #moduleShortcutCards > a.module-menu-tile:hover {
    transform: translateY(-2px);
    border-color: var(--ui-brand-border, #8faeea);
    box-shadow: 0 6px 16px rgba(15, 35, 63, .14);
    color: var(--ui-text, #16283d);
}
#moduleDashboard #moduleShortcutCards > a.module-menu-tile:focus-visible {
    outline: 3px solid var(--primary, #3269db);
    outline-offset: 2px;
}
#moduleDashboard .module-menu-tile .module-menu-card-title {
    order: 0;
    display: flex !important;
    flex: 0 0 42px !important;
    width: 100%;
    min-height: 0 !important;
    padding: 5px 9px;
    justify-content: center !important;
    align-items: center !important;
    background: transparent;
}
#moduleDashboard .module-menu-tile .module-menu-card-title strong {
    display: block;
    margin: 0;
    color: #152337;
    font-size: 14px;
    line-height: 1.2;
    font-weight: 750;
    overflow-wrap: anywhere;
}
#moduleDashboard .module-menu-tile .module-menu-card-image {
    order: 1;
    display: flex !important;
    flex: 1 1 auto !important;
    align-items: center !important;
    justify-content: center !important;
    width: 100%;
    min-height: 0 !important;
    margin: 0;
    padding: 3px 8px 9px;
    background: transparent;
}
#moduleDashboard .module-menu-tile img.module-menu-image {
    display: block;
    flex: 0 1 auto;
    width: 112px !important;
    height: 112px !important;
    max-width: 100%;
    object-fit: contain;
    object-position: center;
    background: transparent;
}
#moduleDashboard #moduleShortcutCards > .muted {
    grid-column: 1 / -1;
    margin: 0;
    padding: 15px;
    text-align: center;
}
@media (max-width: 540px) {
    #moduleDashboard {padding: 10px;}
    #moduleDashboard #moduleShortcutCards {
        grid-template-columns: repeat(2, minmax(0, 1fr)) !important;
        gap: 10px !important;
    }
    #moduleDashboard #moduleShortcutCards > a.module-menu-tile {
        height: 158px !important;
        max-height: 158px !important;
    }
    #moduleDashboard .module-menu-tile .module-menu-card-title {
        flex-basis: 42px !important;
        padding: 5px;
    }
    #moduleDashboard .module-menu-tile .module-menu-card-title strong {font-size: 12px;}
    #moduleDashboard .module-menu-tile img.module-menu-image {
        width: 100px !important;
        height: 100px !important;
    }
}
@media (prefers-reduced-motion: reduce) {
    #moduleDashboard #moduleShortcutCards > a.module-menu-tile {transition: none;}
}

    </style>
    <script src="https://unpkg.com/lucide@0.468.0/dist/umd/lucide.min.js" defer></script>
</head>
<body>
<div class="app-shell">
    <?php require __DIR__ . '/include/sidebar.php'; ?>
    <main class="main-stage">
        <?php require __DIR__ . '/include/topbar.php'; ?>
        <section class="page-content" id="moduleDashboard" aria-label="Permitted submenu navigation">
            <script src="assets/js/toaster.js"></script>
            <script src="assets/js/app.js"></script>
            <script src="assets/js/theme.js"></script>
            <script src="assets/js/layout.js"></script>
            <div id="moduleShortcutCards" aria-live="polite">
                <p class="muted">Loading permitted submenus...</p>
            </div>
        </section>
        <?php require __DIR__ . '/include/footer.php'; ?>
    </main>
</div>
<script src="assets/js/appearance.js"></script>
<script>
(function () {
    'use strict';
    var selectedId = Number(document.documentElement.getAttribute('data-module-menu-id') || 0);
    var container = document.getElementById('moduleShortcutCards');
    var fallback = 'assets/img/menu/default.svg';

    function safeText(value) {
        return String(value == null ? '' : value).replace(/[&<>"']/g, function (c) {
            return {'&':'&amp;', '<':'&lt;', '>':'&gt;', '"':'&quot;', "'":'&#39;'}[c];
        });
    }
    function safeHref(item) {
        if (Array.isArray(item.children) && item.children.length) {
            var url = String(item.module_url || '');
            return /^module-dashboard\.php\?section=[a-zA-Z0-9_-]{16,512}$/.test(url) ? url : '';
        }
        var path = String(item.menu_path || '').trim();
        return /^(?:[a-z0-9_-]+\/)*[a-z0-9_-]+\.php(?:\?[a-z0-9_~%&=.-]*)?$/i.test(path) ? path : '';
    }
    function safeImage(value) {
        var path = String(value || '').trim();
        return /^(?:assets\/img\/menu\/[a-z0-9][a-z0-9_-]*\.(?:png|jpe?g|webp|gif|svg)|uploads\/menu-images\/[a-f0-9]{32}\.(?:png|jpe?g|webp|gif))$/i.test(path) ? path : fallback;
    }
    function findMenu(nodes, id) {
        for (var i = 0; i < nodes.length; i++) {
            if (Number(nodes[i].id) === id) return nodes[i];
            var nested = findMenu(nodes[i].children || [], id);
            if (nested) return nested;
        }
        return null;
    }
    function showEmpty(message) {
        container.innerHTML = '<p class="muted">' + safeText(message) + '</p>';
    }
    function render(menus) {
        if (!selectedId) {
            showEmpty('Select a module from the sidebar to view its submenus.');
            return;
        }
        var selected = findMenu(menus, selectedId);
        if (!selected) {
            showEmpty('You do not have access to this module.');
            return;
        }
        var heading = String(selected.menu_name || 'Module');
        var topbarTitle = document.querySelector('.topbar-page-title strong');
        if (topbarTitle) topbarTitle.textContent = heading;
        document.title = heading + ' · Fuel Station ERP';

        // DIRECT children only; each child has already passed the server-side
        // active/menu/role/branch/subscription permission checks in api/sidebar.php.
        var children = (selected.children || []).filter(function (menu) { return !!safeHref(menu); });
        if (!children.length) {
            showEmpty('No permitted submenus are available for this module.');
            return;
        }
        container.innerHTML = children.map(function (menu) {
            var href = safeHref(menu);
            var name = String(menu.menu_name || 'Submenu');
            var src = safeImage(menu.menu_image);
            return '<a class="module-menu-tile" href="' + safeText(href) + '" title="Open ' + safeText(name) + '">' +
                '<div class="module-menu-card-title"><strong>' + safeText(name) + '</strong></div>' +
                '<div class="module-menu-card-image"><img class="module-menu-image" src="' + safeText(src) + '" alt="" loading="lazy"></div>' +
                '</a>';
        }).join('');
        // Broken/missing image paths get the local fallback; no icon is shown.
        container.querySelectorAll('img.module-menu-image').forEach(function (img) {
            img.addEventListener('error', function () {
                if (!img.src.endsWith('/default.svg')) img.src = fallback;
            });
        });
    }

    // Same authenticated sidebar feed as the rest of the ERP; no new public API.
    document.addEventListener('fuel:sidebar-loaded', function (event) {
        render(Array.isArray(event.detail.menus) ? event.detail.menus : []);
    });
    document.addEventListener('fuel:sidebar-error', function () {
        showEmpty('Unable to load permitted submenus.');
    });
}());
</script>
</body>
</html>
