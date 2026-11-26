<?php

/** Settings > Bunk Master Setup > Fuel Types | existing Fuel Station ERP layout. */

declare(strict_types=1);
require_once __DIR__ . '/include/web-config.php';
$pageTitle = 'Bunk Fuel Types';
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
        <script src="assets/js/global-select.js"></script>

        <div class="page-head">
          <div>
            <h1>Fuel Types</h1>
            <p>Settings / Bunk Master Setup / Fuel Types</p>
          </div>
          <div class="buttons d-flex flex-wrap align-items-center justify-content-end gap-2">
            <button class="btn btn-primary" type="button" id="bftAddButton" disabled title="Checking permissions">
              <i data-lucide="plus-circle"></i> Add New Fuel
            </button>
            <button class="btn btn-outline-secondary" type="button" id="bftRefresh" aria-label="Refresh selected fuels">
              <i data-lucide="refresh-cw"></i> Refresh
            </button>
          </div>
        </div>

        <!-- Shared ERP KPI components; values derive from the API response. -->
        <div class="row row-cols-2 row-cols-md-4 g-3 mb-3">
          <div class="col">
            <div class="card kpi-card h-100">
              <div class="card-body d-flex align-items-center gap-3">
                <span class="kpi-icon teal"><i data-lucide="fuel"></i></span>
                <div>
                  <div class="kpi-label">Selected Fuels</div>
                  <div class="kpi-value" id="bftSelectedCount">0</div>
                </div>
              </div>
            </div>
          </div>
          <div class="col">
            <div class="card kpi-card h-100">
              <div class="card-body d-flex align-items-center gap-3">
                <span class="kpi-icon green"><i data-lucide="check-circle"></i></span>
                <div>
                  <div class="kpi-label">Active Fuels</div>
                  <div class="kpi-value" id="bftActiveCount">0</div>
                </div>
              </div>
            </div>
          </div>
          <div class="col">
            <div class="card kpi-card h-100">
              <div class="card-body d-flex align-items-center gap-3">
                <span class="kpi-icon blue"><i data-lucide="list-plus"></i></span>
                <div>
                  <div class="kpi-label">Not Selected</div>
                  <div class="kpi-value" id="bftUnselectedCount">0</div>
                </div>
              </div>
            </div>
          </div>
          <div class="col">
            <div class="card kpi-card h-100">
              <div class="card-body d-flex align-items-center gap-3">
                <span class="kpi-icon orange"><i data-lucide="circle-off"></i></span>
                <div>
                  <div class="kpi-label">Inactive Fuels</div>
                  <div class="kpi-value" id="bftInactiveCount">0</div>
                </div>
              </div>
            </div>
          </div>
        </div>

        <div class="card mb-3">
          <div class="card-header d-flex align-items-center justify-content-between gap-2 flex-wrap">
            <div>
              <h2>Selected Fuel Types</h2>
              <p>Fuel types currently enabled for this bunk.</p>
            </div>
            <button class="btn btn-outline-primary" id="bftEditSelection" type="button" disabled title="Checking permissions">
              <i data-lucide="square-pen"></i> Edit Fuel
            </button>
          </div>
          <div class="card-body">
            <div class="alert alert-warning" id="bftMessage" role="alert" hidden></div>
            <div id="bftSelectedGrid" class="row row-cols-2 row-cols-md-4 g-3" aria-live="polite">
              <div class="col-12">
                <div class="text-center muted py-5">Loading fuel types...</div>
              </div>
            </div>
            <div class="d-flex justify-content-end align-items-center flex-wrap gap-2 mt-4">
              <a class="btn btn-outline-secondary" href="module-dashboard.php" id="bftBackButton"><i data-lucide="arrow-left"></i> Bunk Master Setup</a>
              <button class="btn btn-primary" type="button" id="bftContinue"><i data-lucide="check-circle"></i> Continue</button>
            </div>
          </div>
        </div>
        <?php require __DIR__ . '/model/bunk-fuel-types-modals.php'; ?>

        <script>
          (function() {
            'use strict';
            const e = id => document.getElementById(id);
            const state = {
              catalog: [],
              actions: [],
              draft: new Set(),
              busy: false,
              bunkUrl: 'module-dashboard.php'
            };
            const can = a => state.actions.includes(Number(a));
            const key = v => String(v || '').trim().toLocaleLowerCase();
            const safe = v => String(v ?? '');

            function iconify() {
              if (window.lucide) window.lucide.createIcons();
            }

            function notice(message) {
              const box = e('bftMessage');
              box.textContent = message || '';
              box.hidden = !message;
            }

            function toast(message, type = 'success') {
              if (window.showToast) window.showToast(message, {
                type: type,
                duration: 3
              });
              else if (type === 'danger') notice(message);
            }

            function error(err) {
              if (err && err.silent) return;
              const msg = err && err.message ? err.message : 'Unable to complete the request.';
              notice(msg);
              toast(msg, 'danger');
            }

            function lock(enabled) {
              state.busy = Boolean(enabled);
              syncActions();
            }

            function syncActions() {
              e('bftAddButton').disabled = state.busy || !can(3);
              e('bftEditSelection').disabled = state.busy || !can(3) || !state.catalog.some(x => x.selected);
              e('bftSaveSelection').disabled = state.busy || !can(3);
              e('bftSaveDetails').disabled = state.busy || !can(3);
              e('bftCreateCustom').disabled = state.busy || !can(2);
              e('bftCreate').disabled = state.busy || !can(2);
              e('bftRefresh').disabled = state.busy;
              e('bftContinue').disabled = state.busy;
              e('bftSelectedGrid').querySelectorAll('button').forEach(btn => btn.disabled = state.busy || !can(3));
              e('bftAddButton').title = can(3) ? 'Select additional fuels for this branch' : 'Update permission required';
              e('bftEditSelection').title = !can(3) ? 'Update permission required' : (!state.catalog.some(x => x.selected) ? 'Select a fuel first' : 'Edit display name and product code');
            }

            function newIcon(name) {
              const node = document.createElement('i');
              node.setAttribute('data-lucide', name);
              return node;
            }

            function createCard(item) {
              const col = document.createElement('div');
              col.className = 'col';
              const surface = document.createElement('div');
              surface.className = 'card h-100';
              const body = document.createElement('div');
              body.className = 'card-body d-flex align-items-center gap-2';
              const icon = document.createElement('span');
              icon.className = 'kpi-icon teal';
              icon.appendChild(newIcon('fuel'));
              const info = document.createElement('div');
              info.className = 'flex-grow-1 text-break';
              const title = document.createElement('strong');
              title.className = 'd-block';
              title.textContent = safe(item.display_name || item.name);
              const subtitle = document.createElement('small');
              subtitle.className = 'muted d-block';
              subtitle.textContent = (item.display_name && item.display_name !== item.name ? item.name + ' · ' : '') + (item.product_code ? 'Code: ' + item.product_code : 'Selected for this bunk');
              info.appendChild(title);
              info.appendChild(subtitle);
              const btn = document.createElement('button');
              btn.type = 'button';
              btn.className = 'btn btn-sm btn-outline-danger';
              btn.setAttribute('aria-label', 'Remove ' + safe(item.name) + ' from this branch');
              btn.title = 'Remove ' + safe(item.name) + ' from this bunk';
              btn.appendChild(newIcon('trash-2'));
              btn.disabled = state.busy || !can(3);
              btn.addEventListener('click', () => removeFuel(item.name));
              body.appendChild(icon);
              body.appendChild(info);
              body.appendChild(btn);
              surface.appendChild(body);
              col.appendChild(surface);
              return col;
            }

            function drawSelected() {
              const grid = e('bftSelectedGrid');
              grid.replaceChildren();
              const selected = state.catalog.filter(x => x.selected);
              const active = state.catalog.filter(x => Number(x.status) === 1);
              e('bftSelectedCount').textContent = String(selected.length);
              e('bftActiveCount').textContent = String(active.length);
              e('bftUnselectedCount').textContent = String(active.filter(x => !x.selected).length);
              e('bftInactiveCount').textContent = String(state.catalog.length - active.length);
              if (!selected.length) {
                const col = document.createElement('div');
                col.className = 'col-12';
                const blank = document.createElement('div');
                blank.className = 'text-center muted py-4';
                blank.textContent = can(3) ?
                  'No fuel types selected for this branch. Click Add New Fuel to begin.' :
                  'No fuel types selected. Your role currently has View-only access; request Update permission to select fuels.';
                col.appendChild(blank);
                grid.appendChild(col);
                return;
              }
              selected.forEach(item => grid.appendChild(createCard(item)));
              iconify();
            }

            function drawOptions() {
              const wrap = e('bftOptions'),
                query = key(e('bftSearch').value);
              wrap.replaceChildren();
              let count = 0;
              state.catalog.forEach((item, i) => {
                if (query && !key(item.name).includes(query)) return;
                count++;
                const line = document.createElement('label');
                line.className = 'd-flex align-items-center gap-2 border-bottom px-3 py-3 w-100';
                line.style.cursor = item.status ? 'pointer' : 'not-allowed';
                const checkbox = document.createElement('input');
                checkbox.type = 'checkbox';
                checkbox.className = 'form-check-input m-0';
                checkbox.checked = state.draft.has(key(item.name));
                checkbox.disabled = !item.status || (!item.custom && !can(2));
                checkbox.setAttribute('aria-label', 'Select ' + item.name);
                checkbox.addEventListener('change', () => {
                  if (checkbox.checked) state.draft.add(key(item.name));
                  else state.draft.delete(key(item.name));
                });
                const title = document.createElement('span');
                title.textContent = item.name;
                line.appendChild(checkbox);
                line.appendChild(title);
                if (!item.status || (!item.custom && !can(2))) {
                  const status = document.createElement('small');
                  status.className = 'text-danger ms-auto';
                  status.textContent = !item.status ? 'Inactive' : 'Create permission required';
                  line.appendChild(status);
                }
                wrap.appendChild(line);
              });
              if (!count) {
                const empty = document.createElement('div');
                empty.className = 'text-center muted p-3';
                empty.textContent = 'No matching fuels. Use Add New Fuel to create one.';
                wrap.appendChild(empty);
              }
            }

            function selectedNames() {
              return state.catalog.filter(item => state.draft.has(key(item.name))).map(item => item.name);
            }
            async function load() {
              notice('');
              lock(true);
              try {
                const result = await window.App.api('api/bunk-fuel-types.php');
                state.catalog = Array.isArray(result.data.catalog) ? result.data.catalog : [];
                state.actions = (result.data.allowed_actions || []).map(Number);
                drawSelected();
                syncActions();
                if (!can(2) || !can(3)) {
                  const missing = [!can(2) ? 'Create (2)' : null, !can(3) ? 'Update (3)' : null].filter(Boolean).join(' and ');
                  notice('This role has View access only for some Fuel Types actions. Ask an authorized administrator to enable ' + missing + ' under Roles & Permissions → Bunk Fuel Types.');
                }
              } catch (err) {
                state.actions = [];
                drawSelected();
                error(err);
              } finally {
                lock(false);
              }
            }

            function modal(id) {
              return window.bootstrap.Modal.getOrCreateInstance(e(id), {
                backdrop: 'static'
              });
            }

            function openSelect() {
              if (!can(3)) return;
              state.draft = new Set(state.catalog.filter(x => x.selected).map(x => key(x.name)));
              e('bftSearch').value = '';
              drawOptions();
              modal('bftSelectModal').show();
            }

            function drawDetails() {
              const body = e('bftDetailsRows');
              body.replaceChildren();
              state.catalog.filter(x => x.selected && Number(x.id) > 0).forEach((item, index) => {
                const tr = document.createElement('tr');
                tr.dataset.id = String(item.id);
                const serial = document.createElement('td');
                serial.textContent = String(index + 1);
                const fuelCell = document.createElement('td');
                const name = document.createElement('span');
                name.className = 'fw-semibold';
                name.textContent = item.name;
                fuelCell.appendChild(name);
                const displayCell = document.createElement('td');
                const display = document.createElement('input');
                display.type = 'text';
                display.className = 'form-control bft-display-name';
                display.maxLength = 80;
                display.value = item.display_name || '';
                display.placeholder = 'Display Name';
                display.setAttribute('aria-label', 'Display Name for ' + item.name);
                displayCell.appendChild(display);
                const codeCell = document.createElement('td');
                const code = document.createElement('input');
                code.type = 'text';
                code.className = 'form-control bft-product-code';
                code.maxLength = 40;
                code.value = item.product_code || '';
                code.placeholder = 'Product Code';
                code.setAttribute('aria-label', 'Product Code for ' + item.name);
                codeCell.appendChild(code);
                tr.append(serial, fuelCell, displayCell, codeCell);
                body.appendChild(tr);
              });
            }

            function openDetails() {
              if (!can(3) || state.busy) return;
              if (!state.catalog.some(x => x.selected)) {
                toast('Select at least one fuel first.', 'danger');
                return;
              }
              drawDetails();
              modal('bftDetailsModal').show();
            }
            async function removeFuel(name) {
              if (!can(3) || state.busy) return;
              if (!window.confirm('Remove ' + name + ' from the selected fuels for this branch? Existing company fuel records will be retained.')) return;
              lock(true);
              try {
                const r = await window.App.api('api/bunk-fuel-types.php', {
                  method: 'POST',
                  body: {
                    operation: 'remove',
                    name: name
                  }
                });
                toast(r.message);
                await load();
              } catch (err) {
                error(err);
              } finally {
                lock(false);
              }
            }

            function findBunkUrl(items) {
              for (const node of (items || [])) {
                if (node.menu_path === 'bunk-master-setup.php' && typeof node.module_url === 'string') return node.module_url;
                const nested = findBunkUrl(node.children || []);
                if (nested) return nested;
              }
              return '';
            }

            function setupBackUrl(items) {
              const url = findBunkUrl(items);
              if (/^module-dashboard\.php\?section=[A-Za-z0-9_-]{16,512}$/.test(url)) {
                state.bunkUrl = url;
                e('bftBackButton').href = url;
              }
            }
            document.addEventListener('fuel:sidebar-loaded', ev => setupBackUrl(ev.detail.menus || []));
            document.addEventListener('DOMContentLoaded', async () => {
              if (!window.App || !window.bootstrap || !window.bootstrap.Modal) {
                notice('The application or Bootstrap modal could not initialize. Check JS file loading.');
                return;
              }
              // The page and its modal template must be installed as a matching pair.
              // Validate before binding listeners or fetching data, so mixed versions fail clearly.
              const requiredModalIds = [
                'bftSelectModal', 'bftSelectForm', 'bftSearch', 'bftOptions', 'bftCreateCustom', 'bftSaveSelection',
                'bftAddModal', 'bftAddForm', 'bftNewName', 'bftNewCategory', 'bftCreate',
                'bftDetailsModal', 'bftDetailsForm', 'bftDetailsRows', 'bftSaveDetails'
              ];
              const missingModalIds = requiredModalIds.filter(id => !e(id));
              if (missingModalIds.length) {
                const message = 'Fuel Types modals are missing or outdated. Replace model/bunk-fuel-types-modals.php with the matching file, then refresh.';
                console.error(message, 'Missing IDs:', missingModalIds);
                notice(message + ' Missing controls: ' + missingModalIds.join(', '));
                return;
              }
              e('bftEditSelection').addEventListener('click', openDetails);
              e('bftAddButton').addEventListener('click', openSelect);
              e('bftCreateCustom').addEventListener('click', () => {
                if (!can(2)) return;
                const parent = e('bftSelectModal');
                parent.addEventListener('hidden.bs.modal', () => {
                  e('bftAddForm').reset();
                  modal('bftAddModal').show();
                }, {
                  once: true
                });
                modal('bftSelectModal').hide();
              });
              e('bftSearch').addEventListener('input', drawOptions);
              e('bftRefresh').addEventListener('click', load);
              e('bftContinue').addEventListener('click', () => {
                window.location.href = state.bunkUrl;
              });
              e('bftSelectForm').addEventListener('submit', async ev => {
                ev.preventDefault();
                if (!can(3) || state.busy) return;
                lock(true);
                try {
                  const r = await App.api('api/bunk-fuel-types.php', {
                    method: 'POST',
                    body: {
                      operation: 'save_selection',
                      names: selectedNames()
                    }
                  });
                  modal('bftSelectModal').hide();
                  toast(r.message);
                  await load();
                } catch (err) {
                  error(err);
                } finally {
                  lock(false);
                }
              });
              e('bftDetailsForm').addEventListener('submit', async ev => {
                ev.preventDefault();
                if (!can(3) || state.busy) return;
                const details = [...e('bftDetailsRows').querySelectorAll('tr')].map(row => ({
                  id: Number(row.dataset.id),
                  display_name: row.querySelector('.bft-display-name').value,
                  product_code: row.querySelector('.bft-product-code').value
                }));
                lock(true);
                try {
                  const r = await App.api('api/bunk-fuel-types.php', {
                    method: 'POST',
                    body: {
                      operation: 'save_details',
                      details
                    }
                  });
                  modal('bftDetailsModal').hide();
                  toast(r.message);
                  await load();
                } catch (err) {
                  error(err);
                } finally {
                  lock(false);
                }
              });
              e('bftAddForm').addEventListener('submit', async ev => {
                ev.preventDefault();
                if (!can(2) || state.busy) return;
                lock(true);
                try {
                  const payload = {
                    operation: 'add_fuel',
                    name: e('bftNewName').value,
                    category: e('bftNewCategory').value
                  };
                  const r = await App.api('api/bunk-fuel-types.php', {
                    method: 'POST',
                    body: payload
                  });
                  modal('bftAddModal').hide();
                  toast(r.message);
                  await load();
                } catch (err) {
                  error(err);
                } finally {
                  lock(false);
                }
              });
              iconify();
              await load();
              try {
                const nav = await App.api('api/sidebar.php?page=bunk-fuel-types.php');
                setupBackUrl(nav.data.menus || []);
              } catch (err) {}
            });
          })();
        </script>
      </section>
      <?php require __DIR__ . '/include/footer.php'; ?>
    </main>
  </div>
</body>

</html>