<?php
/** Two step opening-stock workflow, using shared Bootstrap modal/theme styles. */
declare(strict_types=1);
?>
<div class="modal fade" id="lsvWarningModal" tabindex="-1" aria-labelledby="lsvWarningTitle" aria-hidden="true">
 <div class="modal-dialog modal-dialog-centered"><div class="modal-content">
  <div class="modal-header"><h5 class="modal-title" id="lsvWarningTitle"><i data-lucide="alert-triangle"></i> Opening Stock Date Warning</h5><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button></div>
  <div class="modal-body">
    <p class="fw-semibold">Set Opening Balance One Day Before the report start date.</p>
    <p>Example: To start a report on <strong>1 January</strong>, select <strong>31 December</strong> as the opening stock date.</p>
    <p class="small text-body-secondary mb-0">The saved quantity is a dated reporting baseline. It does <strong>not</strong> add to or replace current live inventory. For a physical stock correction, use Physical Stock Inspection.</p>
  </div>
  <div class="modal-footer"><button type="button" class="btn btn-primary" id="lsvUnderstood">OK, I Understood</button></div>
 </div></div>
</div>
<div class="modal fade" id="lsvOpeningModal" tabindex="-1" aria-labelledby="lsvOpeningTitle" aria-hidden="true">
 <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable"><div class="modal-content">
  <div class="modal-header"><h5 class="modal-title" id="lsvOpeningTitle">Update Opening Quantity</h5><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button></div>
  <form id="lsvOpeningForm"><div class="modal-body">
    <div class="row row-cols-1 row-cols-md-2 g-3 mb-3">
      <div class="col"><label for="lsvSnapshotDate" class="form-label">Select Date <span class="text-danger">*</span></label><input type="date" id="lsvSnapshotDate" class="form-control" max="<?php echo web_h(date('Y-m-d')); ?>" required></div>
      <div class="col"><label for="lsvOpeningLocation" class="form-label">Stock Location</label><select id="lsvOpeningLocation" class="form-select"><option value="2">Bunk / Table</option><option value="1">Godown</option></select></div>
      <div class="col"><label for="lsvOpenSearch" class="form-label">Search Lube</label><input id="lsvOpenSearch" type="search" class="form-control" placeholder="Search name / SKU"></div>
    </div>
    <p class="small text-body-secondary" id="lsvOpeningApplies">This date sets the opening for the next day.</p>
    <div id="lsvOpenError" class="alert alert-warning" hidden role="alert"></div>
    <div class="table-scroll"><table class="table table-striped align-middle" id="lsvOpenTable">
      <thead><tr><th>SL No</th><th>Select Lube</th><th>Opening Stock</th></tr></thead>
      <tbody id="lsvOpenRows"></tbody>
    </table></div>
    <p id="lsvOpenEmpty" class="small text-body-secondary" hidden>No matching products.</p>
    <p class="small text-body-secondary mb-0">Only entered quantities are saved. Blank rows are unchanged; enter <strong>0</strong> to save a zero opening balance. Report baselines do not modify live stock.</p>
  </div>
  <div class="modal-footer"><button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button><button id="lsvSaveOpening" type="submit" class="btn btn-success"><i data-lucide="save"></i> Update</button></div>
  </form>
 </div></div>
</div>
