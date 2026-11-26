<?php
/** Fuel Station ERP | Settings > Set Opening Balance > Guns. */
declare(strict_types=1);
require_once __DIR__ . '/include/web-config.php';
$pageTitle='Guns Opening Readings';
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
 <div><h1>Guns Opening Readings</h1><p>Settings / Set Opening Balance / Guns</p></div>
 <div class="buttons d-flex justify-content-end flex-wrap gap-2">
  <button type="button" class="btn btn-primary" id="ogunOpen" disabled><i data-lucide="square-pen"></i> Change Opening Readings</button>
  <button type="button" class="btn btn-outline-secondary" id="ogunRefresh"><i data-lucide="refresh-cw"></i> Refresh</button>
 </div>
</div>
<div class="card mb-3">
 <div class="card-header d-flex align-items-center justify-content-between gap-2 flex-wrap">
  <div><h2>Gun Opening Readings</h2><p>Initial totaliser readings for active dispensing guns.</p></div>
  <span class="badge bg-secondary" id="ogunCount">0 guns</span>
 </div>
 <div class="card-body">
  <div class="alert alert-warning" id="ogunMessage" role="alert" hidden></div>
  <div class="table-responsive"><table class="table table-hover align-middle">
   <thead class="table-light"><tr><th scope="col">SL No</th><th scope="col">Gun Name</th><th scope="col">Fuel Type</th><th scope="col">Opening Reading</th><th scope="col">Baseline Date</th></tr></thead>
   <tbody id="ogunListRows"><tr><td colspan="5" class="text-center muted py-4">Loading guns...</td></tr></tbody>
  </table></div>
  <p class="small muted">These are initial totaliser baselines only. Sales and shift readings remain in their existing transaction tables. Opening readings can be changed only before operational readings have been recorded for the affected gun.</p>
  <div class="d-flex flex-wrap gap-2 justify-content-end mt-3">
   <a class="btn btn-outline-secondary" href="module-dashboard.php" id="ogunBack"><i data-lucide="arrow-left"></i> Set Opening Balance</a>
   <button type="button" class="btn btn-primary" id="ogunEdit" disabled><i data-lucide="square-pen"></i> Edit Opening Readings</button>
  </div>
 </div>
