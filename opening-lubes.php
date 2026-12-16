<?php
/** Fuel Station ERP | Settings > Set Opening Balance > Lubes. */
declare(strict_types=1);
require_once __DIR__ . '/include/web-config.php';
$pageTitle = 'Lubes Opening Quantity';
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
 <div><h1>Lubes Opening Quantity</h1><p>Settings / Set Opening Balance / Lubes</p></div>
 <div class="buttons d-flex flex-wrap gap-2 justify-content-end">
  <button type="button" class="btn btn-primary" id="olubeOpen" disabled><i data-lucide="package"></i> Update Opening Quantity</button>
  <button type="button" class="btn btn-outline-secondary" id="olubeRefresh"><i data-lucide="refresh-cw"></i> Refresh</button>
 </div>
</div>
<div class="card mb-3">
 <div class="card-header d-flex align-items-center justify-content-between flex-wrap gap-2">
  <div><h2>Lubes Opening Stock</h2><p>Saved Bunk / Table opening quantities and current physical stock.</p></div>
  <span class="badge bg-secondary" id="olubeCount">0 products</span>
 </div>
 <div class="card-body">
  <div id="olubeMessage" class="alert alert-warning" role="alert" hidden></div>
  <p class="small muted">Selected baseline date: <strong id="olubeDateDisplay">—</strong>. The quantity on that date is carried forward as the next day's opening stock.</p>
  <div class="table-responsive">
   <table class="table table-hover align-middle">
    <thead class="table-light"><tr><th>SL No</th><th>Lube Product</th><th>Opening Quantity</th><th>Current Bunk Stock</th></tr></thead>
    <tbody id="olubeListRows"><tr><td colspan="4" class="text-center muted py-4">Loading lube products...</td></tr></tbody>
   </table>
  </div>
  <p class="small muted">Saving applies the end-of-day opening balance to live Bunk / Table stock, preserving subsequent stock movements. Re-saving an unchanged balance does not add stock twice. No purchase or supplier bill is created. Stock cost is unchanged.</p>
  <div class="d-flex flex-wrap gap-2 justify-content-end mt-3">
   <a href="module-dashboard.php" class="btn btn-outline-secondary" id="olubeBack"><i data-lucide="arrow-left"></i> Set Opening Balance</a>
   <button type="button" class="btn btn-primary" id="olubeEdit" disabled><i data-lucide="square-pen"></i> Edit Opening Quantity</button>
  </div>
 </div>
