<?php
/** Existing ERP Bootstrap modal layout for Bunk Master Setup > Guns. */
declare(strict_types=1);
?>
<!-- Add counts per selected fuel -->
<div class="modal fade" id="bgAddModal" tabindex="-1" aria-hidden="true" aria-labelledby="bgAddTitle">
  <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable"><div class="modal-content">
    <div class="modal-header"><h5 class="modal-title" id="bgAddTitle"><i data-lucide="plus-circle"></i> How Many Guns?</h5>
      <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button></div>
    <form id="bgAddForm"><div class="modal-body">
      <p class="muted mb-3">Enter the number of new guns for each fuel sold in this bunk. Existing guns are not recreated.</p>
      <div class="table-responsive border rounded" style="max-height:min(56vh,420px);overflow:auto">
        <table class="table table-hover align-middle mb-0"><thead class="table-light" style="position:sticky;top:0;z-index:1">
          <tr><th scope="col">Fuel Types</th><th scope="col" style="min-width:175px">Number of Guns</th></tr>
          </thead><tbody id="bgAddRows"></tbody></table>
      </div>
      <div class="alert alert-info mt-3 mb-0">The system generates unique gun names such as <strong>G1, G2, G3</strong>. Rename and configure them using Edit Guns.</div>
    </div><div class="modal-footer">
      <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
      <button type="submit" class="btn btn-success" id="bgAddSave"><i data-lucide="save"></i> Save</button>
    </div></form>
  </div></div>
</div>

<!-- Bulk edit all available guns; one checkbox per gun and optional select-all -->
<div class="modal fade" id="bgEditModal" tabindex="-1" aria-hidden="true" aria-labelledby="bgEditTitle">
  <div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable"><div class="modal-content">
    <div class="modal-header"><h5 class="modal-title" id="bgEditTitle"><i data-lucide="square-pen"></i> Available Guns</h5>
      <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button></div>
    <form id="bgEditForm"><div class="modal-body">
      <p class="muted mb-3">Edit gun names, fuel types and whether a totaliser meter is present. Fuel types cannot be changed once tank mappings or employee shifts have been recorded.</p>
      <div class="table-responsive border rounded" style="max-height:min(56vh,510px);overflow:auto">
        <table class="table table-hover align-middle mb-0" style="min-width:790px">
          <thead class="table-light" style="position:sticky;top:0;z-index:1"><tr>
            <th scope="col" style="width:68px">SL No</th>
            <th scope="col" style="min-width:190px">Gun Name *</th>
            <th scope="col" style="min-width:180px">Fuel Type *</th>
            <th scope="col" style="min-width:115px">With Meter</th>
            <th scope="col" style="width:105px">Actions</th>
          </tr></thead><tbody id="bgEditRows"></tbody>
        </table>
      </div>
      <label class="d-inline-flex align-items-center gap-2 mt-3 fw-semibold">
        <input type="checkbox" id="bgAllMeters" class="form-check-input m-0"> Click to mark all guns With Meter
      </label>
      <p class="small muted mt-1 mb-0">This stores equipment setup only. Actual meter readings will be captured in the operational Gun Reading module.</p>
    </div><div class="modal-footer">
      <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
      <button type="submit" class="btn btn-success" id="bgEditSave"><i data-lucide="save"></i> Save Guns</button>
    </div></form>
  </div></div>
</div>

<!-- Inactive guns and restore -->
<div class="modal fade" id="bgInactiveModal" tabindex="-1" aria-hidden="true" aria-labelledby="bgInactiveTitle">
  <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable"><div class="modal-content">
    <div class="modal-header"><h5 class="modal-title" id="bgInactiveTitle"><i data-lucide="archive"></i> Inactive Guns</h5>
      <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button></div>
    <div class="modal-body">
      <div class="table-responsive border rounded" style="max-height:min(55vh,460px);overflow:auto">
        <table class="table table-hover align-middle mb-0"><thead class="table-light"><tr>
          <th scope="col">#</th><th scope="col">Gun</th><th scope="col">Fuel Type</th><th scope="col">Actions</th>
        </tr></thead><tbody id="bgInactiveRows"></tbody></table>
      </div>
    </div><div class="modal-footer"><button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Close</button></div>
  </div></div>
</div>
