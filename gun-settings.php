<?php
/** Fuel Station ERP | Settings > Gun Settings dashboard. */
declare(strict_types=1);
require_once __DIR__.'/include/web-config.php';
$pageTitle='Gun Settings';
?>
<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title><?=web_h($pageTitle)?> · <?=web_h(app_name())?></title>
<?php render_frontend_config_script(); ?><script src="assets/js/runtime.js"></script><link rel="stylesheet" href="assets/css/style.css"><script src="https://unpkg.com/lucide@0.468.0/dist/umd/lucide.min.js" defer></script></head>
<body><div class="app-shell"><?php require __DIR__.'/include/sidebar.php'; ?><main class="main-stage"><?php require __DIR__.'/include/topbar.php'; ?>
<section class="page-content"><script src="assets/js/toaster.js"></script><script src="assets/js/app.js"></script><script src="assets/js/theme.js"></script><script src="assets/js/layout.js"></script>
<div class="page-head"><div><h1>Gun Settings</h1><p>Settings / Gun Settings</p></div><div class="buttons"><a class="btn btn-outline-secondary" href="settings.php"><i data-lucide="arrow-left"></i> Settings</a></div></div>
<div class="alert alert-warning" id="gunSettingsNotice" hidden></div>
<div class="row row-cols-2 row-cols-md-4 g-3">
<div class="col"><a class="card h-100 text-decoration-none" href="gun-change-names.php" data-menu="gun-change-names.php"><div class="card-body d-flex flex-column align-items-center text-center gap-3 py-4"><span class="kpi-icon blue"><i data-lucide="pencil-line"></i></span><strong>Change Gun Names</strong><span class="small muted">Rename guns and update fuel type</span></div></a></div>
<div class="col"><a class="card h-100 text-decoration-none" href="gun-order.php" data-menu="gun-order.php"><div class="card-body d-flex flex-column align-items-center text-center gap-3 py-4"><span class="kpi-icon green"><i data-lucide="list-ordered"></i></span><strong>Gun Order</strong><span class="small muted">Rearrange gun and collection display</span></div></a></div>
<div class="col"><a class="card h-100 text-decoration-none" href="gun-link-island.php" data-menu="gun-link-island.php"><div class="card-body d-flex flex-column align-items-center text-center gap-3 py-4"><span class="kpi-icon teal"><i data-lucide="network"></i></span><strong>Link Guns To Island</strong><span class="small muted">Manage islands and link guns</span></div></a></div>
<div class="col"><div class="card h-100"><div class="card-body d-flex flex-column align-items-center text-center gap-3 py-4"><span class="kpi-icon orange"><i data-lucide="printer"></i></span><strong>Gun Names Printout</strong><span class="small muted">Next development phase</span></div></div></div>
</div></section><?php require __DIR__.'/include/footer.php'; ?></main></div><script src="assets/js/appearance.js"></script>
<script>
document.addEventListener('DOMContentLoaded',async()=>{
 try{const r=await App.api('api/sidebar.php?page=gun-settings.php');const find=(nodes,path)=>{for(const x of nodes||[]){if(x.menu_path===path)return x;if(x.children){const y=find(x.children,path);if(y)return y;}}return null;};
 const nodes=r.data?.menus||[];for(const link of document.querySelectorAll('[data-menu]')){if(!find(nodes,link.dataset.menu)){link.removeAttribute('href');link.setAttribute('aria-disabled','true');link.title='View permission required';}}
 }catch(e){const alert=document.getElementById('gunSettingsNotice');alert.hidden=false;alert.textContent='Unable to verify module access: '+(e.message||'Request failed');document.querySelectorAll('[data-menu]').forEach(a=>a.removeAttribute('href'));}
 window.lucide?.createIcons?.();
});
</script></body></html>
