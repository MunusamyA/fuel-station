<?php
/** Fuel Station ERP | Settings > Gun Settings > Change Gun Names */
declare(strict_types=1);
require_once __DIR__.'/include/web-config.php';
$pageTitle='Change Gun Names';
?>
<!doctype html><html lang="en"><head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title><?=web_h($pageTitle)?> · <?=web_h(app_name())?></title>
<?php render_frontend_config_script(); ?>
<script src="assets/js/runtime.js"></script>
<link rel="stylesheet" href="assets/css/style.css">
<script src="https://unpkg.com/lucide@0.468.0/dist/umd/lucide.min.js" defer></script>
</head><body><div class="app-shell">
<?php require __DIR__.'/include/sidebar.php'; ?>
<main class="main-stage"><?php require __DIR__.'/include/topbar.php'; ?>
<section class="page-content">
<script src="assets/js/toaster.js"></script><script src="assets/js/app.js"></script><script src="assets/js/theme.js"></script><script src="assets/js/layout.js"></script><script src="assets/js/global-select.js"></script>
<div class="page-head"><div><h1>Change Gun Names</h1><p>Settings / Gun Settings / Change Gun Names</p></div>
<div class="buttons d-flex gap-2 flex-wrap"><button type="button" class="btn btn-primary" id="gcnOpen" disabled><i data-lucide="square-pen"></i> Edit Guns</button><button type="button" class="btn btn-outline-secondary" id="gcnRefresh"><i data-lucide="refresh-cw"></i> Refresh</button></div></div>
<div class="card mb-3"><div class="card-header d-flex align-items-center justify-content-between gap-2"><div><h2>Available Guns</h2><p>Rename branch guns and assign the correct selected fuel. Inactive guns are managed in Bunk Master Setup.</p></div><span class="badge bg-secondary" id="gcnCount">0 guns</span></div>
<div class="card-body"><div id="gcnMsg" class="alert alert-danger" role="alert" hidden></div><div class="table-responsive border rounded"><table class="table table-hover align-middle mb-0"><thead class="table-light"><tr><th>Gun Name</th><th>Fuel Type</th><th>Status</th></tr></thead><tbody id="gcnList"><tr><td colspan="3" class="text-center muted py-4">Loading...</td></tr></tbody></table></div><div class="d-flex justify-content-end mt-3"><a href="module-dashboard.php" data-gun-settings-back="1" class="btn btn-outline-secondary"><i data-lucide="arrow-left"></i> Gun Settings</a></div></div></div>
<?php require __DIR__.'/model/gun-change-names-modals.php'; ?>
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
 const $=id=>document.getElementById(id),S={guns:[],fuels:[],actions:[],busy:false,pending:0};
 const icons=()=>window.lucide?.createIcons?.();
 const can=a=>S.actions.includes(a);
 const toast=(msg,type='success')=>{if(window.showToast)window.showToast(msg,{type,duration:3});else if(type==='danger')message(msg);};
 const message=(text)=>{$('gcnMsg').textContent=text||'';$('gcnMsg').hidden=!text;};
 const modal=id=>bootstrap.Modal.getOrCreateInstance($(id),{backdrop:'static'});
 function busy(b){S.busy=b;$('gcnOpen').disabled=b||!can(3)||!S.guns.some(x=>x.status===1);$('gcnSave').disabled=b||!can(3);$('gcnConfirmDo').disabled=b||!can(4);$('gcnRefresh').disabled=b;}
 function td(value){const x=document.createElement('td');x.textContent=String(value??'');return x;}
 function fill(){const body=$('gcnList');body.replaceChildren();let i=0;
  for(const g of S.guns){const tr=document.createElement('tr');const status=g.status===1?'Active':'Inactive';tr.append(td(g.name),td(g.fuel_name),td(status));body.append(tr);if(g.status===1)i++;}
  if(!S.guns.length){const tr=document.createElement('tr'),c=td('No guns found. Configure guns in Bunk Master Setup.');c.colSpan=3;c.className='text-center muted py-4';tr.append(c);body.append(tr);}
  $('gcnCount').textContent=i+' active / '+(S.guns.length-i)+' inactive';busy(S.busy);icons();
 }
 async function load(){busy(true);message('');try{const r=await App.api('api/gun-settings.php?view=names');const d=r.data||{};S.guns=d.guns||[];S.fuels=d.fuels||[];S.actions=(d.allowed_actions||[]).map(Number);fill();if(!can(3))message('View-only role. Enable Update for Change Gun Names in Roles & Permissions.');}
  catch(e){S.actions=[];S.guns=[];fill();message(e?.message||'Unable to load guns.');}finally{busy(false);}}
 function editor(){const body=$('gcnRows');body.replaceChildren();let n=0;
  for(const g of S.guns.filter(x=>x.status===1)){const tr=document.createElement('tr');tr.dataset.id=String(g.id);const number=td(++n);number.className='text-center';tr.append(number);
   const name=td(''),input=document.createElement('input');input.className='form-control gcn-name w-100';input.value=g.name;input.maxLength=40;input.required=true;input.setAttribute('aria-label','Gun name '+g.name);name.append(input);tr.append(name);
   const fuel=td(''),select=document.createElement('select');select.className='form-select gcn-fuel w-100';select.setAttribute('aria-label','Fuel type for '+g.name);for(const f of S.fuels){const opt=document.createElement('option');opt.value=String(f.id);opt.textContent=f.name;opt.selected=f.id===g.fuel_type_id;select.append(opt);}fuel.append(select);tr.append(fuel);
   const actions=td(''),btn=document.createElement('button');btn.type='button';btn.className='btn btn-outline-danger btn-sm';btn.disabled=!can(4);btn.title=can(4)?'Deactivate gun':'Delete permission required';btn.setAttribute('aria-label','Deactivate '+g.name);const ic=document.createElement('i');ic.dataset.lucide='trash-2';btn.append(ic);btn.addEventListener('click',()=>{S.pending=g.id;$('gcnConfirmMessage').textContent='Move '+g.name+' to Inactive List? Existing history will remain.';modal('gcnEditModal').hide();$('gcnEditModal').addEventListener('hidden.bs.modal',()=>modal('gcnConfirm').show(),{once:true});});actions.className='text-center';actions.append(btn);tr.append(actions);body.append(tr);
  }icons();
 }
 async function post(operation,payload){busy(true);try{const r=await App.api('api/gun-settings.php',{method:'POST',body:{operation,...payload}});toast(r.message||'Saved.');await load();return true;}catch(e){message(e?.message||'Unable to save changes.');toast(e?.message||'Unable to save.','danger');return false;}finally{busy(false);}}
 document.addEventListener('DOMContentLoaded',()=>{
  $('gcnOpen').addEventListener('click',()=>{editor();modal('gcnEditModal').show();});$('gcnRefresh').addEventListener('click',load);
  $('gcnForm').addEventListener('submit',async e=>{e.preventDefault();if(S.busy||!can(3))return;
   const guns=[...$('gcnRows').querySelectorAll('tr[data-id]')].map(tr=>({id:Number(tr.dataset.id),name:tr.querySelector('.gcn-name').value.trim(),fuel_type_id:Number(tr.querySelector('.gcn-fuel').value)}));
   if(!guns.length)return;const ok=await post('rename_guns',{guns});if(ok)modal('gcnEditModal').hide();
  });
  $('gcnConfirmDo').addEventListener('click',async()=>{if(!S.pending)return;const id=S.pending;S.pending=0;const ok=await post('deactivate_gun',{id});modal('gcnConfirm').hide();if(ok){$('gcnConfirm').addEventListener('hidden.bs.modal',()=>{editor();if(S.guns.some(g=>g.status===1))modal('gcnEditModal').show();},{once:true});}});
  if(!window.App||!window.bootstrap?.Modal){message('Application scripts or Bootstrap modal unavailable.');return;}load();icons();
 });
})();
</script></body></html>
