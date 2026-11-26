<?php
/** Fuel Station ERP | Credit Customer Ledger payment modal.
 * Reuses api/credit-customers.php for receipt posting; markup only.
 */
declare(strict_types=1);
?>
<div class="modal fade" id="clPaymentModal" tabindex="-1" aria-labelledby="clPaymentLabel" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable modal-lg">
    <form class="modal-content" id="clPaymentForm">
      <div class="modal-header">
        <h5 class="modal-title" id="clPaymentLabel"><i data-lucide="hand-coins"></i> Add Payments Received</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
      </div>
      
        <div class="modal-body">
          <div class="row row-cols-1 row-cols-md-2 g-3">
            <div class="col-12">
              <label class="form-label" for="clPayCustomer">Select Credit Customer *</label>
              <select class="form-select" id="clPayCustomer" required><option value="">Select Customer</option></select>
            </div>
            <div class="col">
              <label class="form-label" for="clPayDate">Date *</label>
              <input type="date" class="form-control" id="clPayDate" required>
            </div>
            <div class="col">
              <label class="form-label" for="clPayTime">Time *</label>
              <input type="time" class="form-control" id="clPayTime" required>
            </div>
            <div class="col">
              <label class="form-label" for="clPayMethod">Mode *</label>
              <select class="form-select" id="clPayMethod" required><option value="">Select Mode</option></select>
            </div>
            <div class="col">
              <label class="form-label" for="clPayAmount">Amount *</label>
              <input type="text" inputmode="decimal" class="form-control" id="clPayAmount" placeholder="0.00" pattern="[0-9]+(\.[0-9]{1,2})?" required>
            </div>
            <div class="col">
              <label class="form-label" for="clPayReference">Ref No</label>
              <input type="text" class="form-control" id="clPayReference" maxlength="100" autocomplete="off">
            </div>
            <div class="col">
              <label class="form-label" for="clPayEmployee">Received By *</label>
              <select class="form-select" id="clPayEmployee" required><option value="">Select Employee</option></select>
            </div>
          </div>
        </div>
        <div class="modal-footer">
          <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
          <button type="submit" class="btn btn-success" id="clPaySave"><i data-lucide="check"></i> Save Payment</button>
        </div>
      
    </form>
  </div>
</div>

<!-- Opening balance guidance: shown before first baseline entry only. -->
<div class="modal fade" id="clOpeningWarningModal" tabindex="-1" aria-labelledby="clOpeningWarningTitle" aria-hidden="true">
 <div class="modal-dialog modal-dialog-centered"><div class="modal-content">
  <div class="modal-header"><h5 class="modal-title" id="clOpeningWarningTitle">Opening Balance Date</h5><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button></div>
  <div class="modal-body"><p>Set the opening balance on the day <strong>before</strong> the ledger period starts. For a report starting 1 November, use 31 October.</p></div>
  <div class="modal-footer"><button type="button" class="btn btn-primary" id="clOpenUnderstand">OK, I Understand</button></div>
 </div></div>
</div>

<div class="modal fade" id="clOpeningModal" tabindex="-1" aria-labelledby="clOpeningTitle" aria-hidden="true">
 <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable"><form class="modal-content" id="clOpenForm">
  <div class="modal-header"><h5 class="modal-title" id="clOpeningTitle">Update Opening Balance</h5><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button></div>
  <div class="modal-body">
    <div class="mb-3"><label class="form-label" for="clOpenDate">Select Date *</label><input class="form-control" id="clOpenDate" type="date" required></div>
    <div class="mb-3"><label class="form-label" for="clOpenAmount">Opening Balance *</label><input class="form-control" id="clOpenAmount" type="text" inputmode="decimal" maxlength="20" pattern="[0-9]+(\.[0-9]{1,2})?" required></div>
    <label class="form-label">Type *</label><input type="hidden" id="clOpenSide" value="1">
    <div class="d-flex gap-2 mb-3"><button type="button" class="btn btn-danger flex-fill active" id="clOpenSide1">Due (+)</button><button type="button" class="btn btn-success flex-fill" id="clOpenSide2">Excess (−)</button></div>
    <div class="mb-1"><label class="form-label" for="clOpenNotes">Notes</label><input type="text" class="form-control" id="clOpenNotes" maxlength="255"></div>
  </div><div class="modal-footer"><button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button><button type="submit" class="btn btn-success" id="clOpenSave">Update</button></div>
 </form></div>
