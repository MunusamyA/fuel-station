<?php
/** Fuel Station ERP | Settings > Gun Settings > Gun Order */
declare(strict_types=1);
require_once __DIR__.'/include/web-config.php';
$pageTitle='Gun Order';
?>
<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title><?=web_h($pageTitle)?> · <?=web_h(app_name())?></title><?php render_frontend_config_script(); ?>
<script src="assets/js/runtime.js"></script><link rel="stylesheet" href="assets/css/style.css"><script src="https://unpkg.com/lucide@0.468.0/dist/umd/lucide.min.js" defer></script>
</head><body><div class="app-shell"><?php require __DIR__.'/include/sidebar.php'; ?><main class="main-stage"><?php require __DIR__.'/include/topbar.php'; ?>
<section class="page-content"><script src="assets/js/toaster.js"></script><script src="assets/js/app.js"></script><script src="assets/js/theme.js"></script><script src="assets/js/layout.js"></script>
<div class="page-head"><div><h1>Gun & Duty Collection Order</h1><p>Settings / Gun Settings / Gun Order · Drag and drop items or use the arrow buttons</p></div><div class="buttons d-flex gap-2 flex-wrap"><button class="btn btn-outline-secondary" id="goRefresh" type="button"><i data-lucide="refresh-cw"></i> Refresh</button><button class="btn btn-primary" id="goSave" type="button" disabled><i data-lucide="save"></i> Save All Orders</button></div></div>
<div class="alert alert-danger" id="goError" role="alert" hidden></div>
<div class="row g-3">
 <div class="col-12 col-lg-6"><section class="card h-100"><div class="card-header"><h2>Update Gun Order</h2><p>Drag and drop guns in the order you want to see them.</p></div><div class="card-body"><ul class="list-group" id="goGuns" aria-label="Gun display order"></ul></div></section></div>
 <div class="col-12 col-lg-6"><section class="card h-100"><div class="card-header"><h2>Update Duty Collection Order</h2><p>Choose the display order for duty collection categories.</p></div><div class="card-body"><ul class="list-group" id="goDuty" aria-label="Duty collection order"></ul></div></section></div>
 <div class="col-12 col-lg-6"><section class="card h-100"><div class="card-header"><h2>Update Card Order</h2><p>Active EDC machines from Bunk Master Setup.</p></div><div class="card-body"><ul class="list-group" id="goCards" aria-label="Card terminal order"></ul></div></section></div>
 <div class="col-12 col-lg-6"><section class="card h-100"><div class="card-header"><h2>Update Wallet Order</h2><p>Active wallets from Bunk Master Setup.</p></div><div class="card-body"><ul class="list-group" id="goWallets" aria-label="Wallet display order"></ul></div></section></div>
