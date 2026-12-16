<?php /** Lubes Supplier Credit Ledger modals. Bootstrap only; reuse the existing CSS and JS bundle. */ ?>
<div class="modal fade" id="lubeSupplierModal" tabindex="-1" aria-labelledby="lubeSupplierTitle" aria-hidden="true">
 <div class="modal-dialog modal-dialog-centered"><div class="modal-content">
  <div class="modal-header"><h5 class="modal-title" id="lubeSupplierTitle">Add Vendor / Supplier</h5><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button></div>
  <form id="lubeSupplierForm"><div class="modal-body"><div class="row row-cols-1 row-cols-md-2 g-3">
   <div class="col"><label class="form-label" for="supplierName">Supplier Name *</label><input id="supplierName" type="text" maxlength="190" class="form-control" required></div>
   <div class="col"><label class="form-label" for="supplierMobile">Mobile Number</label><input id="supplierMobile" type="tel" maxlength="25" class="form-control"></div>
   <div class="col"><label class="form-label" for="supplierGstin">GSTIN</label><input id="supplierGstin" maxlength="20" class="form-control"></div>
   <div class="col"><label class="form-label" for="supplierAddress">Address</label><input id="supplierAddress" maxlength="255" class="form-control"></div>
  </div></div><div class="modal-footer"><button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button><button class="btn btn-primary" type="submit" id="saveSupplier"><i data-lucide="save"></i> Save Supplier</button></div></form>
 </div></div>
</div>

<div class="modal fade" id="lubeOpeningHelpModal" tabindex="-1" aria-labelledby="lubeOpeningHelpTitle" aria-hidden="true">
 <div class="modal-dialog modal-dialog-centered"><div class="modal-content">
  <div class="modal-header"><h5 id="lubeOpeningHelpTitle" class="modal-title">Opening Balance Date</h5><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button></div>
  <div class="modal-body"><p>Enter the opening balance on the <strong>day before</strong> the start of your report.</p><p class="mb-0">For example, for a report starting on <strong>1 January</strong>, enter the opening balance dated <strong>31 December</strong> of the previous year.</p></div>
  <div class="modal-footer"><button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button><button id="openingHelpContinue" type="button" class="btn btn-primary">Continue</button></div>
 </div></div>
</div>

<div class="modal fade" id="lubeSupplierOpeningModal" tabindex="-1" aria-labelledby="lubeOpeningTitle" aria-hidden="true">
 <div class="modal-dialog modal-dialog-centered"><div class="modal-content">
  <div class="modal-header"><h5 class="modal-title" id="lubeOpeningTitle">Set Supplier Opening Balance</h5><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button></div>
  <form id="lubeOpeningForm"><div class="modal-body"><div class="row row-cols-1 row-cols-md-2 g-3">
    <div class="col"><label for="openingDate" class="form-label">Opening Date *</label><input id="openingDate" type="date" class="form-control" required></div>
    <div class="col"><label for="openingSupplier" class="form-label">Select Vendor *</label><select id="openingSupplier" class="form-select" required><option value="">Select Vendor</option></select></div>
    <div class="col"><label for="openingAmount" class="form-label">Opening Balance *</label><input id="openingAmount" type="text" inputmode="decimal" data-validation="number" step="0.01" min="0.01" max="99999999" class="form-control" required></div>
    <div class="col"><label class="form-label" for="openingToggle">Balance Type *</label><input id="openingType" type="hidden" value="1"><div><button id="openingToggle" type="button" class="btn btn-danger" aria-label="Switch opening balance between Due and Excess">Due (+)</button></div></div>
    <div class="col-12"><label for="openingNarration" class="form-label">Notes</label><input id="openingNarration" class="form-control" maxlength="255" placeholder="Optional notes"></div>
  </div><p class="muted mb-0 mt-3">Saving an opening balance again for the same vendor and date updates the existing entry instead of adding another one.</p></div>
  <div class="modal-footer"><button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button><button type="submit" class="btn btn-primary" id="saveOpening">Save Opening Balance</button></div></form>
 </div></div>
