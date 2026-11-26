<?php
/** Fuel Station ERP | Settings > Gun Settings > Gun Names Printout.
 * Reuses existing gun data and Gun Order setting; no schema or CSS changes.
 */
declare(strict_types=1);
require_once __DIR__ . '/include/web-config.php';
$pageTitle = 'Gun Names Printout';
?>
<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width,initial-scale=1">
  <title><?= web_h($pageTitle) ?> · <?= web_h(app_name()) ?></title>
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
          <h1>Gun Names Printout</h1>
          <p>Settings / Gun Settings / Gun Names Printout · Uses saved Gun Order</p>
        </div>
        <div class="buttons d-flex flex-wrap gap-2">
          <button class="btn btn-outline-secondary" type="button" id="gnpRefresh">
            <i data-lucide="refresh-cw"></i> Refresh
          </button>
          <button class="btn btn-primary" type="button" id="gnpPrint" disabled>
            <i data-lucide="printer"></i> Print Gun Names
          </button>
        </div>
      </div>
      <div class="alert alert-danger mb-3" id="gnpError" role="alert" hidden></div>
      <div class="row justify-content-center">
        <div class="col-12 col-lg-8 col-xl-7">
          <div id="gnpLabels" aria-live="polite">
            <div class="card mb-3"><div class="card-body text-center text-secondary">Loading guns...</div></div>
          </div>
          <div class="d-flex flex-wrap justify-content-between gap-2 mt-3">
            <a href="module-dashboard.php" data-gun-settings-back="1" class="btn btn-outline-secondary">
              <i data-lucide="arrow-left"></i> Gun Settings
            </a>
            <span class="text-secondary small align-self-center" id="gnpCount"></span>
          </div>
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
  // Use the same encrypted virtual parent menu URL as the other Gun Settings pages.
  document.addEventListener('fuel:sidebar-loaded', function (event) {
    function findMenu(nodes) {
      for (const node of nodes || []) {
        if (node.menu_path === 'gun-settings' || node.menu_path === 'gun-settings.php') return node;
        const child = findMenu(node.children || []);
        if (child) return child;
      }
      return null;
    }
    const item = findMenu(event.detail && event.detail.menus);
    const url = item && String(item.module_url || '');
    if (/^module-dashboard\.php\?section=[A-Za-z0-9_-]{16,512}$/.test(url)) {
      document.querySelectorAll('[data-gun-settings-back]').forEach(a => a.href = url);
    }
  });
})();
(function () {
  'use strict';
  const $ = id => document.getElementById(id);
  const state = { guns: [], canPrint: false, loading: false };
  const refreshIcons = () => window.lucide?.createIcons?.();
  function showError(message) {
    const box = $('gnpError');
    box.textContent = message || '';
    box.hidden = !message;
  }
  function setLoading(value) {
    state.loading = value;
    $('gnpRefresh').disabled = value;
    $('gnpPrint').disabled = value || !state.canPrint || state.guns.length === 0;
  }
  function render() {
    const target = $('gnpLabels');
    target.replaceChildren();
    if (!state.guns.length) {
      const empty = document.createElement('div');
      empty.className = 'card mb-3';
      const body = document.createElement('div');
      body.className = 'card-body text-center text-secondary';
      body.textContent = 'No active guns found. Configure guns in Bunk Master Setup first.';
      empty.append(body);
      target.append(empty);
    }
    for (const gun of state.guns) {
      const item = document.createElement('div');
      item.className = 'card mb-3';
      const body = document.createElement('div');
      body.className = 'card-body text-center py-3';
      const heading = document.createElement('div');
      heading.className = 'fs-1 fw-normal';
      heading.textContent = gun.name + ' - ' + gun.fuel_name;
      body.append(heading);
      item.append(body);
      target.append(item);
    }
    $('gnpCount').textContent = state.guns.length + ' active gun' + (state.guns.length === 1 ? '' : 's');
    setLoading(state.loading);
  }
  async function load() {
    setLoading(true);
    showError('');
    try {
      const result = await App.api('api/gun-settings.php?view=printout');
      const data = result.data || {};
      state.guns = Array.isArray(data.guns) ? data.guns : [];
      state.canPrint = data.can_print === true && (data.allowed_actions || []).map(Number).includes(9);
      render();
      if (!state.canPrint) showError('View-only access. Enable Print permission for Gun Names Printout.');
    } catch (error) {
      state.guns = [];
      state.canPrint = false;
      render();
      showError(error?.message || 'Unable to load gun names.');
    } finally {
      setLoading(false);
    }
  }
  function escapeHtml(value) {
    return String(value).replace(/[&<>"']/g, char => ({'&':'&amp;', '<':'&lt;', '>':'&gt;', '"':'&quot;', "'":'&#39;'}[char]));
  }
  function printGuns() {
    if (state.loading || !state.canPrint || !state.guns.length) return;
    // Only the print document has print-specific styling. ERP style.css stays unchanged.
    document.querySelectorAll('iframe[data-gun-print="1"]').forEach(frame => frame.remove());
    const rows = state.guns.map(g => '<div class="gun-label">' + escapeHtml(g.name + ' - ' + g.fuel_name) + '</div>').join('');
    const doc = '<!doctype html><html lang="en"><head><meta charset="utf-8"><title>Gun Names Printout</title>' +
      '<style>@page{size:A4 portrait;margin:18mm 18mm;}html,body{margin:0;padding:0;background:#fff;color:#000;font-family:Arial,Helvetica,sans-serif;}' +
      '.gun-label{text-align:center;font-size:19pt;font-weight:400;line-height:23mm;min-height:23mm;break-inside:avoid;page-break-inside:avoid;}' +
      '</style></head><body>' + rows + '</body></html>';
    const iframe = document.createElement('iframe');
    iframe.dataset.gunPrint = '1';
    iframe.title = 'Gun names print document';
    iframe.setAttribute('aria-hidden', 'true');
    iframe.style.cssText = 'position:fixed;left:-10000px;top:0;width:1px;height:1px;border:0;';
    iframe.addEventListener('load', () => {
      try {
        const view = iframe.contentWindow;
        if (!view) throw Error('Print document unavailable.');
        view.addEventListener('afterprint', () => iframe.remove(), {once:true});
        view.focus();
        view.print();
      } catch (error) {
        iframe.remove();
        showError(error?.message || 'Printing failed.');
      }
    }, {once:true});
    iframe.srcdoc = doc;
    document.body.append(iframe);
  }
  document.addEventListener('DOMContentLoaded', () => {
    $('gnpRefresh').addEventListener('click', load);
    $('gnpPrint').addEventListener('click', printGuns);
    if (!window.App) {
      showError('Application scripts are unavailable.');
      return;
    }
    load();
    refreshIcons();
  });
})();
</script>
</body>
</html>
