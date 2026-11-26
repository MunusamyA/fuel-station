<?php
/** Physical-stock review and inspection history modals; standard Bootstrap markup. */
declare(strict_types=1);
?>
<div class="modal fade" id="lubeInspectionConfirmModal" tabindex="-1" aria-labelledby="lubeInspectionConfirmTitle" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable modal-lg">
    <div class="modal-content">
      <div class="modal-header"><div><h5 class="modal-title" id="lubeInspectionConfirmTitle">Lubes Physical Stock Inspection Settlement</h5>
        <p class="small text-body-secondary mb-0">Please check the count before changing recorded stock.</p></div>
        <button class="btn-close" type="button" data-bs-dismiss="modal" aria-label="Close"></button>
      </div>
      <div class="modal-body">
        <p class="mb-2" id="lubeInspectionSummary"></p>
        <div class="alert alert-warning mb-3">Settlement updates available stock and creates an audit movement for each difference. It cannot be repeated with the same submission.</div>
        <div class="table-scroll"><table class="table table-sm align-middle"><thead><tr><th>Lube Name</th><th>System</th><th>Physical</th><th>Difference</th></tr></thead>
          <tbody id="lubeInspectionPreviewRows"></tbody></table></div>
      </div>
      <div class="modal-footer"><button class="btn btn-outline-secondary" type="button" data-bs-dismiss="modal">Cancel</button>
        <button id="lubeInspectionConfirmSave" class="btn btn-success" type="button"><i data-lucide="check-circle-2"></i> Confirm Settlement</button></div>
    </div>
  </div>
</div>
<div class="modal fade" id="lubeInspectionDetailModal" tabindex="-1" aria-labelledby="lubeInspectionDetailTitle" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable modal-lg">
    <div class="modal-content">
      <div class="modal-header"><h5 class="modal-title" id="lubeInspectionDetailTitle">Physical Stock Inspection Details</h5>
        <button class="btn-close" type="button" data-bs-dismiss="modal" aria-label="Close"></button></div>
      <div class="modal-body"><p id="lubeInspectionDetailMeta" class="small text-body-secondary"></p>
        <div class="table-scroll"><table class="table table-sm align-middle"><thead><tr><th>Product</th><th>System</th><th>Actual</th><th>Difference</th></tr></thead>
          <tbody id="lubeInspectionDetailRows"></tbody></table></div></div>
      <div class="modal-footer"><button class="btn btn-outline-secondary" data-bs-dismiss="modal" type="button">Close</button></div>
    </div>
  </div>
</div>

<div class="modal fade" id="lubeInspectionDiscardModal" tabindex="-1" aria-labelledby="lubeInspectionDiscardTitle" aria-hidden="true">
 <div class="modal-dialog modal-dialog-centered"><div class="modal-content">
 <div class="modal-header"><h5 class="modal-title" id="lubeInspectionDiscardTitle">Discard Unsaved Stock Counts?</h5><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button></div>
 <div class="modal-body">Your unsaved physical stock entries will be cleared. No stock changes have been made yet.</div>
 <div class="modal-footer"><button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Keep Counting</button><button type="button" id="lubeInspectionDiscardConfirm" class="btn btn-danger">Discard Counts</button></div>
 </div></div>
</div>
