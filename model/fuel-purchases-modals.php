<?php /** Fuel Purchases – Supplier modal; uses existing Bootstrap and ERP CSS. */ ?>
<div class="modal fade" id="fpSupplierModal" tabindex="-1" aria-labelledby="fpSupplierTitle" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered"><div class="modal-content">
    <div class="modal-header"><h5 class="modal-title" id="fpSupplierTitle"><i data-lucide="truck"></i> Add Fuel Supplier</h5><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button></div>
    <form id="fpSupplierForm"><div class="modal-body">
      <label class="form-label" for="fpSupplierName">Supplier Name *</label>
      <input id="fpSupplierName" name="name" maxlength="150" class="form-control mb-3" required>
      <label class="form-label" for="fpSupplierPhone">Phone (optional)</label>
      <input id="fpSupplierPhone" class="form-control mb-3" maxlength="20">
      <label class="form-label" for="fpSupplierGstin">GSTIN (optional)</label>
      <input id="fpSupplierGstin" class="form-control" maxlength="15">
    </div><div class="modal-footer"><button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button><button type="submit" class="btn btn-primary" id="fpSupplierSave"><i data-lucide="save"></i> Save Supplier</button></div></form>
  </div></div>
</div>
