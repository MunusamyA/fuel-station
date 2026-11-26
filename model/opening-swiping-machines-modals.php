<?php /** EDC opening-balance modal markup only; uses existing Bootstrap and stylesheet. */ ?>
<div class="modal fade" id="oedcWarningModal" tabindex="-1" aria-labelledby="oedcWarningTitle" aria-hidden="true" data-bs-backdrop="static" data-bs-keyboard="false">
 <div class="modal-dialog modal-dialog-centered modal-lg"><div class="modal-content">
  <div class="modal-header"><h5 class="modal-title" id="oedcWarningTitle"><i data-lucide="alert-triangle"></i> Warning: Opening Balance Date</h5></div>
  <div class="modal-body text-center py-4">
   <p class="fs-5 fw-semibold">Set Opening Balance One Day Before</p>
   <p>For example, if you want an opening due of ₹25,000 effective <strong>1 January</strong>, select <strong>31 December</strong> of the previous year.</p>
   <p class="small muted mb-0">The amount represents unsettled money due from the EDC provider at the end of the selected day, not a cash receipt or bank deposit.</p>
  </div>
  <div class="modal-footer justify-content-center"><button class="btn btn-primary" type="button" data-bs-dismiss="modal" id="oedcWarningOk">OK, I Understand</button></div>
 </div></div>
</div>

<div class="modal fade" id="oedcEditModal" tabindex="-1" aria-labelledby="oedcEditTitle" aria-hidden="true">
 <div class="modal-dialog modal-dialog-centered modal-xl modal-dialog-scrollable"><div class="modal-content">
  <div class="modal-header"><h5 class="modal-title" id="oedcEditTitle"><i data-lucide="credit-card"></i> Set EDC Machine Opening Balance</h5><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button></div>
  <div class="modal-body">
   <form id="oedcForm">
    <div class="row g-3 align-items-end mb-3">
     <div class="col-sm-auto"><label class="form-label fw-semibold" for="oedcDate">Select Date <span class="text-danger">*</span></label><input type="date" class="form-control" id="oedcDate" required></div>
     <div class="col"><p class="small muted mb-0">Choose the day before this due amount should become the opening balance. <strong>Due (+)</strong> is the unsettled amount the EDC provider owes the bunk.</p></div>
    </div>
    <div class="alert alert-danger" id="oedcModalError" role="alert" hidden></div>
    <div class="table-responsive"><table class="table table-hover align-middle">
     <thead class="table-light"><tr><th scope="col">SL No</th><th scope="col">EDC Machine</th><th scope="col">Opening Balance (₹)</th><th scope="col">Type</th></tr></thead>
     <tbody id="oedcEditRows"><tr><td colspan="4" class="text-center muted py-4">Loading EDC machines...</td></tr></tbody>
    </table></div>
    <p class="small muted mb-0">Blank means keep the saved balance. Enter 0 to set a zero opening balance. A new date replaces the previous baseline for that machine; it does not create a settlement transaction.</p>
   </form>
  </div>
  <div class="modal-footer"><button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button><button type="submit" form="oedcForm" class="btn btn-success" id="oedcSave" disabled><i data-lucide="save"></i> Save</button></div>
 </div></div>
</div>
