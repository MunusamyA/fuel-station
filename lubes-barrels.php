<?php
/** Fuel Station ERP | Settings > Lubes Barrels (multiple mappings). */
declare(strict_types=1);
require_once __DIR__ . '/include/web-config.php';
$pageTitle = 'Lubes Barrels';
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
  <div><h1>Lubes Barrels</h1><p>Settings / Lubes Barrels</p></div>
  <div class="buttons d-flex flex-wrap gap-2">
    <button type="button" class="btn btn-primary" id="lbmOpen" disabled><i data-lucide="plus-circle"></i> Add Barrel Mapping</button>
    <button type="button" class="btn btn-outline-secondary" id="lbmRefresh"><i data-lucide="refresh-cw"></i> Refresh</button>
  </div>
</div>
<div class="row row-cols-2 row-cols-md-4 g-3 mb-3">
  <div class="col"><div class="card kpi-card h-100"><div class="card-body d-flex align-items-center gap-3"><span class="kpi-icon blue"><i data-lucide="package"></i></span><div><div class="kpi-label">Configured Barrels</div><div class="kpi-value" id="lbmTotal">0</div></div></div></div></div>
  <div class="col"><div class="card kpi-card h-100"><div class="card-body d-flex align-items-center gap-3"><span class="kpi-icon green"><i data-lucide="link-2"></i></span><div><div class="kpi-label">Active Mappings</div><div class="kpi-value" id="lbmMapped">0</div></div></div></div></div>
  <div class="col"><div class="card kpi-card h-100"><div class="card-body d-flex align-items-center gap-3"><span class="kpi-icon orange"><i data-lucide="layers"></i></span><div><div class="kpi-label">Linked Product Types</div><div class="kpi-value" id="lbmUnique">0</div></div></div></div></div>
  <div class="col"><div class="card kpi-card h-100"><div class="card-body d-flex align-items-center gap-3"><span class="kpi-icon teal"><i data-lucide="box"></i></span><div><div class="kpi-label">Available Lube Products</div><div class="kpi-value" id="lbmProducts">0</div></div></div></div></div>
</div>
<div class="card mb-3">
  <div class="card-header d-flex align-items-center justify-content-between flex-wrap gap-2">
    <div><h2><i data-lucide="package"></i> Lubes Barrels</h2><p>Create named barrels and link each one to an existing lubricant product.</p></div>
    <span class="badge bg-secondary" id="lbmSummaryBadge">0 mappings</span>
  </div>
  <div class="card-body">
    <div class="alert alert-danger" id="lbmError" role="alert" hidden></div>
    <div class="alert alert-warning" id="lbmSetup" role="status" hidden></div>
    <div class="table-responsive">
      <table class="table table-hover align-middle mb-0">
        <thead class="table-light"><tr><th scope="col">SL No</th><th scope="col">Barrel Name</th><th scope="col">Linked Lube Product</th><th scope="col">Actions</th></tr></thead>
        <tbody id="lbmRows"><tr><td colspan="4" class="text-center muted py-4">Loading barrel mappings...</td></tr></tbody>
      </table>
    </div>
    <p class="small muted mt-3 mb-0">Configuration only: no stock quantities, sales, purchases or inventory values are changed by this page.</p>
    <div class="d-flex flex-wrap justify-content-center gap-3 mt-4">
      <a class="btn btn-outline-secondary" href="module-dashboard.php" data-settings-back="1"><i data-lucide="arrow-left"></i> Back to Settings</a>
      <a class="btn btn-primary" href="module-dashboard.php" data-settings-back="1"><i data-lucide="check-circle"></i> Completed</a>
    </div>
  </div>
