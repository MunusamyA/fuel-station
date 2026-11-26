<?php
/** Fuel Station ERP | Credit Slips | Existing theme and shared AppDataTable. */
declare(strict_types=1);
require_once __DIR__ . '/include/web-config.php';
require_once __DIR__ . '/include/encryption.php';
// Decrypt account selections server-side; never accept plaintext IDs in navigation.
$selectedCreditGroup = 0;
if (isset($_GET['ref'])) {
    try {
        $selectedCreditGroup = decryptReference((string) $_GET['ref'], 'credit-customer');
    } catch (Throwable $error) {
        http_response_code(400);
        exit('Invalid credit customer reference.');
    }
}
$pageTitle='Credit Slips';
$isCreate=($_GET['view']??'')==='create';
$hasLedger=is_file(__DIR__.'/credit-ledger.php');
$hasCustomers=is_file(__DIR__.'/credit-customers.php');
?>
<!doctype html><html lang="en"><head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title><?= web_h($pageTitle) ?> · <?= web_h(app_name()) ?></title>
<?php render_frontend_config_script(); ?>
<script src="assets/js/runtime.js"></script>
<link rel="stylesheet" href="https://cdn.datatables.net/1.13.8/css/jquery.dataTables.min.css">
<link rel="stylesheet" href="https://cdn.datatables.net/buttons/2.4.2/css/buttons.dataTables.min.css">
<link rel="stylesheet" href="assets/css/style.css">
<script src="https://unpkg.com/lucide@0.468.0/dist/umd/lucide.min.js" defer></script>
<script src="https://code.jquery.com/jquery-3.7.1.min.js"></script>
<script src="https://cdn.datatables.net/1.13.8/js/jquery.dataTables.min.js"></script>
<script src="https://cdn.datatables.net/buttons/2.4.2/js/dataTables.buttons.min.js"></script>
<script src="https://cdnjs.cloudflare.com/ajax/libs/jszip/3.10.1/jszip.min.js"></script>
<script src="https://cdnjs.cloudflare.com/ajax/libs/pdfmake/0.2.7/pdfmake.min.js"></script>
<script src="https://cdnjs.cloudflare.com/ajax/libs/pdfmake/0.2.7/vfs_fonts.js"></script>
<script src="https://cdn.datatables.net/buttons/2.4.2/js/buttons.html5.min.js"></script>
<script src="https://cdn.datatables.net/buttons/2.4.2/js/buttons.print.min.js"></script>
<style>
/* Credit Slips only: pictorial form accents match the shared ERP theme. */
.cs-visual-title {display:inline-flex;align-items:center;gap:10px;min-width:0;}
.cs-visual-title img {width:33px;height:33px;object-fit:contain;flex-shrink:0;}
.cs-visual-field {min-width:0;}
.cs-visual-control {display:flex;align-items:center;gap:8px;min-width:0;width:100%;}
.cs-visual-control > img {width:35px;height:35px;flex:0 0 35px;object-fit:contain;background:transparent;}
.cs-visual-control > .form-control,.cs-visual-control > .form-select {flex:1 1 auto;width:1%;min-width:0;}
.cs-inline-pic {width:21px;height:21px;object-fit:contain;vertical-align:middle;margin-right:5px;background:transparent;}
.cs-picture-btn img {width:23px;height:23px;object-fit:contain;margin-right:5px;vertical-align:middle;}
.cs-mode-btn img {width:21px;height:21px;object-fit:contain;margin-right:4px;vertical-align:middle;}
.cs-visual-field .form-label {display:block;margin-bottom:6px;}
@media (max-width:575.98px) {
  .cs-visual-control > img {width:30px;height:30px;flex-basis:30px;}
  .cs-visual-title img {width:27px;height:27px;}
}
</style>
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
<script src="assets/js/datatable.js"></script>
<div class="page-head"><div><h1 class="cs-visual-title"><img src="assets/img/credit-slips-ui/slip.webp" alt="" aria-hidden="true"><span><?= $isCreate?'Add Credit Slips':'All Credit Slips' ?></span></h1></div>
<div class="buttons d-flex flex-wrap justify-content-end gap-2 ms-auto">
<?php if($isCreate): ?>
<a class="btn btn-outline-secondary" href="credit-slips.php"><i data-lucide="arrow-left"></i> Back</a>
<button class="btn btn-primary cs-picture-btn" type="button" id="csOpenCustomerTop"><img src="assets/img/credit-slips-ui/customer.webp" alt="" aria-hidden="true"> Add New Credit Customer</button>
<?php else: ?>
<?php if($hasLedger): ?><a class="btn btn-secondary" href="credit-ledger.php"><i data-lucide="book-open"></i> Credit Ledger</a><?php else: ?><button class="btn btn-secondary" disabled type="button" title="Planned module"><i data-lucide="book-open"></i> Credit Ledger</button><?php endif; ?>
<a class="btn btn-primary" id="csAddLink" href="credit-slips.php?view=create"><i data-lucide="plus-circle"></i> Add Credit Slips</a>
<button type="button" class="btn btn-warning cs-picture-btn" id="csTempOpen"><img src="assets/img/credit-slips-ui/slip.webp" alt="" aria-hidden="true"> Temporary Credit Slips</button>
<?php endif; ?>
</div></div>
<div class="alert alert-warning" role="alert" id="csAlert" hidden></div>

