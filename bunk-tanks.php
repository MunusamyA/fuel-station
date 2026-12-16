<?php
/** Fuel Station ERP | Settings > Bunk Master Setup > Tanks; existing approved UI. */
declare(strict_types=1);
require_once __DIR__.'/include/web-config.php';
$pageTitle='Bunk Tanks';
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
<?php require __DIR__.'/include/sidebar.php'; ?>
<main class="main-stage">
<?php require __DIR__.'/include/topbar.php'; ?>
<section class="page-content">
<script src="assets/js/toaster.js"></script>
<script src="assets/js/app.js"></script>
<script src="assets/js/theme.js"></script>
<script src="assets/js/layout.js"></script>
<script src="assets/js/global-select.js"></script>

<div class="page-head">
  <div><h1>Tanks</h1><p>Settings / Bunk Master Setup / Tanks</p></div>
  <div class="buttons d-flex flex-wrap gap-2 align-items-center justify-content-end">
    <button type="button" class="btn btn-primary" id="btAddButton" disabled title="Loading permissions"><i data-lucide="plus-circle"></i> Add New Tank</button>
    <button type="button" class="btn btn-outline-secondary" id="btRefresh"><i data-lucide="refresh-cw"></i> Refresh</button>
  </div>
</div>

<div class="row row-cols-2 row-cols-md-4 g-3 mb-3">
  <div class="col"><div class="card kpi-card h-100"><div class="card-body d-flex align-items-center gap-3">
    <span class="kpi-icon teal"><i data-lucide="cylinder"></i></span><div><div class="kpi-label">Available Tanks</div><div class="kpi-value" id="btActiveCount">0</div></div>
  </div></div></div>
  <div class="col"><div class="card kpi-card h-100"><div class="card-body d-flex align-items-center gap-3">
    <span class="kpi-icon orange"><i data-lucide="archive"></i></span><div><div class="kpi-label">Inactive Tanks</div><div class="kpi-value" id="btInactiveCount">0</div></div>
  </div></div></div>
  <div class="col"><div class="card kpi-card h-100"><div class="card-body d-flex align-items-center gap-3">
    <span class="kpi-icon blue"><i data-lucide="fuel"></i></span><div><div class="kpi-label">Selected Fuel Types</div><div class="kpi-value" id="btFuelCount">0</div></div>
  </div></div></div>
  <div class="col"><div class="card kpi-card h-100"><div class="card-body d-flex align-items-center gap-3">
    <span class="kpi-icon green"><i data-lucide="gauge"></i></span><div><div class="kpi-label">Total Capacity (L)</div><div class="kpi-value" id="btTotalCapacity">0</div></div>
  </div></div></div>
</div>

