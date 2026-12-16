<?php
/** Fuel Station ERP | Fuel Purchases | Existing application theme, no custom CSS. */
declare(strict_types=1);
require_once __DIR__.'/include/web-config.php';
$pageTitle='Fuel Purchases';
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
<div class="page-head"><div>
<h1>Fuel Purchases</h1>
<p>Purchases / Select Fuel Types &amp; Compartments</p>
</div><div class="buttons"><button type="button" class="btn btn-outline-secondary" id="fpRefresh"><i data-lucide="refresh-cw"></i> Refresh</button></div></div>
<div class="alert alert-warning" id="fpMessage" role="alert" hidden></div>

<section id="fpStep1">
<div class="card mb-3"><div class="card-body">
  <div class="row g-3 align-items-end mb-3">
    <div class="col-md-3"><label class="form-label fw-semibold" for="fpStartDate">Start Date *</label><input class="form-control" type="date" id="fpStartDate" required data-working-date-default="day" value="<?= web_h(date('Y-m-d')) ?>"></div>
    <div class="col-md-3"><button type="button" class="btn btn-outline-primary" id="fpReport"><i data-lucide="file-spreadsheet"></i> Purchase Report (CSV)</button></div>
  </div>
  <div class="table-scroll"><table class="table table-bordered app-table align-middle">
    <thead><tr><th>Select Fuel Types</th><th>Select Compartments</th></tr></thead>
    <tbody id="fpFuelChoices"><tr><td colspan="2" class="text-center muted">Loading selected fuel types...</td></tr></tbody>
  </table></div>
  <div class="d-flex justify-content-center mt-3"><button type="button" class="btn btn-primary" id="fpContinue" disabled>Continue <i data-lucide="arrow-right"></i></button></div>
</div></div>
<div class="card mb-3">
<div class="card-header"><h2>Purchases List</h2><p>Posted purchases for the selected date</p></div>
<div class="card-body">
  <div class="d-flex justify-content-between flex-wrap gap-3 align-items-end mb-3">
    <div><label for="fpPageSize" class="form-label">Show entries</label><select id="fpPageSize" class="form-select"><option value="10">10</option><option value="25" selected>25</option><option value="50">50</option><option value="100">100</option></select></div>
    <div><label for="fpSearch" class="form-label">Search</label><input type="search" class="form-control" id="fpSearch" placeholder="Invoice, supplier or vehicle"></div>
  </div>
  <div class="table-scroll"><table class="table app-table table-hover align-middle">
    <thead><tr><th>SL No</th><th>Date</th><th>Invoice Number</th><th>Vehicle Number</th><th>Total Amount</th><th>Stock Details</th><th>Amount Details</th><th>Notes</th></tr></thead>
    <tbody id="fpPurchaseRows"><tr><td colspan="8" class="text-center muted">Loading purchases...</td></tr></tbody>
  </table></div>
  <div class="d-flex align-items-center justify-content-between flex-wrap gap-2 mt-3"><small class="muted" id="fpPageInfo"></small><div class="btn-group"><button class="btn btn-outline-secondary" id="fpPrev" type="button">Previous</button><button class="btn btn-outline-secondary" id="fpNext" type="button">Next</button></div></div>
</div></div>
</section>