<section id="csListArea" <?= $isCreate?'hidden':'' ?>>
<div class="row row-cols-2 row-cols-xl-4 g-3 mb-3">
<?php foreach([
  ['csTotal','Total Credit Slips','receipt-text','blue'],
  ['csAmount','Credit Amount','indian-rupee','teal'],
  ['csPosted','Posted Slips','check-circle','green'],
  ['csCancelled','Cancelled Slips','ban','orange']
] as $kpi): ?>
<div class="col"><div class="card kpi-card h-100"><div class="card-body"><div class="d-flex align-items-center gap-3">
<span class="kpi-icon <?= web_h($kpi[3]) ?>"><i data-lucide="<?= web_h($kpi[2]) ?>"></i></span>
<div><div class="kpi-label"><?= web_h($kpi[1]) ?></div><div class="kpi-value" id="<?= web_h($kpi[0]) ?>">—</div></div>
</div></div></div></div><?php endforeach; ?>
</div>
<div class="card mb-3"><div class="card-body"><div class="row row-cols-1 row-cols-md-2 row-cols-xl-5 g-3 align-items-end">
<div class="col cs-visual-field"><label class="form-label" for="csFrom">Start Date</label><div class="cs-visual-control"><img src="assets/img/credit-slips-ui/calendar.webp" alt="" aria-hidden="true"><input type="date" class="form-control" id="csFrom"></div></div>
<div class="col cs-visual-field"><label class="form-label" for="csTo">End Date</label><div class="cs-visual-control"><img src="assets/img/credit-slips-ui/calendar.webp" alt="" aria-hidden="true"><input type="date" class="form-control" id="csTo"></div></div>
<div class="col cs-visual-field"><label class="form-label" for="csGroup">Credit Customer</label><div class="cs-visual-control"><img src="assets/img/credit-slips-ui/customers.webp" alt="" aria-hidden="true"><select class="form-select" id="csGroup"><option value="">All Customers</option></select></div></div>
<div class="col cs-visual-field"><label class="form-label" for="csFuel">Fuel Type</label><div class="cs-visual-control"><img src="assets/img/credit-slips-ui/fuel.webp" alt="" aria-hidden="true"><select class="form-select" id="csFuel"><option value="">All Fuels</option></select></div></div>
<div class="col cs-visual-field"><label class="form-label" for="csPersonal">Personal</label><div class="cs-visual-control"><img src="assets/img/credit-slips-ui/customer.webp" alt="" aria-hidden="true"><select class="form-select" id="csPersonal"><option value="">All</option><option value="1">Personal Only</option><option value="0">Regular Only</option></select></div></div>
</div><div class="d-flex justify-content-end mt-3"><button type="button" class="btn btn-success" id="csShow"><i data-lucide="list-filter"></i> Show Slips</button></div></div></div>
<div class="card table-card"><div class="card-header d-flex justify-content-between flex-wrap gap-2 align-items-center"><h2 class="cs-visual-title"><img src="assets/img/credit-slips-ui/slip.webp" alt="" aria-hidden="true"><span>All Credit Slips</span></h2><strong id="csListAmount">₹0.00</strong></div>
<div class="table-scroll"><table class="display data-table" id="csTable" style="width:100%"><thead><tr>
<th>SL No</th><th>Date</th><th>Customer</th><th>Slip No</th><th>Product</th><th>Qty</th><th>Amount</th>
<th>Veh No</th><th>Driver Name</th><th>Cashier</th><th>Status</th><th>Actions</th>
</tr></thead><tbody></tbody></table></div>
</div>
</section>

