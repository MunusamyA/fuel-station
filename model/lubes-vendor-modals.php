<?php /** Vendor forms: Bootstrap modals, no iframe or additional CSS/JS. */ ?>
<div class="modal fade" id="vendorQuickModal" tabindex="-1" aria-labelledby="vendorQuickTitle" aria-hidden="true">
 <div class="modal-dialog modal-dialog-centered modal-lg modal-dialog-scrollable"><div class="modal-content">
  <div class="modal-header"><h5 id="vendorQuickTitle" class="modal-title">Add Vendor Names</h5><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button></div>
  <form id="vendorQuickForm"><div class="modal-body"><p class="muted">Enter vendor names. Leave unused rows blank.</p>
    <div class="table-responsive"><table class="table app-table" style="width:100%"><thead><tr><th>SL No</th><th>Vendor Name</th></tr></thead><tbody id="vendorQuickRows"></tbody></table></div>
    <button type="button" class="btn btn-outline-primary btn-sm" id="vendorAddRow"><i data-lucide="plus"></i> Add Row</button>
  </div><div class="modal-footer"><button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button><button type="submit" class="btn btn-primary" id="vendorQuickSave"><i data-lucide="save"></i> Save Vendors</button></div></form>
 </div></div>
</div>
<div class="modal fade" id="vendorEditModal" tabindex="-1" aria-labelledby="vendorEditTitle" aria-hidden="true">
 <div class="modal-dialog modal-dialog-centered modal-lg modal-dialog-scrollable"><div class="modal-content">
  <div class="modal-header"><h5 id="vendorEditTitle" class="modal-title">Edit Vendor / Supplier</h5><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button></div>
  <form id="vendorEditForm"><div class="modal-body"><div class="row row-cols-1 row-cols-md-2 g-3">
    <div class="col"><label for="vendorEditName" class="form-label">Vendor Name *</label><input id="vendorEditName" class="form-control" maxlength="190" required></div>
    <div class="col"><label for="vendorEditMobile" class="form-label">Mobile Number</label><input id="vendorEditMobile" class="form-control" type="tel" maxlength="25"></div>
    <div class="col"><label for="vendorEditGstin" class="form-label">GSTIN</label><input id="vendorEditGstin" class="form-control" maxlength="20"></div>
    <div class="col"><label for="vendorEditAddress" class="form-label">Address</label><input id="vendorEditAddress" class="form-control" maxlength="255"></div>
  </div></div><div class="modal-footer"><button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button><button type="submit" class="btn btn-primary" id="vendorEditSave"><i data-lucide="save"></i> Save Changes</button></div></form>
 </div></div>
</div>
<div class="modal fade" id="vendorOpeningGuideModal" tabindex="-1" aria-labelledby="vendorGuideTitle" aria-hidden="true">
 <div class="modal-dialog modal-dialog-centered"><div class="modal-content"><div class="modal-header"><h5 id="vendorGuideTitle" class="modal-title">Opening Balance Date</h5><button class="btn-close" type="button" data-bs-dismiss="modal" aria-label="Close"></button></div>
  <div class="modal-body"><p>Set the opening balance on <strong>the day before</strong> the start of the reporting period.</p><p>For example, for a report starting on <strong>1 January</strong>, use <strong>31 December</strong> of the previous year.</p></div>
  <div class="modal-footer"><button class="btn btn-outline-secondary" type="button" data-bs-dismiss="modal">Cancel</button><button class="btn btn-primary" type="button" id="vendorGuideContinue">Continue</button></div>
 </div></div>
</div>
<div class="modal fade" id="vendorOpeningModal" tabindex="-1" aria-labelledby="vendorOpeningTitle" aria-hidden="true">
 <div class="modal-dialog modal-dialog-centered modal-lg modal-dialog-scrollable"><div class="modal-content"><div class="modal-header"><h5 id="vendorOpeningTitle" class="modal-title">Set Vendor Opening Balance</h5><button class="btn-close" type="button" data-bs-dismiss="modal" aria-label="Close"></button></div>
  <form id="vendorOpeningForm"><div class="modal-body"><div class="row row-cols-1 row-cols-md-2 g-3">
   <div class="col"><label class="form-label" for="vendorOpeningDate">Opening Date *</label><input id="vendorOpeningDate" class="form-control" type="date" required></div>
   <div class="col"><label class="form-label" for="vendorOpeningSupplier">Vendor *</label><select id="vendorOpeningSupplier" class="form-select" required><option value="">Select Vendor</option></select></div>
   <div class="col"><label for="vendorOpeningAmount" class="form-label">Opening Balance *</label><input id="vendorOpeningAmount" class="form-control" type="text" inputmode="decimal" data-validation="number" step="0.01" min="0.01" max="99999999" required></div>
   <div class="col"><label class="form-label">Balance Type *</label><input id="vendorOpeningType" type="hidden" value="1"><div><button id="vendorOpeningToggle" type="button" class="btn btn-danger">Due (+)</button></div></div>
   <div class="col-12"><label for="vendorOpeningNote" class="form-label">Notes</label><input id="vendorOpeningNote" class="form-control" maxlength="255"></div>
  </div><p class="muted mb-0 mt-3">An opening balance already saved for the same vendor and date will be updated, not duplicated.</p></div>
  <div class="modal-footer"><button class="btn btn-outline-secondary" type="button" data-bs-dismiss="modal">Cancel</button><button type="submit" class="btn btn-primary" id="vendorOpeningSave">Save Opening Balance</button></div></form>
 </div></div>
</div>
<div class="modal fade" id="vendorDeleteModal" tabindex="-1" aria-labelledby="vendorDeleteTitle" aria-hidden="true"><div class="modal-dialog modal-dialog-centered modal-sm"><div class="modal-content">
 <div class="modal-header"><h5 id="vendorDeleteTitle" class="modal-title">Delete Vendor</h5><button class="btn-close" type="button" data-bs-dismiss="modal" aria-label="Close"></button></div>
 <div class="modal-body"><p id="vendorDeleteText" class="mb-0"></p><p class="muted mt-2 mb-0">Unused vendors are deleted. Vendors with purchases or ledger entries are deactivated to protect history.</p></div>
 <div class="modal-footer"><button class="btn btn-outline-secondary" type="button" data-bs-dismiss="modal">Cancel</button><button class="btn btn-danger" type="button" id="vendorDeleteConfirm">Confirm</button></div>
 </div></div></div>
