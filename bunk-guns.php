<?php
/** Fuel Station ERP | Settings > Bunk Master Setup > Guns. */
declare(strict_types=1);
require_once __DIR__ . '/include/web-config.php';
$pageTitle='Bunk Guns';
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
  <div><h1>Guns</h1><p>Settings / Bunk Master Setup / Guns</p></div>
  <div class="buttons d-flex flex-wrap gap-2 align-items-center justify-content-end">
    <button type="button" class="btn btn-primary" id="bgAddButton" disabled title="Loading permissions"><i data-lucide="plus-circle"></i> Add New Guns</button>
    <button type="button" class="btn btn-outline-secondary" id="bgRefresh"><i data-lucide="refresh-cw"></i> Refresh</button>
  </div>
</div>

<div class="row row-cols-2 row-cols-md-4 g-3 mb-3">
  <div class="col"><div class="card kpi-card h-100"><div class="card-body d-flex align-items-center gap-3"><span class="kpi-icon teal"><i data-lucide="fuel"></i></span><div><div class="kpi-label">Active Guns</div><div class="kpi-value" id="bgActiveCount">0</div></div></div></div></div>
  <div class="col"><div class="card kpi-card h-100"><div class="card-body d-flex align-items-center gap-3"><span class="kpi-icon orange"><i data-lucide="archive"></i></span><div><div class="kpi-label">Inactive Guns</div><div class="kpi-value" id="bgInactiveCount">0</div></div></div></div></div>
  <div class="col"><div class="card kpi-card h-100"><div class="card-body d-flex align-items-center gap-3"><span class="kpi-icon blue"><i data-lucide="droplets"></i></span><div><div class="kpi-label">Selected Fuels</div><div class="kpi-value" id="bgFuelCount">0</div></div></div></div></div>
  <div class="col"><div class="card kpi-card h-100"><div class="card-body d-flex align-items-center gap-3"><span class="kpi-icon green"><i data-lucide="gauge"></i></span><div><div class="kpi-label">With Meter</div><div class="kpi-value" id="bgMeterCount">0</div></div></div></div></div>
</div>

<div class="card mb-3">
  <div class="card-header d-flex flex-wrap align-items-center justify-content-between gap-2">
    <div><h2>Available Guns</h2><p>Live number of active guns for each fuel selected in this branch.</p></div>
    <div class="d-flex flex-wrap align-items-center gap-2">
      <button type="button" class="btn btn-outline-primary" id="bgEditButton" disabled><i data-lucide="square-pen"></i> Edit Available Guns</button>
      <button type="button" class="btn btn-outline-secondary" id="bgInactiveButton"><i data-lucide="archive"></i> Inactive List (<span id="bgInactiveLabel">0</span>)</button>
    </div>
  </div>
  <div class="card-body">
    <div class="alert alert-warning" id="bgMessage" hidden role="alert"></div>
    <div class="table-responsive border rounded">
      <table class="table table-hover align-middle mb-0" style="min-width:430px">
        <thead class="table-light"><tr><th scope="col">Fuel Types</th><th scope="col" class="text-center">How Many Guns?</th></tr></thead>
        <tbody id="bgSummaryRows"><tr><td colspan="2" class="text-center muted py-4">Loading guns...</td></tr></tbody>
      </table>
    </div>
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mt-3">
      <span id="bgTotalLabel" class="muted small">0 active guns</span>
      <div class="d-flex flex-wrap justify-content-end gap-2">
        <a href="bunk-tanks.php" class="btn btn-outline-secondary"><i data-lucide="arrow-left"></i> Back</a>
        <button type="button" class="btn btn-primary" id="bgContinue"><i data-lucide="check-circle"></i> Continue</button>
      </div>
    </div>
  </div>
</div>

