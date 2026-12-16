<?php
/** Fuel Station ERP | Settings > Bunk Master Setup > Swiping Machines */
declare(strict_types=1);
require_once __DIR__.'/include/web-config.php';
$pageTitle='Bunk Swiping Machines';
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
  <div><h1>Swiping Machines</h1><p>Settings / Bunk Master Setup / Swiping Machines</p></div>
  <div class="buttons d-flex gap-2 align-items-center flex-wrap justify-content-end">
    <button type="button" class="btn btn-outline-primary" id="bsmBankButton" disabled title="Loading permissions"><i data-lucide="landmark"></i> Add New Bank</button>
    <button type="button" class="btn btn-primary" id="bsmAddButton" disabled title="Loading permissions"><i data-lucide="plus-circle"></i> Add New EDC Machines</button>
    <button type="button" class="btn btn-outline-secondary" id="bsmRefresh"><i data-lucide="refresh-cw"></i> Refresh</button>
  </div>
</div>
<div class="row row-cols-2 row-cols-md-4 g-3 mb-3">
 <div class="col"><div class="card kpi-card h-100"><div class="card-body d-flex align-items-center gap-3"><span class="kpi-icon blue"><i data-lucide="credit-card"></i></span><div><div class="kpi-label">Active EDC Machines</div><div class="kpi-value" id="bsmActiveCount">0</div></div></div></div></div>
 <div class="col"><div class="card kpi-card h-100"><div class="card-body d-flex align-items-center gap-3"><span class="kpi-icon orange"><i data-lucide="archive"></i></span><div><div class="kpi-label">Inactive Machines</div><div class="kpi-value" id="bsmInactiveCount">0</div></div></div></div></div>
 <div class="col"><div class="card kpi-card h-100"><div class="card-body d-flex align-items-center gap-3"><span class="kpi-icon green"><i data-lucide="landmark"></i></span><div><div class="kpi-label">Bank Cards</div><div class="kpi-value" id="bsmBankCardCount">0</div></div></div></div></div>
 <div class="col"><div class="card kpi-card h-100"><div class="card-body d-flex align-items-center gap-3"><span class="kpi-icon teal"><i data-lucide="building-2"></i></span><div><div class="kpi-label">Company Cards</div><div class="kpi-value" id="bsmCompanyCardCount">0</div></div></div></div></div>
</div>
<div class="card mb-3">
 <div class="card-header d-flex justify-content-between align-items-center gap-2 flex-wrap">
   <div><h2>Available EDC Machines</h2><p>Card Name, Card Type and settlement details for this branch. Machines are shown using your ERP theme, without logos or image files.</p></div>
   <button type="button" class="btn btn-outline-secondary" id="bsmInactiveButton"><i data-lucide="archive"></i> Inactive List (<span id="bsmInactiveLabel">0</span>)</button>
 </div>
 <div class="card-body">
  <div class="alert alert-warning" hidden id="bsmMessage" role="alert"></div>
  <div class="row row-cols-1 row-cols-md-2 row-cols-xl-3 g-3" id="bsmMachineCards"><div class="col"><p class="muted">Loading EDC machines...</p></div></div>
  <div class="mt-3" id="bsmBankProviderContainer" hidden>
   <div class="small fw-semibold mb-2">Configured bank / company providers</div>
   <div id="bsmBankBadges" class="d-flex flex-wrap gap-2"></div>
  </div>
  <div class="d-flex flex-wrap justify-content-end align-items-center gap-2 mt-4">
    <a class="btn btn-outline-secondary" href="bunk-guns.php"><i data-lucide="arrow-left"></i> Back</a>
    <button class="btn btn-primary" id="bsmComplete" type="button"><i data-lucide="check-circle"></i> Complete</button>
  </div>
 </div>