<section id="fpStep2" hidden>
<div class="card mb-3"><div class="card-header"><h2>Add Purchase – Step 2</h2><p>Invoice, tanker measurements and actual receiving-tank litres</p></div>
<div class="card-body"><form id="fpPurchaseForm">
  <div class="row g-3 mb-3">
    <div class="col-md-3"><label for="fpDate" class="form-label">Invoice Date *</label><input id="fpDate" type="date" class="form-control" required></div>
    <div class="col-md-3"><label for="fpSupplier" class="form-label">Supplier *</label><div class="d-flex gap-1"><select id="fpSupplier" class="form-select" required><option value="">Select Supplier</option></select><button id="fpNewSupplier" type="button" class="btn btn-outline-primary" title="Add Supplier"><i data-lucide="plus"></i></button></div></div>
    <div class="col-md-3"><label for="fpInvoice" class="form-label">Invoice Number *</label><input id="fpInvoice" class="form-control" required maxlength="60" autocomplete="off"></div>
    <div class="col-md-3"><label for="fpVehicle" class="form-label">Vehicle Number</label><input id="fpVehicle" class="form-control" maxlength="30"></div>
    <div class="col-md-4"><label for="fpReceived" class="form-label">Actual Fuel Received At *</label><input id="fpReceived" type="datetime-local" class="form-control" required></div>
    <div class="col-md-8"><label for="fpNotes" class="form-label">Notes</label><textarea id="fpNotes" class="form-control" rows="2" maxlength="500"></textarea></div>
  </div>
  <div class="alert alert-info">Enter each fuel's total received litres and invoiced amount. Allocate those litres to compatible tanks below. The fuel quantity MUST equal the sum of its tank allocations. Measurements are recorded, not automatically converted into litres.</div>
  <div class="table-scroll"><table class="table table-bordered app-table align-top">
    <thead><tr><th>Products</th><th>Tanker Compartment</th><th>Tanks Names / Transfer to Tanks</th></tr></thead>
    <tbody id="fpEntryRows"></tbody>
  </table></div>
  <div class="d-flex justify-content-between align-items-center flex-wrap gap-3 mt-3">
    <button type="button" id="fpBack" class="btn btn-outline-secondary"><i data-lucide="arrow-left"></i> Previous</button>
    <strong id="fpGrandTotal">Total ₹0.00</strong>
    <button type="submit" class="btn btn-primary" id="fpSubmit" disabled><i data-lucide="check-circle"></i> Submit Purchase</button>
  </div>
