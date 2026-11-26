<?php
/** Fuel Station ERP | Settings > Office Expenses (expense type master only). */
declare(strict_types=1);
require_once __DIR__ . '/include/web-config.php';
$pageTitle = 'Office Expenses';
?>
<!doctype html>
<html lang="en"><head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title><?= web_h($pageTitle) ?> · <?= web_h(app_name()) ?></title>
<?php render_frontend_config_script(); ?>
<script src="assets/js/runtime.js"></script>
<link rel="stylesheet" href="assets/css/style.css">
<script src="https://unpkg.com/lucide@0.468.0/dist/umd/lucide.min.js" defer></script>
</head><body><div class="app-shell">
<?php require __DIR__ . '/include/sidebar.php'; ?>
<main class="main-stage">
<?php require __DIR__ . '/include/topbar.php'; ?>
<section class="page-content">
<script src="assets/js/toaster.js"></script>
<script src="assets/js/app.js"></script>
<script src="assets/js/theme.js"></script>
<script src="assets/js/layout.js"></script>
<div class="page-head">
  <div><h1>Office Expenses</h1><p>Settings / Office Expenses</p></div>
  <div class="buttons d-flex flex-wrap gap-2">
    <button type="button" class="btn btn-outline-secondary" id="boeRefresh"><i data-lucide="refresh-cw"></i> Refresh</button>
  </div>
</div>
<div class="card mb-3">
  <div class="card-header"><h2><i data-lucide="plus-circle"></i> Add New Office Expense</h2><p>Manage names used when recording office expenses. No payment or expense amount is posted from this page.</p></div>
  <div class="card-body">
    <form id="boeAddForm" autocomplete="off">
      <label for="boeAddName" class="form-label fw-semibold">Enter Name <span class="text-danger">*</span></label>
      <input type="text" id="boeAddName" class="form-control" maxlength="120" placeholder="Enter office expense name" required disabled>
      <div class="d-flex justify-content-center mt-3">
        <button type="submit" class="btn btn-primary" id="boeAddSubmit" disabled><i data-lucide="save"></i> Submit</button>
      </div>
    </form>
  </div>
</div>
<div class="card mb-3">
  <div class="card-header d-flex flex-wrap align-items-center justify-content-between gap-2">
    <div><h2><i data-lucide="list-checks"></i> Available Expenses</h2><p>Saved expense types for the current branch.</p></div>
    <span class="badge bg-secondary" id="boeTotal">0 expense types</span>
  </div>
  <div class="card-body">
    <div id="boeMessage" class="alert alert-danger" role="alert" hidden></div>
    <div class="table-responsive">
      <table class="table table-hover align-middle mb-0">
        <thead class="table-light"><tr><th scope="col">SL No</th><th scope="col">Expense Type</th><th scope="col">Actions</th></tr></thead>
        <tbody id="boeRows"><tr><td colspan="3" class="text-center muted py-4">Loading expense types...</td></tr></tbody>
      </table>
    </div>
    <div class="d-flex flex-wrap justify-content-center gap-3 mt-4">
      <a class="btn btn-outline-secondary" href="module-dashboard.php" data-settings-back="1"><i data-lucide="arrow-left"></i> Previous</a>
      <a class="btn btn-primary" href="module-dashboard.php" data-settings-back="1"><i data-lucide="check-circle"></i> Completed</a>
    </div>
  </div>
