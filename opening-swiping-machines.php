<?php
/** Fuel Station ERP | Settings > Set Opening Balance > Swiping Machine. */
declare(strict_types=1);
require_once __DIR__ . '/include/web-config.php';
$pageTitle = 'EDC Machine Opening Balance';
?>
<!doctype html>
<html lang="en"><head>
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
 <div><h1>EDC Machine Opening Balance</h1><p>Settings / Set Opening Balance / Swiping Machine</p></div>
 <div class="buttons d-flex flex-wrap gap-2 justify-content-end">
  <button type="button" class="btn btn-primary" id="oedcOpen" disabled><i data-lucide="credit-card"></i> Set Opening Balance</button>
  <button type="button" class="btn btn-outline-secondary" id="oedcRefresh"><i data-lucide="refresh-cw"></i> Refresh</button>
 </div>
</div>
<div class="card mb-3">
 <div class="card-header d-flex align-items-center justify-content-between gap-2 flex-wrap">
  <div><h2>EDC / Swiping Machine Opening Balances</h2><p>Unsettled card-machine dues brought forward for this branch.</p></div>
  <span class="badge bg-secondary" id="oedcCount">0 machines</span>
 </div>
 <div class="card-body">
  <div class="alert alert-warning" id="oedcMessage" role="alert" hidden></div>
  <div class="table-responsive"><table class="table table-hover align-middle">
   <thead class="table-light"><tr><th>SL No</th><th>EDC Machine</th><th>Opening Date</th><th>Due (+) Opening Balance (₹)</th></tr></thead>
   <tbody id="oedcListRows"><tr><td colspan="4" class="text-center muted py-4">Loading EDC machines...</td></tr></tbody>
  </table></div>
  <p class="small muted">Opening balances are amounts still due from the EDC provider at the end of the selected date, carried forward to the following day. They are not cash sales, receipts, or bank deposits.</p>
  <div class="d-flex flex-wrap justify-content-end gap-2 mt-3">
   <a class="btn btn-outline-secondary" id="oedcBack" href="module-dashboard.php"><i data-lucide="arrow-left"></i> Set Opening Balance</a>
   <button type="button" class="btn btn-primary" id="oedcEdit" disabled><i data-lucide="square-pen"></i> Edit Opening Balances</button>
  </div>
 </div>
