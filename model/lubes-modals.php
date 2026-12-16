<?php /** Lubes inventory Bootstrap modals; events live in lubes-inventory.php. */ ?>
<style>
/* Keep the bulk-add form inside the viewport; only the rows area scrolls. */
#lubeBulkModal .modal-content {
    display: flex;
    flex-direction: column;
    min-height: 0;
    max-height: 100%;
    overflow: hidden;
}
#lubeBulkModal .modal-header,
#lubeBulkModal .modal-footer {
    flex: 0 0 auto;
}
#lubeBulkForm {
    display: flex;
    flex-direction: column;
    flex: 1 1 auto;
    min-height: 0;
    overflow: hidden;
    margin: 0;
}
#lubeBulkForm > .modal-body {
    flex: 1 1 auto;
    min-height: 0;
    overflow-y: auto;
    overscroll-behavior-y: contain;
    -webkit-overflow-scrolling: touch;
}
#lubeBulkForm > .modal-footer {
    flex-wrap: wrap;
}
#lubeBulkForm #lubeBulkRowAdd {
    margin-inline-end: auto;
}
@media (max-width: 575.98px) {
    #lubeBulkForm .table-scroll table { min-width: 320px; }
}
</style>
<div class="modal fade" id="lubeBulkModal" tabindex="-1" aria-labelledby="lubeBulkTitle" aria-hidden="true"><div class="modal-dialog modal-dialog-centered modal-dialog-scrollable modal-lg"><div class="modal-content">
<div class="modal-header"><div><h5 class="modal-title" id="lubeBulkTitle">Add New Lube Types</h5><p class="small text-body-secondary mb-0">Enter up to 20 products; empty rows are ignored. Stock starts at zero.</p></div><button class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button></div>
<form id="lubeBulkForm"><div class="modal-body"><div class="table-scroll"><table class="table table-sm align-middle"><thead><tr><th>SL No</th><th>Lubes Name</th><th>Selling Price (MRP)</th></tr></thead><tbody id="lubeBulkRows"></tbody></table></div></div>
<div class="modal-footer"><button type="button" class="btn btn-outline-secondary btn-sm" id="lubeBulkRowAdd"><i data-lucide="plus"></i> Add Row</button><button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button><button class="btn btn-primary" type="submit"><i data-lucide="save"></i> Save Lubes</button></div></form></div></div></div>

<div class="modal fade" id="lubeEditModal" tabindex="-1" aria-labelledby="lubeEditTitle" aria-hidden="true"><div class="modal-dialog modal-dialog-centered modal-dialog-scrollable modal-lg"><div class="modal-content">
<div class="modal-header"><h5 class="modal-title" id="lubeEditTitle">Edit Lube</h5><button class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button></div>
<form id="lubeEditForm" enctype="multipart/form-data"><div class="modal-body"><input name="ref" type="hidden" id="lubeEditRef"/>
<div class="row row-cols-1 row-cols-md-2 g-3">
<div class="col"><label class="form-label" for="lubeName">Lubes Name *</label><input class="form-control" id="lubeName" name="name" maxlength="190" required></div>
<div class="col"><label class="form-label" for="lubeCode">Product Code</label><input class="form-control" id="lubeCode" name="product_code" maxlength="60" placeholder="Generated if blank"></div>
<div class="col"><label class="form-label" for="lubeMrp">Selling Price (MRP) *</label><input class="form-control" id="lubeMrp" name="mrp" type="text" inputmode="decimal" data-validation="number" min="0" step="0.01" required></div>
<div class="col"><label class="form-label" for="lubeGst">GST % *</label><input class="form-control" id="lubeGst" name="gst_rate" type="text" inputmode="decimal" data-validation="number" min="0" max="100" step="0.01" value="18" required></div>
<div class="col"><label class="form-label" for="lubeType">Type</label><select class="form-select" id="lubeType" name="product_type"><option value="1">Lube</option><option value="2">Other</option></select></div>
<div class="col"><label class="form-label" for="lubeUnit">Selling Unit</label><select class="form-select" id="lubeUnit" name="unit"><option value="Pieces">Pieces</option><option value="Bottles">Bottles</option><option value="Litres">Litres</option></select></div>
<div class="col"><label class="form-label" for="lubeHsn">HSN Code</label><input class="form-control" id="lubeHsn" name="hsn_code" maxlength="12" inputmode="numeric"></div>
<div class="col"><label class="form-label" for="lubeBox">Pieces per Box</label><input class="form-control" id="lubeBox" name="pieces_per_box" type="text" inputmode="numeric" data-validation="number" min="1" step="1" value="1"></div>
<div class="col"><label class="form-label" for="lubePhoto">Product Photo (JPG / PNG / WebP, max 2 MB)</label><input class="form-control" id="lubePhoto" name="photo" type="file" accept="image/jpeg,image/png,image/webp"></div>
<div class="col d-flex align-items-center"><img id="lubePhotoPreview" alt="Product preview" width="74" height="74" class="rounded border object-fit-contain" hidden></div>
</div></div><div class="modal-footer"><button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button><button class="btn btn-primary" type="submit"><i data-lucide="save"></i> Save Lube</button></div></form></div></div></div>