</div>
<?php require __DIR__.'/model/bunk-swiping-machines-modals.php'; ?>
<script>
(function(){
'use strict';
const $=id=>document.getElementById(id);
const state={data:{machines:[],accounts:[],bank_providers:[],catalog:{bank_options:[],edc_options:[]},summary:{}},actions:[],busy:false,bankDraft:new Set(),edcDraft:new Set(),bankPage:0,edcPage:0,bunkUrl:'module-dashboard.php',edcStep:1};
const can=id=>state.actions.includes(id);
const active=()=>state.data.machines.filter(m=>m.status===1);
const inactive=()=>state.data.machines.filter(m=>m.status!==1);
const make=(tag,cls,text)=>{const n=document.createElement(tag);if(cls)n.className=cls;if(text!==undefined)n.textContent=String(text);return n;};
const icon=name=>{const n=make('i');n.dataset.lucide=name;return n;};
const modal=id=>bootstrap.Modal.getOrCreateInstance($(id),{backdrop:'static'});
function refreshIcons(){if(window.lucide&&typeof lucide.createIcons==='function')lucide.createIcons();}
function showMessage(message){$('bsmMessage').textContent=message||'';$('bsmMessage').hidden=!message;}
function toast(message,type='success'){if(typeof window.showToast==='function')window.showToast(message,{type,duration:3});else if(type==='danger')showMessage(message);}
function error(e){const msg=e?.message||'Request failed.';showMessage(msg);toast(msg,'danger');}
function busy(val){state.busy=!!val;syncButtons();}
function syncButtons(){
  const ids=[['bsmBankButton',3],['bsmAddButton',2],['bsmBankSave',3],['bsmAddSave',2],['bsmEditSave',3],['bsmBankCustomAdd',3],['bsmEdcCustomAdd',2]];
  // Optional controls may be absent if an older modal partial is still installed.
  for(const [id,permission] of ids){const el=$(id);if(el)el.disabled=state.busy||!can(permission);}
  for(const id of ['bsmRefresh','bsmInactiveButton','bsmComplete','bsmAddNext','bsmAddPrevious']){
    const el=$(id);if(el)el.disabled=state.busy;
  }
  $('bsmBankButton').title=!can(3)?'Update permission required':'Choose bank and company providers';
  $('bsmAddButton').title=!can(2)?'Create permission required':'Add swiping machine';
  document.querySelectorAll('.bsm-edit-btn').forEach(b=>b.disabled=state.busy||!can(3));
  document.querySelectorAll('.bsm-delete-btn').forEach(b=>b.disabled=state.busy||!can(4));
  document.querySelectorAll('.bsm-restore-btn').forEach(b=>b.disabled=state.busy||!can(3));
}
function button(cls,name,text){const b=make('button',cls);b.type='button';b.append(icon(name),document.createTextNode(' '+text));return b;}
function render(){
  const s=state.data.summary||{};
  $('bsmActiveCount').textContent=s.active??0;$('bsmInactiveCount').textContent=s.inactive??0;
  $('bsmBankCardCount').textContent=s.bank_cards??0;$('bsmCompanyCardCount').textContent=s.company_cards??0;
  $('bsmInactiveLabel').textContent=s.inactive??0;
  const wrap=$('bsmMachineCards');wrap.replaceChildren();
  if(!active().length){const col=make('div','col');const box=make('div','card h-100');
     const body=make('div','card-body text-center py-4 muted','No active EDC machines. Click “Add New EDC Machines” to begin.');
     box.append(body);col.append(box);wrap.append(col);
  }
  for(const m of active()){
    const col=make('div','col');const card=make('div','card h-100');const body=make('div','card-body');
    const title=make('div','d-flex align-items-center gap-2 mb-2');
    const badge=make('span','kpi-icon blue');badge.append(icon('credit-card'));
    const heading=make('div');heading.append(make('div','fw-semibold',m.machine_name),make('div','small muted',m.provider_name));
    title.append(badge,heading);
    body.append(title);
    const details=make('div','d-flex flex-wrap gap-2 align-items-center mb-3');
    details.append(make('span','badge bg-secondary',m.card_type),make('span','small muted','Terminal: '+m.terminal_id));
    body.append(details);
    if(m.bank_name)body.append(make('p','small muted mb-3','Settlement: '+m.bank_name));
    const controls=make('div','d-flex flex-wrap gap-2');
    const edit=button('btn btn-sm btn-outline-primary bsm-edit-btn','square-pen','Edit');edit.disabled=!can(3);edit.addEventListener('click',()=>openEdit(m));
    const del=button('btn btn-sm btn-outline-danger bsm-delete-btn','trash-2','Deactivate');del.disabled=!can(4);del.addEventListener('click',()=>changeStatus(m,'deactivate'));
    controls.append(edit,del);body.append(controls);card.append(body);col.append(card);wrap.append(col);
  }
  const names=state.data.bank_providers||[];const holder=$('bsmBankBadges');holder.replaceChildren();
  for(const name of names)holder.append(make('span','badge bg-secondary',name));
  $('bsmBankProviderContainer').hidden=!names.length;
  if(state.actions.length&&!can(2)&&!can(3)&&!can(4))showMessage('View-only access. Enable Create / Update / Delete for Swiping Machines in Roles & Permissions.');
  else showMessage('');
  syncButtons();refreshIcons();
}
async function load(){
  busy(true);try{const r=await App.api('api/bunk-swiping-machines.php?view=list');
    state.data=r.data||state.data;state.actions=(r.data?.allowed_actions||[]).map(Number);render();
  }catch(e){state.actions=[];render();error(e);}finally{busy(false);}
}
async function save(operation,payload){
  busy(true);try{const r=await App.api('api/bunk-swiping-machines.php',{method:'POST',body:{operation,...payload}});
     await load();toast(r.message||'Saved.');return true;
  }catch(e){error(e);return false;}finally{busy(false);}
}
function unique(values){
  const seen=new Set(), names=[];
  for(const value of values){
    if(typeof value!=='string')continue;
    const name=value.trim(), key=name.toLocaleLowerCase();
    if(!name||seen.has(key))continue;
    seen.add(key);names.push(name);
  }
  return names;
}
function accountSelect(current){const sel=make('select','form-select');sel.append(new Option('No settlement bank linked',''));
  for(const b of state.data.accounts||[])sel.append(new Option(b.label,String(b.id)));
  sel.value=String(current??'');return sel;
}
function paginate(items,page,perPage){const total=Math.max(1,Math.ceil(items.length/perPage));return {total,page:Math.min(Math.max(page,0),total-1),rows:items.slice(Math.max(0,page)*perPage,(Math.max(0,page)+1)*perPage)};}
// One common provider catalog: built-in options + saved bank choices + actual machines +
// current unsaved selections. No additional database table is necessary.
function commonProviders(){return [...(state.data.bank_providers||[]),...(state.data.machines||[]).map(m=>m.provider_name)];}
function bankCatalog(){return unique([...(state.data.catalog?.bank_options||[]),...commonProviders(),...state.bankDraft]);}
function edcCatalog(){return unique([...(state.data.catalog?.edc_options||[]),...commonProviders(),...state.edcDraft]);}
function addCustomProvider(which){
  const bank=which==='bank';
  const input=$(bank?'bsmBankCustom':'bsmEdcCustom');
  const draft=bank?state.bankDraft:state.edcDraft;
  const name=input.value.trim().replace(/\s+/g,' ');
  if(!name){input.focus();return false;}
  if(name.length>120||/[\x00-\x1F\x7F]/.test(name)){
    toast('Provider name must contain 1 to 120 valid characters.','danger');input.focus();return false;
  }
  const available=bank?bankCatalog():edcCatalog();
  const existing=available.find(v=>v.toLocaleLowerCase()===name.toLocaleLowerCase());
  const selectedName=existing||name;
  if(bank&&draft.size>=100&&!draft.has(selectedName)){
    toast('A maximum of 100 bank/provider names can be saved.','danger');return false;
  }
  if(!bank&&draft.size>=25&&!draft.has(selectedName)){
    toast('A maximum of 25 EDC machines can be added at once.','danger');return false;
  }
  draft.add(selectedName);input.value='';
  // Show the new name among the last-page options, visibly checked.
  if(bank){$('bsmBankSearch').value='';state.bankPage=999999;}
  else {$('bsmEdcSearch').value='';state.edcPage=999999;}
  renderChoices(which);toast(selectedName+' added to selection.');return true;
}
function acceptTypedCustom(which){
  const input=$(which==='bank'?'bsmBankCustom':'bsmEdcCustom');
  if(!input.value.trim())return true;
  return addCustomProvider(which);
}
function renderChoices(which){
   const bank=which==='bank';const draft=bank?state.bankDraft:state.edcDraft;
   const filter=bank?$('bsmBankSearch').value:$('bsmEdcSearch').value;
   const all=bank?bankCatalog():edcCatalog();const filtered=all.filter(name=>name.toLocaleLowerCase().includes(filter.toLocaleLowerCase()));
   const pag=paginate(filtered,bank?state.bankPage:state.edcPage,10);
   if(bank)state.bankPage=pag.page;else state.edcPage=pag.page;
   const body=$(bank?'bsmBankRows':'bsmEdcRows');body.replaceChildren();
   for(const name of pag.rows){const tr=make('tr');const td=make('td');const chk=make('input','form-check-input');chk.type='checkbox';chk.checked=draft.has(name);
     chk.setAttribute('aria-label','Select '+name);
     chk.addEventListener('change',()=>{if(chk.checked)draft.add(name);else draft.delete(name);updateSelectedCount();});
     td.append(chk);tr.append(td,make('td','',name));body.append(tr);
   }
   if(!pag.rows.length){const tr=make('tr');const td=make('td','text-center muted py-3','No matching providers. You can enter a custom provider below.');td.colSpan=2;tr.append(td);body.append(tr);}
   $(bank?'bsmBankPageLabel':'bsmEdcPageLabel').textContent='Showing '+(filtered.length?pag.page*10+1:0)+'–'+Math.min(filtered.length,(pag.page+1)*10)+' of '+filtered.length;
   $(bank?'bsmBankPrev':'bsmEdcPrev').disabled=pag.page===0;
   $(bank?'bsmBankNext':'bsmEdcNext').disabled=pag.page>=pag.total-1;
   // Keep the custom-name form on the final list page, not on every page.
   const customBox=$(bank?'bsmBankCustomBox':'bsmEdcCustomBox');
   if(customBox)customBox.hidden=!(filtered.length===0||pag.page===pag.total-1);
   updateSelectedCount();
}
function updateSelectedCount(){
  $('bsmBankSelectedCount').textContent=state.bankDraft.size+' selected';
  $('bsmEdcSelectedCount').textContent=state.edcDraft.size+' selected';
}
function openBank(){if(!can(3)||state.busy)return;
  state.bankDraft=new Set(state.data.bank_providers||[]);state.bankPage=0;
  $('bsmBankSearch').value='';$('bsmBankCustom').value='';renderChoices('bank');modal('bsmBankModal').show();refreshIcons();
}
function openAdd(){if(!can(2)||state.busy)return;
  state.edcDraft=new Set();state.edcPage=0;state.edcStep=1;
  $('bsmEdcSearch').value='';$('bsmEdcCustom').value='';renderChoices('edc');setEdcStep(1);modal('bsmAddModal').show();refreshIcons();
}
function setEdcStep(step){state.edcStep=step;
  $('bsmAddChoose').hidden=step!==1;$('bsmAddDetails').hidden=step!==2;
  $('bsmAddNext').hidden=step!==1;$('bsmAddPrevious').hidden=step!==2;$('bsmAddSave').hidden=step!==2;
}
function defaultCardType(name){return /(Drive Track|Bharat Petroleum|Hindustan Petroleum|Indian Oil|Essar)/i.test(name)?'Company':'Bank';}
function showEdcDetails(){
 if(!acceptTypedCustom('edc'))return;
 if(!state.edcDraft.size)return toast('Select at least one machine provider.','danger');
 if(state.edcDraft.size>25)return toast('Add a maximum of 25 EDC machines at once.','danger');
 const tbody=$('bsmAddRows');tbody.replaceChildren();
 for(const provider of state.edcDraft){const tr=make('tr');tr.dataset.provider=provider;
   tr.append(make('td','fw-semibold',provider));
   const tdName=make('td'),name=make('input','form-control bsm-add-name');name.maxLength=120;name.required=true;name.value=provider;name.setAttribute('aria-label','Machine name for '+provider);tdName.append(name);tr.append(tdName);
   const tdTerminal=make('td'),terminal=make('input','form-control bsm-add-terminal');terminal.maxLength=80;terminal.required=true;terminal.placeholder='Actual terminal ID';terminal.setAttribute('aria-label','Actual Terminal ID for '+provider);tdTerminal.append(terminal);tr.append(tdTerminal);
   const tdType=make('td'),type=make('select','form-select bsm-add-type');type.append(new Option('Bank','Bank'),new Option('Company','Company'));type.value=defaultCardType(provider);tdType.append(type);tr.append(tdType);
   const tdAccount=make('td'),account=accountSelect('');account.classList.add('bsm-add-account');tdAccount.append(account);tr.append(tdAccount);
   tbody.append(tr);
 }
 setEdcStep(2);
}
function gatherMachines(){const entries=[];
  for(const tr of $('bsmAddRows').querySelectorAll('tr')){
    const name=tr.querySelector('.bsm-add-name').value.trim();const terminal=tr.querySelector('.bsm-add-terminal').value.trim();
    if(!name||!terminal){toast('Machine Name and actual Terminal ID are required for every selected provider.','danger');return null;}
    entries.push({provider_name:tr.dataset.provider,machine_name:name,terminal_id:terminal,
      card_type:tr.querySelector('.bsm-add-type').value,bank_account_id:tr.querySelector('.bsm-add-account').value});
  }
  return entries;
}
function openEdit(m){if(state.busy||!can(3))return;
  $('bsmEditId').value=m.id;$('bsmEditName').value=m.machine_name;$('bsmEditType').value=m.card_type;
  $('bsmEditProvider').value=m.provider_name;$('bsmEditTerminal').value=m.terminal_id;
  $('bsmEditMerchant').value=m.merchant_id||'';$('bsmEditMdr').value=Number(m.mdr_percentage||0)>0?String(m.mdr_percentage):'';
  $('bsmEditDays').value=m.settlement_days;
  const existing=$('bsmEditAccount');existing.replaceChildren(...Array.from(accountSelect(m.bank_account_id).options).map(option=>option.cloneNode(true)));
  existing.value=String(m.bank_account_id??'');modal('bsmEditModal').show();
}
function renderInactive(){const tbody=$('bsmInactiveRows');tbody.replaceChildren();
  if(!inactive().length){const tr=make('tr'),td=make('td','muted text-center py-3','No inactive machines.');td.colSpan=4;tr.append(td);tbody.append(tr);}
  for(const m of inactive()){const tr=make('tr');tr.append(make('td','',m.machine_name),make('td','',m.provider_name),make('td','',m.terminal_id));
    const td=make('td');const btn=button('btn btn-sm btn-outline-success bsm-restore-btn','rotate-ccw','Restore');btn.disabled=!can(3);
    btn.addEventListener('click',()=>changeStatus(m,'restore'));td.append(btn);tr.append(td);tbody.append(tr);}
  syncButtons();refreshIcons();
}
async function changeStatus(m,operation){if(state.busy||!can(operation==='deactivate'?4:3))return;
  if(!confirm((operation==='deactivate'?'Deactivate ':'Restore ')+m.machine_name+'?'))return;
  if(await save(operation,{id:m.id})){if(operation==='restore'||$('bsmInactiveModal').classList.contains('show'))renderInactive();}
}
function findBunkUrl(items){for(const item of items||[]){if(item.menu_path==='bunk-master-setup.php'&&typeof item.module_url==='string')return item.module_url;
 const nested=findBunkUrl(item.children||[]);if(nested)return nested;}return '';}
function setupBunkUrl(items){const url=findBunkUrl(items);
 if(/^module-dashboard\.php\?section=[A-Za-z0-9_-]{16,512}$/.test(url))state.bunkUrl=url;}
document.addEventListener('fuel:sidebar-loaded',e=>setupBunkUrl(e.detail?.menus||[]));
// Compatibility: earlier releases had a custom-name input but no Add Name button
// or last-page box. Restore these controls at runtime if only the page was updated.
// This is a DOM-only compatibility fix; it does not add DB tables or settings.
function ensureCustomNameControls(prefix,labelText){
  const input=$(prefix+'Custom');
  if(!input)return;
  let box=$(prefix+'CustomBox');
  if(!box){
    box=make('div','border rounded p-3 mt-3');
    box.id=prefix+'CustomBox';
    box.hidden=true;
    const originalLabel=document.querySelector('label[for="'+prefix+'Custom"]');
    const label=originalLabel||make('label','form-label fw-semibold',labelText);
    label.setAttribute('for',prefix+'Custom');
    label.classList.add('fw-semibold');
    label.classList.remove('mt-3');
    const line=make('div','d-flex gap-2 flex-wrap');
    input.classList.add('form-control','flex-grow-1');
    input.style.minWidth='180px';
    line.append(input);
    box.append(label,line);
    const pageLabel=$(prefix+'PageLabel');
    const pager=pageLabel?.parentElement;
    if(pager)pager.insertAdjacentElement('afterend',box);
    else ($(prefix==='bsmBank'?'bsmBankForm':'bsmAddChoose')||document.body).append(box);
  }
  if(!$(prefix+'CustomAdd')){
    const add=button('btn btn-outline-primary','plus','Add Name');
    add.id=prefix+'CustomAdd';
    let line=input.parentElement;
    if(!line?.classList.contains('d-flex')){
      line=make('div','d-flex gap-2 flex-wrap');
      input.parentElement.insertBefore(line,input);
      line.append(input);
    }
    line.append(add);
  }
}
document.addEventListener('DOMContentLoaded',async()=>{
 if(!window.App||!window.bootstrap?.Modal){showMessage('Cannot initialize ERP application or Bootstrap modals.');return;}
 ensureCustomNameControls('bsmBank','Add another bank / company name');
 ensureCustomNameControls('bsmEdc','Add another bank / company name');
 // Detect a missing / outdated modal file before attaching listeners, so one
 // absent element does not break the entire Swiping Machines page.
 const required=['bsmBankModal','bsmAddModal','bsmEditModal','bsmInactiveModal',
   'bsmBankForm','bsmAddForm','bsmEditForm','bsmBankCustom','bsmEdcCustom',
   'bsmBankCustomAdd','bsmEdcCustomAdd','bsmBankCustomBox','bsmEdcCustomBox'];
 const missing=required.filter(id=>!$(id));
 if(missing.length){
   const message='Swiping Machines modal file is missing or outdated. Replace model/bunk-swiping-machines-modals.php from the update ZIP. Missing: '+missing.join(', ');
   showMessage(message);console.error(message);return;
 }
 $('bsmBankButton').addEventListener('click',openBank);$('bsmAddButton').addEventListener('click',openAdd);
 $('bsmRefresh').addEventListener('click',load);
 $('bsmInactiveButton').addEventListener('click',()=>{renderInactive();modal('bsmInactiveModal').show();});
 $('bsmComplete').addEventListener('click',()=>{window.location.href=state.bunkUrl;});
 $('bsmBankSearch').addEventListener('input',()=>{state.bankPage=0;renderChoices('bank');});
 $('bsmEdcSearch').addEventListener('input',()=>{state.edcPage=0;renderChoices('edc');});
 for(const [which,prefix] of [['bank','bsmBank'],['edc','bsmEdc']]){
   $(prefix+'Prev').addEventListener('click',()=>{if(which==='bank')state.bankPage--;else state.edcPage--;renderChoices(which);});
   $(prefix+'Next').addEventListener('click',()=>{if(which==='bank')state.bankPage++;else state.edcPage++;renderChoices(which);});
 }
 // Both selection screens share the Add Name action and Enter-key behavior.
 for(const [which,prefix] of [['bank','bsmBank'],['edc','bsmEdc']]){
   $(prefix+'CustomAdd').addEventListener('click',()=>addCustomProvider(which));
   $(prefix+'Custom').addEventListener('keydown',e=>{
     if(e.key==='Enter'){e.preventDefault();addCustomProvider(which);}
   });
 }
 $('bsmBankForm').addEventListener('submit',async e=>{e.preventDefault();if(!can(3)||state.busy)return;
  if(!acceptTypedCustom('bank'))return;
  const success=await save('save_bank_providers',{providers:[...state.bankDraft]});if(success)modal('bsmBankModal').hide();
 });
 $('bsmAddNext').addEventListener('click',showEdcDetails);
 $('bsmAddPrevious').addEventListener('click',()=>setEdcStep(1));
 $('bsmAddForm').addEventListener('submit',async e=>{e.preventDefault();if(state.busy||!can(2))return;
  if(state.edcStep!==2)return;const machines=gatherMachines();if(!machines)return;
  const success=await save('bulk_create',{machines});if(success)modal('bsmAddModal').hide();
 });
 $('bsmEditForm').addEventListener('submit',async e=>{e.preventDefault();if(state.busy||!can(3))return;
  const payload={id:Number($('bsmEditId').value),machine_name:$('bsmEditName').value.trim(),
      card_type:$('bsmEditType').value,provider_name:$('bsmEditProvider').value.trim(),
      terminal_id:$('bsmEditTerminal').value.trim(),merchant_id:$('bsmEditMerchant').value.trim(),
      bank_account_id:$('bsmEditAccount').value,mdr_percentage:$('bsmEditMdr').value.trim()||'0',
      settlement_days:$('bsmEditDays').value};
  const success=await save('update',payload);if(success)modal('bsmEditModal').hide();
 });
 await load();
 try{const nav=await App.api('api/sidebar.php?page=bunk-swiping-machines.php');setupBunkUrl(nav.data?.menus||[]);}catch(_e){}
 refreshIcons();
});
})();
</script>
</section>
<?php require __DIR__.'/include/footer.php'; ?>
</main></div></body></html>
