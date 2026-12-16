<?php
declare(strict_types=1);
require_once __DIR__ . '/web-config.php';
// Cache-bust the shared runtime before any Working Date calls in this header.
$workingRuntimePath = __DIR__ . '/../assets/js/runtime.js';
$workingRuntimeHash = is_readable($workingRuntimePath) ? hash_file('sha256', $workingRuntimePath) : false;
$workingRuntimeVersion = $workingRuntimeHash ? substr($workingRuntimeHash, 0, 16) : 'working-date-fix-1';
$commonPageTitle = isset($pageTitle) && $pageTitle !== '' ? (string)$pageTitle : app_name();
?>
<header class="topbar">
    <div class="topbar-left">
        <button class="icon-button hover-primary" id="sidebarCollapseToggle" type="button" aria-controls="appSidebar" aria-label="Toggle sidebar" aria-expanded="true" title="Toggle sidebar"><i data-lucide="menu"></i></button>
        <div class="topbar-page-title"><strong><?php echo web_h($commonPageTitle); ?></strong><small id="appCompanyBranch"><?php echo web_h(app_name()); ?></small></div>
    </div>
    <div class="topbar-actions">
        <div id="appWorkingDateWrap" hidden class="align-items-center gap-1" style="min-width:0;flex-shrink:0">
            <label for="appWorkingDate" class="small fw-semibold text-nowrap d-none d-xl-inline">Working Date</label>
            <input id="appWorkingDate" type="date" class="form-control form-control-sm" style="width:130px;max-width:32vw" aria-label="Working date (duty and transactions)" title="Working Date — select the actual business date">
            <button type="button" id="appWorkingToday" class="btn btn-sm btn-outline-secondary" title="Reset working date to today" aria-label="Reset working date to today" hidden>Today</button>
        </div>
        <button class="icon-button appearance-toggle" id="appearanceToggle" type="button" aria-label="Dark mode" title="Dark mode"><i data-lucide="moon"></i></button>
        <div class="top-dropdown notification-wrap" id="notificationWrap">
            <button class="icon-button" id="notificationButton" type="button" aria-controls="notificationMenu" aria-label="Notifications" aria-haspopup="true" aria-expanded="false" title="Notifications"><i data-lucide="bell"></i><span class="badge-dot hidden" id="notificationBadge">0</span></button>
            <div class="top-dropdown-menu notification-menu" id="notificationMenu">
                <div class="dropdown-head"><div><strong>Notifications</strong><small>Recent system activity</small></div><button class="dropdown-icon-button" id="notificationRefresh" type="button" title="Refresh notifications"><i data-lucide="refresh-cw"></i></button></div>
                <div class="notification-list" id="notificationList"><div class="dropdown-empty">Loading...</div></div>
            </div>
        </div>
        <div class="top-dropdown profile-wrap" id="profileWrap">
            <button class="profile-button" id="profileButton" type="button" aria-controls="profileMenu" aria-haspopup="true" aria-label="User profile menu" aria-expanded="false"><span class="avatar"><i data-lucide="user-round"></i></span><span class="topbar-user-copy"><strong id="appUserName">User</strong><small id="appRoleName"></small></span><i data-lucide="chevron-down" class="profile-chevron"></i></button>
            <div class="top-dropdown-menu profile-menu" id="profileMenu">
                <div class="profile-menu-header"><strong id="profileMenuName">User</strong><small id="profileMenuEmail"></small></div>
                <a href="my-profile.php"><i data-lucide="circle-user-round"></i><span>My Profile</span></a>
                <div class="dropdown-separator"></div>
                <button class="profile-menu-action danger" id="appLogoutButton" type="button"><i data-lucide="log-out"></i><span>Logout</span></button>
            </div>
        </div>
    </div>
</header>
<script src="assets/js/runtime.js?v=<?= web_h($workingRuntimeVersion) ?>"></script>
<script>
(function(){
 var r=window.AppRuntime,wrap=document.getElementById('appWorkingDateWrap'),input=document.getElementById('appWorkingDate'),reset=document.getElementById('appWorkingToday');
 if(!r||typeof r.workingScope!=='function'||typeof r.workingDate!=='function'||typeof r.setWorkingDate!=='function'||typeof r.actualToday!=='function'||typeof r.validWorkingDate!=='function'){
  console.error('Working Date runtime is missing or outdated. Deploy assets/js/runtime.js and reload.');
  wrap.hidden=false;wrap.style.display='flex';input.disabled=true;input.title='Working Date runtime unavailable. Reload after updating runtime.js.';
  return;
 }
 if(!r.workingScope())return;
 wrap.hidden=false;wrap.style.display='flex';input.min='2000-01-01';input.max=r.actualToday();input.value=r.workingDate();reset.hidden=input.value===r.actualToday();
 input.classList.toggle('border-warning',!reset.hidden);
 function change(d){
  if(d===r.workingDate()){input.value=d;return;}
  if(!r.validWorkingDate(d)){input.value=r.workingDate();input.reportValidity();return;}
  if(!r.setWorkingDate(d)){input.value=r.workingDate();return;}
  navigateForDate();
 }
 input.addEventListener('change',function(){change(input.value);});reset.addEventListener('click',function(){change(r.actualToday());});
 function navigateForDate(){
  var u=new URL(location.href);
  // A shift reference identifies one specific duty, not a date filter.
  // Changing the business date must abandon that record and load a fresh list.
  if(u.pathname.split('/').pop()==='cashier-shift-closing.php'){
   var page=document.querySelector('.shift-close-page');if(page)page.classList.add('sc-date-unavailable');
   u=new URL('cashiers-on-duty.php',u);u.search='';u.hash='';
  }else{
   ['date','from','to','duty_date','working_date'].forEach(function(k){u.searchParams.delete(k);});
  }
  location.replace(u.href);
 }
 window.addEventListener('pageshow',function(e){if(e.persisted&&input.value!==r.workingDate())navigateForDate();});
})();
</script>
<?php require __DIR__ . '/modal.php'; ?>
<script src="assets/js/appearance.js"></script>
