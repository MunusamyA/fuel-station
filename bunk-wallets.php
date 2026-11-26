<?php
/** Fuel Station ERP | Settings > Bunk Master Setup > Wallets */
declare(strict_types=1);
require_once __DIR__.'/include/web-config.php';
$pageTitle='Bunk Wallets';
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
 <div><h1>Wallets</h1><p>Settings / Bunk Master Setup / Wallets</p></div>
 <div class="buttons d-flex flex-wrap gap-2 justify-content-end">
  <button type="button" class="btn btn-primary" id="bwAddButton" disabled title="Loading permissions"><i data-lucide="plus-circle"></i> Add New Wallet</button>
  <button type="button" class="btn btn-outline-secondary" id="bwRefresh"><i data-lucide="refresh-cw"></i> Refresh</button>
 </div>
</div>
<div class="row row-cols-2 row-cols-md-4 g-3 mb-3">
 <div class="col"><div class="card kpi-card h-100"><div class="card-body d-flex align-items-center gap-3"><span class="kpi-icon blue"><i data-lucide="wallet"></i></span><div><div class="kpi-label">Active Wallets</div><div class="kpi-value" id="bwActiveCount">0</div></div></div></div></div>
 <div class="col"><div class="card kpi-card h-100"><div class="card-body d-flex align-items-center gap-3"><span class="kpi-icon orange"><i data-lucide="archive"></i></span><div><div class="kpi-label">Inactive Wallets</div><div class="kpi-value" id="bwInactiveCount">0</div></div></div></div></div>
 <div class="col"><div class="card kpi-card h-100"><div class="card-body d-flex align-items-center gap-3"><span class="kpi-icon green"><i data-lucide="layers"></i></span><div><div class="kpi-label">Providers</div><div class="kpi-value" id="bwProvidersCount">0</div></div></div></div></div>
 <div class="col"><div class="card kpi-card h-100"><div class="card-body d-flex align-items-center gap-3"><span class="kpi-icon teal"><i data-lucide="landmark"></i></span><div><div class="kpi-label">Linked to Banks</div><div class="kpi-value" id="bwBankCount">0</div></div></div></div></div>
</div>
<div class="card mb-3">
 <div class="card-header d-flex align-items-center justify-content-between flex-wrap gap-2">
  <div><h2>Available Wallets</h2><p>Digital payment wallets and UPI providers enabled at this bunk.</p></div>
  <button type="button" class="btn btn-outline-secondary" id="bwInactiveButton"><i data-lucide="archive"></i> Inactive List (<span id="bwInactiveLabel">0</span>)</button>
 </div>
 <div class="card-body">
  <div class="alert alert-warning" id="bwMessage" role="alert" hidden></div>
  <div class="row row-cols-1 row-cols-md-2 row-cols-xl-3 g-3" id="bwWalletCards"><div class="col"><p class="muted">Loading wallets...</p></div></div>
  <div class="d-flex flex-wrap justify-content-end gap-2 mt-4">
   <a class="btn btn-outline-secondary" href="bunk-swiping-machines.php"><i data-lucide="arrow-left"></i> Back</a>
   <button type="button" class="btn btn-primary" id="bwContinue"><i data-lucide="check-circle"></i> Continue</button>
  </div>
 </div>
