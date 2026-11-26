<?php
/** Fuel Station ERP | Settings > Gun Settings > Gun-to-Island Mapping */
declare(strict_types=1);
require_once __DIR__.'/include/web-config.php';
$pageTitle='Link Guns To Island';
?>
<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title><?=web_h($pageTitle)?> · <?=web_h(app_name())?></title><?php render_frontend_config_script(); ?>
<script src="assets/js/runtime.js"></script><link rel="stylesheet" href="assets/css/style.css"><script src="https://unpkg.com/lucide@0.468.0/dist/umd/lucide.min.js" defer></script>
</head><body><div class="app-shell"><?php require __DIR__.'/include/sidebar.php'; ?><main class="main-stage"><?php require __DIR__.'/include/topbar.php'; ?>
<section class="page-content"><script src="assets/js/toaster.js"></script><script src="assets/js/app.js"></script><script src="assets/js/theme.js"></script><script src="assets/js/layout.js"></script><script src="assets/js/global-select.js"></script>
<div class="page-head"><div><h1>Gun to Island Mapping</h1><p>Settings / Gun Settings / Link Guns To Island</p></div>
<div class="buttons d-flex align-items-center gap-2 flex-wrap"><button type="button" class="btn btn-primary" id="giAdd" disabled><i data-lucide="plus-circle"></i> Add New Islands</button><button type="button" class="btn btn-outline-primary" id="giView"><i data-lucide="list"></i> View Islands</button><button type="button" class="btn btn-outline-secondary" id="giRefresh"><i data-lucide="refresh-cw"></i> Refresh</button></div></div>
<div class="card mb-3"><div class="card-header d-flex flex-wrap align-items-center justify-content-between gap-2"><div><h2>Link Guns to Island</h2><p>Select the island/pump where each active gun is physically installed.</p></div><span class="badge bg-secondary" id="giCount">0 guns</span></div>
<div class="card-body"><div class="alert alert-danger" id="giError" role="alert" hidden></div><form id="giForm"><div class="table-responsive border rounded"><table class="table table-hover align-middle mb-0"><thead class="table-light"><tr><th scope="col">SL No</th><th scope="col">Gun</th><th scope="col">Select Pump / Island</th></tr></thead><tbody id="giRows"><tr><td colspan="3" class="text-center muted py-4">Loading active guns...</td></tr></tbody></table></div>
<div class="d-flex flex-wrap justify-content-between gap-2 align-items-center mt-3"><a class="btn btn-outline-secondary" href="module-dashboard.php" data-gun-settings-back="1"><i data-lucide="arrow-left"></i> Gun Settings</a><button class="btn btn-primary" type="submit" id="giSave" disabled><i data-lucide="save"></i> Save Mapping</button></div></form></div></div>
<div class="modal fade" id="giIslandModal" tabindex="-1" aria-hidden="true" aria-labelledby="giModalTitle"><div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable"><div class="modal-content">
<div class="modal-header"><h5 class="modal-title" id="giModalTitle"><i data-lucide="fuel"></i> Add New Islands / All Islands</h5><button class="btn-close" type="button" data-bs-dismiss="modal" aria-label="Close"></button></div>
<div class="modal-body"><form id="giAddForm"><p class="small muted">Enter up to 5 new island names. Blank rows will be ignored.</p><div class="table-responsive"><table class="table table-hover align-middle mb-0"><thead class="table-light"><tr><th>SL No</th><th>Island Name</th></tr></thead><tbody id="giAddRows"></tbody></table></div><div class="d-flex justify-content-end mt-3"><button type="submit" class="btn btn-success" id="giAddSave"><i data-lucide="save"></i> Save New Islands</button></div></form>
<hr class="my-4"><h5 class="mb-3">All Islands</h5><div class="table-responsive"><table class="table table-hover align-middle mb-0"><thead class="table-light"><tr><th>SL No</th><th>Name</th><th>Actions</th></tr></thead><tbody id="giIslandRows"></tbody></table></div></div>
<div class="modal-footer"><button class="btn btn-outline-secondary" type="button" data-bs-dismiss="modal">Close</button></div>
</div></div></div>
<div class="modal fade" id="giDeleteModal" tabindex="-1" aria-hidden="true" aria-labelledby="giDeleteTitle"><div class="modal-dialog modal-dialog-centered"><div class="modal-content"><div class="modal-header"><h5 class="modal-title" id="giDeleteTitle">Delete Island?</h5><button class="btn-close" type="button" data-bs-dismiss="modal" aria-label="Close"></button></div><div class="modal-body" id="giDeleteMessage"></div><div class="modal-footer"><button class="btn btn-outline-secondary" type="button" data-bs-dismiss="modal">Cancel</button><button class="btn btn-danger" id="giDeleteConfirm" type="button">Delete</button></div></div></div></div>
</section><?php require __DIR__.'/include/footer.php'; ?></main></div><script src="assets/js/appearance.js"></script>
<script>
(function(){'use strict';
 // Use the encrypted module URL supplied by the authenticated sidebar API.
 // 'gun-settings' is a virtual parent menu; it has NO gun-settings.php file.
 document.addEventListener('fuel:sidebar-loaded', function(event) {
   function findGunSettings(nodes) {
     for (const item of nodes || []) {
       if (item.menu_path === 'gun-settings' || item.menu_path === 'gun-settings.php') return item;
       const nested = findGunSettings(item.children || []);
       if (nested) return nested;
     }
     return null;
   }
   const menu = findGunSettings(event.detail && event.detail.menus);
   const url = menu && String(menu.module_url || '');
   if (/^module-dashboard\.php\?section=[A-Za-z0-9_-]{16,512}$/.test(url)) {
     document.querySelectorAll('[data-gun-settings-back]').forEach(link => {
       link.setAttribute('href', url);
     });
   }
 });
})();
(function(){'use strict';
 const $=id=>document.getElementById(id);const S={guns:[],islands:[],gunIslands:{},actions:[],busy:false,pending:0};
 const icons=()=>window.lucide?.createIcons?.(),can=()=>S.actions.includes(3);
 const modal=id=>bootstrap.Modal.getOrCreateInstance($(id),{backdrop:'static'});
 function error(s){$('giError').textContent=s||'';$('giError').hidden=!s;}
 function toast(s,type='success'){if(window.showToast)window.showToast(s,{type,duration:3});else if(type==='danger')error(s);}
 function busy(v){S.busy=v;$('giAdd').disabled=v||!can();$('giSave').disabled=v||!can()||!S.guns.length;$('giAddSave').disabled=v||!can();$('giRefresh').disabled=v;$('giView').disabled=v;$('giDeleteConfirm').disabled=v;}
 function td(text){const x=document.createElement('td');x.textContent=String(text??'');return x;}
 function populateMapping(){const body=$('giRows');body.replaceChildren();$('giCount').textContent=S.guns.length+' active gun(s)';
  S.guns.forEach((g,i)=>{const tr=document.createElement('tr');tr.dataset.id=String(g.id);const selTd=td('');const sel=document.createElement('select');sel.className='form-select gi-island';sel.disabled=!can();sel.setAttribute('aria-label','Island for '+g.name);
   const initial=document.createElement('option');initial.value='';initial.textContent='Select';sel.append(initial);
   for(const island of S.islands){const o=document.createElement('option');o.value=String(island.id);o.textContent=island.name;if(S.gunIslands[String(g.id)]===island.id)o.selected=true;sel.append(o);}selTd.append(sel);tr.append(td(i+1),td(g.name+' - '+g.fuel_name),selTd);body.append(tr);});
  if(!S.guns.length){const row=document.createElement('tr'),c=td('No active guns. Add them in Bunk Master Setup → Guns first.');c.colSpan=3;c.className='text-center muted py-4';row.append(c);body.append(row);}icons();busy(S.busy);
 }
 function addRows(){const body=$('giAddRows');body.replaceChildren();for(let i=1;i<=5;i++){const tr=document.createElement('tr'),x=td(''),input=document.createElement('input');input.type='text';input.maxLength=80;input.className='form-control gi-new-name';input.placeholder='Island '+i;input.disabled=!can();input.setAttribute('aria-label','New island name '+i);x.append(input);tr.append(td(i),x);body.append(tr);}}
 function islandRows(){const body=$('giIslandRows');body.replaceChildren();S.islands.forEach((row,i)=>{const tr=document.createElement('tr');tr.dataset.id=String(row.id);const nameTd=td(''),input=document.createElement('input');input.className='form-control gi-name';input.value=row.name;input.maxLength=80;input.disabled=!can();nameTd.append(input);const acts=td('');acts.className='d-flex gap-2';
   const save=document.createElement('button');save.type='button';save.className='btn btn-sm btn-outline-primary';save.disabled=!can()||S.busy;save.title='Save island name';save.setAttribute('aria-label','Save '+row.name);let icon=document.createElement('i');icon.dataset.lucide='save';save.append(icon);
   save.addEventListener('click',async()=>{if(input.value.trim()===row.name)return;await post('rename_island',{id:row.id,name:input.value.trim()});});
   const del=document.createElement('button');del.type='button';del.className='btn btn-sm btn-outline-danger';del.disabled=!can()||S.busy;del.title='Remove island';del.setAttribute('aria-label','Delete '+row.name);icon=document.createElement('i');icon.dataset.lucide='trash-2';del.append(icon);
   del.addEventListener('click',()=>{S.pending=row.id;$('giDeleteMessage').textContent='Delete '+row.name+'? You must unlink its guns first.';modal('giIslandModal').hide();$('giIslandModal').addEventListener('hidden.bs.modal',()=>modal('giDeleteModal').show(),{once:true});});
   acts.append(save,del);tr.append(td(i+1),nameTd,acts);body.append(tr);
  });if(!S.islands.length){const tr=document.createElement('tr'),c=td('No islands added yet.');c.colSpan=3;c.className='text-center muted py-3';tr.append(c);body.append(tr);}icons();
 }
 async function load(){busy(true);error('');try{const r=await App.api('api/gun-settings.php?view=islands');S.guns=r.data?.guns||[];S.islands=r.data?.islands||[];S.gunIslands=r.data?.gun_islands||{};S.actions=(r.data?.allowed_actions||[]).map(Number);populateMapping();islandRows();if(!can()&&S.actions.includes(1))error('View-only. Enable Update permission for Link Guns To Island.');}
  catch(e){S.actions=[];error(e?.message||'Unable to load islands.');}finally{busy(false);}}
 async function post(operation,payload){if(S.busy||!can())return false;busy(true);error('');try{const r=await App.api('api/gun-settings.php',{method:'POST',body:{operation,...payload}});toast(r.message||'Saved.');await load();return true;}catch(e){error(e?.message||'Unable to save.');toast(e?.message||'Unable to save.','danger');return false;}finally{busy(false);}}
 document.addEventListener('DOMContentLoaded',()=>{
  $('giAdd').addEventListener('click',()=>{addRows();islandRows();modal('giIslandModal').show();});
  $('giView').addEventListener('click',()=>{addRows();islandRows();modal('giIslandModal').show();});$('giRefresh').addEventListener('click',load);
  $('giAddForm').addEventListener('submit',async e=>{e.preventDefault();const names=[...$('giAddRows').querySelectorAll('.gi-new-name')].map(x=>x.value.trim()).filter(Boolean);if(!names.length){toast('Enter an island name.','danger');return;}const ok=await post('add_islands',{names});if(ok)addRows();});
  $('giForm').addEventListener('submit',async e=>{e.preventDefault();const mapping={};for(const tr of $('giRows').querySelectorAll('tr[data-id]'))mapping[tr.dataset.id]=tr.querySelector('.gi-island').value;await post('save_mapping',{mapping});});
  $('giDeleteConfirm').addEventListener('click',async()=>{if(!S.pending)return;const id=S.pending;S.pending=0;const ok=await post('remove_island',{id});modal('giDeleteModal').hide();if(ok){$('giDeleteModal').addEventListener('hidden.bs.modal',()=>{addRows();islandRows();modal('giIslandModal').show();},{once:true});}});
  if(!window.App||!window.bootstrap?.Modal){error('Application scripts or Bootstrap modal unavailable.');return;}load();icons();
 });
})();
</script></body></html>
