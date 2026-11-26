<?php
/** Existing Bootstrap 5 / ERP theme modals for Settings > Bunk Master Setup > Tanks. */
declare(strict_types=1);
?>
<!-- Bulk create: how many tanks per selected fuel -->
<div class="modal fade" id="btAddModal" tabindex="-1" aria-labelledby="btAddModalTitle" aria-hidden="true">
  <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable"><div class="modal-content">
    <div class="modal-header">
      <h5 class="modal-title" id="btAddModalTitle"><i data-lucide="plus-circle"></i> Add New Tanks</h5>
      <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
    </div>
    <form id="btAddForm">
      <div class="modal-body">
        <p class="muted mb-3">How many tanks are available in your bunk? Enter a count for each selected fuel type.</p>
        <div class="table-responsive border rounded" style="max-height:min(55vh,420px);overflow:auto">
          <table class="table table-hover align-middle mb-0">
            <thead class="table-light" style="position:sticky;top:0;z-index:1"><tr><th scope="col">Fuel Type</th><th scope="col" style="min-width:160px">Number of Tanks</th></tr></thead>
            <tbody id="btAddRows"></tbody>
          </table>
        </div>
        <div class="alert alert-info mt-3 mb-0">New tanks are created with <strong>0 L capacity</strong> until configured. After adding them, complete Capacity and other details using Edit Tanks.</div>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
        <button type="submit" class="btn btn-success" id="btAddSubmit"><i data-lucide="save"></i> Create Tanks</button>
      </div>
    </form>
  </div></div>
</div>

<!-- Bulk edit: same fields as reference, with existing opening stock column -->
<div class="modal fade" id="btEditModal" tabindex="-1" aria-labelledby="btEditModalTitle" aria-hidden="true">
  <div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable"><div class="modal-content">
    <div class="modal-header">
      <h5 class="modal-title" id="btEditModalTitle"><i data-lucide="square-pen"></i> Edit Tanks</h5>
      <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
    </div>
    <form id="btEditForm">
      <div class="modal-body">
        <p class="muted small mb-3">Tank Name is saved as the existing Tank Code. Opening Litres is the initial baseline; current stock will be calculated by future fuel transactions.</p>
        <div class="table-responsive border rounded" style="max-height:min(61vh,550px);overflow:auto">
          <table class="table table-hover align-middle mb-0" style="min-width:1450px">
            <thead class="table-light" style="position:sticky;top:0;z-index:1"><tr>
              <th scope="col" style="width:55px">#</th>
              <th scope="col" style="min-width:180px">Tank Name *</th>
              <th scope="col" style="min-width:140px">Fuel Type *</th>
              <th scope="col" style="min-width:130px">Capacity (L) *</th>
              <th scope="col" style="min-width:130px">Opening (L)</th>
              <th scope="col" style="min-width:165px">Tank Type *</th>
              <th scope="col" style="min-width:210px">DIP Calibration Chart</th>
              <th scope="col" style="min-width:110px">Show DIP</th>
            </tr></thead>
            <tbody id="btEditRows"></tbody>
          </table>
        </div>
        <p class="muted small mt-2 mb-0">Select the applicable DIP chart label: 20KL, 15KL or 10K. This is a saved designation only, not a calibrated DIP-to-litres conversion.</p>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
        <button type="submit" class="btn btn-success" id="btEditSubmit"><i data-lucide="save"></i> Save Tanks</button>
      </div>
    </form>
  </div></div>
</div>

<!-- Delete/reference screen: move chosen tanks to inactive list -->
<div class="modal fade" id="btDeleteModal" tabindex="-1" aria-labelledby="btDeleteModalTitle" aria-hidden="true">
  <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable"><div class="modal-content">
    <div class="modal-header">
      <h5 class="modal-title" id="btDeleteModalTitle"><i data-lucide="trash-2"></i> Delete Tanks</h5>
      <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
    </div>
    <form id="btDeleteForm">
      <div class="modal-body">
        <div class="alert alert-warning">Deletion moves selected tanks to <strong>Inactive Tanks</strong>. Records, calibration, and stock history remain available for audit.</div>
        <div class="table-responsive border rounded" style="max-height:min(52vh,410px);overflow:auto">
          <table class="table table-hover align-middle mb-0" style="min-width:570px">
            <thead class="table-light" style="position:sticky;top:0;z-index:1"><tr>
              <th scope="col">#</th><th scope="col">Name</th><th scope="col">Fuel Type</th>
              <th scope="col">Capacity (L)</th>
              <th scope="col"><label class="d-flex gap-2 align-items-center"><input type="checkbox" class="form-check-input m-0" id="btSelectAllDelete"> Select All</label></th>
            </tr></thead><tbody id="btDeleteRows"></tbody>
          </table>
        </div>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
        <button type="submit" class="btn btn-danger" id="btDeleteSubmit"><i data-lucide="archive"></i> Move to Inactive</button>
      </div>
    </form>
  </div></div>
</div>

<!-- Inactive list and restore -->
<div class="modal fade" id="btInactiveModal" tabindex="-1" aria-labelledby="btInactiveModalTitle" aria-hidden="true">
  <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable"><div class="modal-content">
    <div class="modal-header">
      <h5 class="modal-title" id="btInactiveModalTitle"><i data-lucide="archive"></i> Inactive Tanks</h5>
      <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
    </div>
    <div class="modal-body">
      <div class="table-responsive border rounded" style="max-height:min(55vh,440px);overflow:auto">
        <table class="table table-hover align-middle mb-0">
          <thead class="table-light"><tr><th scope="col">#</th><th scope="col">Tank</th><th scope="col">Fuel Type</th><th scope="col">Capacity (L)</th><th scope="col">Action</th></tr></thead>
          <tbody id="btInactiveRows"></tbody>
        </table>
      </div>
    </div>
    <div class="modal-footer"><button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Close</button></div>
  </div></div>
</div>