<div class="modal fade" id="lubeImportModal" tabindex="-1" aria-labelledby="lubeImportTitle" aria-hidden="true"><div class="modal-dialog modal-dialog-centered"><div class="modal-content">
<div class="modal-header"><h5 class="modal-title" id="lubeImportTitle">Import Lubes</h5><button class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button></div>
<form id="lubeImportForm"><div class="modal-body"><label class="form-label" for="lubeImportSheet">Excel Sheet (.xlsx) or CSV *</label><input id="lubeImportSheet" class="form-control" name="sheet" type="file" accept=".xlsx,.csv" required>
<p class="small text-body-secondary mt-2 mb-1">Required header: <code>name</code>. Other columns: <code>mrp, gst_rate, unit, hsn_code, product_code, pieces_per_box, product_type</code>.</p><a class="btn btn-outline-primary btn-sm" href="assets/templates/lubes-import-sample.csv" download>Download Excel-compatible sample CSV</a><p class="small text-body-secondary mt-2">Import creates products with zero stock. Use Opening Purchase to add stock.</p>
</div><div class="modal-footer"><button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button><button class="btn btn-primary" type="submit">Import</button></div></form>
</div></div></div>

<div class="modal fade" id="lubeTransferModal" tabindex="-1" aria-labelledby="lubeTransferTitle" aria-hidden="true"><div class="modal-dialog modal-dialog-centered modal-dialog-scrollable modal-xl"><div class="modal-content">
<div class="modal-header"><h5 class="modal-title" id="lubeTransferTitle">Transfer Lubes</h5><button class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button></div>
<form id="lubeTransferForm"><div class="modal-body"><input id="lubeTransferSource" type="hidden" name="from_location" value="1"><div class="table-scroll"><table class="table table-sm align-middle"><thead><tr><th>SL No</th><th>Lube Name</th><th id="lubeTransferFromHeader">Godown Stock</th><th id="lubeTransferToHeader">Table Stock</th><th>Transfer Quantity</th></tr></thead><tbody id="lubeTransferRows"></tbody></table></div><div class="field"><label class="form-label" for="lubeTransferNotes">Notes</label><input id="lubeTransferNotes" class="form-control" name="notes" maxlength="255" placeholder="Optional transfer notes"></div></div>
<div class="modal-footer"><button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button><button class="btn btn-primary" type="submit">Transfer Stock</button></div></form>
</div></div></div>

<div class="modal fade" id="lubeOrderModal" tabindex="-1" aria-labelledby="lubeOrderTitle" aria-hidden="true"><div class="modal-dialog modal-dialog-centered modal-dialog-scrollable modal-lg"><div class="modal-content">
<div class="modal-header"><div><h5 class="modal-title" id="lubeOrderTitle">In Which Order you Want to See Lubes?</h5><p class="small text-body-secondary mb-0">Drag &amp; Drop to Re-Arrange. Use the arrows on mobile.</p></div><button class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button></div>
<div class="modal-body"><div id="lubeOrderRows" class="d-grid gap-2"></div></div><div class="modal-footer"><button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button><button class="btn btn-primary" id="lubeOrderSave" type="button">Save Order</button></div>
</div></div></div>

<div class="modal fade" id="lubeStatusModal" tabindex="-1" aria-labelledby="lubeStatusTitle" aria-hidden="true"><div class="modal-dialog modal-dialog-centered"><div class="modal-content">
<div class="modal-header"><h5 class="modal-title" id="lubeStatusTitle">Change Lube Status</h5><button class="btn-close" type="button" data-bs-dismiss="modal" aria-label="Close"></button></div>
<div class="modal-body"><p id="lubeStatusMessage" class="mb-0"></p><p class="small text-body-secondary mt-2 mb-0">Stock quantities, purchases and ledger entries will be preserved.</p></div>
<div class="modal-footer"><button class="btn btn-outline-secondary" data-bs-dismiss="modal" type="button">Cancel</button><button class="btn btn-primary" id="lubeStatusConfirm" type="button">Confirm</button></div>
</div></div></div>

<!-- Bulk product master update: no stock adjustment, reuses existing Bootstrap modal and CSS classes. -->
<div class="modal fade" id="lubeBulkUpdateModal" tabindex="-1" aria-labelledby="lubeBulkUpdateTitle" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable modal-xl"><div class="modal-content">
    <div class="modal-header"><div>
      <h5 class="modal-title" id="lubeBulkUpdateTitle">Bulk Update Lubes</h5>
      <p class="small text-body-secondary mb-0">Edit multiple lubricant product details and save changes together.</p>
    </div><button class="btn-close" type="button" data-bs-dismiss="modal" aria-label="Close"></button></div>
    <form id="lubeBulkUpdateForm"><div class="modal-body">
      <div id="lubeBulkUpdateError" class="alert alert-warning" hidden role="alert"></div>
      <div class="d-flex align-items-end justify-content-between flex-wrap gap-2 mb-2">
        <div class="field mb-0"><label class="form-label" for="lubeBulkUpdateSearch">Find Product</label>
          <input class="form-control" type="search" id="lubeBulkUpdateSearch" autocomplete="off" placeholder="Search by name or code"></div>
        <div class="small text-body-secondary" id="lubeBulkUpdateCount"></div>
      </div>
      <div class="table-scroll"><table class="table table-sm align-middle">
        <thead><tr><th>SL No</th><th>Lubes Name</th><th>Selling Price</th><th>GST %</th><th>Unit</th><th>Type</th><th>HSN Code</th><th>Product Code</th><th>Pieces/Box</th></tr></thead>
        <tbody id="lubeBulkUpdateRows"></tbody>
      </table></div>
    </div><div class="modal-footer"><button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
      <button type="submit" class="btn btn-primary" id="lubeBulkUpdateSave"><i data-lucide="save"></i> Save Changed Products</button></div></form>
  </div></div>
</div>