</div>

<div class="modal fade" id="clSlipActionsModal" tabindex="-1" aria-labelledby="clSlipActionsTitle" aria-hidden="true">
 <div class="modal-dialog modal-dialog-centered"><div class="modal-content">
  <div class="modal-header"><h5 class="modal-title" id="clSlipActionsTitle">Action On Slip</h5><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button></div>
  <div class="modal-body text-center"><p id="clSlipSummary"></p><div class="d-flex justify-content-center gap-2">
   <button class="btn btn-primary" id="clSlipEditBtn" type="button">Edit</button><button class="btn btn-danger" id="clSlipCancelBtn" type="button">Cancel Slip</button>
  </div></div>
 </div></div>
</div>

<div class="modal fade" id="clSlipEditModal" tabindex="-1" aria-labelledby="clSlipEditTitle" aria-hidden="true">
 <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable"><form class="modal-content" id="clSlipEditForm">
  <div class="modal-header"><h5 class="modal-title" id="clSlipEditTitle">Edit Credit Slip</h5><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button></div>
  <div class="modal-body"><div class="row g-3">
   <div class="col-12"><label class="form-label" for="clEditCustomer">Credit Customer</label><input class="form-control" id="clEditCustomer" readonly></div>
   <div class="col-12"><label class="form-label" for="clEditSlipNo">Slip Number *</label><input class="form-control" id="clEditSlipNo" maxlength="50" required></div>
   <div class="col-6"><label class="form-label" for="clEditFuel">Fuel Type</label><input class="form-control" id="clEditFuel" readonly></div>
   <div class="col-6"><label class="form-label" for="clEditQty">Quantity</label><input class="form-control" id="clEditQty" readonly></div>
   <div class="col-6"><label class="form-label" for="clEditRate">Rate</label><input class="form-control" id="clEditRate" readonly></div>
   <div class="col-6"><label class="form-label" for="clEditAmount">Amount</label><input class="form-control" id="clEditAmount" readonly></div>
   <div class="col-12"><label class="form-label" for="clEditVehicle">Vehicle Number</label><input class="form-control" id="clEditVehicle" maxlength="30"></div>
   <div class="col-12"><label class="form-label" for="clEditDriver">Driver Name</label><input class="form-control" id="clEditDriver" maxlength="150"></div>
   <div class="col-12"><label class="form-label" for="clEditTerminal">Terminal Bill Number</label><input class="form-control" id="clEditTerminal" maxlength="80"></div>
   <div class="col-12"><label class="form-label" for="clEditNotes">Notes</label><input class="form-control" id="clEditNotes" maxlength="255"></div>
  </div></div><div class="modal-footer"><button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button><button type="submit" class="btn btn-success" id="clSlipSave">Save</button></div>
 </form></div>
</div>

<div class="modal fade" id="clSlipCancelModal" tabindex="-1" aria-labelledby="clSlipCancelTitle" aria-hidden="true">
 <div class="modal-dialog modal-dialog-centered"><div class="modal-content">
  <div class="modal-header"><h5 class="modal-title" id="clSlipCancelTitle">Cancel Credit Slip</h5><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button></div>
  <form id="clSlipCancelForm"><div class="modal-body">
    <label class="form-label" for="clCancelReason">Reason for Cancellation *</label><textarea class="form-control" id="clCancelReason" maxlength="255" rows="2" required></textarea>
  </div><div class="modal-footer"><button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Back</button><button type="submit" class="btn btn-danger" id="clCancelSave">Cancel Slip</button></div></form>
 </div></div>
</div>
