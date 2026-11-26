<?php
/** Fuel Station ERP | Settings > EDC / Wallets Mapping. */
declare(strict_types=1);
require_once __DIR__.'/include/web-config.php';
$pageTitle='EDC / Wallets Mapping';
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
<script src="assets/js/global-select.js"></script>
<div class="page-head">
 <div><h1>EDC / Wallets Mapping</h1><p>Settings / EDC / Wallets Mapping</p></div>
 <div class="buttons d-flex flex-wrap gap-2 justify-content-end">
  <button type="button" class="btn btn-outline-secondary" id="ewmRefresh"><i data-lucide="refresh-cw"></i> Refresh</button>
  <button type="button" class="btn btn-primary" id="ewmSaveTop" disabled><i data-lucide="save"></i> Save Mappings</button>
 </div>
</div>
<div class="row row-cols-2 row-cols-md-4 g-3 mb-3">
 <div class="col"><div class="card kpi-card h-100"><div class="card-body d-flex align-items-center gap-3"><span class="kpi-icon blue"><i data-lucide="credit-card"></i></span><div><div class="kpi-label">EDC Machines</div><div class="kpi-value" id="ewmEdcTotal">0</div></div></div></div></div>
 <div class="col"><div class="card kpi-card h-100"><div class="card-body d-flex align-items-center gap-3"><span class="kpi-icon green"><i data-lucide="check-circle"></i></span><div><div class="kpi-label">Linked EDC</div><div class="kpi-value" id="ewmEdcLinked">0</div></div></div></div></div>
 <div class="col"><div class="card kpi-card h-100"><div class="card-body d-flex align-items-center gap-3"><span class="kpi-icon teal"><i data-lucide="wallet"></i></span><div><div class="kpi-label">Wallets</div><div class="kpi-value" id="ewmWalletTotal">0</div></div></div></div></div>
 <div class="col"><div class="card kpi-card h-100"><div class="card-body d-flex align-items-center gap-3"><span class="kpi-icon orange"><i data-lucide="landmark"></i></span><div><div class="kpi-label">Linked Wallets</div><div class="kpi-value" id="ewmWalletLinked">0</div></div></div></div></div>
</div>
<div class="card mb-3">
 <div class="card-header"><h2><i data-lucide="credit-card"></i> Link EDC Machines To Bank</h2><p>Select the settlement bank for each active EDC machine.</p></div>
 <div class="card-body">
  <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
   <div class="d-flex align-items-center gap-2"><label for="ewmEdcSize" class="form-label mb-0">Show</label><select id="ewmEdcSize" class="form-select form-select-sm" aria-label="EDC entries per page"><option>10</option><option>25</option><option selected>50</option><option>100</option></select><span class="small muted">entries</span></div>
   <div class="d-flex align-items-center gap-2"><label for="ewmEdcSearch" class="form-label mb-0">Search:</label><input type="search" id="ewmEdcSearch" class="form-control form-control-sm" placeholder="Search EDC machines" autocomplete="off"></div>
  </div>
  <div id="ewmMessage" class="alert alert-danger" role="alert" hidden></div>
  <div class="table-responsive"><table class="table table-hover align-middle mb-0"><thead class="table-light"><tr><th scope="col" width="9%">SL No</th><th scope="col" width="34%">EDC Machines</th><th scope="col">Select Bank</th></tr></thead><tbody id="ewmEdcRows"><tr><td colspan="3" class="text-center muted py-4">Loading EDC machines...</td></tr></tbody></table></div>
  <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mt-3"><span class="small muted" id="ewmEdcLabel">Showing 0–0 of 0 entries</span><div class="d-flex gap-2"><button class="btn btn-sm btn-outline-secondary" type="button" id="ewmEdcPrev" disabled>Previous</button><button class="btn btn-sm btn-outline-secondary" type="button" id="ewmEdcNext" disabled>Next</button></div></div>
 </div>
</div>
<div class="card mb-3">
 <div class="card-header"><h2><i data-lucide="wallet"></i> Link Wallets To Bank</h2><p>Choose the receiving bank for each active wallet or UPI account.</p></div>
 <div class="card-body">
  <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
   <div class="d-flex align-items-center gap-2"><label for="ewmWalletSize" class="form-label mb-0">Show</label><select id="ewmWalletSize" class="form-select form-select-sm" aria-label="Wallet entries per page"><option>10</option><option>25</option><option selected>50</option><option>100</option></select><span class="small muted">entries</span></div>
   <div class="d-flex align-items-center gap-2"><label for="ewmWalletSearch" class="form-label mb-0">Search:</label><input type="search" id="ewmWalletSearch" class="form-control form-control-sm" placeholder="Search wallets" autocomplete="off"></div>
  </div>
  <div class="table-responsive"><table class="table table-hover align-middle mb-0"><thead class="table-light"><tr><th scope="col" width="9%">SL No</th><th scope="col" width="34%">Wallet</th><th scope="col">Select Bank</th></tr></thead><tbody id="ewmWalletRows"><tr><td colspan="3" class="text-center muted py-4">Loading wallets...</td></tr></tbody></table></div>
  <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mt-3"><span class="small muted" id="ewmWalletLabel">Showing 0–0 of 0 entries</span><div class="d-flex gap-2"><button class="btn btn-sm btn-outline-secondary" type="button" id="ewmWalletPrev" disabled>Previous</button><button class="btn btn-sm btn-outline-secondary" type="button" id="ewmWalletNext" disabled>Next</button></div></div>
 </div>
