<?php
/** Read-only collection reports, protected by the existing branch-scoped DSR API. */
declare(strict_types=1);
require_once __DIR__.'/include/web-config.php';
$reports=['cash'=>['Cash Received From Duties','payment.webp'],'cheque'=>['Cheque Sale Report','payment.webp'],'shortage'=>['Cashier Shortages Report','ledger.webp']];
$type=is_string($_GET['type']??null)?$_GET['type']:'';
if(!isset($reports[$type])){http_response_code(400);exit('Invalid collection report.');}
[$pageTitle,$image]=$reports[$type];
?>
<!doctype html><html lang="en"><head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title><?=web_h($pageTitle)?> · <?=web_h(app_name())?></title>
<?php render_frontend_config_script(); ?>
<script src="assets/js/runtime.js"></script><link rel="stylesheet" href="assets/css/style.css">
<script src="https://unpkg.com/lucide@0.468.0/dist/umd/lucide.min.js" defer></script>
<style>
.dsr-report .dr-title{display:flex;align-items:center;gap:10px;margin:0;font-size:22px}.dsr-report .dr-title img{width:36px;height:36px;object-fit:contain}.dsr-report .dr-heading{background:var(--primary);color:var(--ui-on-brand);padding:12px 16px;font-size:16px;font-weight:700;margin:0}.dsr-report .dr-panel{overflow:hidden;margin-bottom:16px}.dsr-report th{white-space:nowrap}.dsr-report .dr-total{font-weight:700;background:var(--ui-surface-2)}.dsr-report .dr-amount{text-align:right;white-space:nowrap;font-variant-numeric:tabular-nums}.dsr-report .dr-note{padding:10px 16px;color:var(--ui-muted);font-size:12px;margin:0}.dsr-report .dr-kpi{font-size:24px;font-weight:700;color:var(--primary)}
@media print{.dsr-report .dr-actions,.dsr-report form{display:none!important}.dsr-report .dr-panel{break-inside:avoid}.dsr-report .dr-heading{color:#111;background:#eee}}
</style></head><body>
<div class="app-shell"><?php require __DIR__.'/include/sidebar.php'; ?><main class="main-stage"><?php require __DIR__.'/include/topbar.php'; ?>
<section class="page-content dsr-report">
<script src="assets/js/toaster.js"></script><script src="assets/js/app.js"></script><script src="assets/js/theme.js"></script><script src="assets/js/layout.js"></script>
<div class="d-flex align-items-center justify-content-between flex-wrap gap-2 mb-3">
<h1 class="dr-title"><img src="<?=web_h('assets/img/common/'.$image)?>" alt=""><?=web_h($pageTitle)?></h1>
<div class="dr-actions d-flex gap-2"><a class="btn btn-outline-secondary" id="drBack" href="dsr.php">Back to DSR</a><button type="button" class="btn btn-primary" id="drPrint" disabled>Print Report</button></div></div>
<div class="card mb-3"><div class="card-body"><form id="drForm" class="d-flex flex-wrap align-items-end gap-3"><div><label class="form-label" for="drDate">Business Date</label><input class="form-control" id="drDate" type="date" required></div><button class="btn btn-success" id="drShow" type="submit">Show Report</button></form><div class="mt-3" id="drSummary" hidden><div class="text-muted">Report Total</div><div class="dr-kpi" id="drTotal"></div></div></div></div>
<p id="drStatus" role="status" aria-live="polite"></p><div id="drTables"></div>
</section><?php require __DIR__.'/include/footer.php'; ?></main></div>
<script>
(function(){'use strict';
const type=<?=json_encode($type)?>, $=id=>document.getElementById(id);
const dateToday=()=>{const d=new Date();return [d.getFullYear(),String(d.getMonth()+1).padStart(2,'0'),String(d.getDate()).padStart(2,'0')].join('-');};
const money=v=>v===null||v===undefined?'—':'₹ '+Number(v).toLocaleString('en-IN',{minimumFractionDigits:2,maximumFractionDigits:2});
const fmtDate=v=>{if(!v)return '—';const [d,t]=String(v).split(' ');return d.split('-').reverse().join('-')+(t?' '+t:'');};
function el(tag,cls,txt){const x=document.createElement(tag);if(cls)x.className=cls;if(txt!==undefined)x.textContent=String(txt??'—');return x;}
function table(title,headers,rows,amountIndex,total,note=''){
 const panel=el('section','card dr-panel');panel.append(el('h2','dr-heading',title));
 const wrap=el('div','table-responsive'),t=el('table','table table-striped table-sm mb-0'),head=t.createTHead().insertRow();
 headers.forEach((v,i)=>head.append(el('th',i===amountIndex?'dr-amount':'',v)));
 const body=t.createTBody();
 if(!rows.length){const c=body.insertRow().insertCell();c.colSpan=headers.length;c.className='text-center py-4 text-muted';c.textContent='No Entries Here';}
 rows.forEach((r,i)=>{const tr=body.insertRow();[i+1,...r].forEach((v,j)=>tr.append(el('td',j===amountIndex?'dr-amount':'',v)));});
 const foot=t.createTFoot().insertRow();foot.className='dr-total';const label=foot.insertCell();label.colSpan=amountIndex;label.textContent='Total Amount';foot.append(el('td','dr-amount',money(total)));if(headers.length>amountIndex+1)foot.insertCell().colSpan=headers.length-amountIndex-1;
 wrap.append(t);panel.append(wrap);if(note)panel.append(el('p','dr-note',note));return panel;
}
async function load(){
 const date=$('drDate').value;if(!date||date>dateToday())return;
 $('drShow').disabled=true;$('drPrint').disabled=true;$('drSummary').hidden=true;$('drTables').replaceChildren();$('drStatus').textContent='Loading report…';
 $('drBack').href='dsr.php?date='+encodeURIComponent(date);
 try{
  const result=await App.api('api/dsr.php?operation=report&date='+encodeURIComponent(date));const d=result.data||{};
  if(d.date!==date||!d.collection_details)throw new Error('Collection details unavailable. Install the updated DSR API.');
  const a=d.collection_details,s=d.summary||{},target=$('drTables');let total;
  if(type==='cash'){
   total=d.cash_handover??0;
   target.append(table('Cash Deposit To Office',['SL No','Cashier Name','Amount','Notes'],(a.cash||[]).map(x=>[x.cashier,money(x.amount),x.notes||'—']),2,total));
   target.append(table('Cashier Expenses',['SL No','Cashier Name','Expense Type','Amount','Notes'],(a.expense||[]).map(x=>[x.cashier,x.name,money(x.amount),x.notes||'—']),3,s.cashier_expenses??0));
   target.append(table('Cashier Shortage',['SL No','Cashier Name','Shortage Amount','Notes'],(a.shortage||[]).map(x=>[x.cashier,money(x.amount),x.notes||'—']),2,s.shortage??0));
  }else if(type==='cheque'){
   total=s.cheque_sales??0;target.append(table('Cheque Sales',['SL No','Date & Time','Cashier Name','Party Name','Bank Name','Cheque No','Amount','Cheque Date','Notes'],(a.cheque||[]).map(x=>[fmtDate(x.recorded_at),x.cashier,x.party||'—',x.bank||'—',x.reference||'—',money(x.amount),fmtDate(x.date),x.notes||'—']),6,total,'Finalized cashier cheque declarations; not bank-cleared amounts.'));
  }else{
   total=s.shortage??0;target.append(table('Cashier Shortages',['SL No','Date','Cashier Name','Shortage Amount','Balance','Notes'],(a.shortage||[]).map(x=>[fmtDate(x.date),x.cashier,money(x.amount),money(x.balance),x.notes||'—']),3,total,'Recovery balances are not available in the current database.'));
  }
  $('drTotal').textContent=money(total);$('drSummary').hidden=false;$('drPrint').disabled=false;$('drStatus').textContent=d.day_id?'':'No operational day recorded for this date.';
  const url=new URL(location.href);url.searchParams.set('date',date);history.replaceState(null,'',url.href);
 }catch(e){$('drStatus').textContent=e.message||'Unable to load report.';}finally{$('drShow').disabled=false;}
}
document.addEventListener('DOMContentLoaded',()=>{if(!App.requireAuth())return;const date=new URLSearchParams(location.search).get('date')||'';$('drDate').max=dateToday();$('drDate').value=date<=dateToday()?date:'';if(!$('drDate').value)$('drDate').value=AppRuntime.workingDate();$('drForm').addEventListener('submit',e=>{e.preventDefault();if(e.currentTarget.reportValidity())load();});$('drPrint').addEventListener('click',()=>window.print());load();});
})();
</script><script src="assets/js/appearance.js"></script></body></html>
