<?php
/** Fuel Station ERP | Settings > Work Shift Configuration */
declare(strict_types=1);
require_once __DIR__ . '/include/web-config.php';
$pageTitle = 'Work Shift Configuration';
?>
<!doctype html><html lang="en"><head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title><?= web_h($pageTitle) ?> · <?= web_h(app_name()) ?></title>
<?php render_frontend_config_script(); ?>
<script src="assets/js/runtime.js"></script>
<link rel="stylesheet" href="assets/css/style.css">
<script src="https://unpkg.com/lucide@0.468.0/dist/umd/lucide.min.js" defer></script>
</head><body>
<div class="app-shell">
<?php require __DIR__ . '/include/sidebar.php'; ?>
<main class="main-stage">
<?php require __DIR__ . '/include/topbar.php'; ?>
<section class="page-content">
<script src="assets/js/toaster.js"></script>
<script src="assets/js/app.js"></script>
<script src="assets/js/theme.js"></script>
<script src="assets/js/layout.js"></script>
<script src="assets/js/global-select.js"></script>
<div class="page-head">
 <div><h1>Work Shift Configuration</h1><p>Settings / Work Shift Configuration</p></div>
 <div class="buttons d-flex flex-wrap gap-2 justify-content-end align-items-center">
  <button type="button" class="btn btn-primary" id="wsAdd" disabled title="Loading permissions"><i data-lucide="plus-circle"></i> Add Work Shift</button>
  <button type="button" class="btn btn-outline-secondary" id="wsRefresh"><i data-lucide="refresh-cw"></i> Refresh</button>
 </div>
</div>
<div class="row row-cols-2 row-cols-md-4 g-3 mb-3">
 <div class="col"><div class="card kpi-card h-100"><div class="card-body d-flex align-items-center gap-3"><span class="kpi-icon blue"><i data-lucide="calendar-clock"></i></span><div><div class="kpi-label">Total Shifts</div><div class="kpi-value" id="wsTotal">0</div></div></div></div></div>
 <div class="col"><div class="card kpi-card h-100"><div class="card-body d-flex align-items-center gap-3"><span class="kpi-icon green"><i data-lucide="check-circle"></i></span><div><div class="kpi-label">Active Shifts</div><div class="kpi-value" id="wsActive">0</div></div></div></div></div>
 <div class="col"><div class="card kpi-card h-100"><div class="card-body d-flex align-items-center gap-3"><span class="kpi-icon orange"><i data-lucide="moon"></i></span><div><div class="kpi-label">Overnight Shifts</div><div class="kpi-value" id="wsOvernight">0</div></div></div></div></div>
 <div class="col"><div class="card kpi-card h-100"><div class="card-body d-flex align-items-center gap-3"><span class="kpi-icon teal"><i data-lucide="users-round"></i></span><div><div class="kpi-label">Employees On Duty</div><div class="kpi-value" id="wsOnDuty">0</div></div></div></div></div>
</div>
<div class="card mb-3">
 <div class="card-header d-flex flex-wrap gap-2 align-items-center justify-content-between">
  <div><h2>Configured Work Shifts</h2><p>Set recurring employee shift hours for this branch. Active shifts appear in Cashiers On Duty.</p></div>
  <button type="button" class="btn btn-outline-secondary" id="wsInactiveButton"><i data-lucide="archive"></i> Inactive (<span id="wsInactiveCount">0</span>)</button>
 </div>
 <div class="card-body">
  <div class="alert alert-warning" id="wsMessage" role="alert" hidden></div>
  <div class="table-responsive">
   <table class="table table-hover align-middle mb-0">
    <thead class="table-light"><tr><th>#</th><th>Shift Name</th><th>Start Time</th><th>End Time</th><th>Duration</th><th>On Duty</th><th>Actions</th></tr></thead>
    <tbody id="wsRows"><tr><td colspan="7" class="text-center muted py-4">Loading Work Shifts...</td></tr></tbody>
   </table>
  </div>
  <p class="small muted mt-3 mb-0">Shifts crossing midnight are detected automatically. Once a shift is used for duty, preserve its history by creating a replacement shift for schedule changes.</p>
 </div>