</div>
</section>
<?php require __DIR__ . '/include/footer.php'; ?>
</main></div>
<?php require __DIR__ . '/model/lubes-barrels-modals.php'; ?>
<script src="assets/js/appearance.js"></script>
<script>
(function () {
  'use strict';
  const $ = id => document.getElementById(id);
  const S = {mappings:[], products:[], actions:[], revision:0, busy:false};
  const canUpdate = () => S.actions.includes(3);
  const refreshIcons = () => window.lucide?.createIcons?.();
  const node = (tag, value, css='') => {
    const el=document.createElement(tag);
    if (value !== undefined && value !== null) el.textContent=String(value);
    if (css) el.className=css;
    return el;
  };
  const icon = name => {const el=node('i'); el.setAttribute('data-lucide',name); return el;};
  function note(id,value) {const el=$(id); el.textContent=value||''; el.hidden=!value;}
  function updateControls() {
    $('lbmOpen').disabled=S.busy || !canUpdate() || !S.products.length;
    $('lbmRefresh').disabled=S.busy;
    $('lbmName').disabled=S.busy || !canUpdate();
    $('lbmProduct').disabled=S.busy || !canUpdate();
    $('lbmSave').disabled=S.busy || !canUpdate() || !S.products.length;
    document.querySelectorAll('#lbmRows [data-lbm-action]').forEach(el=>{el.disabled=S.busy || !canUpdate();});
  }
  function modal() {return window.bootstrap?.Modal?.getOrCreateInstance($('lbmEditModal')) || null;}
  function options() {
    const select=$('lbmProduct'); select.replaceChildren(new Option('Select Lube Product',''));
    S.products.forEach(p=>select.add(new Option(p.name+(p.sku?' ('+p.sku+')':''),String(p.id))));
  }
  function openEditor(id='') {
    if (!canUpdate() || S.busy) return;
    const entry = S.mappings.find(x=>x.barrel_id===id);
    if(id && !entry) {window.showToast?.('Barrel mapping not found. Refresh the page.',{type:'danger',duration:3});return;}
    note('lbmEditError','');
    $('lbmId').value=entry?.barrel_id || '';
    $('lbmName').value=entry?.barrel_name || '';
    $('lbmProduct').value=entry?.product_available ? String(entry.product_id) : '';
    $('lbmModalTitle').textContent=entry?'Edit Barrel Mapping':'Add Barrel Mapping';
    const m=modal();
    if (!m) {note('lbmError','Bootstrap modal is unavailable. Please refresh the page.');return;}
    m.show();
  }
  function render() {
    const tbody=$('lbmRows');tbody.replaceChildren();
    const available=S.mappings.filter(x=>x.product_available);
    $('lbmTotal').textContent=String(S.mappings.length);
    $('lbmMapped').textContent=String(available.length);
    $('lbmUnique').textContent=String(new Set(available.map(x=>x.product_id)).size);
    $('lbmProducts').textContent=String(S.products.length);
    $('lbmSummaryBadge').textContent=S.mappings.length+' mapping'+(S.mappings.length===1?'':'s');
    note('lbmSetup',S.products.length?'':'No active lubricant products found. Add them under Lubes Inventory first.');
    if (!S.mappings.length) {
      const tr=node('tr'),td=node('td','No barrel mappings yet. Click Add Barrel Mapping to begin.','text-center muted py-4');
      td.colSpan=4;tr.append(td);tbody.append(tr);
    }
    S.mappings.forEach((row,index)=>{
      const tr=node('tr');tr.append(node('td',index+1),node('td',row.barrel_name,'fw-semibold'));
      const product=node('td',row.product_name,row.product_available?'':'text-danger');tr.append(product);
      const buttons=node('div',undefined,'d-flex flex-wrap gap-2');
      const edit=node('button',undefined,'btn btn-outline-primary btn-sm');edit.type='button';edit.dataset.lbmAction='edit';
      edit.title='Edit '+row.barrel_name;edit.setAttribute('aria-label',edit.title);edit.append(icon('square-pen'));
      edit.addEventListener('click',()=>openEditor(row.barrel_id));buttons.append(edit);
      const remove=node('button',undefined,'btn btn-outline-danger btn-sm');remove.type='button';remove.dataset.lbmAction='remove';
      remove.title='Remove '+row.barrel_name;remove.setAttribute('aria-label',remove.title);remove.append(icon('trash-2'));
      remove.addEventListener('click',()=>{
        if(!canUpdate() || S.busy)return;
        if(window.confirm('Remove "'+row.barrel_name+'" mapping? The lubricant product and stock will remain unchanged.')) {
          save('remove',{barrel_id:row.barrel_id});
        }
      });buttons.append(remove);
      const actions=node('td');actions.append(buttons);tr.append(actions);tbody.append(tr);
    });
    updateControls();refreshIcons();
  }
  async function load() {
    if(S.busy)return;
    S.busy=true;updateControls();note('lbmError','');
    try {
      const result=await window.App.api('api/lubes-barrels.php');const data=result.data||{};
      S.mappings=Array.isArray(data.mappings)?data.mappings:[];
      S.products=Array.isArray(data.products)?data.products:[];
      S.revision=Number(data.revision||0);
      S.actions=Array.isArray(data.allowed_actions)?data.allowed_actions.map(Number):[];
      options();render();
      if(!canUpdate()) note('lbmError','Your role has View permission only. Update permission is required for barrel mappings.');
    } catch (err) {
      S.mappings=[];S.products=[];S.actions=[];render();
      note('lbmError',err?.message||'Unable to load barrel mappings.');
      window.showToast?.(err?.message||'Unable to load mappings.',{type:'danger',duration:3});
    } finally {S.busy=false;updateControls();}
  }
  async function save(operation, values) {
    if(S.busy || !canUpdate())return false;
    S.busy=true;updateControls();note('lbmError','');note('lbmEditError','');
    try {
      const result=await window.App.api('api/lubes-barrels.php',{
        method:'POST',body:{operation,revision:S.revision,...values}
      });
      window.showToast?.(result.message||'Barrel mapping saved.',{type:'success',duration:3});
      if(operation==='save')modal()?.hide();
      S.busy=false;await load();return true;
    } catch (err) {
      const message=err?.message||'Unable to save barrel mapping.';
      note('lbmError',message);note('lbmEditError',message);
      window.showToast?.(message,{type:'danger',duration:3});return false;
    } finally {S.busy=false;updateControls();}
  }
  function bindSettingsBack() {
    document.addEventListener('fuel:sidebar-loaded',event=>{
      const find=nodes=>{
        for(const m of nodes||[]) {
          if(m.menu_path==='settings.php')return m;
          const sub=find(m.children);if(sub)return sub;
        }
        return null;
      };
      const url=String(find(event.detail?.menus)?.module_url||'');
      if(/^module-dashboard\.php\?section=[A-Za-z0-9_-]{16,512}$/.test(url)) {
        document.querySelectorAll('[data-settings-back]').forEach(link=>link.href=url);
      }
    });
  }
  bindSettingsBack();
  document.addEventListener('DOMContentLoaded',()=>{
    const required=['lbmOpen','lbmRefresh','lbmEditModal','lbmEditForm','lbmId','lbmName','lbmProduct','lbmSave','lbmRows'];
    if(required.some(id=>!$(id))) {
      note('lbmError','The Lubes Barrels page and modal files do not match. Replace both files together.');
      return;
    }
    $('lbmOpen').addEventListener('click',()=>openEditor());
    $('lbmRefresh').addEventListener('click',load);
    $('lbmEditForm').addEventListener('submit',async event=>{
      event.preventDefault();
      const name=$('lbmName').value.trim(),product=Number($('lbmProduct').value);
      if(!name || !Number.isInteger(product) || product<1) {
        note('lbmEditError','Enter a barrel name and choose a lubricant product.');return;
      }
      await save('save',{barrel_id:$('lbmId').value,barrel_name:name,product_id:product});
    });
    refreshIcons();load();
  });
})();
</script>
</body></html>
