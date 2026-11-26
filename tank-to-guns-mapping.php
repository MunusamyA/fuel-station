<?php
/** Fuel Station ERP | Settings > Tank to Guns Mapping (existing ERP theme only). */
declare(strict_types=1);
require_once __DIR__.'/include/web-config.php';
$pageTitle = 'Tank to Guns Mapping';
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
<?php require __DIR__.'/include/sidebar.php'; ?>
<main class="main-stage">
<?php require __DIR__.'/include/topbar.php'; ?>
<section class="page-content">
<script src="assets/js/toaster.js"></script>
<script src="assets/js/app.js"></script>
<script src="assets/js/theme.js"></script>
<script src="assets/js/layout.js"></script>
<div class="page-head">
 <div><h1>Tank to Guns Mapping</h1><p>Settings / Tank to Guns Mapping</p></div>
 <div class="buttons d-flex flex-wrap gap-2 justify-content-end">
  <button class="btn btn-outline-secondary" id="tgmRefresh" type="button"><i data-lucide="refresh-cw"></i> Refresh</button>
 </div>
</div>
<div class="row row-cols-2 row-cols-md-4 g-3 mb-3">
 <div class="col"><div class="card kpi-card h-100"><div class="card-body d-flex align-items-center gap-3"><span class="kpi-icon blue"><i data-lucide="fuel"></i></span><div><div class="kpi-label">Active Guns</div><div class="kpi-value" id="tgmGunCount">0</div></div></div></div></div>
 <div class="col"><div class="card kpi-card h-100"><div class="card-body d-flex align-items-center gap-3"><span class="kpi-icon green"><i data-lucide="link-2"></i></span><div><div class="kpi-label">Mapped Guns</div><div class="kpi-value" id="tgmMappedCount">0</div></div></div></div></div>
 <div class="col"><div class="card kpi-card h-100"><div class="card-body d-flex align-items-center gap-3"><span class="kpi-icon orange"><i data-lucide="link-2-off"></i></span><div><div class="kpi-label">Not Mapped</div><div class="kpi-value" id="tgmUnmappedCount">0</div></div></div></div></div>
 <div class="col"><div class="card kpi-card h-100"><div class="card-body d-flex align-items-center gap-3"><span class="kpi-icon teal"><i data-lucide="cylinder"></i></span><div><div class="kpi-label">Active Tanks</div><div class="kpi-value" id="tgmTankCount">0</div></div></div></div></div>
</div>
<div class="card mb-3">
 <div class="card-header"><h2><i data-lucide="link-2"></i> Tank to Guns Mapping</h2><p>Link each active gun to its supplying tank. Only matching fuel types from this branch are available.</p></div>
 <div class="card-body">
  <div class="alert alert-danger" id="tgmError" role="alert" hidden></div>
  <div class="alert alert-warning" id="tgmWarning" role="status" hidden></div>
  <form id="tgmForm">
   <div class="table-responsive">
    <table class="table table-hover align-middle mb-0">
     <thead class="table-light"><tr><th scope="col">SL No</th><th scope="col">Gun</th><th scope="col">Select Tank</th></tr></thead>
     <tbody id="tgmRows"><tr><td colspan="3" class="text-center muted py-4">Loading active guns...</td></tr></tbody>
    </table>
   </div>
   <div class="d-flex flex-wrap justify-content-center align-items-center gap-3 mt-4">
    <a href="module-dashboard.php" class="btn btn-outline-secondary" data-settings-back="1"><i data-lucide="arrow-left"></i> Back to Settings</a>
    <button type="submit" class="btn btn-primary" id="tgmSave" disabled><i data-lucide="save"></i> Submit</button>
   </div>
  </form>
 </div>
