<?php /** Bank opening balances: Bootstrap modal markup only. No CSS, no duplicate scripts. */ ?>
<div class="modal fade" id="obaWarningModal" tabindex="-1" aria-labelledby="obaWarningTitle" aria-hidden="true" data-bs-backdrop="static" data-bs-keyboard="false">
 <div class="modal-dialog modal-dialog-centered modal-lg"><div class="modal-content">
  <div class="modal-header"><h5 class="modal-title" id="obaWarningTitle"><i data-lucide="alert-triangle"></i> Important: Opening Balance Date</h5></div>
  <div class="modal-body text-center py-4">
   <p class="fs-5 fw-semibold">Set the opening balance one day before the date it should take effect.</p>
   <p>For example, to start with a bank balance on <strong>1 January</strong>, select <strong>31 December</strong> of the previous year.</p>
   <p class="small muted mb-0">Opening balances are brought-forward amounts, not money received on the selected date.</p>
  </div>
  <div class="modal-footer justify-content-center"><button class="btn btn-primary" type="button" data-bs-dismiss="modal" id="obaWarningOk">OK, I Understand</button></div>
 </div></div>
</div>

<div class="modal fade" id="obaEditModal" tabindex="-1" aria-labelledby="obaEditTitle" aria-hidden="true">
 <div class="modal-dialog modal-dialog-centered modal-xl modal-dialog-scrollable"><div class="modal-content">
  <div class="modal-header"><h5 class="modal-title" id="obaEditTitle"><i data-lucide="landmark"></i> Set Bank Opening Balance</h5><button class="btn-close" type="button" data-bs-dismiss="modal" aria-label="Close"></button></div>
  <form id="obaForm">
   <div class="modal-body">
    <div class="row g-3 align-items-end mb-3">
     <div class="col-sm-auto"><label class="form-label fw-semibold" for="obaDate">Select Date <span class="text-danger">*</span></label><input class="form-control" id="obaDate" name="opening_date" type="date" required></div>
     <div class="col"><p class="small muted mb-0">For the opening of the next day, choose the preceding date. Debit (+) is a positive bank balance; Credit (-) is a negative balance / overdraft.</p></div>
    </div>
    <div class="alert alert-danger" id="obaModalError" role="alert" hidden></div>
    <div class="table-responsive"><table class="table table-hover align-middle">
     <thead class="table-light"><tr><th scope="col">SL No</th><th scope="col">Bank Name</th><th scope="col">Opening Balance (₹)</th><th scope="col">Type</th></tr></thead>
     <tbody id="obaEditRows"><tr><td colspan="4" class="text-center muted">Loading banks...</td></tr></tbody>
    </table></div>
    <p class="small muted mb-0">Leave an amount blank to keep the existing opening balance. For each account, saving a new date replaces its previous opening baseline; it does not create a payment.</p>
   </div>
   <div class="modal-footer"><button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button><button type="submit" id="obaSave" class="btn btn-success" disabled><i data-lucide="save"></i> Save</button></div>
  </form>
 </div></div>
</div>