</div>
</section>
<?php require __DIR__ . '/include/footer.php'; ?>
</main></div>
<?php require __DIR__ . '/model/office-expenses-modals.php'; ?>
<script src="assets/js/appearance.js"></script>
<script>
(function () {
 'use strict';
 const $ = id => document.getElementById(id);
 const S = {items: [], actions: [], revision: 0, busy: false, target: null};
 const can = action => S.actions.includes(action);
 const icons = () => window.lucide?.createIcons?.();
 const toast = (text, type = 'success') => {
   if (typeof window.showToast === 'function') window.showToast(text, {type, duration: 3});
 };
 const alertText = text => { $('boeMessage').textContent = text || ''; $('boeMessage').hidden = !text; };
 const modal = id => {
   const node = $(id);
   if (!node || !window.bootstrap?.Modal) {
     throw new Error('Unable to open Office Expense editor. Please refresh the page and check that Bootstrap loaded.');
   }
   return window.bootstrap.Modal.getOrCreateInstance(node);
 };
 const editError = text => {
   const node = $('boeEditError');
   if (node) { node.textContent = text || ''; node.hidden = !text; }
 };
 const deleteError = text => {
   const node = $('boeDeleteError');
   if (node) { node.textContent = text || ''; node.hidden = !text; }
 };
 function controls() {
   $('boeAddName').disabled = S.busy || !can(2);
   $('boeAddSubmit').disabled = S.busy || !can(2);
   $('boeRefresh').disabled = S.busy;
   $('boeEditSave').disabled = S.busy || !can(3);
   $('boeDeleteConfirm').disabled = S.busy || !can(4);
   // The row buttons are created during load() while S.busy is true.
   // Re-apply permissions after load finishes, otherwise Edit/Delete stay disabled.
   document.querySelectorAll('#boeRows button[data-boe-action="update"]').forEach(button => {
     button.disabled = S.busy || !can(3);
   });
   document.querySelectorAll('#boeRows button[data-boe-action="delete"]').forEach(button => {
     button.disabled = S.busy || !can(4);
   });
 }
 function element(tag, text, cls = '') {
   const e = document.createElement(tag);
   if (text !== undefined) e.textContent = String(text);
   if (cls) e.className = cls;
   return e;
 }
 function paint() {
   const tbody = $('boeRows'); tbody.replaceChildren();
   $('boeTotal').textContent = S.items.length + ' expense type' + (S.items.length === 1 ? '' : 's');
   if (!S.items.length) {
     const tr = element('tr'), td = element('td', 'No office expense types configured yet.', 'text-center muted py-4');
     td.colSpan = 3; tr.append(td); tbody.append(tr);
   }
   S.items.forEach((item, index) => {
     const tr = element('tr');
     const num = element('td', index + 1);
     const name = element('td', item.name);
     const acts = element('td');
     const group = element('div', undefined, 'd-flex flex-wrap gap-2');
     const edit = element('button', undefined, 'btn btn-outline-primary btn-sm');
     edit.type = 'button'; edit.dataset.boeAction = 'update'; edit.disabled = S.busy || !can(3);
     edit.title = 'Edit ' + item.name; edit.setAttribute('aria-label', edit.title);
     const ei = element('i'); ei.dataset.lucide = 'square-pen'; edit.append(ei);
     edit.addEventListener('click', () => {
       if (!can(3)) { toast('Update permission is required to edit Office Expenses.', 'warning'); return; }
       if (S.busy) return;
       editError('');
       S.target = Number(item.id);
       $('boeEditName').value = item.name;
       try { modal('boeEditModal').show(); }
       catch (error) { const msg = error.message || 'Unable to open Edit Office Expense.'; alertText(msg); toast(msg, 'danger'); }
     });
     const del = element('button', undefined, 'btn btn-outline-danger btn-sm');
     del.type = 'button'; del.dataset.boeAction = 'delete'; del.disabled = S.busy || !can(4);
     del.title = 'Delete ' + item.name; del.setAttribute('aria-label', del.title);
     const di = element('i'); di.dataset.lucide = 'trash-2'; del.append(di);
     del.addEventListener('click', () => {
       S.target = Number(item.id); deleteError('');
       $('boeDeleteMessage').textContent = 'Delete the expense type “' + item.name + '”?';
       try { modal('boeDeleteModal').show(); }
       catch (error) { const msg = error.message || 'Unable to open Delete Office Expense.'; alertText(msg); toast(msg, 'danger'); }
     });
     group.append(edit, del); acts.append(group); tr.append(num, name, acts); tbody.append(tr);
   });
   controls(); icons();
 }
 async function load() {
   S.busy = true; controls(); alertText('');
   try {
     const response = await App.api('api/office-expenses.php');
     const data = response.data || {};
     S.items = Array.isArray(data.items) ? data.items : [];
     S.revision = Number(data.revision ?? 0);
     S.actions = Array.isArray(data.allowed_actions) ? data.allowed_actions.map(Number) : [];
     paint();
     if (!can(2) && !can(3) && !can(4)) alertText('Your role has View-only permission. Enable Create, Update or Delete under Roles & Permissions to manage Office Expenses.');
   } catch (err) {
     S.items = []; S.actions = []; paint();
     alertText(err?.message || 'Unable to load Office Expenses.');
   } finally { S.busy = false; controls(); }
 }
 async function save(operation, values) {
   if (S.busy) return false;
   S.busy = true; controls(); alertText('');
   try {
     const result = await App.api('api/office-expenses.php', {
       method: 'POST', body: {operation, revision: S.revision, ...values}
     });
     toast(result.message || 'Office Expenses updated.');
     await load();
     return true;
   } catch (err) {
     const message = err?.message || 'Could not save Office Expenses.';
     alertText(message);
     if (operation === 'update') editError(message);
     if (operation === 'delete') deleteError(message);
     toast(message, 'danger');
     return false;
   } finally { S.busy = false; controls(); }
 }
 // Settings is a parent module; use the same encrypted URL returned by the sidebar.
 document.addEventListener('fuel:sidebar-loaded', event => {
   function find(nodes) {
     for (const node of nodes || []) {
       if (node.menu_path === 'settings.php') return node;
       const child = find(node.children || []);
       if (child) return child;
     }
     return null;
   }
   const settings = find(event.detail?.menus);
   const url = String(settings?.module_url || '');
   if (/^module-dashboard\.php\?section=[A-Za-z0-9_-]{16,512}$/.test(url)) {
     document.querySelectorAll('[data-settings-back]').forEach(a => a.href = url);
   }
 });
 document.addEventListener('DOMContentLoaded', () => {
   $('boeAddForm').addEventListener('submit', async event => {
     event.preventDefault(); if (!can(2)) return;
     const name = $('boeAddName').value.trim(); if (!name) return;
     const ok = await save('create', {name});
     if (ok) $('boeAddName').value = '';
   });
   $('boeEditForm').addEventListener('submit', async event => {
     event.preventDefault();
     if (!can(3) || S.target === null) { editError('Your role does not have Update permission.'); return; }
     const name = $('boeEditName').value.trim();
     if (!name) { editError('Enter an expense type name.'); return; }
     editError('');
     const id = S.target;
     const ok = await save('update', {id, name});
     if (ok) { modal('boeEditModal').hide(); S.target = null; }
   });
   $('boeDeleteConfirm').addEventListener('click', async () => {
     if (!can(4) || S.target === null) return;
     const ok = await save('delete', {id: S.target});
     if (ok) { modal('boeDeleteModal').hide(); S.target = null; }
   });
   $('boeRefresh').addEventListener('click', load);
   $('boeEditModal')?.addEventListener('shown.bs.modal', () => {
     $('boeEditName').focus();
     $('boeEditName').select();
   });
   $('boeEditModal')?.addEventListener('hidden.bs.modal', () => { editError(''); S.target = null; });
   $('boeDeleteModal')?.addEventListener('hidden.bs.modal', () => { deleteError(''); S.target = null; });
   load();
 });
})();
</script>
</body></html>