</div>
<?php require __DIR__ . '/model/opening-guns-modals.php'; ?>
<script>
(function(){
 'use strict';
 const e=id=>document.getElementById(id);
 const state={guns:[],actions:[],revision:'',today:'',suggested:'',busy:false,backUrl:'module-dashboard.php',importReady:false,guideCompleted:false};
 const canUpdate=()=>state.actions.includes(3);
 function icons(){if(window.lucide)window.lucide.createIcons();}
 function notice(id,text){const box=e(id);if(!box)return;box.textContent=text||'';box.hidden=!text;}
 function toast(text,type='success'){window.showToast(String(text),{type,duration:3});}
 function dmy(value){if(!/^\d{4}-\d{2}-\d{2}$/.test(value||''))return '—';const [y,m,d]=value.split('-');return d+'-'+m+'-'+y;}
 function node(tag,classes='',content){const x=document.createElement(tag);if(classes)x.className=classes;if(content!==undefined)x.textContent=String(content);return x;}
 function setBusy(flag){
   state.busy=Boolean(flag);const disabled=state.busy||!canUpdate()||!state.guns.length;
   ['ogunOpen','ogunEdit','ogunSave','ogunImport','ogunDownloadExcel','ogunChooseImport'].forEach(id=>e(id).disabled=disabled);
   e('ogunImport').disabled=disabled||e('ogunDeleteAll').checked;
   e('ogunGuideSave').disabled=disabled||!state.importReady;
   e('ogunRefresh').disabled=state.busy;
   e('ogunDate').disabled=disabled;
   e('ogunDeleteAll').disabled=disabled;
   e('ogunEditRows').querySelectorAll('input').forEach(input=>input.disabled=disabled||e('ogunDeleteAll').checked);
 }
 function renderList(){
   const body=e('ogunListRows');body.replaceChildren();e('ogunCount').textContent=state.guns.length+' gun'+(state.guns.length===1?'':'s');
   if(!state.guns.length){const row=node('tr'),col=node('td','text-center muted py-4','No active guns. Configure guns in Bunk Master Setup first.');col.colSpan=5;row.append(col);body.append(row);return;}
   state.guns.forEach((gun,i)=>{
     const row=node('tr');row.append(node('td','',i+1));
     row.append(node('td','fw-semibold',gun.name));row.append(node('td','',gun.fuel_name));
     row.append(node('td','',gun.value===null?'Not set':gun.value));
     row.append(node('td','',dmy(gun.date)));body.append(row);
   });
 }
 function renderEditor(){
   const body=e('ogunEditRows');body.replaceChildren();
   const dates=state.guns.map(x=>x.date).filter(Boolean);
   e('ogunDate').value=dates.length&&dates.every(x=>x===dates[0])?dates[0]:state.suggested;
   e('ogunDate').max=state.today;
   e('ogunDeleteAll').checked=false;e('ogunClearConfirm').value='';e('ogunClearConfirmBox').hidden=true;
   notice('ogunImportInfo','');
   state.importReady=false;
   notice('ogunGuideError','');notice('ogunGuideInfo','');
   state.guns.forEach((gun,i)=>{
     const row=node('tr');row.dataset.ref=gun.ref;row.dataset.name=gun.name;
     row.append(node('td','',i+1));
     const name=node('td');name.append(node('strong','',gun.name));name.append(node('small','muted d-block',gun.fuel_name));row.append(name);
     const value=node('td');const input=node('input','form-control ogun-reading');
     input.type='text';input.inputMode='decimal';input.maxLength=19;
     input.setAttribute('aria-label','Opening reading for '+gun.name);input.placeholder='Opening Reading';
     input.value=gun.value===null?'':String(gun.value);
     input.dataset.edited='0';
     input.addEventListener('input',()=>input.dataset.edited='1');
     value.append(input);row.append(value);body.append(row);
   });
   setBusy(state.busy);
 }
 function openEditor(){
   if(!canUpdate()){toast('Update permission is required for Guns Opening Readings.','warning');return;}
   if(!state.guns.length){toast('Add active guns in Bunk Master Setup first.','warning');return;}
   notice('ogunModalError','');renderEditor();bootstrap.Modal.getOrCreateInstance(e('ogunEditModal')).show();icons();
 }
 async function load(){
   notice('ogunMessage','');setBusy(true);
   try{
     const result=await App.api('api/opening-guns.php');const data=result.data||{};
     state.guns=Array.isArray(data.guns)?data.guns:[];
     state.actions=Array.isArray(data.allowed_actions)?data.allowed_actions.map(Number):[];
     state.revision=String(data.revision||'');state.today=String(data.today||'');state.suggested=String(data.suggested_date||'');
     renderList();
     if(!canUpdate())notice('ogunMessage','Your role has View-only access. Enable Update permission for the Guns Opening Balance page.');
   }catch(err){
     state.guns=[];state.actions=[];renderList();
     notice('ogunMessage',err.message||'Unable to load gun opening readings.');
     if(!err.silent)toast(err.message||'Unable to load opening readings.','danger');
   }finally{setBusy(false);icons();}
 }
 function findBack(items){for(const item of items||[]){
   if(item.menu_path==='set-opening-balance'&&typeof item.module_url==='string')return item.module_url;
   const nested=findBack(item.children||[]);if(nested)return nested;
 }return '';}
 async function resolveBack(){try{
   const r=await App.api('api/sidebar.php?page=opening-guns.php');
   const url=findBack((r.data||{}).menus||[]);
   if(/^module-dashboard\.php\?section=[A-Za-z0-9_-]{16,512}$/.test(url)){state.backUrl=url;e('ogunBack').href=url;}
 }catch(err){}}
 function toggleClear(){
   const checked=e('ogunDeleteAll').checked;
   e('ogunEditRows').querySelectorAll('input').forEach(input=>input.disabled=checked||state.busy||!canUpdate());
   e('ogunImport').disabled=checked||state.busy||!canUpdate();
   e('ogunClearConfirmBox').hidden=!checked;
   if(!checked)e('ogunClearConfirm').value='';
   notice('ogunImportInfo',checked?'Delete All will clear only initial gun baselines. It will NOT delete duty readings.':'');
 }
 function openImportGuide(){
   if(state.busy||!canUpdate()||e('ogunDeleteAll').checked)return;
   state.importReady=false;
   state.guideCompleted=false;
   notice('ogunGuideError','');notice('ogunGuideInfo','');
   e('ogunFile').value='';setBusy(false);
   // Bootstrap does not safely stack two open modals; show the guide after the editor hides.
   e('ogunEditModal').addEventListener('hidden.bs.modal',()=>{
     bootstrap.Modal.getOrCreateInstance(e('ogunImportGuideModal')).show();icons();
   },{once:true});
   bootstrap.Modal.getOrCreateInstance(e('ogunEditModal')).hide();
 }
 async function downloadTemplate(){
   if(state.busy||!canUpdate())return;
   notice('ogunGuideError','');setBusy(true);
   try{
     const blob=await App.api('api/opening-guns.php?operation=download_template',{responseType:'blob'});
     const url=URL.createObjectURL(blob),anchor=document.createElement('a');
     anchor.href=url;anchor.download='gun-opening-readings-'+(state.today||'template')+'.xlsx';
     document.body.appendChild(anchor);anchor.click();anchor.remove();
     window.setTimeout(()=>URL.revokeObjectURL(url),10000);
     toast('Excel template downloaded. Enter the readings and import the file.');
   }catch(err){notice('ogunGuideError',err.message||'Unable to download the Excel sheet.');if(!err.silent)toast(err.message||'Download failed.','danger');}
   finally{setBusy(false);}
 }
 async function importFile(file){
   if(!file)return;
   notice('ogunModalError','');notice('ogunImportInfo','');
   notice('ogunGuideError','');notice('ogunGuideInfo','');state.importReady=false;
   const data=new FormData();data.append('operation','import_preview');data.append('file',file);
   setBusy(true);
   try{
     const result=await App.api('api/opening-guns.php',{method:'POST',body:data});
     const mapped=new Map((result.data?.rows||[]).map(x=>[String(x.name).toLocaleLowerCase(),String(x.reading)]));
     let match=0;
     e('ogunEditRows').querySelectorAll('tr[data-ref]').forEach(row=>{
       const value=mapped.get(row.dataset.name.toLocaleLowerCase());
       if(value===undefined)return;
       const input=row.querySelector('.ogun-reading');input.value=value;input.dataset.edited='1';match++;
     });
     state.importReady=match>0;
     notice('ogunImportInfo',match+' gun opening reading(s) imported for preview. Review them, then click Save.');
     notice('ogunGuideInfo',match+' reading(s) imported successfully. Click Save to store them, or Back to review the form.');
     toast(result.message||'Excel readings loaded for review.');
   }catch(err){
     notice('ogunModalError',err.message||'Excel import failed.');notice('ogunGuideError',err.message||'Excel import failed.');
     if(!err.silent)toast(err.message||'Excel import failed.','danger');
   }finally{setBusy(false);e('ogunFile').value='';}
 }
 document.addEventListener('DOMContentLoaded',async()=>{
   const ids=['ogunOpen','ogunEdit','ogunRefresh','ogunSave','ogunImport','ogunFile','ogunDate','ogunDeleteAll','ogunClearConfirm','ogunClearConfirmBox',
    'ogunForm','ogunListRows','ogunEditRows','ogunWarningModal','ogunEditModal','ogunWarningOk',
    'ogunImportGuideModal','ogunDownloadExcel','ogunChooseImport','ogunGuideSave','ogunGuideBack','ogunGuideInfo','ogunGuideError'];
   const missing=ids.filter(id=>!e(id));
   if(missing.length){console.error('Opening Guns: missing UI elements',missing);notice('ogunMessage','Opening Guns UI is incomplete. Check the matching model/opening-guns-modals.php file.');return;}
   if(!window.App||!window.bootstrap||!window.bootstrap.Modal||typeof window.showToast!=='function'){
     notice('ogunMessage','Common ERP scripts or Bootstrap are not loaded.');return;
   }
   e('ogunOpen').addEventListener('click',openEditor);e('ogunEdit').addEventListener('click',openEditor);
   e('ogunRefresh').addEventListener('click',load);
   e('ogunDeleteAll').addEventListener('change',toggleClear);
   e('ogunImport').addEventListener('click',openImportGuide);
   e('ogunDownloadExcel').addEventListener('click',downloadTemplate);
   e('ogunChooseImport').addEventListener('click',()=>e('ogunFile').click());
   e('ogunFile').addEventListener('change',()=>importFile(e('ogunFile').files?.[0]));
   // On cancelling the guide, return to the editor WITHOUT replacing imported values.
   e('ogunImportGuideModal').addEventListener('hidden.bs.modal',()=>{
     if(!state.guideCompleted)bootstrap.Modal.getOrCreateInstance(e('ogunEditModal')).show();
     state.guideCompleted=false;
   });
   async function saveReadings(fromGuide=false){
     if(state.busy||!canUpdate())return false;
     if(fromGuide&&!state.importReady){notice('ogunGuideError','Import a valid Excel file before saving.');return false;}
     const clear=e('ogunDeleteAll').checked;
     const items=[...e('ogunEditRows').querySelectorAll('tr[data-ref]')].map(row=>{
       const input=row.querySelector('.ogun-reading');
       return {ref:row.dataset.ref,reading:input.dataset.edited==='1'?input.value.trim():''};
     });
     const showSaveError=message=>{notice('ogunModalError',message);if(fromGuide)notice('ogunGuideError',message);};
     let date=e('ogunDate').value;
     if(!clear){
       if(!date||date>state.today){showSaveError('Select a valid baseline date not later than today.');return false;}
       if(!items.some(x=>x.reading!=='')){showSaveError('Change or import at least one opening reading.');return false;}
       if(items.some(x=>x.reading!==''&&!/^(?:0|[1-9][0-9]{0,14})(?:\.[0-9]{1,3})?$/.test(x.reading))){showSaveError('Enter non-negative meter readings with up to 3 decimal places.');return false;}
     }
     if(clear&&e('ogunClearConfirm').value.trim().toUpperCase()!=='CLEAR'){showSaveError('Type CLEAR to confirm deleting the initial opening baselines.');return false;}
     notice('ogunModalError','');setBusy(true);
     try{
       const result=await App.api('api/opening-guns.php',{method:'POST',body:{operation:'save',date,revision:state.revision,
         guns:items,clear_all:clear,confirmation:clear?'DELETE OPENING READINGS':''}});
       if(fromGuide){
         state.guideCompleted=true;
         bootstrap.Modal.getOrCreateInstance(e('ogunImportGuideModal')).hide();
       }else bootstrap.Modal.getOrCreateInstance(e('ogunEditModal')).hide();
       toast(result.message||'Opening gun readings saved.');await load();return true;
     }catch(err){showSaveError(err.message||'Unable to save opening readings.');if(!err.silent)toast(err.message||'Unable to save opening readings.','danger');return false;}
     finally{setBusy(false);}
   }
   e('ogunForm').addEventListener('submit',async event=>{event.preventDefault();await saveReadings(false);});
   e('ogunGuideSave').addEventListener('click',async()=>{await saveReadings(true);});
   await load();await resolveBack();
   const warning=bootstrap.Modal.getOrCreateInstance(e('ogunWarningModal'),{backdrop:'static',keyboard:false});
   e('ogunWarningModal').addEventListener('hidden.bs.modal',()=>{if(canUpdate()&&state.guns.length)openEditor();},{once:true});
   warning.show();icons();
 });
})();
</script>
</section>
<?php require __DIR__ . '/include/footer.php'; ?>
</main></div>
</body></html>