<section id="csCreateArea" <?= !$isCreate?'hidden':'' ?>>
<div class="d-flex flex-wrap justify-content-end gap-2 mb-3" id="csModeTabs">
<button class="btn btn-primary cs-mode-btn" type="button" data-cs-mode="customer"><img src="assets/img/credit-slips-ui/customers.webp" alt="" aria-hidden="true"> Customer Wise</button>
<button class="btn btn-outline-success cs-mode-btn" type="button" data-cs-mode="slip"><img src="assets/img/credit-slips-ui/slip.webp" alt="" aria-hidden="true"> Slip Wise</button>
<button class="btn btn-outline-info cs-mode-btn" type="button" data-cs-mode="vehicle"><img src="assets/img/credit-slips-ui/vehicle.webp" alt="" aria-hidden="true"> Vehicle Wise</button>
</div>
<div class="card mb-3"><div class="card-body"><form id="csEntryForm" autocomplete="off">
<div class="row g-3 align-items-end mb-3">
<div class="col-md-3 cs-visual-field"><label class="form-label" for="csEntryDate">Business Date *</label><div class="cs-visual-control"><img src="assets/img/credit-slips-ui/calendar.webp" alt="" aria-hidden="true"><input type="date" class="form-control" id="csEntryDate" required></div></div>
<div class="col-md-4 cs-visual-field" id="csDefaultGroupArea"><label class="form-label" for="csDefaultGroup">Customer Wise — Credit Account</label><div class="cs-visual-control"><img src="assets/img/credit-slips-ui/customers.webp" alt="" aria-hidden="true"><select class="form-select" id="csDefaultGroup"><option value="">Select Customer</option></select></div></div>
<div class="col-md-5"><div class="d-flex flex-wrap gap-3">
<label class="form-check"><input class="form-check-input" type="checkbox" id="csManualSlip"><span class="form-check-label">Manual Slip No</span></label>
<label class="form-check"><input class="form-check-input" type="checkbox" id="csVehicleToggle" checked><span class="form-check-label">Vehicle No</span></label>
<label class="form-check"><input class="form-check-input" type="checkbox" id="csNotesToggle"><span class="form-check-label">Notes</span></label>
</div></div>
</div>
<datalist id="csVehicleList"></datalist>
<div class="table-scroll"><table class="table app-table data-table table-bordered align-middle" id="csEntryTable"><thead><tr>
<th>SL No</th><th>Slip No</th><th><img class="cs-inline-pic" src="assets/img/credit-slips-ui/customers.webp" alt="" aria-hidden="true">Credit Customer *</th><th><img class="cs-inline-pic" src="assets/img/credit-slips-ui/fuel.webp" alt="" aria-hidden="true">Fuel Type *</th><th><img class="cs-inline-pic" src="assets/img/credit-slips-ui/fuel.webp" alt="" aria-hidden="true">Gun / Cashier *</th><th>Rate ₹/L</th><th>Qty (L) *</th><th>Amount</th><th>Vehicle No</th><th>Cash Given</th><th>Driver Name</th><th><img class="cs-inline-pic" src="assets/img/credit-slips-ui/customer.webp" alt="" aria-hidden="true">Personal</th><th>Notes</th><th></th>
</tr></thead><tbody id="csEntryRows"></tbody></table></div>
<div class="d-flex flex-wrap align-items-center justify-content-between mt-3 gap-3">
<div class="d-flex gap-2 flex-wrap"><button class="btn btn-info" id="csMoreRows" type="button"><i data-lucide="plus"></i> Add Rows</button><button class="btn btn-outline-primary cs-picture-btn" id="csOpenCustomer" type="button"><img src="assets/img/credit-slips-ui/customer.webp" alt="" aria-hidden="true"> Add Credit Customer</button></div>
<strong id="csEntryTotal">Total ₹0.00</strong>
<button class="btn btn-success" type="submit" id="csPost" disabled><i data-lucide="check-circle"></i> Save Credit Slips</button>
</div></form></div></div>
</section>
<?php require __DIR__.'/model/credit-slips-modals.php'; ?>
</section>
<?php require __DIR__.'/include/footer.php'; ?>
</main></div>
<script src="assets/js/appearance.js"></script>
<script>
(function(){'use strict';
const API='api/credit-slips.php';
const CREATE=<?= $isCreate?'true':'false' ?>;
const URL_GROUP=<?= json_encode($selectedCreditGroup ? (string)$selectedCreditGroup : null) ?>;
const $=id=>document.getElementById(id);
const esc=v=>String(v??'').replace(/[&<>"']/g,c=>({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
const cash=v=>'₹'+Number(v||0).toLocaleString('en-IN',{minimumFractionDigits:2,maximumFractionDigits:2});
const state={groups:[],beneficiaries:[],fuels:[],assignments:[],rates:{},allowed:[],table:null,entryTable:null,rows:[],busy:false,mode:'customer',dayOpen:false,request:0};
const can=id=>state.allowed.includes(Number(id));
function icons(){try{window.lucide?.createIcons()}catch(e){}}
function toast(msg,type='success'){if(window.showToast)window.showToast(msg,{type,duration:4});}
function alertMsg(message='',type='danger'){const n=$('csAlert');n.hidden=!message;n.textContent=message;n.className='alert alert-'+type;if(message&&type==='danger')toast(message,'danger');}
function modal(id){return bootstrap.Modal.getOrCreateInstance($(id));}
function opt(v,txt){const x=document.createElement('option');x.value=String(v);x.textContent=String(txt);return x;}
function fill(id,rows,placeholder,selected=''){let s=$(id);s.replaceChildren(opt('',placeholder));rows.forEach(r=>s.append(opt(r.value,r.text)));s.value=String(selected??'');}
function moneyCents(raw){const v=String(raw??'').trim();if(!/^\d+(?:\.\d{1,2})?$/.test(v))return 0;return Math.round(Number(v)*100);}
function number3(v){return Number(v||0).toFixed(3);}
function setupOptions(data){state.groups=data.groups||[];state.beneficiaries=data.beneficiaries||[];state.fuels=data.fuels||[];state.assignments=data.assignments||[];
state.rates=data.rates||{};
if($('csVehicleList')){const names=[...new Set(state.beneficiaries.map(x=>String(x.vehicle_no||'').trim()).filter(Boolean))];$('csVehicleList').replaceChildren(...names.map(v=>opt(v,v)));}
state.allowed=(data.allowed_actions||[]).map(Number);state.dayOpen=!!data.day_open;
if($('csGroup'))fill('csGroup',state.groups.map(x=>({value:x.id,text:x.name})),'All Customers',$('csGroup').value);
if($('csFuel'))fill('csFuel',state.fuels.map(x=>({value:x.id,text:x.name})),'All Fuels',$('csFuel').value);
if($('csDefaultGroup'))fill('csDefaultGroup',state.groups.filter(x=>Number(x.status)===1).map(x=>({value:x.id,text:x.name})),'Select Customer',$('csDefaultGroup').value);
if(CREATE){$('csEntryDate').value=data.business_date;$('csEntryDate').max=data.business_date;$('csEntryDate').min=data.business_date;
$('csPost').disabled=!can(11)||!state.dayOpen;
if(!state.dayOpen)alertMsg('Open the current business day and assign an active gun in Cashiers On Duty before posting slips.','warning');
if(!state.assignments.length)alertMsg('No active gun assignments found for today. Set up Cashiers On Duty first.','warning');
}
if($('csAddLink'))$('csAddLink').classList.toggle('disabled',!can(11));
}
function entryActive(){return state.beneficiaries.filter(x=>Number(x.status)===1&&state.groups.some(g=>Number(g.id)===Number(x.indent_group_id)&&Number(g.status)===1));}
// Ignore the empty-state placeholder row inserted by DataTables after deleting all entries.
function entryRows(){return [...$('csEntryRows').querySelectorAll('tr')].filter(tr=>tr.querySelector('.cs-quantity'));}
function newRow(data={}){
const body=$('csEntryRows');if(entryRows().length>=30){toast('Maximum 30 rows per batch.','warning');return;}
const tr=document.createElement('tr');tr.innerHTML=`
<td class="cs-count"></td>
<td><input class="form-control form-control-sm cs-slip-no" maxlength="50" placeholder="Auto" disabled></td>
<td><select class="form-select form-select-sm cs-beneficiary" required><option value="">Select Customer</option></select></td>
<td><select class="form-select form-select-sm cs-fuel-select" required><option value="">Select Fuel</option></select></td>
<td><select class="form-select form-select-sm cs-assignment" required><option value="">Select Gun</option></select></td>
<td><input class="form-control form-control-sm cs-rate" readonly value="—" tabindex="-1"></td>
<td><input class="form-control form-control-sm cs-quantity" inputmode="decimal" placeholder="0.000" required></td>
<td><input class="form-control form-control-sm cs-amount" value="0.00" readonly tabindex="-1"></td>
<td><input class="form-control form-control-sm cs-vehicle" maxlength="30" list="csVehicleList"></td>
<td><input class="form-control form-control-sm cs-cash" inputmode="decimal" value="0.00"></td>
<td><input class="form-control form-control-sm cs-driver" maxlength="150"></td>
<td class="text-center"><input type="checkbox" class="form-check-input cs-personal" aria-label="Personal credit slip"></td>
<td><input class="form-control form-control-sm cs-notes" maxlength="255"></td>
<td><button type="button" class="btn btn-outline-danger btn-sm cs-delete" title="Remove row"><i data-lucide="trash-2"></i></button></td>`;
const ben=tr.querySelector('.cs-beneficiary');ben.append(...entryActive().map(x=>opt(x.id,x.group_name+' / '+x.name)));
const fuel=tr.querySelector('.cs-fuel-select');fuel.append(...state.fuels.map(x=>opt(x.id,x.name)));
tr.querySelector('.cs-delete').addEventListener('click',()=>{if(state.entryTable)state.entryTable.row(tr).remove().draw(false);else tr.remove();renumber();total();});
ben.addEventListener('change',()=>{const selected=state.beneficiaries.find(x=>String(x.id)===ben.value);if(selected&&selected.vehicle_no&&!tr.querySelector('.cs-vehicle').value)tr.querySelector('.cs-vehicle').value=selected.vehicle_no;});
fuel.addEventListener('change',()=>{renderAssignment(tr);calc(tr);});
tr.querySelector('.cs-assignment').addEventListener('change',()=>calc(tr));
tr.querySelector('.cs-quantity').addEventListener('input',()=>calc(tr));
tr.querySelector('.cs-vehicle').addEventListener('change',()=>{const number=tr.querySelector('.cs-vehicle').value.trim().toUpperCase();
if(!number)return;const matches=entryActive().filter(x=>String(x.vehicle_no||'').trim().toUpperCase()===number);
if(matches.length===1){ben.value=String(matches[0].id);}
});
tr.querySelector('.cs-cash').addEventListener('input',total);
if(state.mode==='customer'&&$('csDefaultGroup').value){const x=entryActive().find(v=>String(v.indent_group_id)===$('csDefaultGroup').value);if(x){ben.value=String(x.id);ben.dispatchEvent(new Event('change'));}}
if(data.beneficiary)ben.value=data.beneficiary;
renderAssignment(tr);
if(state.entryTable)state.entryTable.row.add(tr).draw(false);else body.append(tr);
toggleFields();renumber();icons();
}
function renderAssignment(tr){const s=tr.querySelector('.cs-assignment');const previous=s.value;const fuel=tr.querySelector('.cs-fuel-select').value;
s.replaceChildren(opt('','Select Gun'));
const matches=state.assignments.filter(a=>String(a.fuel_type_id)===fuel);
matches.forEach(a=>s.append(opt(a.id,a.gun_code+' / '+a.employee_name)));
if(matches.some(x=>String(x.id)===previous))s.value=previous;
else if(matches.length===1)s.value=String(matches[0].id);
}
function calc(tr){const fuel=tr.querySelector('.cs-fuel-select').value;const rate=Number(state.rates[fuel]??0);const qty=Number(tr.querySelector('.cs-quantity').value||0);
tr.querySelector('.cs-rate').value=rate?number3(rate):'—';
tr.querySelector('.cs-amount').value=rate>0&&qty>0?(Math.round(qty*rate*100)/100).toFixed(2):'0.00';total();}
function renumber(){entryRows().forEach((r,i)=>r.querySelector('.cs-count').textContent=String(i+1));}
function total(){let cents=0;for(const tr of entryRows())cents+=moneyCents(tr.querySelector('.cs-amount').value);$('csEntryTotal').textContent='Total '+cash(cents/100);}
function toggleFields(){
const manual=$('csManualSlip').checked,vehicle=$('csVehicleToggle').checked,notes=$('csNotesToggle').checked;
for(const tr of entryRows()){tr.querySelector('.cs-slip-no').disabled=!manual;
tr.querySelector('.cs-vehicle').disabled=!vehicle;
tr.querySelector('.cs-notes').disabled=!notes;}
}
function setMode(mode){state.mode=mode;
for(const b of document.querySelectorAll('[data-cs-mode]')){const on=b.dataset.csMode===mode;
b.className='btn cs-mode-btn '+(on?'btn-'+({customer:'primary',slip:'success',vehicle:'info'}[mode]):'btn-outline-'+({customer:'primary',slip:'success',vehicle:'info'}[b.dataset.csMode]));}
$('csDefaultGroupArea').hidden=mode!=='customer';
if(mode==='slip'){$('csManualSlip').checked=true;toggleFields();}
if(mode==='vehicle'){$('csVehicleToggle').checked=true;toggleFields();}
if(mode==='customer')$('csDefaultGroup').focus();
else if(mode==='slip')$('csEntryRows').firstElementChild?.querySelector('.cs-slip-no')?.focus();
else $('csEntryRows').firstElementChild?.querySelector('.cs-vehicle')?.focus();
}
function loadTable(data){
$('csTotal').textContent=Number(data.summary?.total||0).toLocaleString('en-IN');
$('csAmount').textContent=cash(data.summary?.amount);
$('csPosted').textContent=Number(data.summary?.posted||0).toLocaleString('en-IN');
$('csCancelled').textContent=Number(data.summary?.cancelled||0).toLocaleString('en-IN');
$('csListAmount').textContent=cash(data.summary?.amount);
state.rows=data.rows||[];
if(data.truncated)alertMsg('Showing the latest 5,000 slips for these filters. Narrow the date range for a complete list.','warning');else alertMsg('');
if(state.table){state.table.clear().rows.add(state.rows).draw();AppDataTable.applyExportPermissions(state.table,state.allowed);}
icons();
}
function initTable(){
if(!window.AppDataTable){alertMsg('Shared ERP DataTable component could not load.');return;}
state.table=AppDataTable.init('#csTable',{serverSide:false,searching:false,appSearch:false,autoWidth:false,pageLength:25,
  order:[[1,'desc']],appPageLengths:[10,25,50,100],
  columns:[
    {data:null,orderable:false,searchable:false,render:(_v,_t,_r,m)=>m.row+1},
    {data:'issued_at',render:(v,t)=>t==='display'?esc(String(v||'').slice(0,10).split('-').reverse().join('-')):v},
    {data:'customer_name',render:(v,t,r)=>{
      if(t!=='display')return v??'';
      const ref=String(r.group_ref||'');
      return /^r1\.[A-Za-z0-9_-]+\.[A-Za-z0-9_-]+\.[A-Za-z0-9_-]+$/.test(ref)
        ? '<a class="text-primary fw-semibold" href="credit-customer-detail.php?ref='+encodeURIComponent(ref)+'" title="View Credit Customer Details">'+esc(v||'—')+'</a>'
        : esc(v||'—');
    }},
    {data:'issue_no',render:(v,t)=>t==='display'?esc(v):v},
    {data:'fuel_name',render:(v,t)=>t==='display'?esc(v):v},
    {data:'quantity',className:'text-end',render:(v,t)=>t==='display'?number3(v):Number(v)},
    {data:'amount',className:'text-end',render:(v,t)=>t==='display'?cash(v):Number(v)},
    {data:'vehicle_no',render:(v,t)=>t==='display'?esc(v||'—'):(v||'')},
    {data:'driver_name',render:(v,t)=>t==='display'?esc(v||'—'):(v||'')},
    {data:'cashier_name',render:(v,t)=>t==='display'?esc(v):v},
    {data:'status',render:(v,t)=>t==='display'?(Number(v)===1?'<span class="dt-status active">Posted</span>':'<span class="dt-status inactive">Cancelled</span>'):Number(v)},
    {data:null,orderable:false,searchable:false,render:(_v,t,r)=>t==='display'?'<button type="button" class="btn btn-info btn-sm" data-cs-detail="'+Number(r.id)+'" title="View"><i data-lucide="eye"></i></button>':''}
  ],language:{emptyTable:'No credit slips found.'}
});
window.jQuery('#csTable').on('draw.dt',()=>{let p=state.table.page.info();state.table.column(0,{page:'current'}).nodes().each((c,i)=>c.textContent=String(p.start+i+1));icons();});
$('csTable').addEventListener('click',e=>{const b=e.target.closest('[data-cs-detail]');if(!b)return;const r=state.rows.find(x=>String(x.id)===b.dataset.csDetail);if(!r)return;
for(const [id,value] of Object.entries({csDetailNo:r.issue_no,csDetailDate:r.issued_at,csDetailAccount:r.customer_name,csDetailBeneficiary:r.beneficiary_name,
csDetailProduct:r.fuel_name,csDetailGun:r.gun_code+' / '+r.cashier_name,csDetailQuantity:number3(r.quantity),csDetailRate:cash(r.rate),
csDetailAmount:cash(r.amount),csDetailReceived:cash(r.received_amount),csDetailVehicle:r.vehicle_no||'—',csDetailDriver:r.driver_name||'—',csDetailStatus:Number(r.status)===1?'Posted':'Cancelled'}))$(id).textContent=value;
modal('csDetailModal').show();});
}
async function loadList(first=false){const seq=++state.request;
try{const params=new URLSearchParams({view:'list',from:$('csFrom').value,to:$('csTo').value});
for(const [id,key] of [['csGroup','group_id'],['csFuel','fuel_type_id'],['csPersonal','personal']]){if($(id).value)params.set(key,$(id).value);}
const response=await App.api(API+'?'+params);if(seq!==state.request)return;const data=response.data||{};
setupOptions(data);loadTable(data);}
catch(e){alertMsg(e.message||'Unable to load Credit Slips.');}}
async function startCreate(){try{const response=await App.api(API+'?view=options');const data=response.data||{};setupOptions(data);
// Keep the selected customer when opening Add Credit Slips from Customer Details.
if(URL_GROUP && /^\d+$/.test(URL_GROUP) && state.groups.some(g=>String(g.id)===URL_GROUP && Number(g.status)===1)){
  $('csDefaultGroup').value=URL_GROUP;
}
for(let i=0;i<5;i++)newRow();setMode('customer');}
catch(e){alertMsg(e.message||'Unable to load Credit Slips form.');}}
function captureRows(){const rows=[];
for(const tr of entryRows()){const get=cl=>tr.querySelector('.'+cl);const qty=get('cs-quantity').value.trim();const ben=get('cs-beneficiary').value;
if(!qty&&!get('cs-slip-no').value.trim()&&!get('cs-driver').value.trim()&&!get('cs-notes').value.trim()&&moneyCents(get('cs-cash').value)===0)continue;
rows.push({issue_no:get('cs-slip-no').disabled?'':get('cs-slip-no').value.trim(),beneficiary_id:ben,fuel_type_id:get('cs-fuel-select').value,
assignment_id:get('cs-assignment').value,quantity:qty,vehicle_no:get('cs-vehicle').disabled?'':get('cs-vehicle').value,
 cash_given:get('cs-cash').value||'0',driver_name:get('cs-driver').value,notes:get('cs-notes').disabled?'':get('cs-notes').value,
 is_personal:get('cs-personal').checked?1:0});}
return rows;
}
async function post(e){e.preventDefault();if(state.busy||!can(11)||!state.dayOpen)return;
const rows=captureRows();if(!rows.length){alertMsg('Enter at least one valid credit slip row.');return;}
if(rows.length>30){alertMsg('Maximum 30 slips per batch.');return;}
state.busy=true;$('csPost').disabled=true;
try{const res=await App.api(API,{method:'POST',body:{operation:'bulk_post',date:$('csEntryDate').value,rows}});
toast(res.message||'Credit Slips saved.');window.location.assign('credit-slips.php');}
catch(e){alertMsg(e.message||'Unable to save Credit Slips.');}finally{state.busy=false;$('csPost').disabled=!can(11)||!state.dayOpen;}}
async function addCustomer(e){e.preventDefault();const name=$('csCustomerName').value.trim();if(!name){alertMsg('Enter a customer name.');return;}
$('csCustomerSave').disabled=true;
try{const res=await App.api('api/credit-customers.php',{method:'POST',body:{operation:'bulk_add',rows:[{name}]}});
if(res.data?.skipped?.length){alertMsg('Customer name already exists. Choose that customer.','warning');}
else{modal('csCustomerModal').hide();toast('Credit customer added.');await startCreateReload();}}
catch(err){alertMsg(err.message||'Unable to add customer.');}finally{$('csCustomerSave').disabled=false;}}
async function startCreateReload(){const old=entryRows().map(tr=>({beneficiary:tr.querySelector('.cs-beneficiary').value,fuel:tr.querySelector('.cs-fuel-select').value,
assignment:tr.querySelector('.cs-assignment').value,qty:tr.querySelector('.cs-quantity').value,vehicle:tr.querySelector('.cs-vehicle').value,
cash:tr.querySelector('.cs-cash').value,driver:tr.querySelector('.cs-driver').value,slip:tr.querySelector('.cs-slip-no').value,personal:tr.querySelector('.cs-personal').checked,notes:tr.querySelector('.cs-notes').value}));
const res=await App.api(API+'?view=options');setupOptions(res.data||{});if(state.entryTable)state.entryTable.clear().draw(false);else $('csEntryRows').replaceChildren();
for(const v of old){newRow();const tr=$('csEntryRows').lastElementChild;for(const [className,val] of Object.entries({'cs-beneficiary':v.beneficiary,'cs-fuel-select':v.fuel,'cs-quantity':v.qty,'cs-vehicle':v.vehicle,'cs-cash':v.cash,'cs-driver':v.driver,'cs-slip-no':v.slip,'cs-notes':v.notes}))tr.querySelector('.'+className).value=val;
tr.querySelector('.cs-personal').checked=v.personal;renderAssignment(tr);tr.querySelector('.cs-assignment').value=v.assignment;calc(tr);}
}
function initEntryTable(){
// Existing ERP AppDataTable provides responsive labels/cards. Editing rows must
// never be sorted, filtered or paged or the submitted batch could be incomplete.
if(!window.AppDataTable?.ensureAvailable?.()){alertMsg('Shared ERP DataTable component could not load.');return;}
state.entryTable=AppDataTable.init('#csEntryTable',{
 serverSide:false,searching:false,appSearch:false,ordering:false,paging:false,
 info:false,autoWidth:false,order:[],buttons:[],columnDefs:[{targets:'_all',orderable:false,searchable:false}],
 language:{emptyTable:'Add credit slips using Add Rows.'}
});
// The input grid is an editor, not a report: use only AppDataTable's responsive
// table layout, without list controls (Show entries, Search, Export, footer).
const controls=state.entryTable?._appControls;
if(controls){controls.searchRow?.remove();controls.toolbar?.remove();controls.footer?.remove();}
window.jQuery('#csEntryTable').on('draw.dt',()=>{renumber();icons();});
}
function initCreate(){
initEntryTable();
$('csMoreRows').addEventListener('click',()=>{for(let i=0;i<5;i++)newRow();});
$('csEntryForm').addEventListener('submit',post);
$('csManualSlip').addEventListener('change',toggleFields);
$('csVehicleToggle').addEventListener('change',toggleFields);
$('csNotesToggle').addEventListener('change',toggleFields);
$('csDefaultGroup').addEventListener('change',()=>{
const group=$('csDefaultGroup').value;const beneficiary=entryActive().find(x=>String(x.indent_group_id)===group);
for(const tr of entryRows()){if(beneficiary){tr.querySelector('.cs-beneficiary').value=String(beneficiary.id);tr.querySelector('.cs-beneficiary').dispatchEvent(new Event('change'));}}});
for(const id of ['csOpenCustomer','csOpenCustomerTop'])$(id)?.addEventListener('click',()=>{$('csNewCustomerForm').reset();modal('csCustomerModal').show();});
$('csNewCustomerForm').addEventListener('submit',addCustomer);
for(const b of document.querySelectorAll('[data-cs-mode]'))b.addEventListener('click',()=>setMode(b.dataset.csMode));
startCreate();
}
function initList(){
const d=new Date(),today=d.getFullYear()+'-'+String(d.getMonth()+1).padStart(2,'0')+'-'+String(d.getDate()).padStart(2,'0');
const from=new Date(d.getTime()-6*86400000);const start=from.getFullYear()+'-'+String(from.getMonth()+1).padStart(2,'0')+'-'+String(from.getDate()).padStart(2,'0');
$('csFrom').value=start;$('csTo').value=today;
const dsrDate=new URLSearchParams(location.search).get('date')||'';
if(/^\d{4}-\d{2}-\d{2}$/.test(dsrDate)&&Number.isFinite(Date.parse(dsrDate))&&new Date(dsrDate).toISOString().slice(0,10)===dsrDate&&dsrDate<=today){$('csFrom').value=dsrDate;$('csTo').value=dsrDate;}
const dsrParams=new URLSearchParams(location.search),dsrFrom=dsrParams.get('from')||'',dsrTo=dsrParams.get('to')||'';
const validDsrDate=v=>/^\d{4}-\d{2}-\d{2}$/.test(v)&&Number.isFinite(Date.parse(v))&&new Date(v).toISOString().slice(0,10)===v&&v<=today&&v>='2000-01-01';
if(validDsrDate(dsrFrom)&&validDsrDate(dsrTo)&&dsrFrom<=dsrTo){$('csFrom').value=dsrFrom;$('csTo').value=dsrTo;}

if(URL_GROUP && /^\d+$/.test(URL_GROUP) && Number(URL_GROUP)>0){$('csGroup').append(opt(URL_GROUP,'Selected customer'));$('csGroup').value=URL_GROUP;}
$('csShow').addEventListener('click',()=>loadList());
initTable();loadList(true);
}
// Temporary Credit extension: keep ordinary credit slips and temporary advances separate.
const temp={rows:[],employees:[],methods:[],allowed:[],dayOpen:false,businessDate:'',busy:false};
const cents=v=>Math.round(Number(v||0)*100);
function tempBusy(b,id){temp.busy=b;if($(id))$(id).disabled=b;}
function tempMethodOptions(id,previous=''){
 const el=$(id);if(!el)return;
 fill(id,temp.methods.map(x=>({value:x.id,text:x.method_name})),'Select Mode',previous);
 if(!el.value){const cashMode=temp.methods.find(x=>x.method_code==='CASH');if(cashMode)el.value=String(cashMode.id);}
}
function tempReceivedToggle(){
 const show=cents($('csTempReceived').value)>0;
 $('csTempInitialPayArea').hidden=!show;
 $('csTempMethod').required=show;
 if(show)tempMethodOptions('csTempMethod',$('csTempMethod').value);
}
function tempLoadOptions(data){
 temp.allowed=(data.allowed_actions||[]).map(Number);
 temp.employees=data.employees||[];
 temp.methods=data.payment_methods||[];
 temp.dayOpen=!!data.day_open;
 temp.businessDate=String(data.business_date||'');
 $('csTempDate').value=temp.businessDate;
 for(const id of ['csTempCashier','csTempPayCashier'])
  fill(id,temp.employees.map(e=>({value:e.id,text:e.name})),'Select Cashier',$(id).value);
 for(const id of ['csTempMethod','csTempPayMethod'])tempMethodOptions(id,$(id).value);
 const permitted=temp.allowed.includes(2);
 const enabled=permitted&&temp.dayOpen;
 $('csTempNew').disabled=!enabled;
 $('csTempNew').title=enabled?'Add New Amount':(!permitted?'Create permission is required':'Open the current business day before adding an amount');
 const notice=$('csTempAccessNotice');
 notice.hidden=enabled;
 $('csTempAccessText').textContent=permitted?'Current business day is not open. Open it through Cashiers On Duty before adding an amount.':'Create permission is not available for this login.';
 $('csTempDutyLink').hidden=!permitted||temp.dayOpen;
}
function tempRender(data){
 const rows=data.rows||[];temp.rows=rows;
 const body=$('csTempRows');body.replaceChildren();
 if(!rows.length){const tr=document.createElement('tr');tr.innerHTML='<td colspan="9" class="text-center text-muted">No temporary credits found.</td>';body.append(tr);}
 else for(const [i,r] of rows.entries()){
  const pending=cents(r.pending_amount);
  const canReceive=temp.allowed.includes(29)&&temp.dayOpen&&pending>0&&Number(r.status)===1;
  const tr=document.createElement('tr');
  tr.innerHTML=`<td data-label="SL No">${i+1}</td>
   <td data-label="Cashier">${esc(r.cashier_name)}</td>
   <td data-label="Date">${esc(String(r.entry_date).split('-').reverse().join('-'))}</td>
   <td data-label="Customer Name">${esc(r.customer_name)}</td>
   <td data-label="Actual Amount" class="text-end">${cash(r.actual_amount)}</td>
   <td data-label="Pending Amount" class="text-end">${cash(r.pending_amount)}</td>
   <td data-label="Received Amount" class="text-end">${cash(r.received_amount)}</td>
   <td data-label="Payment Mode">${esc(r.payment_mode||'—')}</td>
   <td data-label="Actions">${canReceive?`<button class="btn btn-success btn-sm" type="button" data-cs-temp-receive="${Number(r.id)}">Receive</button>`:(Number(r.status)===2?'<span class="dt-status inactive">Cancelled</span>':'—')}</td>`;
  body.append(tr);
 }
 $('csTempTotalActual').textContent=cash(data.totals?.actual);
 $('csTempTotalPending').textContent=cash(data.totals?.pending);
 $('csTempTotalReceived').textContent=cash(data.totals?.received);
 $('csTempNotice').hidden=!data.truncated;
 $('csTempNotice').textContent=data.truncated?'Showing the latest 1,000 records. Review earlier entries in the ledger.':'';
 icons();
}
async function tempLoad(){
 $('csTempNew').disabled=true;
 $('csTempNew').title='Loading Temporary Credit';
 $('csTempAccessNotice').hidden=true;
 $('csTempRows').innerHTML='<tr><td colspan="9" class="text-center text-muted">Loading temporary credits...</td></tr>';
 try{
  const result=await App.api(API+'?view=temp');
  tempLoadOptions(result.data||{});tempRender(result.data||{});
 }catch(error){
  $('csTempRows').innerHTML='<tr><td colspan="9" class="text-center text-danger">Unable to load temporary credits.</td></tr>';
  $('csTempAccessNotice').hidden=false;
  $('csTempAccessText').textContent=error.message||'Unable to load Temporary Credit.';
  $('csTempDutyLink').hidden=true;
  alertMsg(error.message||'Unable to load Temporary Credit.');
 }
}
// Show one Bootstrap modal at a time. Keep the list and entry/payment forms
// as separate sibling modals (never nest one modal inside another).
let tempNextModal = null;
let tempReturnBusy = false;
function tempChild(modalId){
 if(temp.busy)return;
 const list=$('csTempModal');
 if(!list.classList.contains('show')){modal(modalId).show();return;}
 tempNextModal=modalId;
 modal('csTempModal').hide();
}
async function tempReturnToList(){
 if(tempReturnBusy)return;
 tempReturnBusy=true;
 try{
  modal('csTempModal').show();
  await tempLoad();
 }finally{tempReturnBusy=false;}
}
function tempInitNew(){
 if(!temp.allowed.includes(2)||!temp.dayOpen)return;
 $('csTempNewForm').reset();$('csTempDate').value=temp.businessDate;
 fill('csTempCashier',temp.employees.map(e=>({value:e.id,text:e.name})),'Select Cashier');
 $('csTempReceived').value='0.00';tempMethodOptions('csTempMethod');tempReceivedToggle();
 tempChild('csTempNewModal');
}
function tempInitReceive(id){
 const r=temp.rows.find(x=>Number(x.id)===Number(id));if(!r)return;
 $('csTempPayForm').reset();
 $('csTempPayId').value=String(r.id);
 $('csTempPayCustomer').textContent=String(r.customer_name);
 $('csTempPayPending').textContent=cash(r.pending_amount);
 $('csTempPayAmount').value=Number(r.pending_amount).toFixed(2);
 fill('csTempPayCashier',temp.employees.map(e=>({value:e.id,text:e.name})),'Select Cashier',r.cashier_employee_id);
 tempMethodOptions('csTempPayMethod');tempChild('csTempPayModal');
}
async function tempCreate(e){e.preventDefault();if(temp.busy)return;
 const amount=$('csTempAmount').value.trim(),received=$('csTempReceived').value.trim()||'0';
 if(!temp.dayOpen){alertMsg('Open the current business day first.');return;}
 if(cents(received)>cents(amount)){alertMsg('Received Amount cannot exceed Amount.');return;}
 const payload={operation:'temp_create',date:$('csTempDate').value,customer_name:$('csTempCustomer').value.trim(),
  actual_amount:amount,cashier_employee_id:$('csTempCashier').value,received_amount:received,
  payment_method_id:cents(received)>0?$('csTempMethod').value:'',reference_no:$('csTempReference').value.trim(),notes:$('csTempNotes').value.trim()};
 tempBusy(true,'csTempSave');
 try{const res=await App.api(API,{method:'POST',body:payload});toast(res.message||'Temporary Credit saved.');modal('csTempNewModal').hide();}
 catch(error){alertMsg(error.message||'Unable to save Temporary Credit.');}
 finally{tempBusy(false,'csTempSave');}
}
async function tempReceive(e){e.preventDefault();if(temp.busy)return;
 const payload={operation:'temp_receive',date:temp.businessDate,id:$('csTempPayId').value,
  amount:$('csTempPayAmount').value.trim(),cashier_employee_id:$('csTempPayCashier').value,
  payment_method_id:$('csTempPayMethod').value,reference_no:$('csTempPayReference').value.trim()};
 tempBusy(true,'csTempPaySave');
 try{const res=await App.api(API,{method:'POST',body:payload});toast(res.message||'Payment saved.');modal('csTempPayModal').hide();}
 catch(error){alertMsg(error.message||'Unable to save Temporary Credit payment.');}
 finally{tempBusy(false,'csTempPaySave');}
}
function tempInit(){
 const button=$('csTempOpen');if(!button)return;
 button.addEventListener('click',()=>{modal('csTempModal').show();tempLoad();});
 $('csTempNew').addEventListener('click',tempInitNew);
 $('csTempNewForm').addEventListener('submit',tempCreate);
 $('csTempPayForm').addEventListener('submit',tempReceive);
 $('csTempReceived').addEventListener('input',tempReceivedToggle);
 $('csTempRows').addEventListener('click',e=>{
  const btn=e.target.closest('[data-cs-temp-receive]');if(btn)tempInitReceive(btn.dataset.csTempReceive);
 });
 // The next modal opens only after the list has completely closed.
 $('csTempModal').addEventListener('hidden.bs.modal',()=>{
  if(!tempNextModal)return;
  const next=tempNextModal;tempNextModal=null;
  modal(next).show();
 });
 $('csTempNewModal').addEventListener('shown.bs.modal',()=>$('csTempCustomer').focus());
 $('csTempPayModal').addEventListener('shown.bs.modal',()=>$('csTempPayAmount').focus());
 // Save, Cancel, X and Esc all return to a fresh Temporary Credit list.
 for(const id of ['csTempNewModal','csTempPayModal']){
  $(id).addEventListener('hidden.bs.modal',tempReturnToList);
 }
}

if(CREATE)initCreate();else {initList();tempInit();}icons();
})();
</script></body></html>