</div>
<?php require __DIR__ . '/model/opening-lubes-modals.php'; ?>
<script>
(function(){
 'use strict';
 const e=id=>document.getElementById(id);
 const state={items:[],actions:[],revision:'',date:'',today:'',busy:false,backUrl:'module-dashboard.php'};
 const allowed=()=>state.actions.includes(3);
 function icons(){if(window.lucide)window.lucide.createIcons();}
 function message(id,text){const el=e(id);if(!el)return;el.textContent=text||'';el.hidden=!text;}
 function dateDisplay(date){if(!/^\d{4}-\d{2}-\d{2}$/.test(date||''))return '—';const [y,m,d]=date.split('-');return d+'-'+m+'-'+y;}
 function el(tag,classes,text){const node=document.createElement(tag);if(classes)node.className=classes;if(text!==undefined)node.textContent=String(text);return node;}
 function busy(flag){
   state.busy=Boolean(flag);
   const readOnly=state.busy||!allowed()||!state.items.length;
   ['olubeOpen','olubeEdit','olubeSave'].forEach(id=>e(id).disabled=readOnly);
   e('olubeRefresh').disabled=state.busy;
   e('olubeDate').disabled=state.busy||!allowed();
   e('olubeEditRows').querySelectorAll('input').forEach(input=>input.disabled=state.busy||!allowed());
 }
 function showList(){
   const target=e('olubeListRows');target.replaceChildren();
   e('olubeCount').textContent=state.items.length+' products';
   e('olubeDateDisplay').textContent=dateDisplay(state.date);
   if(!state.items.length){const r=el('tr'),c=el('td','text-center muted py-4','No active lube products. Add them in Lubes Inventory first.');c.colSpan=4;r.append(c);target.append(r);return;}
   state.items.forEach((item,i)=>{
     const row=el('tr');row.append(el('td','',i+1));
     const name=el('td');name.append(el('strong','',item.name));name.append(el('small','d-block muted',item.sku||''));row.append(name);
     row.append(el('td','',item.quantity===null?'Not set':item.quantity+' '+(item.unit||'')));
     row.append(el('td','',String(item.live_quantity??'0')+' '+(item.unit||'')));
     target.append(row);
   });
 }
 function showForm(){
   e('olubeDate').max=state.today;
   e('olubeDate').value=state.date;
   const body=e('olubeEditRows');body.replaceChildren();
   if(!state.items.length){const row=el('tr'),cell=el('td','text-center muted py-4','No active lube products found.');cell.colSpan=3;row.append(cell);body.append(row);return;}
   state.items.forEach((item,i)=>{
     const row=el('tr');row.dataset.ref=item.ref;
     row.append(el('td','',i+1));
     const name=el('td');name.append(el('strong','',item.name));if(item.unit)name.append(el('small','d-block muted',item.unit));row.append(name);
     const inputCell=el('td');const input=el('input','form-control olube-quantity');
     input.type='text';input.inputMode='decimal';input.maxLength=15;input.placeholder='Opening Stock';
     input.setAttribute('aria-label','Opening quantity for '+item.name);
     input.value=item.quantity===null?'':String(item.quantity);
     inputCell.append(input);row.append(inputCell);body.append(row);
   });
   busy(state.busy);
 }
 function openEditor(){
   if(!allowed()){window.showToast('Update permission is required for Lubes Opening Quantity.',{type:'warning',duration:3});return;}
   if(!state.items.length){window.showToast('Add lube products in Lubes Inventory first.',{type:'warning',duration:3});return;}
   message('olubeModalError','');showForm();bootstrap.Modal.getOrCreateInstance(e('olubeEditModal')).show();icons();
 }
 async function load(date){
   message('olubeMessage','');busy(true);
   try{
     const query=date?'?date='+encodeURIComponent(date):'';
     const result=await App.api('api/opening-lubes.php'+query),data=result.data||{};
     state.items=Array.isArray(data.items)?data.items:[];
     state.actions=Array.isArray(data.allowed_actions)?data.allowed_actions.map(Number):[];
     state.revision=String(data.revision||'');state.date=String(data.date||'');state.today=String(data.today||'');
     showList();
     if(!allowed())message('olubeMessage','You have View permission only. Enable Update permission for Lubes Opening Balance to save quantities.');
   }catch(err){
     state.items=[];state.actions=[];showList();
     message('olubeMessage',err.message||'Unable to load opening quantities.');
     window.showToast(err.message||'Unable to load opening quantities.',{type:'danger',duration:3});
     throw err;
   }finally{busy(false);icons();}
 }
 function findBack(items){
   for(const item of items||[]){
     if(item.menu_path==='set-opening-balance'&&typeof item.module_url==='string')return item.module_url;
     const result=findBack(item.children||[]);if(result)return result;
   }
   return '';
 }
 async function setBack(){
   try{const r=await App.api('api/sidebar.php?page=opening-lubes.php');
     const url=findBack((r.data||{}).menus||[]);
     if(/^module-dashboard\.php\?section=[A-Za-z0-9_-]{16,512}$/.test(url)){
       state.backUrl=url;e('olubeBack').href=url;
     }
   }catch(err){}
 }
 document.addEventListener('DOMContentLoaded',async()=>{
   const ids=['olubeOpen','olubeEdit','olubeRefresh','olubeSave','olubeDate','olubeEditRows',
     'olubeListRows','olubeForm','olubeWarningModal','olubeEditModal','olubeWarningOk'];
   const missing=ids.filter(id=>!e(id));
   if(missing.length){console.error('Lubes opening UI missing:',missing);return;}
   if(!window.App||!window.bootstrap||!window.bootstrap.Modal){
     message('olubeMessage','Application scripts or Bootstrap modal are not loaded.');return;
   }
   e('olubeOpen').addEventListener('click',openEditor);
   e('olubeEdit').addEventListener('click',openEditor);
   e('olubeRefresh').addEventListener('click',()=>load(state.date).catch(()=>{}));
   e('olubeWarningOk').addEventListener('click',()=>bootstrap.Modal.getOrCreateInstance(e('olubeWarningModal')).hide());
   e('olubeDate').addEventListener('change',async()=>{
     const selected=e('olubeDate').value;
     if(!selected)return;
     if(selected>state.today){message('olubeModalError','Opening date cannot be in the future.');return;}
     message('olubeModalError','');
     try{await load(selected);showForm();}
     catch(err){message('olubeModalError','Unable to load saved stock for this date.');}
   });
   e('olubeForm').addEventListener('submit',async event=>{
     event.preventDefault();if(state.busy||!allowed())return;
     const items=[...e('olubeEditRows').querySelectorAll('tr[data-ref]')].map(row=>({
       ref:row.dataset.ref,quantity:row.querySelector('.olube-quantity').value.trim()
     }));
     if(!items.some(item=>item.quantity!=='')){
       message('olubeModalError','Enter an opening quantity for at least one product.');return;
     }
     if(items.some(item=>item.quantity!==''&&!/^(?:0|[1-9][0-9]{0,10})(?:\.[0-9]{1,3})?$/.test(item.quantity))){
       message('olubeModalError','Opening quantities must be non-negative, with up to 3 decimals.');return;
     }
     message('olubeModalError','');busy(true);
     try{
       const result=await App.api('api/opening-lubes.php',{
         method:'POST',body:{operation:'save',date:state.date,items,revision:state.revision}
       });
       bootstrap.Modal.getOrCreateInstance(e('olubeEditModal')).hide();
       window.showToast(result.message||'Lubes opening quantities saved.',{type:'success',duration:3});
       await load(state.date);
     }catch(err){
       message('olubeModalError',err.message||'Unable to update opening quantities.');
       window.showToast(err.message||'Unable to update opening quantities.',{type:'danger',duration:0});
     }finally{busy(false);}
   });
   const warning=bootstrap.Modal.getOrCreateInstance(e('olubeWarningModal'),{backdrop:'static',keyboard:false});
   e('olubeWarningModal').addEventListener('hidden.bs.modal',()=>{
     if(allowed()&&state.items.length)openEditor();
   },{once:true});
   await load(window.AppRuntime?.workingDate?.() || undefined).catch(()=>{});
   await setBack();
   warning.show();icons();
 });
})();
</script>
</section>
<?php require __DIR__ . '/include/footer.php'; ?>
</main></div>
</body></html>