</div>
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mt-3"><a href="module-dashboard.php" data-gun-settings-back="1" class="btn btn-outline-secondary"><i data-lucide="arrow-left"></i> Gun Settings</a><button id="goBottomSave" class="btn btn-primary" type="button" disabled><i data-lucide="save"></i> Save All Orders</button></div>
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
 const $=id=>document.getElementById(id);const lists={guns:'goGuns',duty:'goDuty',cards:'goCards',wallets:'goWallets'};
 const state={groups:{guns:[],duty:[],cards:[],wallets:[]},actions:[],busy:false};
 const can=()=>state.actions.includes(3);const icons=()=>window.lucide?.createIcons?.();
 function error(m){$('goError').textContent=m||'';$('goError').hidden=!m;}
 function toast(m,t='success'){if(window.showToast)window.showToast(m,{type:t,duration:3});else if(t==='danger')error(m);}
 function busy(v){state.busy=v;const disabled=v||!can();$('goSave').disabled=disabled;$('goBottomSave').disabled=disabled;$('goRefresh').disabled=v;Object.values(lists).forEach(id=>$(id).querySelectorAll('button').forEach(b=>b.disabled=disabled));}
 function reorder(parent,element,delta){const target=delta<0?element.previousElementSibling:element.nextElementSibling;if(!target)return;
   if(delta<0)parent.insertBefore(element,target);else parent.insertBefore(target,element);
   [...parent.children].forEach((item,i)=>{item.querySelector('[data-index]').textContent=String(i+1)+'.';});
 }
 function draw(name){const target=$(lists[name]);target.replaceChildren();const entries=state.groups[name]||[];
  if(!entries.length){const li=document.createElement('li');li.className='list-group-item text-secondary';li.textContent='No active '+name+' configured.';target.append(li);return;}
  entries.forEach((item,i)=>{
   const li=document.createElement('li');li.className='list-group-item d-flex align-items-center gap-2';li.draggable=can();li.dataset.id=String(item.id);
   const handle=document.createElement('i');handle.dataset.lucide='grip-vertical';handle.setAttribute('aria-hidden','true');li.append(handle);
   const count=document.createElement('span');count.dataset.index='';count.className='muted small';count.textContent=(i+1)+'.';li.append(count);
   const text=document.createElement('span');text.className='flex-grow-1 fw-semibold';text.textContent=item.name;li.append(text);
   for(const [glyph,delta,lab] of [['arrow-up',-1,'Move up'],['arrow-down',1,'Move down']]){
      const b=document.createElement('button');b.type='button';b.className='btn btn-sm btn-outline-secondary';b.disabled=!can();b.title=lab+' '+item.name;b.setAttribute('aria-label',lab+' '+item.name);
      const icon=document.createElement('i');icon.dataset.lucide=glyph;b.append(icon);b.addEventListener('click',()=>reorder(target,li,delta));li.append(b);
   }
   li.addEventListener('dragstart',event=>{if(!can())return event.preventDefault();event.dataTransfer.effectAllowed='move';event.dataTransfer.setData('text/plain',String(item.id));target.dataset.dragId=String(item.id);});
   li.addEventListener('dragover',event=>{if(!can()||!target.dataset.dragId)return;event.preventDefault();event.dataTransfer.dropEffect='move';});
   li.addEventListener('drop',event=>{event.preventDefault();const moving=[...target.children].find(x=>x.dataset.id===target.dataset.dragId);if(!moving||moving===li)return;
     const rect=li.getBoundingClientRect();const after=event.clientY>rect.top+rect.height/2;
     target.insertBefore(moving,after?li.nextSibling:li);[...target.children].forEach((e,i)=>{e.querySelector('[data-index]').textContent=(i+1)+'.';});
   });
   li.addEventListener('dragend',()=>delete target.dataset.dragId);
   target.append(li);
  });icons();
 }
 function render(){Object.keys(lists).forEach(draw);busy(state.busy);if(!can()&&state.actions.includes(1))error('View only. Update permission is required to save a new order.');}
 async function load(){busy(true);error('');try{const r=await App.api('api/gun-settings.php?view=order');state.groups=r.data?.groups||state.groups;state.actions=(r.data?.allowed_actions||[]).map(Number);render();}
  catch(e){state.actions=[];error(e?.message||'Unable to load order settings.');}finally{busy(false);}}
 async function save(){if(state.busy||!can())return;const payload={operation:'save_order'};
  for(const [key,id] of Object.entries(lists))payload[key]=[...$(id).querySelectorAll('li[data-id]')].map(li=>li.dataset.id);
  busy(true);error('');try{const r=await App.api('api/gun-settings.php',{method:'POST',body:payload});toast(r.message||'Order saved.');await load();}
  catch(e){error(e?.message||'Unable to save order.');toast(e?.message||'Unable to save.','danger');}finally{busy(false);}
 }
 document.addEventListener('DOMContentLoaded',()=>{$('goRefresh').addEventListener('click',load);$('goSave').addEventListener('click',save);$('goBottomSave').addEventListener('click',save);if(!window.App){error('Application scripts unavailable.');return;}load();icons();});
})();
</script></body></html>
