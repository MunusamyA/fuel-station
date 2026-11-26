<?php
/** Bunk Wallets modal markup. Template only; no PHP declaration, no custom CSS. */
?>
<!-- Add wallets by choosing one or more providers. Save is always in modal-footer. -->
<div class="modal fade" id="bwSelectModal" tabindex="-1" aria-labelledby="bwSelectTitle" aria-hidden="true">
 <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
  <form class="modal-content" id="bwSelectForm">
   <div class="modal-header">
    <h5 class="modal-title" id="bwSelectTitle"><i data-lucide="wallet"></i> Select Wallets Used in Your Bunk</h5>
    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
   </div>
   <div class="modal-body">
    <p class="small muted">Select all wallets you accept at this branch. Already selected wallets are checked. Unchecking a wallet here will not delete it; use Deactivate on its card.</p>
    <div class="d-flex align-items-center gap-2 mb-3">
     <input type="search" class="form-control" id="bwSearch" placeholder="Search wallets or providers..." aria-label="Search wallets">
     <span class="badge bg-secondary" id="bwSelectedCount">0 selected</span>
    </div>
    <div class="table-responsive border rounded">
     <table class="table table-hover align-middle mb-0">
      <thead class="table-light"><tr><th scope="col">Select</th><th scope="col">Wallet Provider</th></tr></thead>
      <tbody id="bwSelectRows"></tbody>
     </table>
    </div>
    <div class="d-flex align-items-center justify-content-between gap-2 mt-2 flex-wrap">
     <span class="small muted" id="bwPageLabel">Showing 0–0 of 0</span>
     <div class="btn-group btn-group-sm" role="group" aria-label="Wallet pages">
      <button class="btn btn-outline-secondary" type="button" id="bwPrev">Previous</button>
      <button class="btn btn-outline-secondary" type="button" id="bwNext">Next</button>
     </div>
    </div>
    <div id="bwCustomSection" class="border rounded p-3 mt-3" hidden>
     <label class="form-label fw-semibold" for="bwCustomName">Add another wallet / provider name</label>
     <div class="d-flex flex-wrap gap-2">
      <input id="bwCustomName" class="form-control flex-grow-1" maxlength="120" placeholder="Enter a new wallet name">
      <button type="button" id="bwCustomAdd" class="btn btn-outline-primary"><i data-lucide="plus"></i> Add Name</button>
     </div>
    </div>
   </div>
   <div class="modal-footer">
    <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
    <button type="submit" class="btn btn-success" id="bwSelectSave"><i data-lucide="check"></i> Save Wallets</button>
   </div>
  </form>
 </div>
</div>
<!-- Edit existing wallet. -->
<div class="modal fade" id="bwEditModal" tabindex="-1" aria-labelledby="bwEditTitle" aria-hidden="true">
 <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
  <form class="modal-content" id="bwEditForm">
   <div class="modal-header"><h5 class="modal-title" id="bwEditTitle"><i data-lucide="square-pen"></i> Edit Wallet</h5><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button></div>
   <div class="modal-body">
    <input id="bwEditId" type="hidden">
    <div class="row g-3">
     <div class="col-md-6"><label class="form-label" for="bwEditName">Wallet Name *</label><input id="bwEditName" class="form-control" maxlength="120" required></div>
     <div class="col-md-6"><label class="form-label" for="bwEditProvider">Provider *</label><input id="bwEditProvider" class="form-control" maxlength="120" required></div>
     <div class="col-md-6"><label class="form-label" for="bwEditType">Wallet Type *</label><select id="bwEditType" class="form-select" required><option value="Bank">Bank</option><option value="Company">Company</option></select></div>
     <div class="col-md-6"><label class="form-label" for="bwEditUpi">UPI ID (optional)</label><input id="bwEditUpi" class="form-control" maxlength="190" placeholder="business@upi"></div>
     <div class="col-md-6"><label class="form-label" for="bwEditMerchant">Merchant ID (optional)</label><input id="bwEditMerchant" class="form-control" maxlength="100"></div>
     <div class="col-md-12"><label class="form-label" for="bwEditBank">Linked Bank Account (optional)</label><select class="form-select" id="bwEditBank"><option value="">Not linked</option></select></div>
    </div>
    <p class="small muted mt-3 mb-0">Wallet setup only. Saving does not record a collection or change a bank balance.</p>
   </div>
   <div class="modal-footer"><button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button><button type="submit" id="bwEditSave" class="btn btn-success"><i data-lucide="save"></i> Save Changes</button></div>
  </form>
 </div>
</div>
<!-- Inactive wallets can be restored, no hard-deletes. -->
<div class="modal fade" id="bwInactiveModal" tabindex="-1" aria-labelledby="bwInactiveTitle" aria-hidden="true">
 <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable"><div class="modal-content">
  <div class="modal-header"><h5 class="modal-title" id="bwInactiveTitle"><i data-lucide="archive"></i> Inactive Wallets</h5><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button></div>
  <div class="modal-body"><div class="table-responsive"><table class="table table-hover align-middle"><thead class="table-light"><tr><th>Wallet Name</th><th>Provider</th><th>Action</th></tr></thead><tbody id="bwInactiveRows"></tbody></table></div></div>
  <div class="modal-footer"><button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Close</button></div>
 </div></div>
</div>
<!-- Confirmation without browser alerts or extra CSS. -->
<div class="modal fade" id="bwConfirmModal" tabindex="-1" aria-labelledby="bwConfirmTitle" aria-hidden="true">
 <div class="modal-dialog modal-dialog-centered"><div class="modal-content">
  <div class="modal-header"><h5 class="modal-title" id="bwConfirmTitle">Confirm Action</h5><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button></div>
  <div class="modal-body" id="bwConfirmText">Are you sure?</div>
  <div class="modal-footer"><button class="btn btn-outline-secondary" type="button" data-bs-dismiss="modal">Cancel</button><button class="btn btn-danger" type="button" id="bwConfirmYes">Confirm</button></div>
 </div></div>
</div>