<div class="card mb-3">
  <div class="card-header d-flex flex-wrap align-items-center justify-content-between gap-2">
    <div><h2>Available Tanks</h2><p>All active tanks registered for the current branch.</p></div>
    <div class="d-flex flex-wrap gap-2 align-items-center">
      <button type="button" class="btn btn-outline-primary" id="btEditAll" disabled><i data-lucide="square-pen"></i> Edit Tanks</button>
      <button type="button" class="btn btn-outline-danger" id="btDeleteButton" disabled><i data-lucide="trash-2"></i> Delete Tanks</button>
      <button type="button" class="btn btn-outline-secondary" id="btInactiveButton"><i data-lucide="archive"></i> Inactive List (<span id="btInactiveLabel">0</span>)</button>
    </div>
  </div>
  <div class="card-body">
    <div class="alert alert-warning" id="btMessage" hidden role="alert"></div>
    <div class="d-flex justify-content-between align-items-center gap-3 flex-wrap mb-3">
      <label class="form-label mb-0" for="btFilter">Search Tanks</label>
      <input type="search" class="form-control" id="btFilter" placeholder="Name or fuel type" style="width:min(100%,310px)">
    </div>
    <div class="table-responsive border rounded" style="overflow-x:auto">
      <table class="table table-hover align-middle mb-0" style="min-width:760px">
        <thead class="table-light"><tr>
          <th scope="col" style="width:65px">SL No</th>
          <th scope="col">Name</th>
          <th scope="col">Fuel Type</th>
          <th scope="col">Capacity (L)</th>
          <th scope="col">Tank Type</th>
          <th scope="col">DIP Chart</th>
          <th scope="col">Actions</th>
        </tr></thead>
        <tbody id="btTableRows"><tr><td colspan="7" class="text-center muted py-4">Loading tanks...</td></tr></tbody>
      </table>
    </div>
    <div class="d-flex justify-content-between flex-wrap align-items-center gap-2 mt-3">
      <span class="muted small" id="btCountLabel">0 tanks</span>
      <div class="d-flex justify-content-end flex-wrap gap-2">
        <a class="btn btn-outline-secondary" href="module-dashboard.php" id="btBack"><i data-lucide="arrow-left"></i> Bunk Master Setup</a>
        <button type="button" class="btn btn-primary" id="btContinue"><i data-lucide="check-circle"></i> Continue</button>
      </div>
    </div>
  </div>
</div>