</div>
<?php require __DIR__ . '/model/work-shifts-modals.php'; ?>
<!-- Work Shift page logic is maintained inline; no separate JS asset is required. -->
<script>
/** Fuel Station ERP | Work Shift Configuration. Reuses existing Bootstrap, App.api and theme. */
(function () {
  'use strict';
  const el = id => document.getElementById(id);
  const state = {shifts: [], summary: {}, actions: [], busy: false, pending: null};
  const can = action => state.actions.includes(action);
  const active = () => state.shifts.filter(s => s.status === 1);
  const inactive = () => state.shifts.filter(s => s.status === 0);
  const node = (tag, classes = '', content) => {
    const result = document.createElement(tag);
    if (classes) result.className = classes;
    if (content !== undefined) result.textContent = String(content);
    return result;
  };
  const icon = name => {const result = node('i'); result.dataset.lucide = name; return result;};
  const icons = () => {if (window.lucide?.createIcons) window.lucide.createIcons();};
  const modal = id => window.bootstrap.Modal.getOrCreateInstance(el(id), {backdrop: 'static'});
  const note = message => {el('wsMessage').textContent = message || ''; el('wsMessage').hidden = !message;};
  const toast = (message, type = 'success') => {
    if (typeof window.showToast === 'function') window.showToast(message, {type, duration: 3});
    else if (type === 'danger') note(message);
  };
  const error = e => {note(e?.message || 'Unable to process Work Shift.'); toast(e?.message || 'Unable to process Work Shift.', 'danger');};
  const clock = time => {
    if (!/^\d{2}:\d{2}$/.test(time)) return String(time || '');
    const [h, m] = time.split(':').map(Number);
    return String((h % 12) || 12).padStart(2, '0') + ':' + String(m).padStart(2, '0') + (h >= 12 ? ' PM' : ' AM');
  };
  const duration = minutes => {
    const h = Math.floor(minutes / 60), m = minutes % 60;
    return (h ? h + ' hr' + (h === 1 ? '' : 's') : '') + (m ? (h ? ' ' : '') + m + ' min' : '');
  };
  function actionButton(label, name, classes, handler, disabled) {
    const b = node('button', classes);
    b.type = 'button';
    b.disabled = Boolean(disabled);
    b.append(icon(name), document.createTextNode(' ' + label));
    b.addEventListener('click', handler);
    return b;
  }
  function buttons() {
    el('wsAdd').disabled = state.busy || !can(2);
    el('wsSave').disabled = state.busy;
    el('wsRefresh').disabled = state.busy;
    el('wsInactiveButton').disabled = state.busy;
    el('wsConfirmYes').disabled = state.busy;
    el('wsAdd').title = can(2) ? 'Create Work Shift' : 'Create permission required';
    document.querySelectorAll('.ws-action').forEach(b => b.disabled = state.busy || !can(Number(b.dataset.required)) || b.dataset.blocked === '1');
  }
  function render() {
    const summary = state.summary;
    el('wsTotal').textContent = summary.total ?? 0;
    el('wsActive').textContent = summary.active ?? 0;
    el('wsOvernight').textContent = summary.overnight ?? 0;
    el('wsOnDuty').textContent = summary.on_duty ?? 0;
    el('wsInactiveCount').textContent = summary.inactive ?? 0;
    const tbody = el('wsRows'); tbody.replaceChildren();
    if (!active().length) {
      const tr = node('tr'), td = node('td', 'text-center muted py-4',
        state.shifts.length ? 'No active shifts. Restore one from Inactive.' : 'No shifts configured. Select Add Work Shift to begin.');
      td.colSpan = 7; tr.append(td); tbody.append(tr);
    }
    active().forEach((shift, index) => {
      const tr = node('tr');
      const name = node('td', 'fw-semibold', shift.name);
      if (shift.overnight) name.append(node('div', 'small muted', 'Overnight shift'));
      const action = node('td');
      const bar = node('div', 'd-flex flex-wrap gap-2');
      const edit = actionButton('Edit', 'square-pen', 'btn btn-sm btn-outline-primary ws-action', () => openEdit(shift), state.busy || !can(3));
      edit.dataset.required = '3';
      const disable = actionButton('Deactivate', 'archive', 'btn btn-sm btn-outline-warning ws-action', () => confirmAction(shift, 'deactivate'), state.busy || !can(4) || shift.active_count > 0);
      disable.dataset.required = '4'; disable.dataset.blocked = shift.active_count > 0 ? '1' : '0';
      if (shift.active_count > 0) disable.title = 'Close active duty assignments before deactivating.';
      bar.append(edit, disable);
      if (!shift.history_count) {
        const del = actionButton('Delete', 'trash-2', 'btn btn-sm btn-outline-danger ws-action', () => confirmAction(shift, 'delete'), state.busy || !can(4));
        del.dataset.required = '4'; bar.append(del);
      }
      action.append(bar);
      [node('td', '', index + 1), name, node('td', '', clock(shift.start_time)), node('td', '', clock(shift.end_time)),
       node('td', '', duration(shift.duration_minutes) + (shift.overnight ? ' (+1 day)' : '')),
       node('td', '', shift.active_count), action].forEach(td => tr.append(td));
      tbody.append(tr);
    });
    if (state.actions.length && !can(2) && !can(3) && !can(4)) note('View-only permission. Request Create, Update or Delete in Roles & Permissions.');
    else note('');
    buttons(); icons();
  }
  function renderInactive() {
    const tbody = el('wsInactiveRows'); tbody.replaceChildren();
    if (!inactive().length) {
      const tr = node('tr'), td = node('td', 'text-center muted py-4', 'No inactive Work Shifts.');
      td.colSpan = 4; tr.append(td); tbody.append(tr);
    }
    inactive().forEach(shift => {
      const tr = node('tr');
      const ops = node('td'), bar = node('div', 'd-flex flex-wrap gap-2');
      const restore = actionButton('Restore', 'rotate-ccw', 'btn btn-sm btn-outline-success ws-action', () => confirmAction(shift, 'restore'), state.busy || !can(3));
      restore.dataset.required = '3'; bar.append(restore);
      if (!shift.history_count) {
        const del = actionButton('Delete', 'trash-2', 'btn btn-sm btn-outline-danger ws-action', () => confirmAction(shift, 'delete'), state.busy || !can(4));
        del.dataset.required = '4'; bar.append(del);
      }
      ops.append(bar);
      tr.append(node('td', 'fw-semibold', shift.name),
        node('td', '', clock(shift.start_time) + ' – ' + clock(shift.end_time)),
        node('td', '', shift.history_count), ops);
      tbody.append(tr);
    });
    buttons(); icons();
  }
  function busy(value) {state.busy = Boolean(value); buttons();}
  async function load() {
    busy(true);
    try {
      const response = await App.api('api/work-shifts.php');
      state.shifts = Array.isArray(response.data?.shifts) ? response.data.shifts : [];
      state.summary = response.data?.summary || {};
      state.actions = (response.data?.allowed_actions || []).map(Number);
      render(); renderInactive();
    } catch (e) {state.shifts = []; state.summary = {}; state.actions = []; render(); renderInactive(); error(e);}
    finally {busy(false);}
  }
  async function save(operation, payload = {}) {
    busy(true);
    try {
      const response = await App.api('api/work-shifts.php', {method: 'POST', body: {operation, ...payload}});
      await load(); toast(response.message || 'Work Shift saved.'); return true;
    } catch (e) {error(e); return false;}
    finally {busy(false);}
  }
  function openAdd() {
    if (state.busy || !can(2)) return;
    el('wsForm').reset(); el('wsShiftId').value = '';
    el('wsFormTitle').textContent = 'Add Work Shift';
    el('wsTimeInfo').textContent = 'Shifts ending after midnight are supported automatically.';
    modal('wsFormModal').show(); icons();
  }
  function openEdit(shift) {
    if (state.busy || !can(3)) return;
    el('wsForm').reset(); el('wsShiftId').value = String(shift.id);
    el('wsName').value = shift.name;
    el('wsStart').value = shift.start_time; el('wsEnd').value = shift.end_time;
    el('wsFormTitle').textContent = 'Edit Work Shift';
    el('wsTimeInfo').textContent = shift.history_count
      ? 'This shift has duty history. To preserve it, you cannot change its name or timings. Add a new shift for a revised schedule.'
      : 'Changes are saved to this branch only. Overnight shifts are supported.';
    modal('wsFormModal').show(); icons();
  }
  function confirmAction(shift, operation) {
    if (state.busy) return;
    const required = operation === 'restore' ? 3 : 4;
    if (!can(required)) return;
    if (operation === 'deactivate' && shift.active_count) {toast('End active employee duties first.', 'danger'); return;}
    state.pending = {id: shift.id, operation};
    const texts = {
      deactivate: `Deactivate "${shift.name}"? It will disappear from new duty assignments. Existing history remains available.`,
      restore: `Restore "${shift.name}" as an active Work Shift?`,
      delete: `Permanently delete unused shift "${shift.name}"? This action cannot be undone.`,
    };
    el('wsConfirmText').textContent = texts[operation];
    el('wsConfirmYes').className = 'btn ' + (operation === 'restore' ? 'btn-success' : 'btn-danger');
    el('wsConfirmYes').textContent = operation === 'restore' ? 'Restore' : operation === 'delete' ? 'Delete' : 'Deactivate';
    modal('wsConfirmModal').show();
  }
  document.addEventListener('DOMContentLoaded', () => {
    if (!window.App || !window.bootstrap?.Modal) {
      note('Unable to initialize the common ERP scripts or Bootstrap.'); return;
    }
    el('wsAdd').addEventListener('click', openAdd);
    el('wsRefresh').addEventListener('click', load);
    el('wsInactiveButton').addEventListener('click', () => {renderInactive(); modal('wsInactiveModal').show();});
    el('wsForm').addEventListener('submit', async e => {
      e.preventDefault();
      if (state.busy) return;
      const id = Number(el('wsShiftId').value || 0), operation = id ? 'update' : 'create';
      if (!can(id ? 3 : 2)) return;
      const name = el('wsName').value.trim(), start = el('wsStart').value, end = el('wsEnd').value;
      if (!name || !start || !end) {toast('Complete all required fields.', 'danger'); return;}
      if (start === end) {toast('Start and End Time cannot be the same.', 'danger'); return;}
      const result = await save(operation, {id: id || undefined, shift_name: name, start_time: start, end_time: end});
      if (result) modal('wsFormModal').hide();
    });
    el('wsConfirmYes').addEventListener('click', async () => {
      if (!state.pending || state.busy) return;
      const {id, operation} = state.pending;
      const ok = await save(operation, {id});
      if (ok) {state.pending = null; modal('wsConfirmModal').hide();}
    });
    load(); icons();
  });
})();
</script>
</section>
<?php require __DIR__ . '/include/footer.php'; ?>
</main></div></body></html>
