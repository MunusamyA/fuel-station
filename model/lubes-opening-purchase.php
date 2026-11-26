<?php /** Opening / regular lubes purchase, reused from Manage Inventory. Bootstrap modal, no iframe. */ ?>
<div class="modal fade" id="lubePurchaseModal" tabindex="-1" aria-labelledby="lubePurchaseTitle" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable modal-xl">
    <div class="modal-content">
      <div class="modal-header">
        <div>
          <h5 class="modal-title" id="lubePurchaseTitle">Opening Lubes Purchase</h5>
          <p class="small text-body-secondary mb-0">Record supplier invoice, purchase cost, GST and update the selected stock location.</p>
        </div>
        <button class="btn-close" type="button" data-bs-dismiss="modal" aria-label="Close"></button>
      </div>
      <form id="lubePurchaseForm">
        <div class="modal-body">
          <div id="luPurchaseAlert" class="alert alert-warning" role="alert" hidden></div>
          <div class="row row-cols-1 row-cols-md-2 row-cols-xl-4 g-3 mb-3">
            <div class="col"><div class="field"><label class="form-label" for="luSupplier">Supplier Name *</label><input class="form-control" id="luSupplier" name="supplier_name" required maxlength="190" autocomplete="off"></div></div>
            <div class="col"><div class="field"><label class="form-label" for="luInvoice">Invoice Number *</label><input class="form-control" id="luInvoice" name="invoice_no" required maxlength="100"></div></div>
            <div class="col"><div class="field"><label class="form-label" for="luDate">Purchase Date *</label><input class="form-control" id="luDate" name="purchase_date" type="date" value="<?php echo web_h(date('Y-m-d')); ?>" required></div></div>
            <div class="col"><div class="field"><label class="form-label" for="luMode">Payment Mode *</label><select class="form-select" id="luMode" name="payment_mode" required><option value="Cash">Cash</option><option value="UPI">UPI</option><option value="Card">Card</option><option value="Bank">Bank Transfer</option><option value="Credit">Credit</option></select></div></div>
            <div class="col"><div class="field"><label class="form-label" for="luKind">Entry Type</label><select class="form-select" name="purchase_kind" id="luKind"><option value="1">Opening Purchase</option><option value="2">Regular Purchase</option></select></div></div>
            <div class="col"><div class="field"><label class="form-label" for="luDestination">Stock Destination</label><select class="form-select" name="location_type" id="luDestination"><option value="1">Godown</option><option value="2">Bunk / Table</option></select></div></div>
            <div class="col"><div class="field"><label class="form-label" for="luNotes">Notes</label><input class="form-control" name="notes" id="luNotes" maxlength="255"></div></div>
          </div>
          <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-2">
            <h6 class="mb-0">Purchase Products</h6>
            <button type="button" class="btn btn-outline-primary btn-sm" id="luAddLine"><i data-lucide="plus"></i> Add Product Row</button>
          </div>
          <div class="table-scroll">
            <table class="table table-sm align-middle">
              <thead><tr><th>SL No</th><th>Lubes Name</th><th>Box Purchased</th><th>Loose Pieces</th><th>Purchase Rate / Piece</th><th>Discount (₹)</th><th>Taxable</th><th>CGST</th><th>SGST</th><th>Total</th><th></th></tr></thead>
              <tbody id="luPurchaseRows"></tbody>
            </table>
          </div>
          <div class="d-flex justify-content-end flex-wrap gap-3 mt-3">
            <div><span class="muted">Taxable:</span> <strong id="luTaxable">₹0.00</strong></div>
            <div><span class="muted">GST:</span> <strong id="luGst">₹0.00</strong></div>
            <div><span class="muted">Grand Total:</span> <strong id="luGrand">₹0.00</strong></div>
          </div>
        </div>
        <div class="modal-footer">
          <button class="btn btn-outline-secondary" type="button" data-bs-dismiss="modal">Cancel</button>
          <button class="btn btn-primary" id="luSave" type="submit"><i data-lucide="save"></i> Save Purchase &amp; Update Stock</button>
        </div>
      </form>
    </div>
  </div>
</div>
