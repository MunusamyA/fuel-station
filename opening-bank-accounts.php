<?php
/** Fuel Station ERP | Settings > Set Opening Balance > Bank Account. */
declare(strict_types=1);
require_once __DIR__ . '/include/web-config.php';
$pageTitle = 'Bank Opening Balance';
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
 <div><h1>Bank Opening Balance</h1><p>Settings / Set Opening Balance / Bank Account</p></div>
 <div class="buttons d-flex flex-wrap gap-2 justify-content-end">
  <button type="button" class="btn btn-primary" id="obaOpen" disabled><i data-lucide="landmark"></i> Set Opening Balance</button>
  <button type="button" class="btn btn-outline-secondary" id="obaRefresh"><i data-lucide="refresh-cw"></i> Refresh</button>
 </div>
</div>
<div class="card mb-3">
 <div class="card-header d-flex align-items-center justify-content-between gap-2 flex-wrap">
  <div><h2>Available Bank Accounts</h2><p>Opening balances for banks configured at the current branch.</p></div>
  <span class="badge bg-secondary" id="obaCount">0 banks</span>
 </div>
 <div class="card-body">
  <div class="alert alert-warning" id="obaMessage" role="alert" hidden></div>
  <div class="table-responsive"><table class="table table-hover align-middle">
   <thead class="table-light"><tr><th>SL No</th><th>Bank Name</th><th>Opening Date</th><th>Signed Opening Balance (₹)</th></tr></thead>
   <tbody id="obaListRows"><tr><td colspan="4" class="text-center muted py-4">Loading bank accounts...</td></tr></tbody>
  </table></div>
  <p class="small muted">Bank opening balances represent the closing position of the selected date and become the brought-forward balance on the next day. They are not receipts or deposits.</p>
  <div class="d-flex flex-wrap justify-content-end gap-2 mt-3">
    <a class="btn btn-outline-secondary" id="obaBack" href="module-dashboard.php"><i data-lucide="arrow-left"></i> Set Opening Balance</a>
    <button type="button" class="btn btn-primary" id="obaEdit" disabled><i data-lucide="square-pen"></i> Edit Opening Balances</button>
  </div>
 </div>