</div>

<div class="modal fade" id="lubeSupplierPaymentModal" tabindex="-1" aria-labelledby="lubePaymentTitle" aria-hidden="true">
 <div class="modal-dialog modal-dialog-centered"><div class="modal-content">
  <div class="modal-header"><h5 class="modal-title" id="lubePaymentTitle">Give Payment</h5><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button></div>
  <form id="lubePaymentForm"><div class="modal-body"><div class="row row-cols-1 row-cols-md-2 g-3">
   <div class="col"><label class="form-label" for="paymentSupplier">Vendor *</label><select id="paymentSupplier" class="form-select" required><option value="">Select Vendor</option></select></div>
   <div class="col"><label for="paymentDate" class="form-label">Payment Date *</label><input id="paymentDate" data-working-date-default="day" type="date" required class="form-control" value="<?php echo htmlspecialchars(date('Y-m-d'),ENT_QUOTES,'UTF-8'); ?>"></div>
   <div class="col"><label class="form-label" for="paymentMode">Mode *</label><select id="paymentMode" class="form-select" required><option value="Cash">Cash</option><option value="UPI">UPI</option><option value="Card">Card</option><option value="Bank">Bank Transfer</option><option value="Cheque">Cheque</option><option value="NEFT">NEFT</option><option value="RTGS">RTGS</option><option value="IMPS">IMPS</option></select></div>
   <div class="col"><label for="paymentAmount" class="form-label">Payment Amount *</label><input id="paymentAmount" class="form-control" min="0.01" max="99999999" step="0.01" type="text" inputmode="decimal" data-validation="number" required></div>
   <div class="col" id="paymentBankField" hidden><label id="paymentBankLabel" for="paymentBank" class="form-label">Bank / Card Name *</label><input id="paymentBank" class="form-control" maxlength="100"></div>
   <div class="col" id="paymentChequeField" hidden><label for="paymentCheque" class="form-label">Cheque Number *</label><input id="paymentCheque" class="form-control" maxlength="50"></div>
   <div class="col" id="paymentChequeDateField" hidden><label for="paymentChequeDate" class="form-label">Cheque Date *</label><input id="paymentChequeDate" class="form-control" type="date"></div>
   <div class="col"><label for="paymentReference" class="form-label">Reference Number</label><input id="paymentReference" class="form-control" maxlength="80" placeholder="Transaction ID / UTR / Card reference"></div>
   <div class="col"><label for="paymentNarration" class="form-label">Notes</label><input id="paymentNarration" class="form-control" maxlength="255"></div>
  </div></div>
  <div class="modal-footer"><button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button><button id="savePayment" type="submit" class="btn btn-primary"><i data-lucide="check"></i> Give Payment</button></div></form>
 </div></div>
</div>

<div class="modal fade" id="lubePaymentDetailsModal" tabindex="-1" aria-labelledby="lubePaymentDetailsTitle" aria-hidden="true">
 <div class="modal-dialog modal-dialog-centered"><div class="modal-content">
  <div class="modal-header"><h5 class="modal-title" id="lubePaymentDetailsTitle">Payment Details</h5><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button></div>
  <div id="paymentDetailsBody" class="modal-body"></div>
  <div class="modal-footer"><button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Close</button></div>
 </div></div>
</div>

<div class="modal fade" id="lubeSupplierStatusModal" tabindex="-1" aria-labelledby="lubeStatusTitle" aria-hidden="true">
 <div class="modal-dialog modal-dialog-centered modal-sm"><div class="modal-content"><div class="modal-header"><h5 class="modal-title" id="lubeStatusTitle">Change Vendor Status</h5><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button></div><div class="modal-body" id="lubeStatusText">Confirm this change.</div><div class="modal-footer"><button class="btn btn-outline-secondary" type="button" data-bs-dismiss="modal">Cancel</button><button class="btn btn-primary" type="button" id="lubeStatusConfirm">Confirm</button></div></div></div>
</div>
