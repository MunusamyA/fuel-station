<?php
declare(strict_types=1);
require_once __DIR__ . '/include/web-config.php';
$pageTitle = 'Dashboard';
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="<?php echo web_h(app_theme_color()); ?>">
    <title><?php echo web_h($pageTitle); ?> · <?php echo web_h(app_name()); ?></title>
    <?php render_frontend_config_script(); ?>
    <script src="assets/js/runtime.js"></script>
    <link rel="stylesheet" href="assets/css/style.css">
    <script src="https://unpkg.com/lucide@0.468.0/dist/umd/lucide.min.js" defer></script>
</head>
<body>
<div class="app-shell">
    <?php require __DIR__ . '/include/sidebar.php'; ?>
    <main class="main-stage">
        <?php require __DIR__ . '/include/topbar.php'; ?>
        <section class="page-content">
            <script src="assets/js/toaster.js"></script>
            <script src="assets/js/app.js"></script>
            <script src="assets/js/theme.js"></script>
            <script src="assets/js/layout.js"></script>
            <div class="page-head">
                <div>
                    <h1>Dashboard</h1>
                    <p>Business and branch overview · Live system records</p>
                </div>
            </div>
            <div class="row row-cols-1 row-cols-md-2 row-cols-xl-4 g-3 mb-3" id="dashboardCards">
                <div class="col"><div class="card h-100"><div class="card-body"><div class="d-flex align-items-center gap-3"><span class="kpi-icon blue"><i data-lucide="building-2"></i></span><div><div class="kpi-label" id="metricLabel0">BUSINESSES</div><div class="kpi-value" id="metricValue0">—</div></div></div></div></div></div>
                <div class="col"><div class="card h-100"><div class="card-body"><div class="d-flex align-items-center gap-3"><span class="kpi-icon green"><i data-lucide="git-branch"></i></span><div><div class="kpi-label" id="metricLabel1">BRANCHES</div><div class="kpi-value" id="metricValue1">—</div></div></div></div></div></div>
                <div class="col"><div class="card h-100"><div class="card-body"><div class="d-flex align-items-center gap-3"><span class="kpi-icon orange"><i data-lucide="users"></i></span><div><div class="kpi-label" id="metricLabel2">USERS</div><div class="kpi-value" id="metricValue2">—</div></div></div></div></div></div>
                <div class="col"><div class="card h-100"><div class="card-body"><div class="d-flex align-items-center gap-3"><span class="kpi-icon blue"><i data-lucide="shield-check"></i></span><div><div class="kpi-label" id="metricLabel3">ACTIVE ROLES</div><div class="kpi-value" id="metricValue3">—</div></div></div></div></div></div>
            </div>
            <div class="card table-card">
                <div class="card-header"><h2>Recent Activity</h2></div>
                <div class="table-scroll">
                    <table class="data-table w-100">
                        <thead><tr><th>Date &amp; Time</th><th>User</th><th>Module</th><th>Action</th></tr></thead>
                        <tbody id="recentActivityBody"><tr><td colspan="4" class="text-center text-secondary">Loading live activity...</td></tr></tbody>
                    </table>
                </div>
            </div>
        </section>
        <?php require __DIR__ . '/include/footer.php'; ?>
    </main>
</div>
<script src="assets/js/appearance.js"></script>
<script>
(function () {
    'use strict';
    function h(value) {
        return String(value === undefined || value === null ? '' : value).replace(/[&<>"']/g, function (c) {
            return {'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c];
        });
    }
    function setText(id, value) {
        var e = document.getElementById(id);
        if (e) e.textContent = String(value);
    }
    async function load() {
        try {
            var response = await App.api('api/dashboard.php');
            var data = response.data || {};
            var summary = data.summary || {};
            var platform = data.mode === 'platform';
            var columns = platform ? [
                ['BUSINESSES',summary.businesses],['BRANCHES',summary.branches],
                ['USERS',summary.users],['ACTIVE ROLES',summary.roles]
            ] : [
                ['BRANCH USERS',summary.users],['EMPLOYEES',summary.employees],
                ['ACTIVE ROLES',summary.roles],['RECENT ACTIVITY',summary.activity]
            ];
            columns.forEach(function (col,i) {
                setText('metricLabel'+i,col[0]);
                setText('metricValue'+i,Number(col[1]||0).toLocaleString('en-IN'));
            });
            var rows = (data.recent || []).map(function(r) {
                return '<tr><td>'+h(r.created_at)+'</td><td>'+h(r.user_name)+'</td><td>'+h(r.menu_name)+'</td><td>'+h(r.action_name)+'</td></tr>';
            });
            document.getElementById('recentActivityBody').innerHTML = rows.join('') ||
                '<tr><td colspan="4" class="text-center text-secondary">No activity recorded yet.</td></tr>';
            if (window.lucide) window.lucide.createIcons();
        } catch (error) {
            document.getElementById('recentActivityBody').innerHTML =
                '<tr><td colspan="4" class="text-center text-secondary">Unable to load activity.</td></tr>';
            App.showError(error,'Unable to load dashboard.');
        }
    }
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded',load,{once:true});
    else load();
}());
</script>
</body>
</html>