</div>
<?php require __DIR__.'/model/bunk-wallets-modals.php'; ?>
<script>
(function(){
'use strict';
const $=id=>document.getElementById(id);
const state={data:{wallets:[],catalog:[],accounts:[],summary:{}},actions:[],busy:false,draft:new Set(),custom:[],page:0,pageSize:10,bunkUrl:'module-dashboard.php',pending:null};
const can=n=>state.actions.includes(n);
const active=()=>state.data.wallets.filter(w=>w.status===1);
const inactive=()=>state.data.wallets.filter(w=>w.status!==1);
const make=(tag,classes='',content)=>{const e=document.createElement(tag);if(classes)e.className=classes;if(content!==undefined)e.textContent=String(content);return e;};
const symbol=name=>{const e=make('i');e.dataset.lucide=name;return e;};
function icons(){if(window.lucide?.createIcons)window.lucide.createIcons();}
function modal(id){return window.bootstrap.Modal.getOrCreateInstance($(id),{backdrop:'static'});}
function message(value){$('bwMessage').textContent=value||'';$('bwMessage').hidden=!value;}
function toast(value,type='success'){if(typeof window.showToast==='function')window.showToast(value,{type,duration:3});else if(type==='danger')message(value);}
function err(e){const msg=e?.message||'Unable to complete request.';message(msg);toast(msg,'danger');}
function busy(value){state.busy=!!value;buttons();}
function buttons(){
 const rules=[['bwAddButton',2],['bwSelectSave',2],['bwEditSave',3]];
 for(const [id,n] of rules){const b=$(id);if(b)b.disabled=state.busy||!can(n);}
 for(const id of ['bwRefresh','bwInactiveButton','bwContinue','bwPrev','bwNext','bwCustomAdd','bwConfirmYes']){const b=$(id);if(b)b.disabled=state.busy;}
 $('bwAddButton').title=can(2)?'Choose wallets':'Create permission required';
 document.querySelectorAll('.bw-edit').forEach(e=>e.disabled=state.busy||!can(3));
 document.querySelectorAll('.bw-deactivate').forEach(e=>e.disabled=state.busy||!can(4));
 document.querySelectorAll('.bw-restore').forEach(e=>e.disabled=state.busy||!can(3));
}
async function load(){
 busy(true);
 try{const r=await App.api('api/bunk-wallets.php?view=list');state.data=r.data||state.data;
   state.actions=(state.data.allowed_actions||[]).map(Number);render();
 }catch(e){state.actions=[];render();err(e);}finally{busy(false);}
}
async function save(operation,payload){
 busy(true);
 try{const r=await App.api('api/bunk-wallets.php',{method:'POST',body:{operation,...payload}});
   await load();toast(r.message||'Saved.');return true;
 }catch(e){err(e);return false;}finally{busy(false);}
}
function actionButton(text,iconName,classes,callback){
 const b=make('button',classes);b.type='button';b.append(symbol(iconName),document.createTextNode(' '+text));b.addEventListener('click',callback);return b;
}
function render(){
 const s=state.data.summary||{};
 $('bwActiveCount').textContent=s.active??0;
 $('bwInactiveCount').textContent=s.inactive??0;
 $('bwProvidersCount').textContent=s.providers??0;
 $('bwBankCount').textContent=s.linked_banks??0;
 $('bwInactiveLabel').textContent=s.inactive??0;
 const target=$('bwWalletCards');target.replaceChildren();
 if(!active().length){const col=make('div','col');const card=make('div','card h-100');
  card.append(make('div','card-body text-center py-4 muted','No wallets selected. Use “Add New Wallet” to begin.'));
  col.append(card);target.append(col);
 }
 for(const w of active()){
   const col=make('div','col');const card=make('div','card h-100');const body=make('div','card-body');
   const top=make('div','d-flex align-items-center gap-3 mb-3');const mark=make('span','kpi-icon blue');mark.append(symbol('wallet'));
   const names=make('div');names.append(make('div','fw-semibold',w.wallet_name),make('div','small muted',w.provider_name));top.append(mark,names);body.append(top);
   body.append(make('p','small muted mb-2','Wallet Type: '+(w.wallet_type||'Bank')));
   if(w.upi_id)body.append(make('p','small muted mb-2','UPI: '+w.upi_id));
   if(w.bank_name)body.append(make('p','small muted mb-2','Linked bank: '+w.bank_name));
   const bar=make('div','d-flex flex-wrap gap-2 mt-3');
   const edit=actionButton('Edit','square-pen','btn btn-sm btn-outline-primary bw-edit',()=>openEdit(w));edit.disabled=!can(3);
   const del=actionButton('Deactivate','trash-2','btn btn-sm btn-outline-danger bw-deactivate',()=>confirmAction(w,'deactivate'));del.disabled=!can(4);
   bar.append(edit,del);body.append(bar);card.append(body);col.append(card);target.append(col);
 }
 if(state.actions.length&&!can(2)&&!can(3)&&!can(4))message('View-only access. Enable Create, Update or Delete in Roles & Permissions to manage wallets.');
 else message('');
 buttons();icons();
}
function catalog(){
 const all=[...(state.data.catalog||[]),...state.custom,...state.data.wallets.map(w=>w.provider_name)];
 const seen=new Set();return all.filter(v=>{if(typeof v!=='string'||!v.trim())return false;const key=v.toLocaleLowerCase();if(seen.has(key))return false;seen.add(key);return true;});
}
function rows(){
 const q=$('bwSearch').value.trim().toLocaleLowerCase();const matches=catalog().filter(s=>s.toLocaleLowerCase().includes(q));
 const total=Math.max(1,Math.ceil(matches.length/state.pageSize));state.page=Math.max(0,Math.min(state.page,total-1));
 const first=state.page*state.pageSize;const page=matches.slice(first,first+state.pageSize);
 const body=$('bwSelectRows');body.replaceChildren();
 if(!page.length){const tr=make('tr');const td=make('td','text-center muted','No matching wallets');td.colSpan=2;tr.append(td);body.append(tr);}
 for(const name of page){
  const tr=make('tr');const td=make('td');const box=make('input','form-check-input');box.type='checkbox';box.checked=state.draft.has(name);
  box.setAttribute('aria-label','Select '+name);
  box.addEventListener('change',()=>{if(box.checked)state.draft.add(name);else state.draft.delete(name);$('bwSelectedCount').textContent=state.draft.size+' selected';});
  const text=make('td','',name);td.append(box);tr.append(td,text);body.append(tr);
 }
 $('bwSelectedCount').textContent=state.draft.size+' selected';
 $('bwPageLabel').textContent=`Showing ${matches.length?first+1:0}–${Math.min(first+state.pageSize,matches.length)} of ${matches.length}`;
 $('bwPrev').disabled=state.busy||state.page===0;$('bwNext').disabled=state.busy||state.page>=total-1;
 // Show custom-name only on the FINAL results page OR when the search finds no wallets.
 $('bwCustomSection').hidden=!(matches.length===0||state.page===total-1);
 icons();
}
function openSelect(){
 if(!can(2)||state.busy)return;
 state.page=0;state.custom=[];
 state.draft=new Set(active().map(w=>w.provider_name));$('bwSearch').value='';$('bwCustomName').value='';rows();modal('bwSelectModal').show();
}
function addCustom(){
 const input=$('bwCustomName');const name=input.value.trim().replace(/\s+/g,' ');
 if(!name||name.length>120||/[\x00-\x1F\x7F]/.test(name)){toast('Enter a valid wallet name (1 to 120 characters).','danger');return false;}
 const found=catalog().find(s=>s.toLocaleLowerCase()===name.toLocaleLowerCase());
 if(found){state.draft.add(found);toast('Already in list; wallet selected.');}
 else{state.custom.push(name);state.draft.add(name);toast('Custom wallet added to selection.');}
 input.value='';$('bwSearch').value='';state.page=999;rows();return true;
}
function openEdit(w){
 if(!can(3)||state.busy)return;
 $('bwEditId').value=w.id;$('bwEditName').value=w.wallet_name;
 $('bwEditProvider').value=w.provider_name;$('bwEditUpi').value=w.upi_id;
 $('bwEditMerchant').value=w.merchant_id;
 $('bwEditType').value=w.wallet_type==='Company'?'Company':'Bank';
 const select=$('bwEditBank');select.replaceChildren(new Option('Not linked',''));
 for(const a of state.data.accounts||[])select.append(new Option(a.label,String(a.id)));
 select.value=String(w.bank_account_id??'');modal('bwEditModal').show();
}
function drawInactive(){
 const body=$('bwInactiveRows');body.replaceChildren();
 if(!inactive().length){const tr=make('tr');const td=make('td','text-center muted','No inactive wallets');td.colSpan=3;tr.append(td);body.append(tr);}
 for(const w of inactive()){
  const tr=make('tr');tr.append(make('td','',w.wallet_name),make('td','',w.provider_name));
  const td=make('td');const b=actionButton('Restore','rotate-ccw','btn btn-sm btn-outline-success bw-restore',()=>confirmAction(w,'restore'));
  b.disabled=!can(3)||state.busy;td.append(b);tr.append(td);body.append(tr);
 }icons();
}
function confirmAction(w,operation){
 if(state.busy||!(operation==='restore'?can(3):can(4)))return;
 state.pending={id:w.id,operation};
 $('bwConfirmTitle').textContent=operation==='restore'?'Restore Wallet':'Deactivate Wallet';
 $('bwConfirmText').textContent=operation==='restore'?`Restore ${w.wallet_name} to active wallets?`:
   `Deactivate ${w.wallet_name}? Past payments are not deleted.`;
 $('bwConfirmYes').className=operation==='restore'?'btn btn-success':'btn btn-danger';
 modal('bwConfirmModal').show();
}
function findBunkUrl(items){for(const item of items||[]){if(item.menu_path==='bunk-master-setup.php'&&typeof item.module_url==='string')return item.module_url;const nested=findBunkUrl(item.children||[]);if(nested)return nested;}return '';}
function nav(items){const v=findBunkUrl(items);if(/^module-dashboard\.php\?section=[A-Za-z0-9_-]{16,512}$/.test(v))state.bunkUrl=v;}
document.addEventListener('fuel:sidebar-loaded',e=>nav(e.detail?.menus||[]));
document.addEventListener('DOMContentLoaded',async()=>{
 if(!window.App||!window.bootstrap?.Modal){message('Unable to load ERP application scripts or Bootstrap modals.');return;}
 const required=['bwAddButton','bwRefresh','bwInactiveButton','bwContinue','bwSelectForm','bwEditForm',
 'bwSearch','bwPrev','bwNext','bwCustomAdd','bwSelectRows','bwEditType','bwEditModal','bwSelectModal','bwInactiveModal','bwConfirmModal','bwConfirmYes'];
 const missing=required.filter(id=>!$(id));if(missing.length){message('Missing modal controls: '+missing.join(', '));return;}
 $('bwAddButton').addEventListener('click',openSelect);
 $('bwRefresh').addEventListener('click',load);
 $('bwInactiveButton').addEventListener('click',()=>{drawInactive();modal('bwInactiveModal').show();});
 $('bwContinue').addEventListener('click',()=>{window.location.href=state.bunkUrl;});
 $('bwSearch').addEventListener('input',()=>{state.page=0;rows();});
 $('bwPrev').addEventListener('click',()=>{if(state.page>0){state.page--;rows();}});
 $('bwNext').addEventListener('click',()=>{state.page++;rows();});
 $('bwCustomAdd').addEventListener('click',addCustom);
 $('bwCustomName').addEventListener('keydown',e=>{if(e.key==='Enter'){e.preventDefault();addCustom();}});
 $('bwSelectForm').addEventListener('submit',async e=>{
  e.preventDefault();if(state.busy||!can(2))return;
  if($('bwCustomName').value.trim()&&!addCustom())return;
  const names=[...state.draft];if(!names.length){toast('Select at least one wallet provider.','danger');return;}
  const ok=await save('add_selected',{providers:names});if(ok)modal('bwSelectModal').hide();
 });
 $('bwEditForm').addEventListener('submit',async e=>{
  e.preventDefault();if(state.busy||!can(3))return;
  const ok=await save('update',{id:Number($('bwEditId').value),wallet_name:$('bwEditName').value,
    provider_name:$('bwEditProvider').value,wallet_type:$('bwEditType').value,upi_id:$('bwEditUpi').value,
    merchant_id:$('bwEditMerchant').value,bank_account_id:$('bwEditBank').value});
  if(ok)modal('bwEditModal').hide();
 });
 $('bwConfirmYes').addEventListener('click',async()=>{
  if(!state.pending)return;const {id,operation}=state.pending;
  const ok=await save(operation,{id});if(ok){state.pending=null;modal('bwConfirmModal').hide();drawInactive();}
 });
 await load();
 try{const r=await App.api('api/sidebar.php?page=bunk-wallets.php');nav(r.data?.menus||[]);}catch(e){}
 icons();
});
})();
</script>
</section>
<?php require __DIR__.'/include/footer.php'; ?>
</main></div>
</body></html>
