<?php /** Lubes Barrels configuration form: existing Bootstrap and ERP CSS only. */ ?>
<div class="modal fade" id="lbmEditModal" tabindex="-1" aria-labelledby="lbmModalTitle" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered modal-lg modal-dialog-scrollable">
    <div class="modal-content">
      <div class="modal-header">
        <h5 class="modal-title" id="lbmModalTitle">Add Barrel Mapping</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
      </div>
      <form id="lbmEditForm" autocomplete="off">
        <div class="modal-body">
          <div class="alert alert-danger" id="lbmEditError" role="alert" hidden></div>
          <input type="hidden" id="lbmId">
          <div class="row g-3">
            <div class="col-md-6">
              <label class="form-label fw-semibold" for="lbmName">Barrel Name <span class="text-danger">*</span></label>
              <input type="text" class="form-control" id="lbmName" maxlength="80" placeholder="Enter your actual barrel name" required>
            </div>
            <div class="col-md-6">
              <label class="form-label fw-semibold" for="lbmProduct">Select Lube <span class="text-danger">*</span></label>
              <select class="form-select" id="lbmProduct" required><option value="">Select Lube Product</option></select>
            </div>
          </div>
          <p class="small muted mt-3 mb-0">Save each barrel separately. Multiple barrels may be linked to the same product. This does not modify lubricant stock.</p>
        </div>
        <div class="modal-footer">
          <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
          <button type="submit" class="btn btn-primary" id="lbmSave" disabled><i data-lucide="save"></i> Save</button>
        </div>
      </form>
    </div>
  </div>
</div>
