<?php
/** Bunk Fuel Types — Bootstrap modals; loaded into the existing app modal context. */
?>
<div class="modal fade" id="bftSelectModal" tabindex="-1" aria-labelledby="bftSelectTitle" aria-hidden="true">
  <div class="modal-dialog modal-lg modal-dialog-centered"><div class="modal-content">
    <div class="modal-header">
      <h5 class="modal-title" id="bftSelectTitle"><i data-lucide="fuel"></i> Select the Fuels You Sell in Your Bunk</h5>
      <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
    </div>
    <form id="bftSelectForm">
      <div class="modal-body">
        <label class="form-label" for="bftSearch">Find Fuel</label>
        <input class="form-control mb-3" id="bftSearch" type="search" autocomplete="off" placeholder="Search available fuel types...">
        <div id="bftOptions" class="border rounded overflow-auto" style="max-height:min(48vh,440px)" role="group" aria-label="Available fuel types"></div>
        <div class="d-flex justify-content-end mt-2"><button type="button" class="btn btn-outline-primary btn-sm" id="bftCreateCustom"><i data-lucide="plus"></i> Create Custom Fuel</button></div>
        <p class="muted small mt-2 mb-0">Select all applicable fuels. Unchecking a fuel does not delete its company master or historical transactions.</p>
      </div>
      <div class="modal-footer d-flex justify-content-between">
        <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
        <button type="submit" class="btn btn-success" id="bftSaveSelection"><i data-lucide="save"></i> Save Selection</button>
      </div>
    </form>
  </div></div>
</div>
<div class="modal fade" id="bftAddModal" tabindex="-1" aria-labelledby="bftAddTitle" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered"><div class="modal-content">
    <div class="modal-header"><h5 class="modal-title" id="bftAddTitle"><i data-lucide="plus-circle"></i> Add New Fuel</h5>
      <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button></div>
    <form id="bftAddForm">
      <div class="modal-body">
        <div class="field mb-3"><label class="form-label" for="bftNewName">Fuel Name *</label>
          <input class="form-control" id="bftNewName" type="text" maxlength="80" autocomplete="off" placeholder="e.g. Premium Petrol" required></div>
        <div class="field"><label class="form-label" for="bftNewCategory">Category *</label>
          <select class="form-select" id="bftNewCategory" required><option value="PETROL">Petrol</option><option value="DIESEL">Diesel</option><option value="GAS">Gas</option><option value="LUBE">Lubricants</option><option value="OTHER">Other</option></select></div>
        <p class="muted small mt-3 mb-0">The fuel is added to your company catalog and selected for the current branch only.</p>
      </div>
      <div class="modal-footer"><button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
        <button class="btn btn-success" type="submit" id="bftCreate"><i data-lucide="save"></i> Save Fuel</button></div>
    </form>
  </div></div>
</div>

<!-- Edit only the branch-level labels/codes, never alter the company fuel name. -->
<div class="modal fade" id="bftDetailsModal" tabindex="-1" aria-labelledby="bftDetailsTitle" aria-hidden="true">
  <div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable"><div class="modal-content">
    <div class="modal-header"><h5 class="modal-title" id="bftDetailsTitle"><i data-lucide="square-pen"></i> Edit Fuel</h5>
      <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button></div>
    <form id="bftDetailsForm">
      <div class="modal-body">
        <p class="muted small mb-3">Fuel Name is from the company master. Display Name and Product Code are optional, branch-specific details.</p>
        <div class="table-responsive border rounded" style="max-height:min(58vh,520px);overflow:auto">
          <table class="table table-hover align-middle mb-0" style="min-width:720px">
            <thead class="table-light" style="position:sticky;top:0;z-index:1"><tr><th scope="col">SL No</th><th scope="col">Fuel Name</th><th scope="col">Display Name</th><th scope="col">Product Code</th></tr></thead>
            <tbody id="bftDetailsRows"></tbody>
          </table>
        </div>
      </div>
      <div class="modal-footer"><button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
        <button class="btn btn-success" type="submit" id="bftSaveDetails"><i data-lucide="save"></i> Save</button></div>
    </form>
  </div></div>
</div>