</div>
<?php require __DIR__ . '/model/opening-swiping-machines-modals.php'; ?>
<script>
(function(){
 'use strict';
 const e=id=>document.getElementById(id);
 const state={machines:[],actions:[],revision:'',today:'',busy:false,backUrl:'module-dashboard.php'};
 const canUpdate=()=>state.actions.includes(3);
 function icons(){if(window.lucide)window.lucide.createIcons();}
 function toast(message,type='success'){
   if(typeof window.showToast==='function') window.showToast(message,{type,duration:3});
 }
 function notice(id,message){const el=e(id);if(!el)return;el.textContent=message||'';el.hidden=!message;}
 function displayDate(date){
   if(!/^\d{4}-\d{2}-\d{2}$/.test(date||''))return 'Not set';
   const [y,m,d]=date.split('-');return `${d}-${m}-${y}`;
 }
 function money(amount){
   if(amount===null||amount===undefined)return '—';
   const num=Number(amount);
   return Number.isFinite(num)?'₹'+num.toLocaleString('en-IN',{minimumFractionDigits:2,maximumFractionDigits:2}):String(amount);
 }
 function setBusy(value){
   state.busy=Boolean(value);
   ['oedcOpen','oedcEdit','oedcSave'].forEach(id=>e(id).disabled=state.busy||!canUpdate()||!state.machines.length);
   e('oedcRefresh').disabled=state.busy;
   e('oedcForm').querySelectorAll('input').forEach(x=>x.disabled=state.busy||!canUpdate());
 }
 function create(tag,cls='',text){
   const node=document.createElement(tag);if(cls)node.className=cls;
   if(text!==undefined)node.textContent=String(text);return node;
 }
 function renderList(){
   const body=e('oedcListRows');body.replaceChildren();
   e('oedcCount').textContent=state.machines.length+' machine'+(state.machines.length===1?'':'s');
   if(!state.machines.length){
     const tr=create('tr'),td=create('td','text-center muted py-4','No active EDC machines. Add them in Settings → Bunk Master Setup → Swiping Machines first.');
     td.colSpan=4;tr.append(td);body.append(tr);return;
   }
   state.machines.forEach((machine,i)=>{
     const tr=create('tr');tr.append(create('td','',i+1));
     const name=create('td');name.append(create('strong','',machine.name));
     name.append(create('small','d-block muted',machine.provider));
     tr.append(name);tr.append(create('td','',displayDate(machine.stored_date)));
     tr.append(create('td','fw-semibold',money(machine.amount)));body.append(tr);
   });
 }
 function renderForm(){
   const body=e('oedcEditRows');body.replaceChildren();
   const existing=state.machines.map(x=>x.stored_date).filter(Boolean);
   e('oedcDate').value=existing.length&&existing.every(x=>x===existing[0])?existing[0]:state.today;
   e('oedcDate').max=state.today;
   state.machines.forEach((machine,i)=>{
     const row=create('tr');row.dataset.id=String(machine.id);
     row.append(create('td','',i+1));
     const name=create('td');name.append(create('strong','',machine.name));
     name.append(create('small','d-block muted',machine.provider));
     if(machine.stored_date)name.append(create('small','d-block muted','Saved: '+displayDate(machine.stored_date)));
     row.append(name);
     const valueTd=create('td');
     const input=create('input','form-control oedc-amount');input.type='text';input.inputMode='decimal';input.maxLength=18;
     input.placeholder='Enter due amount';input.setAttribute('aria-label','Due opening balance for '+machine.name);
     input.value=machine.amount===null?'':String(machine.amount);
     valueTd.append(input);row.append(valueTd);
     const side=create('td');side.append(create('span','badge bg-danger','Due (+)'));row.append(side);
     body.append(row);
   });
   setBusy(state.busy);
 }
 function openEditor(){
   if(!canUpdate()){toast('Update permission required for EDC Opening Balance.','warning');return;}
   if(!state.machines.length){toast('Add EDC machines in Bunk Master Setup first.','warning');return;}
   notice('oedcModalError','');renderForm();
   bootstrap.Modal.getOrCreateInstance(e('oedcEditModal')).show();
 }
 async function load(){
   notice('oedcMessage','');setBusy(true);
   try{
     const response=await App.api('api/opening-swiping-machines.php');
     const data=response.data||{};
     state.machines=Array.isArray(data.machines)?data.machines:[];
     state.actions=Array.isArray(data.allowed_actions)?data.allowed_actions.map(Number):[];
     state.revision=String(data.revision||'');state.today=String(data.today||'');
     renderList();
     if(!canUpdate())notice('oedcMessage','View-only access. Enable Update permission for Swiping Machine Opening Balance under Roles & Permissions.');
   }catch(err){
     state.machines=[];state.actions=[];renderList();
     notice('oedcMessage',err.message||'Unable to load EDC opening balances.');
     toast(err.message||'Unable to load EDC opening balances.','danger');
   }finally{setBusy(false);icons();}
 }
 function findBack(items){
   for(const item of items||[]){
     if(item.menu_path==='set-opening-balance'&&typeof item.module_url==='string')return item.module_url;
     const found=findBack(item.children||[]);if(found)return found;
   }
   return '';
 }
 async function resolveBack(){
   try{
     const result=await App.api('api/sidebar.php?page=opening-swiping-machines.php');
     const url=findBack((result.data||{}).menus||[]);
     if(/^module-dashboard\.php\?section=[A-Za-z0-9_-]{16,512}$/.test(url)){
       state.backUrl=url;e('oedcBack').href=url;
     }
   }catch(err){}
 }
 document.addEventListener('DOMContentLoaded',async()=>{
   const required=['oedcOpen','oedcEdit','oedcRefresh','oedcSave','oedcDate',
      'oedcEditRows','oedcListRows','oedcForm','oedcWarningModal','oedcEditModal','oedcWarningOk'];
   const missing=required.filter(id=>!e(id));
   if(missing.length){console.error('EDC opening UI missing elements:',missing);return;}
   if(!window.App||!window.bootstrap||!window.bootstrap.Modal){
     notice('oedcMessage','Application or Bootstrap modal failed to initialize.');return;
   }
   e('oedcOpen').addEventListener('click',openEditor);
   e('oedcEdit').addEventListener('click',openEditor);
   e('oedcRefresh').addEventListener('click',load);
   e('oedcForm').addEventListener('submit',async event=>{
     event.preventDefault();if(state.busy||!canUpdate())return;
     const date=e('oedcDate').value;
     if(!date){notice('oedcModalError','Select the opening balance date.');return;}
     const items=[...e('oedcEditRows').querySelectorAll('tr[data-id]')].map(row=>({
       id:Number(row.dataset.id),amount:row.querySelector('.oedc-amount').value.trim()
     }));
     if(!items.some(x=>x.amount!=='')){
       notice('oedcModalError','Enter at least one due opening balance.');return;
     }
     if(items.some(x=>x.amount!==''&&!/^(?:0|[1-9][0-9]{0,13})(?:\.[0-9]{1,2})?$/.test(x.amount))){
       notice('oedcModalError','Enter amounts greater than or equal to zero, with up to two decimal places.');return;
     }
     if(state.machines.some(m=>m.stored_date&&m.stored_date!==date&&items.some(x=>x.id===m.id&&x.amount!==''))&&
        !window.confirm('This date replaces the previous baseline date for EDC machines with entered amounts. Continue?'))return;
     notice('oedcModalError','');setBusy(true);
     try{
       const res=await App.api('api/opening-swiping-machines.php',{method:'POST',body:{operation:'save',date,items,revision:state.revision}});
       bootstrap.Modal.getOrCreateInstance(e('oedcEditModal')).hide();
       toast(res.message||'EDC opening balances saved.');
       await load();
     }catch(err){
       notice('oedcModalError',err.message||'Unable to save EDC balances.');
       toast(err.message||'Unable to save EDC balances.','danger');
     }finally{setBusy(false);}
   });
   const warning=bootstrap.Modal.getOrCreateInstance(e('oedcWarningModal'),{backdrop:'static',keyboard:false});
   e('oedcWarningModal').addEventListener('hidden.bs.modal',()=>{
     if(canUpdate()&&state.machines.length)openEditor();
   },{once:true});
   await load();await resolveBack();warning.show();icons();
 });
})();
</script>
</section>
<?php require __DIR__ . '/include/footer.php'; ?>
</main></div>
</body></html>