</div>
<?php require __DIR__ . '/model/opening-bank-accounts-modals.php'; ?>
<script>
(function(){
 'use strict';
 const e=id=>document.getElementById(id);
 const state={banks:[], actions:[], revision:'', today:'', busy:false, backUrl:'module-dashboard.php', initialized:false};
 const canUpdate=()=>state.actions.includes(3);
 const icons=()=>{if(window.lucide)window.lucide.createIcons();};
 function toast(message,type='success'){
   if(window.showToast) window.showToast(message,{type:type,duration:3});
 }
 function notice(id,message){const el=e(id);if(!el)return;el.textContent=message||'';el.hidden=!message;}
 function displayDate(value){
   if(!/^\d{4}-\d{2}-\d{2}$/.test(value||''))return 'Not set';
   const [y,m,d]=value.split('-');return `${d}-${m}-${y}`;
 }
 function formatMoney(text){
   if(text===null||text===undefined)return '—';
   const n=Number(text);
   if(!Number.isFinite(n))return String(text);
   return (n<0?'−':'')+'₹'+Math.abs(n).toLocaleString('en-IN',{minimumFractionDigits:2,maximumFractionDigits:2});
 }
 function setBusy(yes){
   state.busy=Boolean(yes);
   e('obaOpen').disabled=state.busy||!canUpdate()||!state.banks.length;
   e('obaEdit').disabled=state.busy||!canUpdate()||!state.banks.length;
   e('obaSave').disabled=state.busy||!canUpdate()||!state.banks.length;
   e('obaRefresh').disabled=state.busy;
   e('obaForm').querySelectorAll('input,button.oba-side').forEach(x=>x.disabled=state.busy||!canUpdate());
 }
 function create(tag,cls='',text){
   const el=document.createElement(tag);if(cls)el.className=cls;
   if(text!==undefined)el.textContent=String(text);return el;
 }
 function renderList(){
   const rows=e('obaListRows');rows.replaceChildren();
   e('obaCount').textContent=state.banks.length+' bank'+(state.banks.length===1?'':'s');
   if(!state.banks.length){
     const tr=create('tr'),td=create('td','text-center muted py-4','No active banks. Configure Settings → Bunk Master Setup → Bank Accounts first.');
     td.colSpan=4;tr.append(td);rows.append(tr);return;
   }
   state.banks.forEach((bank,i)=>{
     const tr=create('tr');
     tr.append(create('td','',i+1));
     const name=create('td');name.append(create('strong','',bank.name));
     name.append(create('small','d-block muted',bank.account_type+(bank.account_id?' · Linked account':' · Bank master only')));
     tr.append(name);
     tr.append(create('td','',displayDate(bank.stored_date)));
     tr.append(create('td','fw-semibold',formatMoney(bank.signed_amount)));
     rows.append(tr);
   });
 }
 function sideButton(button,side){
   button.dataset.side=side;
   button.textContent=side==='credit'?'Credit (−)':'Debit (+)';
   button.className='btn btn-sm oba-side '+(side==='credit'?'btn-danger':'btn-success');
   button.setAttribute('aria-label','Change bank opening balance type. Currently '+(side==='credit'?'Credit negative':'Debit positive'));
   button.setAttribute('aria-pressed',side==='credit'?'true':'false');
 }
 function renderForm(){
   const rows=e('obaEditRows');rows.replaceChildren();
   if(!state.banks.length){
     const tr=create('tr'),td=create('td','text-center muted py-4','No active bank accounts.');td.colSpan=4;tr.append(td);rows.append(tr);return;
   }
   const dates=state.banks.map(x=>x.stored_date).filter(Boolean);
   e('obaDate').value=dates.length && dates.every(x=>x===dates[0])?dates[0]:state.today;
   e('obaDate').max=state.today;
   state.banks.forEach((bank,index)=>{
     const tr=create('tr');tr.dataset.key=bank.key;
     tr.append(create('td','',index+1));
     const name=create('td');name.append(create('strong','',bank.name));
     name.append(create('small','d-block muted',bank.account_type));
     if(bank.stored_date)name.append(create('small','d-block muted','Saved: '+displayDate(bank.stored_date)));
     if(bank.pending_migration)name.append(create('small','d-block text-warning','Previous bank-name balance; save again to link the real account'));
     tr.append(name);
     const amountTd=create('td');
     const input=create('input','form-control oba-amount');
     input.type='text';input.inputMode='decimal';input.maxLength=18;
     input.placeholder='Enter amount';
     input.setAttribute('aria-label','Opening balance for '+bank.name);
     input.value=bank.signed_amount===null||bank.signed_amount===undefined?'':String(bank.signed_amount).replace(/^-/, '');
     amountTd.append(input);tr.append(amountTd);
     const typeTd=create('td');
     const button=create('button');button.type='button';
     sideButton(button,bank.signed_amount!==null&&String(bank.signed_amount).startsWith('-')?'credit':'debit');
     button.addEventListener('click',()=>sideButton(button,button.dataset.side==='credit'?'debit':'credit'));
     typeTd.append(button);tr.append(typeTd);rows.append(tr);
   });
   icons();setBusy(state.busy);
 }
 function openEditor(){
   if(!canUpdate()){toast('Update permission required for Bank Opening Balance.','warning');return;}
   if(!state.banks.length){toast('Add a bank in Bunk Master Setup first.','warning');return;}
   notice('obaModalError','');renderForm();
   bootstrap.Modal.getOrCreateInstance(e('obaEditModal')).show();
 }
 async function load(){
   notice('obaMessage','');setBusy(true);
   try{
     const response=await App.api('api/opening-bank-accounts.php');
     const data=response.data||{};
     state.banks=Array.isArray(data.banks)?data.banks:[];
     state.actions=Array.isArray(data.allowed_actions)?data.allowed_actions.map(Number):[];
     state.revision=String(data.revision||'');state.today=String(data.today||'');
     renderList();
     if(!canUpdate())notice('obaMessage','View-only access. Enable Update permission for Bank Account Opening Balance under Roles & Permissions.');
   }catch(err){state.banks=[];state.actions=[];renderList();notice('obaMessage',err.message||'Unable to load bank balances.');toast(err.message||'Unable to load bank balances.','danger');}
   finally{setBusy(false);icons();}
 }
 function findBack(items){
   for(const item of items||[]){
     if(item.menu_path==='set-opening-balance' && typeof item.module_url==='string')return item.module_url;
     const found=findBack(item.children||[]);if(found)return found;
   }
   return '';
 }
 async function resolveBack(){
   try{
     const r=await App.api('api/sidebar.php?page=opening-bank-accounts.php');
     const url=findBack((r.data||{}).menus||[]);
     if(/^module-dashboard\.php\?section=[A-Za-z0-9_-]{16,512}$/.test(url)){
       state.backUrl=url;e('obaBack').href=url;
     }
   }catch(err){}
 }
 document.addEventListener('DOMContentLoaded',async()=>{
   const ids=['obaOpen','obaEdit','obaRefresh','obaForm','obaSave','obaDate','obaEditRows','obaListRows','obaWarningOk','obaWarningModal','obaEditModal'];
   const missing=ids.filter(id=>!e(id));
   if(missing.length){console.error('Bank Opening Balance UI incomplete; missing:',missing);return;}
   if(!window.App||!window.bootstrap||!window.bootstrap.Modal){notice('obaMessage','Application or Bootstrap could not initialize.');return;}
   e('obaOpen').addEventListener('click',openEditor);
   e('obaEdit').addEventListener('click',openEditor);
   e('obaRefresh').addEventListener('click',load);
   e('obaForm').addEventListener('submit',async event=>{
     event.preventDefault();if(state.busy||!canUpdate())return;
     const date=e('obaDate').value;
     if(!date){notice('obaModalError','Select an opening balance date.');return;}
     const items=[...e('obaEditRows').querySelectorAll('tr[data-key]')].map(row=>({
       key:row.dataset.key,
       amount:row.querySelector('.oba-amount').value.trim(),
       side:row.querySelector('.oba-side').dataset.side
     }));
     if(!items.some(x=>x.amount!=='')){notice('obaModalError','Enter at least one opening balance amount.');return;}
     const invalid=items.some(x=>x.amount!==''&&!/^(?:0|[1-9][0-9]{0,13})(?:\.[0-9]{1,2})?$/.test(x.amount));
     if(invalid){notice('obaModalError','Enter positive amounts with up to two decimals. Use Debit/Credit to set the sign.');return;}
     if(state.banks.some(x=>x.stored_date&&x.stored_date!==date) &&
        !window.confirm('This changes the opening baseline date for any bank with a filled amount. Continue?'))return;
     setBusy(true);notice('obaModalError','');
     try{
       const result=await App.api('api/opening-bank-accounts.php',{method:'POST',body:{operation:'save',date,items,revision:state.revision}});
       bootstrap.Modal.getOrCreateInstance(e('obaEditModal')).hide();
       toast(result.message||'Bank opening balances saved.');await load();
     }catch(err){notice('obaModalError',err.message||'Unable to save.');toast(err.message||'Unable to save bank balances.','danger');}
     finally{setBusy(false);}
   });
   const warningModal=bootstrap.Modal.getOrCreateInstance(e('obaWarningModal'),{backdrop:'static',keyboard:false});
   e('obaWarningModal').addEventListener('hidden.bs.modal',()=>{
     if(canUpdate()&&state.banks.length)openEditor();
   },{once:true});
   await load();
   await resolveBack();
   warningModal.show();icons();
 });
})();
</script>
</section>
<?php require __DIR__ . '/include/footer.php'; ?>
</main></div>
</body></html>