</div>
</section>
<?php require __DIR__.'/include/footer.php'; ?>
</main></div>
<script src="assets/js/appearance.js"></script>
<script>
(function(){
 'use strict';
 const el=id=>document.getElementById(id);
 const S={guns:[],tanks:[],actions:[],revision:'',busy:false,selection:new Map(),changed:false};
 const canUpdate=()=>S.actions.includes(3);
 const iconify=()=>window.lucide?.createIcons?.();
 function alertText(id,message){const node=el(id);node.textContent=message||'';node.hidden=!message;}
 function notify(message,type='success'){
   if(typeof window.showToast==='function') window.showToast(message,{type,duration:3});
 }
 function controls(){
   el('tgmRefresh').disabled=S.busy;
   el('tgmSave').disabled=S.busy||!canUpdate()||!S.guns.length;
   el('tgmRows').querySelectorAll('select').forEach(select=>{
     const gun=S.guns.find(item=>String(item.id)===select.dataset.gunId);
     select.disabled=S.busy||!canUpdate()||Boolean(gun?.assignment_active);
   });
 }
 function renderTotals(){
   const values=S.guns.map(g=>S.selection.has(String(g.id))?S.selection.get(String(g.id)):(g.tank_id?String(g.tank_id):''));
   const mapped=values.filter(Boolean).length;
   el('tgmGunCount').textContent=String(S.guns.length);
   el('tgmTankCount').textContent=String(S.tanks.length);
   el('tgmMappedCount').textContent=String(mapped);
   el('tgmUnmappedCount').textContent=String(S.guns.length-mapped);
 }
 function render(){
   const body=el('tgmRows');body.replaceChildren();
   S.guns.forEach((gun,index)=>{
     const tr=document.createElement('tr');tr.dataset.gunId=String(gun.id);
     const serial=document.createElement('td');serial.textContent=String(index+1);
     const label=document.createElement('td');
     const name=document.createElement('div');name.className='fw-semibold';name.textContent=gun.name+' - '+gun.fuel_name;label.append(name);
     if(gun.assignment_active){const hint=document.createElement('small');hint.className='d-block text-warning';hint.textContent='Active employee assignment — mapping locked';label.append(hint);}
     const cell=document.createElement('td');
     const select=document.createElement('select');select.className='form-select';select.dataset.gunId=String(gun.id);
     select.setAttribute('aria-label','Tank for '+gun.name+' - '+gun.fuel_name);
     select.append(new Option('Select Tank',''));
     S.tanks.filter(tank=>Number(tank.fuel_type_id)===Number(gun.fuel_type_id)).forEach(tank=>{
       select.append(new Option(tank.name+' - '+tank.fuel_name,String(tank.id)));
     });
     const current=gun.tank_id?String(gun.tank_id):'';
     if(current&&!Array.from(select.options).some(opt=>opt.value===current)){
       const invalid=new Option('Previous tank is unavailable — select a valid tank',current);
       invalid.disabled=true;select.add(invalid);
     }
     select.value=current;
     select.addEventListener('change',()=>{
       S.selection.set(String(gun.id),select.value);
       S.changed=S.guns.some(g=>{
         const selected=S.selection.get(String(g.id))??(g.tank_id?String(g.tank_id):'');
         return selected!==(g.tank_id?String(g.tank_id):'');
       });
       renderTotals();controls();
     });
     cell.append(select);tr.append(serial,label,cell);body.append(tr);
   });
   if(!S.guns.length){
     const tr=document.createElement('tr'),td=document.createElement('td');td.colSpan=3;
     td.className='text-center muted py-4';td.textContent='No active guns. Configure guns under Settings → Bunk Master Setup → Guns first.';tr.append(td);body.append(tr);
   }
   renderTotals();controls();iconify();
 }
 async function load(){
   S.busy=true;controls();alertText('tgmError','');alertText('tgmWarning','');
   try{
     const result=await window.App.api('api/tank-to-guns-mapping.php');const data=result.data||{};
     S.guns=Array.isArray(data.guns)?data.guns:[];
     S.tanks=Array.isArray(data.tanks)?data.tanks:[];
     S.actions=(data.allowed_actions||[]).map(Number);
     S.revision=String(data.revision||'');S.selection.clear();S.changed=false;render();
     if(!canUpdate())alertText('tgmWarning','Your role has View-only access. Enable Update under Roles & Permissions to change mappings.');
     else if(!S.tanks.length)alertText('tgmWarning','No active tanks. Configure Tanks under Bunk Master Setup first.');
     else if(S.guns.some(g=>g.assignment_active))alertText('tgmWarning','Guns with active employee assignments cannot change their tank until the assignment is closed.');
   }catch(error){
     S.guns=[];S.tanks=[];S.actions=[];S.selection.clear();S.changed=false;render();
     const message=error?.message||'Unable to load tank mapping.';alertText('tgmError',message);notify(message,'danger');
   }finally{S.busy=false;controls();}
 }
 async function save(event){
   event.preventDefault();
   if(S.busy||!canUpdate()||!S.guns.length)return;
   S.busy=true;controls();alertText('tgmError','');
   const mapping={};
   el('tgmRows').querySelectorAll('select[data-gun-id]').forEach(select=>mapping[select.dataset.gunId]=select.value);
   try{
     const result=await window.App.api('api/tank-to-guns-mapping.php',{
       method:'POST',body:{operation:'save_mapping',revision:S.revision,mapping}
     });
     notify(result.message||'Tank mappings saved.');
     await load();
   }catch(error){
     const message=error?.message||'Unable to save tank mappings.';
     alertText('tgmError',message);notify(message,'danger');
   }finally{S.busy=false;controls();}
 }
 function updateBackLinks(nodes){
   function settingsUrl(nodes){
     for(const menu of nodes||[]){
       if(menu.menu_path==='settings.php'&&typeof menu.module_url==='string')return menu.module_url;
       const nested=settingsUrl(menu.children||[]);if(nested)return nested;
     }
     return '';
   }
   const url=settingsUrl(nodes);
   if(/^module-dashboard\.php\?section=[A-Za-z0-9_-]{16,512}$/.test(url)){
     document.querySelectorAll('[data-settings-back]').forEach(link=>link.href=url);
   }
 }
 document.addEventListener('fuel:sidebar-loaded',event=>updateBackLinks(event.detail?.menus||[]));
 document.addEventListener('DOMContentLoaded',()=>{
   if(!window.App){alertText('tgmError','Application API unavailable. Please refresh.');return;}
   el('tgmForm').addEventListener('submit',save);
   el('tgmRefresh').addEventListener('click',()=>{if(S.changed&&!window.confirm('Discard unsaved tank changes and refresh?'))return;load();});
   load();iconify();
   window.App.api('api/sidebar.php?page=tank-to-guns-mapping.php').then(r=>{
     updateBackLinks(r.data?.menus||[]);
   }).catch(()=>{});
 });
})();
</script>
</body></html>