<?php require __DIR__ . '/model/bunk-guns-modals.php'; ?>
<script>
(function(){
 'use strict';
 const el=id=>document.getElementById(id);
 const state={guns:[],fuels:[],summary:{},actions:[],busy:false,bunkUrl:'module-dashboard.php',editOpen:false};
 const can=id=>state.actions.includes(id);
 const active=()=>state.guns.filter(g=>g.status===1);
 const inactive=()=>state.guns.filter(g=>g.status!==1);
 function refreshIcons(){if(window.lucide&&typeof window.lucide.createIcons==='function')window.lucide.createIcons();}
 function showMessage(message){el('bgMessage').textContent=message||'';el('bgMessage').hidden=!message;}
 function toast(msg,type='success'){
   if(typeof window.showToast==='function')window.showToast(msg,{type,duration:3});
   else if(type==='danger')showMessage(msg);
 }
 function error(e){if(e&&e.silent)return;const msg=e?.message||'Request failed.';showMessage(msg);toast(msg,'danger');}
 function modal(id){return bootstrap.Modal.getOrCreateInstance(el(id),{backdrop:'static'});}
 function cell(value){const td=document.createElement('td');td.textContent=String(value??'');return td;}
 function icon(name){const i=document.createElement('i');i.dataset.lucide=name;return i;}
 function makeButton(label,cls,ic){const b=document.createElement('button');b.type='button';b.className=cls;if(ic)b.appendChild(icon(ic));if(label){const s=document.createElement('span');s.textContent=' '+label;b.appendChild(s);}return b;}
 function selection(options,current,cls){const s=document.createElement('select');s.className=cls;for(const x of options){const o=document.createElement('option');o.value=String(x.value);o.textContent=x.label;if(String(x.value)===String(current))o.selected=true;s.appendChild(o);}return s;}
 function input(type,cls,value,attrs={}){const f=document.createElement('input');f.type=type==='number'?'text':type;if(type==='number'){f.inputMode='decimal';f.setAttribute('data-validation','number');}f.className=cls;f.value=String(value??'');for(const [key,v] of Object.entries(attrs))f.setAttribute(key,String(v));return f;}
 function setBusy(on){state.busy=!!on;syncButtons();}
 function syncButtons(){
   el('bgAddButton').disabled=state.busy||!can(2)||state.fuels.length===0;
   el('bgEditButton').disabled=state.busy||!can(3)||active().length===0;
   el('bgInactiveButton').disabled=state.busy;
   el('bgRefresh').disabled=state.busy;
   el('bgContinue').disabled=state.busy;
   el('bgAddSave').disabled=state.busy||!can(2);
   el('bgEditSave').disabled=state.busy||!can(3);
   el('bgAddButton').title=!can(2)?'Create permission required':(!state.fuels.length?'Select Fuel Types first':'Add guns');
   el('bgEditButton').title=!can(3)?'Update permission required':'Edit guns';
   el('bgEditRows').querySelectorAll('.bg-deactivate').forEach(b=>b.disabled=state.busy||!can(4));
   el('bgInactiveRows').querySelectorAll('.bg-restore').forEach(b=>b.disabled=state.busy||!can(3));
 }
 function render(){
   const groups=Array.isArray(state.summary.by_fuel)?state.summary.by_fuel:[];
   el('bgActiveCount').textContent=state.summary.active||0;
   el('bgInactiveCount').textContent=state.summary.inactive||0;
   el('bgInactiveLabel').textContent=state.summary.inactive||0;
   el('bgFuelCount').textContent=state.summary.fuel_types||0;
   el('bgMeterCount').textContent=state.summary.with_meter||0;
   el('bgTotalLabel').textContent=(state.summary.active||0)+' active gun(s)';
   const tbody=el('bgSummaryRows');tbody.replaceChildren();
   if(groups.length){
     for(const g of groups){
       const tr=document.createElement('tr');
       const fuel=cell(g.fuel_name);const mark=icon('fuel');fuel.prepend(mark);
       tr.append(fuel,cell(g.count));tr.lastChild.className='text-center fw-semibold';
       tbody.appendChild(tr);
     }
   }else{
     const tr=document.createElement('tr');const td=cell('No fuel types selected. Select Fuel Types before adding guns.');td.colSpan=2;td.className='text-center muted py-4';tr.appendChild(td);tbody.appendChild(tr);
   }
   if(!state.fuels.length)showMessage('No fuel types are selected for your branch. First open Settings → Bunk Master Setup → Fuel Types.');
   else if(state.actions.length && !can(2)&&!can(3)&&!can(4))showMessage('View-only permission. Enable Create, Update and Delete for Guns in Roles & Permissions.');
   else if(active().some(g=>!state.fuels.some(f=>f.id===g.fuel_type_id)))showMessage('Some active guns use fuel types no longer selected in this branch. Review Fuel Types and gun assignments.');
   else showMessage('');
   syncButtons();refreshIcons();
 }
 async function load(){
   setBusy(true);
   try{
     const result=await App.api('api/bunk-guns.php?view=list');
     state.guns=Array.isArray(result.data?.guns)?result.data.guns:[];
     state.fuels=Array.isArray(result.data?.selected_fuels)?result.data.selected_fuels:[];
     state.summary=result.data?.summary||{};
     state.actions=(result.data?.allowed_actions||[]).map(Number);
     render();
   }catch(e){state.actions=[];state.guns=[];state.fuels=[];state.summary={};render();error(e);}
   finally{setBusy(false);}
 }
 async function save(operation,payload){
   setBusy(true);
   try{const result=await App.api('api/bunk-guns.php',{method:'POST',body:{operation,...payload}});
     await load();toast(result.message||'Saved.');return result;
   }catch(e){error(e);return null;}
   finally{setBusy(false);}
 }
 function drawAdd(){
   const tbody=el('bgAddRows');tbody.replaceChildren();
   for(const f of state.fuels){
     const tr=document.createElement('tr');tr.dataset.fuelId=String(f.id);
     tr.appendChild(cell(f.display_name||f.name));
     const td=document.createElement('td');td.appendChild(input('number','form-control bg-count','0',
       {min:0,max:25,step:1,'aria-label':'Number of '+f.name+' guns'}));tr.appendChild(td);tbody.appendChild(tr);
   }
 }
 function openAdd(){if(state.busy||!can(2)||!state.fuels.length)return;drawAdd();modal('bgAddModal').show();}
 function updateAllMeterControl(){
   const checks=[...el('bgEditRows').querySelectorAll('.bg-meter')];
   const all=el('bgAllMeters');all.checked=checks.length>0&&checks.every(c=>c.checked);
   all.indeterminate=checks.some(c=>c.checked)&&!all.checked;
 }
 function drawEdit(){
   state.editOpen=true;const tbody=el('bgEditRows');tbody.replaceChildren();
   active().forEach((g,index)=>{
     const tr=document.createElement('tr');tr.dataset.id=String(g.id);
     tr.appendChild(cell(index+1));
     const nameCell=document.createElement('td');nameCell.appendChild(input('text','form-control bg-name',g.name,{maxlength:40,required:'required','aria-label':'Gun name'}));tr.appendChild(nameCell);
     const fuelCell=document.createElement('td');fuelCell.appendChild(selection(state.fuels.map(f=>({value:f.id,label:f.display_name||f.name})),
       g.fuel_type_id,'form-select bg-fuel'));tr.appendChild(fuelCell);
     const meterCell=document.createElement('td');const meter=input('checkbox','form-check-input bg-meter','');
     meter.checked=!!g.with_meter;meter.setAttribute('aria-label','With Meter for '+g.name);
     meter.addEventListener('change',updateAllMeterControl);meterCell.appendChild(meter);tr.appendChild(meterCell);
     const action=document.createElement('td');const del=makeButton('', 'btn btn-sm btn-outline-danger bg-deactivate','trash-2');
     del.title='Move '+g.name+' to inactive';del.setAttribute('aria-label',del.title);del.disabled=!can(4);
     del.addEventListener('click',()=>deactivate(g));action.appendChild(del);tr.appendChild(action);
     tbody.appendChild(tr);
   });
   updateAllMeterControl();syncButtons();refreshIcons();
 }
 function drawInactive(){
   const tbody=el('bgInactiveRows');tbody.replaceChildren();const items=inactive();
   if(!items.length){const tr=document.createElement('tr');const td=cell('No inactive guns.');td.colSpan=4;td.className='text-center muted py-4';tr.appendChild(td);tbody.appendChild(tr);}
   for(const [idx,g] of items.entries()){
     const tr=document.createElement('tr');tr.append(cell(idx+1),cell(g.name),cell(g.fuel_name));
     const action=document.createElement('td');const b=makeButton('Restore','btn btn-sm btn-outline-success bg-restore','rotate-ccw');b.disabled=!can(3);
     b.addEventListener('click',()=>restore(g));action.appendChild(b);tr.appendChild(action);tbody.appendChild(tr);
   }
   syncButtons();refreshIcons();
 }
 async function deactivate(g){
   if(!can(4)||state.busy)return;
   if(g.active_tank_links||g.active_assignments){toast('End active tank links and employee assignments before deactivating this gun.','danger');return;}
   if(!confirm('Move '+g.name+' to the inactive list? Historical records will be kept.'))return;
   const r=await save('deactivate',{id:g.id});
   if(r && el('bgEditModal').classList.contains('show')) drawEdit();
 }
 async function restore(g){
   if(!can(3)||state.busy)return;
   if(!confirm('Restore '+g.name+' as an active gun?'))return;
   const r=await save('restore',{id:g.id});if(r)drawInactive();
 }
 function findBunkUrl(items){for(const item of items||[]){if(item.menu_path==='bunk-master-setup.php'&&typeof item.module_url==='string')return item.module_url;const nested=findBunkUrl(item.children||[]);if(nested)return nested;}return '';}
 function setupBunkUrl(items){const url=findBunkUrl(items);if(/^module-dashboard\.php\?section=[A-Za-z0-9_-]{16,512}$/.test(url))state.bunkUrl=url;}
 document.addEventListener('fuel:sidebar-loaded',e=>setupBunkUrl(e.detail?.menus||[]));
 document.addEventListener('DOMContentLoaded',async()=>{
   if(!window.App||!window.bootstrap?.Modal){showMessage('Unable to initialize application scripts or Bootstrap modals.');return;}
   el('bgAddButton').addEventListener('click',openAdd);
   el('bgEditButton').addEventListener('click',()=>{if(!state.busy&&can(3)&&active().length){drawEdit();modal('bgEditModal').show();}});
   el('bgInactiveButton').addEventListener('click',()=>{drawInactive();modal('bgInactiveModal').show();});
   el('bgRefresh').addEventListener('click',load);
   el('bgContinue').addEventListener('click',()=>{window.location.href=state.bunkUrl;});
   el('bgAllMeters').addEventListener('change',e=>{
     el('bgEditRows').querySelectorAll('.bg-meter').forEach(c=>c.checked=e.target.checked);
     updateAllMeterControl();
   });
   el('bgAddForm').addEventListener('submit',async e=>{
     e.preventDefault();if(!can(2)||state.busy)return;
     const counts=[...el('bgAddRows').querySelectorAll('tr')].map(r=>({fuel_type_id:Number(r.dataset.fuelId),count:Number(r.querySelector('.bg-count').value||0)}));
     if(!counts.some(c=>c.count>0)){toast('Enter at least one gun count.','danger');return;}
     const result=await save('bulk_create',{counts});
     if(result){modal('bgAddModal').hide();el('bgAddModal').addEventListener('hidden.bs.modal',()=>{
       if(can(3)&&active().length){drawEdit();modal('bgEditModal').show();}
     },{once:true});}
   });
   el('bgEditForm').addEventListener('submit',async e=>{
     e.preventDefault();if(!can(3)||state.busy)return;
     const guns=[...el('bgEditRows').querySelectorAll('tr')].map(r=>({
       id:Number(r.dataset.id),name:r.querySelector('.bg-name').value,
       fuel_type_id:Number(r.querySelector('.bg-fuel').value),with_meter:r.querySelector('.bg-meter').checked
     }));
     if(!guns.length){toast('No active guns to edit.','danger');return;}
     const result=await save('bulk_update',{guns});if(result)modal('bgEditModal').hide();
   });
   await load();
   try{const nav=await App.api('api/sidebar.php?page=bunk-guns.php');setupBunkUrl(nav.data?.menus||[]);}catch(e){}
   refreshIcons();
 });
})();
</script>
</section>
<?php require __DIR__ . '/include/footer.php'; ?>
</main></div>
</body></html>
