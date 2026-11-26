<?php
/** Existing Bootstrap modal styling; no additional CSS. */
?>
<div class="modal fade" id="wsFormModal" tabindex="-1" aria-labelledby="wsFormTitle" aria-hidden="true">
 <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable">
  <form class="modal-content" id="wsForm">
   <div class="modal-header">
    <h5 class="modal-title" id="wsFormTitle"><i data-lucide="clock-3"></i> Add Work Shift</h5>
    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
   </div>
   <div class="modal-body">
    <input type="hidden" id="wsShiftId">
    <div class="mb-3">
     <label class="form-label fw-semibold" for="wsName">Shift Name <span class="text-danger">*</span></label>
     <input id="wsName" class="form-control" type="text" maxlength="80" placeholder="e.g. Morning Shift" required autocomplete="off">
    </div>
    <div class="row g-3">
     <div class="col-sm-6"><label class="form-label fw-semibold" for="wsStart">Start Time <span class="text-danger">*</span></label>
      <input id="wsStart" class="form-control" type="time" step="60" required></div>
     <div class="col-sm-6"><label class="form-label fw-semibold" for="wsEnd">End Time <span class="text-danger">*</span></label>
      <input id="wsEnd" class="form-control" type="time" step="60" required></div>
    </div>
    <div class="alert alert-info small mt-3 mb-0" id="wsTimeInfo">Shifts ending after midnight are supported automatically.</div>
   </div>
   <div class="modal-footer">
    <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
    <button type="submit" class="btn btn-success" id="wsSave"><i data-lucide="save"></i> Save Shift</button>
   </div>
  </form>
 </div>
</div>
<div class="modal fade" id="wsInactiveModal" tabindex="-1" aria-labelledby="wsInactiveTitle" aria-hidden="true">
 <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable modal-lg"><div class="modal-content">
  <div class="modal-header"><h5 class="modal-title" id="wsInactiveTitle"><i data-lucide="archive"></i> Inactive Work Shifts</h5>
   <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button></div>
  <div class="modal-body"><div class="table-responsive">
   <table class="table table-hover align-middle mb-0">
    <thead class="table-light"><tr><th>Shift Name</th><th>Working Hours</th><th>History</th><th>Action</th></tr></thead>
    <tbody id="wsInactiveRows"></tbody>
   </table>
  </div></div>
  <div class="modal-footer"><button class="btn btn-outline-secondary" type="button" data-bs-dismiss="modal">Close</button></div>
 </div></div>
</div>
<div class="modal fade" id="wsConfirmModal" tabindex="-1" aria-labelledby="wsConfirmTitle" aria-hidden="true">
 <div class="modal-dialog modal-dialog-centered"><div class="modal-content">
  <div class="modal-header"><h5 class="modal-title" id="wsConfirmTitle">Confirm Work Shift Action</h5>
   <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button></div>
  <div class="modal-body" id="wsConfirmText"></div>
  <div class="modal-footer"><button class="btn btn-outline-secondary" type="button" data-bs-dismiss="modal">Cancel</button>
   <button class="btn btn-danger" type="button" id="wsConfirmYes">Confirm</button></div>
 </div></div>
</div>
