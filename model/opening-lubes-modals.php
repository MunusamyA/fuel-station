<?php /** Fuel Station ERP Lubes Opening Balance: markup only; uses Bootstrap and existing CSS. */ ?>
<div class="modal fade" id="olubeWarningModal" tabindex="-1" aria-labelledby="olubeWarningTitle" aria-hidden="true" data-bs-backdrop="static" data-bs-keyboard="false">
  <div class="modal-dialog modal-dialog-centered modal-lg"><div class="modal-content">
    <div class="modal-header"><h5 class="modal-title" id="olubeWarningTitle"><i data-lucide="alert-triangle"></i> Warning — Opening Balance Date</h5></div>
    <div class="modal-body text-center">
      <p class="fs-5">Set Opening Balance One Day Before.</p>
      <p class="fs-5">Example: If you want an opening quantity for <strong>January 1st</strong>, choose <strong>December 31st</strong>.</p>
      <p class="small muted mb-0">This saves the Bunk/Table end-of-day balance and synchronizes live stock, including later stock movements. No purchase or supplier bill is created.</p>
    </div>
    <div class="modal-footer justify-content-center"><button type="button" class="btn btn-primary" id="olubeWarningOk">OK, I Understood</button></div>
  </div></div>
</div>

<div class="modal fade" id="olubeEditModal" tabindex="-1" aria-labelledby="olubeEditTitle" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable modal-lg"><div class="modal-content">
    <div class="modal-header"><h5 class="modal-title" id="olubeEditTitle"><i data-lucide="package"></i> Update Lubes Opening Quantity</h5>
      <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
    </div>
    <form id="olubeForm" class="d-flex flex-column" style="min-height:0;overflow:hidden;flex:1 1 auto">
      <div class="modal-body" style="min-height:0;overflow-y:auto">
        <div class="mb-3">
          <label class="form-label fw-semibold" for="olubeDate">Select Date <span class="text-danger">*</span></label>
          <input class="form-control" type="date" id="olubeDate" required>
        </div>
        <div class="alert alert-warning" id="olubeModalError" hidden role="alert"></div>
        <div class="table-responsive"><table class="table table-hover align-middle mb-0">
          <thead class="table-light"><tr><th>SL No</th><th>Select Lube</th><th>Opening Stock</th></tr></thead>
          <tbody id="olubeEditRows"></tbody>
        </table></div>
        <p class="small muted mt-3 mb-0">Blank = leave unchanged. Enter 0 to save zero. Quantity is measured in the product's inventory units (up to 3 decimals). Location: Bunk / Table. Saving also applies unchanged saved openings that were not previously synchronized. Enter the verified physical balance at the end of the selected date.</p>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
        <button type="submit" class="btn btn-success" id="olubeSave"><i data-lucide="check"></i> Save &amp; Sync Stock</button>
      </div>
    </form>
  </div></div>
</div>