</div>
<div class="card mb-3"><div class="card-body">
 <p class="small muted mb-2">Bank names without account details are saved as setup links only. For actual bank settlement, complete the real account details under Settings → Bunk Master Setup → Bank Accounts.</p>
 <div class="d-flex flex-wrap align-items-center justify-content-between gap-2">
  <span class="small muted" id="ewmDirty">No unsaved changes</span>
  <div class="d-flex flex-wrap gap-2"><a href="module-dashboard.php" class="btn btn-outline-secondary" id="ewmBack"><i data-lucide="arrow-left"></i> Back to Settings</a><button type="button" class="btn btn-primary" id="ewmSaveBottom" disabled><i data-lucide="save"></i> Save Mappings</button></div>
 </div>
</div></div>
</section>
<?php require __DIR__.'/include/footer.php'; ?>
</main></div>
<script>
(function(){
'use strict';
const $=id=>document.getElementById(id);
const S={edc:[],wallets:[],banks:[],actions:[],busy:false,dirty:new Map(),settingsUrl:'settings.php',
 edcPager:{page:0,size:50,search:''},walletPager:{page:0,size:50,search:''}};
const canUpdate=()=>S.actions.includes(3);
function el(tag,text='',classes=''){const e=document.createElement(tag);if(text!=='')e.textContent=String(text);if(classes)e.className=classes;return e;}
function icon(name){const i=el('i');i.dataset.lucide=name;return i;}
function icons(){window.lucide?.createIcons?.();}
function toast(message,type='success'){if(typeof window.showToast==='function')window.showToast(message,{type,duration:3});else if(type==='danger')showError(message);}
function showError(message){const node=$('ewmMessage');node.textContent=message||'';node.hidden=!message;}
function currentValue(kind,item){const key=kind+':'+item.id;return S.dirty.has(key)?S.dirty.get(key):item.selected;}
function renderSummary(){
 $('ewmEdcTotal').textContent=S.edc.length;$('ewmWalletTotal').textContent=S.wallets.length;
 $('ewmEdcLinked').textContent=S.edc.filter(x=>Boolean(currentValue('edc',x))&&(!x.missing||S.dirty.has('edc:'+x.id))).length;
 $('ewmWalletLinked').textContent=S.wallets.filter(x=>Boolean(currentValue('wallet',x))&&(!x.missing||S.dirty.has('wallet:'+x.id))).length;
 $('ewmDirty').textContent=S.dirty.size?S.dirty.size+' unsaved mapping change(s)':'No unsaved changes';
 for(const id of ['ewmSaveTop','ewmSaveBottom'])$(id).disabled=S.busy||!canUpdate()||S.dirty.size===0;
 $('ewmRefresh').disabled=S.busy;
}
function buildRows(kind){
 const isEdc=kind==='edc';const pager=isEdc?S.edcPager:S.walletPager;const data=isEdc?S.edc:S.wallets;
 const name=isEdc?'Edc':'Wallet';const query=pager.search.toLocaleLowerCase();
 const filtered=data.filter(r=>(r.name+' '+r.provider+' '+(r.terminal||'')).toLocaleLowerCase().includes(query));
 const pages=Math.max(1,Math.ceil(filtered.length/pager.size));pager.page=Math.min(pager.page,pages-1);
 const start=pager.page*pager.size;const view=filtered.slice(start,start+pager.size);const target=$('ewm'+name+'Rows');target.replaceChildren();
 if(!view.length){const tr=el('tr');const td=el('td',filtered.length?'No entries on this page.':('No '+(isEdc?'EDC machines':'wallets')+' found.'),'text-center muted py-4');td.colSpan=3;tr.append(td);target.append(tr);}
 view.forEach((item,index)=>{
  const tr=el('tr');tr.append(el('td',start+index+1));
  const label=el('td');const info=el('div','','d-flex align-items-start gap-2');info.append(icon(isEdc?'credit-card':'wallet'));
  const desc=el('div');desc.append(el('div',item.name,'fw-semibold'));
  if(item.provider&&item.provider!==item.name)desc.append(el('div',item.provider,'small muted'));
  if(isEdc&&item.terminal)desc.append(el('div','Terminal: '+item.terminal,'small muted'));
  info.append(desc);label.append(info);tr.append(label);
  const bankCell=el('td');const select=el('select','','form-select');select.setAttribute('aria-label','Linked bank for '+item.name);
  select.append(new Option('Select Bank',''));
  S.banks.forEach(bank=>select.append(new Option(bank.label,bank.value)));
  const current=currentValue(kind,item);if(item.missing&&!S.dirty.has(kind+':'+item.id)){
    const unavailable=new Option('Previous bank link unavailable — choose again','__unavailable__');unavailable.disabled=true;select.add(unavailable);
    select.value='__unavailable__';
  }else{select.value=current||'';}
  select.disabled=S.busy||!canUpdate()||S.banks.length===0;
  select.addEventListener('change',()=>{
    const key=kind+':'+item.id;
    if(select.value===item.selected&&!item.missing)S.dirty.delete(key);
    else S.dirty.set(key,select.value);
    renderSummary();
  });
  bankCell.append(select);
  if(item.missing&&!S.dirty.has(kind+':'+item.id))bankCell.append(el('div','Linked bank is now inactive or unavailable. Please select a current bank.','small text-warning mt-1'));
  tr.append(bankCell);target.append(tr);
 });
 $('ewm'+name+'Label').textContent='Showing '+(filtered.length?start+1:0)+'–'+Math.min(start+pager.size,filtered.length)+' of '+filtered.length+' entries';
 $('ewm'+name+'Prev').disabled=S.busy||pager.page===0;
 $('ewm'+name+'Next').disabled=S.busy||pager.page>=pages-1;
 icons();
}
function paint(){buildRows('edc');buildRows('wallet');renderSummary();}
async function load(){
 S.busy=true;renderSummary();showError('');
 try{
  const response=await App.api('api/edc-wallet-mapping.php');const d=response.data||{};
  S.edc=Array.isArray(d.edc)?d.edc:[];S.wallets=Array.isArray(d.wallets)?d.wallets:[];
  S.banks=Array.isArray(d.banks)?d.banks:[];S.actions=(d.allowed_actions||[]).map(Number);
  S.dirty.clear();paint();
  if(!S.banks.length)showError('No active banks configured. First add banks in Settings → Bunk Master Setup → Bank Accounts.');
 }catch(e){S.actions=[];S.edc=[];S.wallets=[];S.banks=[];S.dirty.clear();paint();showError(e?.message||'Could not load mappings.');toast(e?.message||'Could not load mappings.','danger');}
 finally{S.busy=false;paint();}
}
async function save(){
 if(S.busy||!canUpdate()||!S.dirty.size)return;
 const changes=[...S.dirty].map(([key,value])=>{const [source,id]=key.split(':');return {source,id:Number(id),selected:value};});
 S.busy=true;paint();showError('');
 try{
  const result=await App.api('api/edc-wallet-mapping.php',{method:'POST',body:{operation:'save_mappings',items:changes}});
  toast(result.message||'Bank mappings saved.');await load();
 }catch(e){showError(e?.message||'Unable to save mappings.');toast(e?.message||'Unable to save mappings.','danger');}
 finally{S.busy=false;paint();}
}
function findSettings(menus){for(const x of menus||[]){if(x.menu_path==='settings.php'&&typeof x.module_url==='string')return x.module_url;const nested=findSettings(x.children||[]);if(nested)return nested;}return '';}
function nav(menus){const link=findSettings(menus);if(/^module-dashboard\.php\?section=[A-Za-z0-9_-]{16,512}$/.test(link)){$('ewmBack').href=link;S.settingsUrl=link;}}
document.addEventListener('fuel:sidebar-loaded',e=>nav(e.detail?.menus||[]));
document.addEventListener('DOMContentLoaded',async()=>{
 const must=['ewmRefresh','ewmSaveTop','ewmSaveBottom','ewmEdcRows','ewmWalletRows','ewmEdcPrev','ewmWalletPrev','ewmEdcSearch','ewmWalletSearch'];
 if(must.some(id=>!$(id))){showError('Missing mapping page controls.');return;}
 if(!window.App?.api){showError('Application JavaScript has not loaded. Refresh the page.');return;}
 for(const kind of ['edc','wallet']){
  const prefix=kind==='edc'?'Edc':'Wallet';const pager=kind==='edc'?S.edcPager:S.walletPager;
  $('ewm'+prefix+'Search').addEventListener('input',event=>{pager.search=event.target.value.trim();pager.page=0;buildRows(kind);});
  $('ewm'+prefix+'Size').addEventListener('change',event=>{pager.size=Number(event.target.value)||50;pager.page=0;buildRows(kind);});
  $('ewm'+prefix+'Prev').addEventListener('click',()=>{if(pager.page>0){pager.page--;buildRows(kind);}});
  $('ewm'+prefix+'Next').addEventListener('click',()=>{pager.page++;buildRows(kind);});
 }
 for(const id of ['ewmSaveTop','ewmSaveBottom'])$(id).addEventListener('click',save);
 $('ewmRefresh').addEventListener('click',()=>{if(S.dirty.size&&!confirm('Discard unsaved bank mappings and reload?'))return;load();});
 window.addEventListener('beforeunload',e=>{if(S.dirty.size){e.preventDefault();e.returnValue='';}});
 await load();try{const response=await App.api('api/sidebar.php?page=edc-wallet-mapping.php');nav(response.data?.menus||[]);}catch(_){/* existing layout will supply menu data */}
 icons();
});
})();
</script>
<script src="assets/js/appearance.js"></script>
</body></html>