<?php require __DIR__.'/model/bunk-tanks-modals.php'; ?>
<script>
(function(){
 'use strict';
 const el=id=>document.getElementById(id);
 const state={tanks:[],fuels:[],actions:[],busy:false,bunkUrl:'module-dashboard.php',editFilter:null};
 const can=a=>state.actions.includes(a);
 const fmt=n=>Number(n||0).toLocaleString('en-IN',{minimumFractionDigits:0,maximumFractionDigits:3});
 const normal=v=>String(v||'').trim().toLocaleLowerCase();
 const text=v=>String(v??'');
 const active=()=>state.tanks.filter(t=>t.status===1);
 const inactive=()=>state.tanks.filter(t=>t.status!==1);
 function icon(name){const i=document.createElement('i');i.setAttribute('data-lucide',name);return i;}
 function refreshIcons(){if(window.lucide&&window.lucide.createIcons)window.lucide.createIcons();}
 function showMessage(msg){el('btMessage').textContent=msg||'';el('btMessage').hidden=!msg;}
 function toast(message,type='success'){
   if(window.showToast)window.showToast(message,{type,duration:3});
   else if(type==='danger')showMessage(message);
 }
 function error(err){if(err&&err.silent)return;const message=err&&err.message?err.message:'Request failed.';showMessage(message);toast(message,'danger');}
 function modal(id){return window.bootstrap.Modal.getOrCreateInstance(el(id),{backdrop:'static'});}
 function button(label,style,iconName,title){
   const b=document.createElement('button');b.type='button';b.className=style;
   b.title=title||label;b.setAttribute('aria-label',title||label);
   if(iconName)b.appendChild(icon(iconName));
   if(label){const span=document.createElement('span');span.textContent=label;b.appendChild(span);}
   return b;
 }
 function makeCell(value){const td=document.createElement('td');td.textContent=text(value);return td;}
 function makeInput(type,cls,value,attrs={}){
   const input=document.createElement('input');input.type=type==='number'?'text':type;if(type==='number'){input.inputMode='decimal';input.setAttribute('data-validation','number');}input.className=cls;input.value=text(value);
   for(const [key,val] of Object.entries(attrs))input.setAttribute(key,String(val));return input;
 }
 function makeSelect(cls,options,current){
   const select=document.createElement('select');select.className=cls;
   for(const option of options){const o=document.createElement('option');o.value=String(option.value);o.textContent=option.label;
     if(String(current)===String(option.value))o.selected=true;select.appendChild(o);}
   return select;
 }
 function setBusy(v){state.busy=Boolean(v);syncButtons();}
 function syncButtons(){
   el('btAddButton').disabled=state.busy||!can(2)||state.fuels.length===0;
   el('btEditAll').disabled=state.busy||!can(3)||!active().length;
   el('btDeleteButton').disabled=state.busy||!can(4)||!active().length;
   el('btInactiveButton').disabled=state.busy;
   el('btRefresh').disabled=state.busy;el('btContinue').disabled=state.busy;
   for(const key of ['btAddSubmit','btEditSubmit','btDeleteSubmit']){
     el(key).disabled=state.busy||(key==='btAddSubmit'?!can(2):key==='btDeleteSubmit'?!can(4):!can(3));
   }
   el('btAddButton').title=!can(2)?'Create permission required':(!state.fuels.length?'Select fuel types first':'Add tanks');
   el('btEditAll').title=!can(3)?'Update permission required':'Edit active tanks';
   el('btDeleteButton').title=!can(4)?'Delete permission required':'Move selected tanks to inactive list';
   el('btTableRows').querySelectorAll('button').forEach(btn=>{btn.disabled=state.busy||!can(Number(btn.dataset.required||3));});
 }
 function render(){
   const visible=active();
   el('btActiveCount').textContent=fmt(visible.length);
   el('btInactiveCount').textContent=fmt(inactive().length);
   el('btInactiveLabel').textContent=fmt(inactive().length);
   el('btFuelCount').textContent=fmt(state.fuels.length);
   el('btTotalCapacity').textContent=fmt(visible.reduce((sum,t)=>sum+Number(t.capacity_litres||0),0));
   const q=normal(el('btFilter').value);
   const items=visible.filter(t=>!q||normal(t.name).includes(q)||normal(t.fuel_name).includes(q));
   const tbody=el('btTableRows');tbody.replaceChildren();
   el('btCountLabel').textContent=items.length+' of '+visible.length+' active tank(s)';
   if(!items.length){
     const tr=document.createElement('tr');const td=document.createElement('td');td.colSpan=7;
     td.className='text-center muted py-4';
     td.textContent=visible.length?'No tanks match your search.':'No tanks added yet. Use Add New Tank to create tanks for your selected fuels.';
     tr.appendChild(td);tbody.appendChild(tr);
   }
   items.forEach((tank,i)=>{
     const tr=document.createElement('tr');tr.style.cursor=can(3)?'pointer':'default';
     tr.appendChild(makeCell(i+1));
     const name=makeCell(tank.name);name.className='fw-semibold';
     if(Number(tank.capacity_litres)<=0){const flag=document.createElement('small');flag.className='text-warning d-block';flag.textContent='Capacity not configured';name.appendChild(flag);}
     tr.appendChild(name);tr.appendChild(makeCell(tank.fuel_name));
     tr.appendChild(makeCell(fmt(tank.capacity_litres)));
     tr.appendChild(makeCell({UNDERGROUND:'Underground',BOWSER:'Bowser',UNDECANTED:'Undecanted'}[tank.tank_type]||'Underground'));
     tr.appendChild(makeCell(tank.dip_chart_preset||'Not selected'));
     const actions=document.createElement('td');const wrap=document.createElement('div');wrap.className='d-flex gap-1 flex-wrap';
     const edit=button('', 'btn btn-sm btn-outline-primary','square-pen','Edit '+tank.name);edit.dataset.required='3';edit.addEventListener('click',ev=>{ev.stopPropagation();openEdit(tank.id);});
     const del=button('', 'btn btn-sm btn-outline-danger','trash-2','Move '+tank.name+' to inactive');del.dataset.required='4';
     del.addEventListener('click',ev=>{ev.stopPropagation();deactivateOne(tank);});
     wrap.append(edit,del);actions.appendChild(wrap);tr.appendChild(actions);
     tr.addEventListener('click',()=>{if(can(3)&&!state.busy)openEdit(tank.id);});
     tbody.appendChild(tr);
   });
   if(!state.fuels.length)showMessage('No fuels are selected for this branch. Select your fuels under Settings → Bunk Master Setup → Fuel Types first.');
   else if(state.actions.length&&!can(2)&&!can(3)&&!can(4))
     showMessage('View-only access. Enable Create (2), Update (3), and Delete (4) in Roles & Permissions → Tanks.');
   else if(visible.some(t=>Number(t.capacity_litres)<=0))
     showMessage('Some tanks are awaiting capacity setup. Open Edit Tanks to enter the capacities before starting fuel operations.');
   else showMessage('');
   syncButtons();refreshIcons();
 }
 async function load(){
   setBusy(true);
   try{
     const result=await window.App.api('api/bunk-tanks.php?view=list');
     state.tanks=Array.isArray(result.data.tanks)?result.data.tanks:[];
     state.fuels=Array.isArray(result.data.selected_fuels)?result.data.selected_fuels:[];
     state.actions=(result.data.allowed_actions||[]).map(Number);
     render();
   }catch(err){state.actions=[];state.tanks=[];state.fuels=[];render();error(err);}
   finally{setBusy(false);}
 }
 function drawAdd(){
   const tbody=el('btAddRows');tbody.replaceChildren();
   for(const fuel of state.fuels){
     const tr=document.createElement('tr');tr.dataset.fuelId=String(fuel.id);
     tr.appendChild(makeCell(fuel.display_name||fuel.name));
     const td=document.createElement('td');const input=makeInput('number','form-control bt-add-count','0',
       {min:'0',max:'25',step:'1','aria-label':'Number of '+fuel.name+' tanks'});
     td.appendChild(input);tr.appendChild(td);tbody.appendChild(tr);
   }
 }
 function openAdd(){if(state.busy||!can(2)||!state.fuels.length)return;drawAdd();modal('btAddModal').show();}
 function drawEdit(filterId){
   state.editFilter=filterId??null;
   const items=active().filter(t=>!filterId||t.id===filterId);
   el('btEditModalTitle').textContent=filterId?'Edit Tank':'Edit Tanks';
   const tbody=el('btEditRows');tbody.replaceChildren();
   items.forEach((tank,i)=>{
     const tr=document.createElement('tr');tr.dataset.tankId=String(tank.id);
     tr.appendChild(makeCell(i+1));
     const nameCell=document.createElement('td');
     nameCell.appendChild(makeInput('text','form-control bt-edit-name',tank.name,{maxlength:'40',required:'required','aria-label':'Tank Name'}));tr.appendChild(nameCell);
     const fuelCell=document.createElement('td');fuelCell.appendChild(makeSelect('form-select bt-edit-fuel',
       state.fuels.map(f=>({value:f.id,label:f.display_name||f.name})),tank.fuel_type_id));tr.appendChild(fuelCell);
     const capacityCell=document.createElement('td');capacityCell.appendChild(makeInput('number','form-control bt-edit-capacity',
       tank.capacity_litres>0?tank.capacity_litres:'',{min:'0.001',max:'99999999.999',step:'0.001',required:'required',placeholder:'Capacity L'}));tr.appendChild(capacityCell);
     const openingCell=document.createElement('td');openingCell.appendChild(makeInput('number','form-control bt-edit-opening',
       tank.opening_litres,{min:'0',max:'99999999.999',step:'0.001','aria-label':'Opening litres'}));tr.appendChild(openingCell);
     const typeCell=document.createElement('td');typeCell.appendChild(makeSelect('form-select bt-edit-type',[
       {value:'UNDERGROUND',label:'Underground'}, {value:'BOWSER',label:'Bowser'}, {value:'UNDECANTED',label:'Undecanted'}
     ],tank.tank_type));tr.appendChild(typeCell);
     const chartCell=document.createElement('td');
     const chartSelect=makeSelect('form-select bt-edit-chart',[
       {value:'',label:'Select'},
       {value:'20KL',label:'20KL'},
       {value:'15KL',label:'15KL'},
       {value:'10K',label:'10K'}
     ],tank.dip_chart_preset||'');
     chartSelect.setAttribute('aria-label','DIP Calibration Chart preset for '+tank.name);
     chartCell.appendChild(chartSelect);tr.appendChild(chartCell);
     const dipCell=document.createElement('td');dipCell.appendChild(makeSelect('form-select bt-edit-show-dip',[
       {value:'1',label:'Show'},{value:'0',label:'Hide'}],tank.show_dip?'1':'0'));tr.appendChild(dipCell);
     tbody.appendChild(tr);
   });
   refreshIcons();
 }
 function openEdit(id){if(state.busy||!can(3)||!active().length)return;drawEdit(id);modal('btEditModal').show();}
 function drawDelete(){
   const tbody=el('btDeleteRows');tbody.replaceChildren();el('btSelectAllDelete').checked=false;
   active().forEach((tank,i)=>{
     const tr=document.createElement('tr');tr.dataset.id=String(tank.id);
     tr.appendChild(makeCell(i+1));tr.appendChild(makeCell(tank.name));tr.appendChild(makeCell(tank.fuel_name));tr.appendChild(makeCell(fmt(tank.capacity_litres)));
     const td=document.createElement('td');const input=document.createElement('input');input.type='checkbox';input.className='form-check-input bt-delete-check';
     input.checked=false;input.disabled=Number(tank.active_guns)>0;
     input.setAttribute('aria-label','Select '+tank.name);td.appendChild(input);
     if(input.disabled){const tip=document.createElement('small');tip.className='text-warning d-block';tip.textContent='Gun connected';td.appendChild(tip);}
     tr.appendChild(td);tbody.appendChild(tr);
   });
 }
 function openDelete(){if(state.busy||!can(4)||!active().length)return;drawDelete();modal('btDeleteModal').show();}
 function drawInactive(){
   const tbody=el('btInactiveRows');tbody.replaceChildren();
   const items=inactive();
   if(!items.length){const tr=document.createElement('tr');const td=document.createElement('td');td.colSpan=5;td.className='text-center muted py-4';td.textContent='No inactive tanks.';tr.appendChild(td);tbody.appendChild(tr);return;}
   items.forEach((t,i)=>{
     const tr=document.createElement('tr');tr.appendChild(makeCell(i+1));tr.appendChild(makeCell(t.name));tr.appendChild(makeCell(t.fuel_name));tr.appendChild(makeCell(fmt(t.capacity_litres)));
     const td=document.createElement('td');const restore=button('Restore','btn btn-sm btn-outline-success','rotate-ccw','Restore '+t.name);
     restore.disabled=!can(3)||state.busy;
     restore.addEventListener('click',()=>restoreTank(t));td.appendChild(restore);tr.appendChild(td);tbody.appendChild(tr);
   });refreshIcons();
 }
 async function call(operation,payload){
   setBusy(true);
   try{
     const r=await window.App.api('api/bunk-tanks.php',{method:'POST',body:{operation,...payload}});
     toast(r.message);await load();return r;
   }catch(err){error(err);return null;}
   finally{setBusy(false);}
 }
 async function deactivateOne(t){
   if(state.busy||!can(4))return;
   if(!window.confirm('Move '+t.name+' to Inactive Tanks? Historical records will be preserved.'))return;
   await call('deactivate',{id:t.id});
 }
 async function restoreTank(t){
   if(!can(3)||state.busy)return;
   if(!window.confirm('Restore '+t.name+' as an active tank?'))return;
   const r=await call('restore',{id:t.id});if(r)drawInactive();
 }
 function findBunkUrl(items){
   for(const item of items||[]){
     if(item.menu_path==='bunk-master-setup.php'&&typeof item.module_url==='string')return item.module_url;
     const nested=findBunkUrl(item.children||[]);if(nested)return nested;
   }return '';
 }
 function setupBunkUrl(items){
   const url=findBunkUrl(items);
   if(/^module-dashboard\.php\?section=[A-Za-z0-9_-]{16,512}$/.test(url)){
     state.bunkUrl=url;el('btBack').href=url;
   }
 }
 document.addEventListener('fuel:sidebar-loaded',ev=>setupBunkUrl(ev.detail.menus||[]));
 document.addEventListener('DOMContentLoaded',async()=>{
   if(!window.App||!window.bootstrap||!window.bootstrap.Modal){showMessage('Application scripts or Bootstrap modals could not initialize.');return;}
   el('btAddButton').addEventListener('click',openAdd);
   el('btEditAll').addEventListener('click',()=>openEdit(null));
   el('btDeleteButton').addEventListener('click',openDelete);
   el('btInactiveButton').addEventListener('click',()=>{drawInactive();modal('btInactiveModal').show();});
   el('btFilter').addEventListener('input',render);
   el('btRefresh').addEventListener('click',load);
   el('btContinue').addEventListener('click',()=>{window.location.href=state.bunkUrl;});
   el('btAddForm').addEventListener('submit',async ev=>{
     ev.preventDefault();if(!can(2)||state.busy)return;
     const counts=[...el('btAddRows').querySelectorAll('tr')].map(row=>({fuel_type_id:Number(row.dataset.fuelId),count:Number(row.querySelector('input').value||0)}));
     if(!counts.some(x=>x.count>0)){toast('Enter at least one tank count.','danger');return;}
     const r=await call('bulk_create',{counts});
     if(r){modal('btAddModal').hide();if(Array.isArray(r.data.created_ids)&&r.data.created_ids.length){
       el('btAddModal').addEventListener('hidden.bs.modal',()=>openEdit(null),{once:true});
     }}
   });
   el('btEditForm').addEventListener('submit',async ev=>{
     ev.preventDefault();if(!can(3)||state.busy)return;
     const tanks=[...el('btEditRows').querySelectorAll('tr')].map(row=>({
       id:Number(row.dataset.tankId),name:row.querySelector('.bt-edit-name').value,
       fuel_type_id:Number(row.querySelector('.bt-edit-fuel').value),
       capacity_litres:row.querySelector('.bt-edit-capacity').value,
       opening_litres:row.querySelector('.bt-edit-opening').value||'0',
       tank_type:row.querySelector('.bt-edit-type').value,
       dip_chart_preset:row.querySelector('.bt-edit-chart').value,
       show_dip:row.querySelector('.bt-edit-show-dip').value==='1'
     }));
     const r=await call('bulk_update',{tanks});
     if(r)modal('btEditModal').hide();
   });
   el('btSelectAllDelete').addEventListener('change',ev=>{
     el('btDeleteRows').querySelectorAll('.bt-delete-check:not(:disabled)').forEach(c=>c.checked=ev.target.checked);
   });
   el('btDeleteForm').addEventListener('submit',async ev=>{
     ev.preventDefault();if(!can(4)||state.busy)return;
     const ids=[...el('btDeleteRows').querySelectorAll('tr')].filter(row=>row.querySelector('.bt-delete-check:checked')).map(row=>Number(row.dataset.id));
     if(!ids.length){toast('Select at least one tank to move to inactive.','danger');return;}
     if(!window.confirm('Move '+ids.length+' tank(s) to Inactive Tanks?'))return;
     const r=await call('bulk_delete',{ids});if(r)modal('btDeleteModal').hide();
   });
   await load();
   try{const nav=await App.api('api/sidebar.php?page=bunk-tanks.php');setupBunkUrl(nav.data.menus||[]);}catch(err){}
   refreshIcons();
 });
})();
</script>
</section>
<?php require __DIR__.'/include/footer.php'; ?>
</main></div>
</body></html>
