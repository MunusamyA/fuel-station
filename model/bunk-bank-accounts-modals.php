<?php /** HTML-only modal partial; no strict_types or additional CSS. */ ?>
<div class="modal fade" id="bbSelectModal" tabindex="-1" aria-labelledby="bbSelectTitle" aria-hidden="true">
 <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
  <form class="modal-content" id="bbSelectForm">
   <div class="modal-header"><h5 id="bbSelectTitle" class="modal-title"><i data-lucide="landmark"></i> Select Bank / Company Names</h5><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button></div>
   <div class="modal-body">
    <p class="small muted">Select bank or company names. This step configures your bunk's bank list; it does not create a financial account until actual account details are provided.</p>
    <div class="d-flex align-items-center flex-wrap gap-2 mb-3"><input type="search" class="form-control flex-grow-1" id="bbSearch" placeholder="Search bank/company name..." aria-label="Search banks"><span id="bbSelectedCount" class="badge bg-secondary">0 selected</span></div>
    <div class="table-responsive border rounded"><table class="table table-hover align-middle mb-0"><thead class="table-light"><tr><th scope="col"><input class="form-check-input" type="checkbox" id="bbPageAll" title="Select all on current page" aria-label="Select all banks on this page"></th><th scope="col">Bank / Company Name</th></tr></thead><tbody id="bbSelectRows"></tbody></table></div>
    <div class="d-flex justify-content-between flex-wrap align-items-center gap-2 mt-2"><span class="small muted" id="bbPageLabel"></span><div class="btn-group btn-group-sm"><button type="button" class="btn btn-outline-secondary" id="bbPrev">Previous</button><button type="button" class="btn btn-outline-secondary" id="bbNext">Next</button></div></div>
    <div id="bbCustomSection" class="border rounded p-3 mt-3" hidden>
      <label for="bbCustomName" class="form-label fw-semibold">Add another bank / company name</label>
      <div class="d-flex flex-wrap gap-2"><input class="form-control flex-grow-1" id="bbCustomName" maxlength="150" placeholder="Enter a new bank / company name"><button type="button" class="btn btn-outline-primary" id="bbCustomAdd"><i data-lucide="plus"></i> Add Name</button></div>
    </div>
   </div>
   <div class="modal-footer"><button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button><button type="submit" class="btn btn-success" id="bbSelectSave"><i data-lucide="check"></i> Save Banks</button></div>
  </form>
 </div>
</div>
<div class="modal fade" id="bbEditModal" tabindex="-1" aria-labelledby="bbEditTitle" aria-hidden="true">
 <div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable">
  <form class="modal-content" id="bbEditForm">
   <div class="modal-header"><h5 class="modal-title" id="bbEditTitle"><i data-lucide="square-pen"></i> Edit Bank</h5><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button></div>
   <div class="modal-body">
    <div class="table-responsive"><table class="table table-hover align-middle"><thead class="table-light"><tr><th>SL No</th><th>Bank Name</th><th>Account Type</th><th>OD Limit (₹)</th></tr></thead><tbody id="bbEditRows"></tbody></table></div>
    <p class="small muted mb-0">OD Limit is permitted only for OD accounts. This setup does not change a bank balance.</p>
   </div><div class="modal-footer"><button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button><button type="submit" class="btn btn-success" id="bbEditSave"><i data-lucide="save"></i> Save</button></div>
  </form>
 </div>
</div>
<div class="modal fade" id="bbAccountModal" tabindex="-1" aria-labelledby="bbAccountTitle" aria-hidden="true">
 <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
  <form class="modal-content" id="bbAccountForm">
   <div class="modal-header"><h5 class="modal-title" id="bbAccountTitle"><i data-lucide="landmark"></i> Actual Account Details</h5><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button></div>
   <div class="modal-body"><input type="hidden" id="bbAccountId">
    <p class="small muted">Enter real details only when this is a bank account that will receive/pay money. Provider-name selection alone does not create an account.</p>
    <div class="row g-3">
      <div class="col-md-6"><label class="form-label" for="bbHolder">Account Holder Name *</label><input id="bbHolder" class="form-control" maxlength="150" required></div>
      <div class="col-md-6"><label class="form-label" for="bbNumber">Actual Account Number *</label><input id="bbNumber" class="form-control" maxlength="50" required autocomplete="off"></div>
      <div class="col-md-6"><label class="form-label" for="bbIfsc">IFSC (optional)</label><input id="bbIfsc" class="form-control" maxlength="11"></div>
      <div class="col-md-6"><label class="form-label" for="bbBankBranch">Bank Branch Name</label><input id="bbBankBranch" class="form-control" maxlength="150"></div>
    </div>
   </div><div class="modal-footer"><button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button><button type="submit" class="btn btn-success" id="bbAccountSave"><i data-lucide="save"></i> Save Account Details</button></div>
  </form>
 </div>
</div>
<div class="modal fade" id="bbInactiveModal" tabindex="-1" aria-labelledby="bbInactiveTitle" aria-hidden="true">
 <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable"><div class="modal-content"><div class="modal-header"><h5 class="modal-title" id="bbInactiveTitle"><i data-lucide="archive"></i> Inactive Bank Names</h5><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button></div><div class="modal-body"><div class="table-responsive"><table class="table table-hover align-middle"><thead class="table-light"><tr><th>Bank / Company</th><th>Account Type</th><th>Action</th></tr></thead><tbody id="bbInactiveRows"></tbody></table></div></div><div class="modal-footer"><button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Close</button></div></div></div>
</div>
<div class="modal fade" id="bbConfirmModal" tabindex="-1" aria-labelledby="bbConfirmTitle" aria-hidden="true"><div class="modal-dialog modal-dialog-centered"><div class="modal-content"><div class="modal-header"><h5 class="modal-title" id="bbConfirmTitle">Confirm Action</h5><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button></div><div class="modal-body" id="bbConfirmText"></div><div class="modal-footer"><button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button><button type="button" class="btn btn-danger" id="bbConfirmYes">Confirm</button></div></div></div></div>