</form></div></div>
</section>
<?php require __DIR__ . '/model/fuel-purchases-modals.php'; ?>
</section>
<?php require __DIR__.'/include/footer.php'; ?>
</main></div>
<script>
(function(){'use strict';
const e=id=>document.getElementById(id), esc=s=>String(s??'').replace(/[&<>"']/g,c=>({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
const state={fuels:[],suppliers:[],tanks:[],codes:[],actions:[],chosen:{},page:1,size:25,requestToken:'',busy:false};
const can=id=>state.actions.includes(Number(id));
function icons(){if(window.lucide)window.lucide.createIcons();}
function toast(s,t='success'){if(window.showToast)window.showToast(s,{type:t,duration:3});}
function notice(s){e('fpMessage').textContent=s||'';e('fpMessage').hidden=!s;}
function err(ex){if(ex?.silent)return;notice(ex?.message||'Unable to complete the operation.');toast(ex?.message||'Operation failed.','danger');}
function busy(on){state.busy=on;e('fpRefresh').disabled=on;e('fpNewSupplier').disabled=on||!can(2);e('fpContinue').disabled=on||!can(11)||!can(2);e('fpSubmit').disabled=on||!can(11)||!can(2);e('fpReport').disabled=on||!can(6);}
function money(n){return '₹'+Number(n||0).toLocaleString('en-IN',{minimumFractionDigits:2,maximumFractionDigits:2});}
function newToken(){if(window.crypto?.randomUUID)return window.crypto.randomUUID();const a=new Uint8Array(16);window.crypto.getRandomValues(a);a[6]=(a[6]&15)|64;a[8]=(a[8]&63)|128;const h=[...a].map(x=>x.toString(16).padStart(2,'0')).join('');return h.slice(0,8)+'-'+h.slice(8,12)+'-'+h.slice(12,16)+'-'+h.slice(16,20)+'-'+h.slice(20);}
function localDatetime(){const d=new Date();return [d.getFullYear(),String(d.getMonth()+1).padStart(2,'0'),String(d.getDate()).padStart(2,'0')].join('-')+'T'+[String(d.getHours()).padStart(2,'0'),String(d.getMinutes()).padStart(2,'0')].join(':');}
function drawChoices(){let body=e('fpFuelChoices');body.innerHTML=state.fuels.map(f=>{
const chosen=state.chosen[f.id]||[];
return '<tr><td><label class="d-flex align-items-center gap-2"><input type="checkbox" class="form-check-input fp-fuel-check" data-fuel="'+Number(f.id)+'" '+(chosen.length?'checked':'')+'><strong>'+esc(f.name)+'</strong></label></td><td>'+state.codes.map(code=>'<label class="me-3 d-inline-flex align-items-center gap-1"><input type="checkbox" class="form-check-input fp-comp-check" data-fuel="'+Number(f.id)+'" data-code="'+esc(code)+'" '+(chosen.includes(code)?'checked':'')+'><span>'+esc(code)+'</span></label>').join('')+'</td></tr>';}).join('')||'<tr><td colspan="2" class="text-center">No selected fuels. Configure Fuel Types under Bunk Master Setup first.</td></tr>';
body.querySelectorAll('input.fp-fuel-check').forEach(x=>x.addEventListener('change',()=>{const id=x.dataset.fuel;if(!x.checked)delete state.chosen[id];else if(!state.chosen[id])state.chosen[id]=[];drawChoices();}));
body.querySelectorAll('input.fp-comp-check').forEach(x=>x.addEventListener('change',()=>{const id=x.dataset.fuel,code=x.dataset.code;
if(x.checked){for(const [other,codes] of Object.entries(state.chosen)){if(other!==id&&codes.includes(code)){x.checked=false;toast(code+' is already allocated to another fuel.','warning');return;}}
if(!state.chosen[id])state.chosen[id]=[];if(!state.chosen[id].includes(code))state.chosen[id].push(code);
}else{state.chosen[id]=(state.chosen[id]||[]).filter(c=>c!==code);}drawChoices();}));
}
function buildEntry(){const rows=[];for(const f of state.fuels){const codes=state.chosen[f.id]||[];if(!codes.length)continue;
const tanks=state.tanks.filter(t=>Number(t.fuel_type_id)===Number(f.id));
for(let j=0;j<codes.length;j++){
const code=codes[j];const fields=[['dip','Dip (mm)'],['temperature','Temp (°C)'],['buoyancy','Buoyancy'],['density','Density']];
rows.push('<tr data-fuel="'+Number(f.id)+'" data-code="'+esc(code)+'">'+(j===0?'<td rowspan="'+codes.length+'"><div class="card"><div class="card-header"><h2>'+esc(f.name)+'</h2></div><div class="card-body"><label class="form-label" for="fpQty'+Number(f.id)+'">Total Quantity (L) *</label><input class="form-control fp-product-qty" type="text" inputmode="decimal" data-validation="number" id="fpQty'+Number(f.id)+'" min="0.001" step="0.001" required><label class="form-label mt-2" for="fpAmt'+Number(f.id)+'">Total Amount (₹) *</label><input class="form-control fp-product-amount" id="fpAmt'+Number(f.id)+'" type="text" inputmode="decimal" data-validation="number" min="0.01" step="0.01" required><small class="muted">Allocated: <span class="fp-allocated" data-fuel="'+Number(f.id)+'">0.000 L</span></small></div></div></td>':'')+
'<td><strong>'+esc(code)+'</strong><div class="row g-2 mt-1">'+fields.map(([id,name])=>'<div class="col-lg-6"><label class="form-label" for="fp'+id+f.id+code+'">'+name+'</label><input class="form-control fp-measure" type="text" inputmode="numeric" data-validation="number" step="'+(id==='density'||id==='buoyancy'?'0.001':'0.01')+'" data-field="'+id+'" id="fp'+id+f.id+code+'"></div>').join('')+'<div class="col-12"><label class="form-label">Accuracy</label><select class="form-select fp-accuracy"><option>Normal</option><option>Above</option><option>Below</option></select></div></div></td>'+
'<td><strong>TRANSFER TO TANKS</strong><div class="mt-2">'+(tanks.length?tanks.map(t=>'<div class="row g-2 align-items-center mb-2"><div class="col-md-5"><label for="fpTank'+f.id+code+t.id+'" class="form-label">'+esc(t.tank_code)+'</label><small class="muted d-block">Capacity: '+esc(t.capacity_litres)+' L</small></div><div class="col-md-7"><input type="text" inputmode="decimal" data-validation="number" class="form-control fp-transfer" id="fpTank'+f.id+code+t.id+'" data-tank="'+Number(t.id)+'" min="0" step="0.001" placeholder="Litres"></div></div>').join(''):'<div class="alert alert-warning">No active '+esc(f.name)+' tanks. Configure Tanks before purchasing.</div>')+'</div></td></tr>');
}}
e('fpEntryRows').innerHTML=rows.join('');e('fpEntryRows').querySelectorAll('input').forEach(x=>x.addEventListener('input',updateTotals));icons();updateTotals();}
function updateTotals(){let total=0;document.querySelectorAll('.fp-product-amount').forEach(x=>total+=Number(x.value||0));e('fpGrandTotal').textContent='Total '+money(total);
state.fuels.forEach(f=>{let sum=0;e('fpEntryRows').querySelectorAll('tr[data-fuel="'+Number(f.id)+'"] .fp-transfer').forEach(x=>sum+=Number(x.value||0));let target=e('fpEntryRows').querySelector('.fp-allocated[data-fuel="'+Number(f.id)+'"]');if(target)target.textContent=sum.toFixed(3)+' L';});}
function stepTwo(){const entries=state.fuels.filter(f=>(state.chosen[f.id]||[]).length);
if(!entries.length){toast('Select at least one fuel and compartment.','warning');return;}
if(entries.some(f=>!state.tanks.some(t=>Number(t.fuel_type_id)===Number(f.id)))){toast('Create active tanks for all selected fuels first.','warning');return;}
e('fpDate').value=e('fpStartDate').value;e('fpReceived').value=e('fpStartDate').value+'T'+localDatetime().slice(11);state.requestToken=newToken();buildEntry();e('fpStep1').hidden=true;e('fpStep2').hidden=false;notice('');window.scrollTo({top:0,behavior:'smooth'});}
function toStepOne(){e('fpStep2').hidden=true;e('fpStep1').hidden=false;window.scrollTo({top:0,behavior:'smooth'});}
function collect(){const fuels=[];
for(const fuel of state.fuels){const codes=state.chosen[fuel.id]||[];if(!codes.length)continue;
const qty=e('fpQty'+Number(fuel.id)).value,amount=e('fpAmt'+Number(fuel.id)).value;if(!qty||!amount)throw Error('Enter total quantity and amount for '+fuel.name+'.');
const compartments=[];
for(const code of codes){const tr=e('fpEntryRows').querySelector('tr[data-fuel="'+Number(fuel.id)+'"][data-code="'+code+'"]');
if(!tr)throw Error('Compartment row missing: '+code);
const measurements=Object.fromEntries([...tr.querySelectorAll('.fp-measure')].map(x=>[x.dataset.field,x.value]));
const transfers=[...tr.querySelectorAll('.fp-transfer')].filter(x=>x.value!==''&&Number(x.value)>0).map(x=>({tank_id:Number(x.dataset.tank),quantity:x.value}));
if(!transfers.length)throw Error('Enter tank transfer litres for '+code+'.');
compartments.push({code,accuracy:tr.querySelector('.fp-accuracy').value,transfers,...measurements});}
const provided=Math.round(Number(qty)*1000),allocated=compartments.flatMap(c=>c.transfers).reduce((n,t)=>n+Math.round(Number(t.quantity)*1000),0);
if(provided!==allocated)throw Error(fuel.name+' total '+qty+' L does not match allocated '+(allocated/1000).toFixed(3)+' L.');
fuels.push({fuel_type_id:Number(fuel.id),quantity:qty,amount,compartments});}
return {operation:'post',supplier_id:Number(e('fpSupplier').value),invoice_no:e('fpInvoice').value,invoice_date:e('fpDate').value,received_at:e('fpReceived').value,vehicle_no:e('fpVehicle').value,notes:e('fpNotes').value,request_token:state.requestToken,fuels};}
function drawPurchases(data){const list=data.rows||[];const start=(state.page-1)*state.size;
e('fpPurchaseRows').innerHTML=list.map((r,i)=>{
const details=r.details||[];return '<tr><td>'+String(start+i+1)+'</td><td>'+esc(r.invoice_date)+'</td><td><strong>'+esc(r.invoice_no)+'</strong><small class="muted d-block">'+esc(r.supplier_name)+'</small></td><td>'+esc(r.vehicle_no||'—')+'</td><td>'+money(r.total_amount)+'</td><td>'+details.map(t=>'<div>'+esc(t.fuel_name)+' · '+esc(t.compartment_code||'—')+' → '+esc(t.tank_code)+': '+esc(t.quantity)+' L</div>').join('')+'</td><td>'+details.map(t=>'<div>'+esc(t.fuel_name)+': '+money(t.line_amount)+'</div>').join('')+'</td><td>'+esc(r.notes||'—')+'</td></tr>';}).join('')||'<tr><td colspan="8" class="text-center muted">No purchases found for this date.</td></tr>';
const total=Number(data.total||0);e('fpPageInfo').textContent=total?'Showing '+(start+1)+'–'+Math.min(start+list.length,total)+' of '+total+' entries':'Showing 0 entries';
e('fpPrev').disabled=state.page<=1;e('fpNext').disabled=start+list.length>=total;
}
async function list(){const p=new URLSearchParams({view:'list',date:e('fpStartDate').value,search:e('fpSearch').value,page:String(state.page),size:String(state.size)});const r=await App.api('api/fuel-purchases.php?'+p);drawPurchases(r.data);}
async function boot(){const r=await App.api('api/fuel-purchases.php?view=bootstrap');state.fuels=r.data.fuels||[];state.suppliers=r.data.suppliers||[];state.tanks=r.data.tanks||[];state.codes=r.data.compartment_codes||[];state.actions=(r.data.allowed_actions||[]).map(Number);
e('fpSupplier').innerHTML='<option value="">Select Supplier</option>'+state.suppliers.map(s=>'<option value="'+Number(s.id)+'">'+esc(s.name)+'</option>').join('');
if(!state.suppliers.length)notice('No active fuel suppliers exist for this company. Add a genuine supplier in your Supplier Master before posting a purchase.');
if(!can(11)||!can(2))notice('This role needs Create and Post permissions for Fuel Purchases.');
drawChoices();busy(false);}
let debounce;
document.addEventListener('DOMContentLoaded',async()=>{
if(!window.App||!window.showToast){notice('Application scripts could not load.');return;}
e('fpRefresh').addEventListener('click',async()=>{try{await boot();await list();toast('Purchase information refreshed.');}catch(x){err(x);}});
e('fpNewSupplier').addEventListener('click',()=>{if(!can(2))return;const m=e('fpSupplierModal');if(!window.bootstrap?.Modal||!m){toast('Supplier form is unavailable.','danger');return;}bootstrap.Modal.getOrCreateInstance(m).show();});
e('fpSupplierForm').addEventListener('submit',async ev=>{ev.preventDefault();if(!can(2))return;
const b=e('fpSupplierSave');b.disabled=true;try{const r=await App.api('api/fuel-purchases.php',{method:'POST',body:{operation:'supplier_add',name:e('fpSupplierName').value,phone:e('fpSupplierPhone').value,gstin:e('fpSupplierGstin').value}});toast(r.message);bootstrap.Modal.getOrCreateInstance(e('fpSupplierModal')).hide();e('fpSupplierForm').reset();await boot();e('fpSupplier').value=String(r.data.id);}catch(x){err(x);}finally{b.disabled=false;}});
e('fpContinue').addEventListener('click',stepTwo);e('fpBack').addEventListener('click',toStepOne);
e('fpStartDate').addEventListener('change',()=>{state.page=1;list().catch(err);});
e('fpPageSize').addEventListener('change',()=>{state.size=Number(e('fpPageSize').value);state.page=1;list().catch(err);});
e('fpSearch').addEventListener('input',()=>{clearTimeout(debounce);debounce=setTimeout(()=>{state.page=1;list().catch(err);},250);});
e('fpPrev').addEventListener('click',()=>{if(state.page>1){state.page--;list().catch(err);}});
e('fpNext').addEventListener('click',()=>{state.page++;list().catch(err);});
e('fpReport').addEventListener('click',async()=>{e('fpReport').disabled=true;try{const p=new URLSearchParams({view:'report',date:e('fpStartDate').value});const b=await App.api('api/fuel-purchases.php?'+p,{responseType:'blob'});const url=URL.createObjectURL(b);const a=document.createElement('a');a.href=url;a.download='fuel-purchases-'+e('fpStartDate').value+'.csv';document.body.appendChild(a);a.click();a.remove();setTimeout(()=>URL.revokeObjectURL(url),5000);toast('Purchase report downloaded.');}catch(x){err(x);}finally{e('fpReport').disabled=!can(6);}});
e('fpPurchaseForm').addEventListener('submit',async ev=>{ev.preventDefault();if(!can(11)||!can(2)||state.busy)return;
let body;try{body=collect();if(!body.supplier_id)throw Error('Select an active supplier.');}catch(x){err(x);return;}
busy(true);try{const r=await App.api('api/fuel-purchases.php',{method:'POST',body});toast(r.message);e('fpPurchaseForm').reset();state.chosen={};state.requestToken='';await boot();toStepOne();state.page=1;await list();}catch(x){err(x);}finally{busy(false);}});
try{busy(true);await boot();await list();}catch(x){err(x);}finally{busy(false);icons();}
});
})();
</script>
</body></html>
