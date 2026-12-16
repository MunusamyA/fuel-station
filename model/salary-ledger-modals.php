<?php
/** Salary Ledger Bootstrap forms. PHP markup only; all behavior is in salary-ledger.php. */
declare(strict_types=1);
?>
<!-- Opening Balance — one opening per employee; dated before the first transaction. -->
<div class="modal fade" id="salaryOpeningModal" tabindex="-1" aria-labelledby="salaryOpeningTitle" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable modal-lg"><div class="modal-content">
    <div class="modal-header"><div><h5 id="salaryOpeningTitle" class="modal-title">Set Salary Opening Balance</h5><p class="mb-0 mt-1 text-body-secondary small">Use the day before your ledger start date. Due (+) is owed by staff; Excess (−) is staff credit.</p></div><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button></div>
    <form id="salaryOpeningForm" novalidate><div class="modal-body">
      <div class="row row-cols-1 row-cols-md-2 g-3">
        <div class="col"><div class="field"><label class="form-label" for="salaryOpeningDate">Opening Date *</label><input class="form-control" id="salaryOpeningDate" name="date" type="date" required></div></div>
        <div class="col"><div class="field"><label class="form-label" for="salaryOpeningEmployee">Staff Name *</label><select class="form-select" id="salaryOpeningEmployee" name="employee_ref" required><option value="">Select Staff</option></select></div></div>
        <div class="col"><div class="field"><label class="form-label" for="salaryOpeningAmount">Opening Balance (₹) *</label><input class="form-control" id="salaryOpeningAmount" name="amount" type="text" inputmode="decimal" data-validation="number" min="0.01" step="0.01" required></div></div>
        <div class="col"><div class="field"><label class="form-label" for="salaryOpeningSide">Opening Type *</label><select class="form-select" id="salaryOpeningSide" name="opening_side" required><option value="1">Due (+)</option><option value="2">Excess (−)</option></select></div></div>
      </div><p class="muted mt-3 mb-0" id="salaryOpeningExistingNote">Changing an existing opening balance adjusts future running balances. The original transaction is retained with an audit trail.</p>
    </div><div class="modal-footer"><button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button><button type="submit" class="btn btn-primary" id="salaryOpeningSave"><i data-lucide="save"></i> Save Opening Balance</button></div></form>
  </div></div>
</div>
<!-- Staff salary advance -->
<div class="modal fade" id="salaryAdvanceModal" tabindex="-1" aria-labelledby="salaryAdvanceTitle" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable modal-lg"><div class="modal-content">
    <div class="modal-header"><div><h5 id="salaryAdvanceTitle" class="modal-title">Salary Advance</h5><p class="mb-0 mt-1 text-body-secondary small">Record money given to an employee before salary settlement.</p></div><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button></div>
    <form id="salaryAdvanceForm" novalidate><div class="modal-body">
      <div class="row row-cols-1 row-cols-md-2 g-3">
        <div class="col"><div class="field"><label class="form-label" for="salaryAdvanceDate">Date *</label><input id="salaryAdvanceDate" name="date" class="form-control" type="date" required></div></div>
        <div class="col"><div class="field"><label class="form-label" for="salaryAdvanceEmployee">Staff Name *</label><select id="salaryAdvanceEmployee" name="employee_ref" class="form-select" required><option value="">Select Staff</option></select></div></div>
        <div class="col"><div class="field"><label class="form-label" for="salaryAdvanceMode">Payment Mode *</label><select id="salaryAdvanceMode" name="payment_mode" class="form-select" required><option value="Cash">Cash</option><option value="UPI">UPI</option><option value="Cheque">Cheque</option><option value="NEFT">NEFT</option><option value="RTGS">RTGS</option><option value="IMPS">IMPS</option><option value="Bank Transfer">Bank Transfer</option></select></div></div>
        <div class="col" data-salary-bank-field><div class="field"><label class="form-label" for="salaryAdvanceBank">Bank Name *</label><input id="salaryAdvanceBank" name="bank_name" class="form-control" maxlength="120" placeholder="Bank name"></div></div>
        <div class="col" data-salary-reference-field><div class="field"><label class="form-label" for="salaryAdvanceReference">Cheque / Transaction Reference *</label><input id="salaryAdvanceReference" name="payment_reference" class="form-control" maxlength="120"></div></div>
        <div class="col" data-salary-cheque-field><div class="field"><label class="form-label" for="salaryAdvanceChequeDate">Cheque Date *</label><input id="salaryAdvanceChequeDate" name="cheque_date" class="form-control" type="date"></div></div>
        <div class="col"><div class="field"><label class="form-label" for="salaryAdvanceAmount">Advance Amount (₹) *</label><input id="salaryAdvanceAmount" name="amount" class="form-control" type="text" inputmode="decimal" data-validation="number" min="0.01" step="0.01" required></div></div>
        <div class="col"><div class="field"><label class="form-label" for="salaryAdvanceNotes">Notes</label><input id="salaryAdvanceNotes" name="notes" class="form-control" maxlength="255" placeholder="Optional narration"></div></div>
      </div>
    </div><div class="modal-footer"><button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button><button id="salaryAdvanceSave" class="btn btn-primary" type="submit"><i data-lucide="save"></i> Save Advance</button></div></form>
  </div></div>
</div>
<!-- Staff returned an earlier salary advance -->
<div class="modal fade" id="salaryReturnModal" tabindex="-1" aria-labelledby="salaryReturnTitle" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable modal-lg"><div class="modal-content">
    <div class="modal-header"><div><h5 id="salaryReturnTitle" class="modal-title">Return Salary Advance</h5><p class="mb-0 mt-1 text-body-secondary small">Record money the employee returned to the business.</p></div><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button></div>
    <form id="salaryReturnForm" novalidate><div class="modal-body">
      <div class="row row-cols-1 row-cols-md-2 g-3">
        <div class="col"><div class="field"><label class="form-label" for="salaryReturnDate">Date *</label><input id="salaryReturnDate" name="date" class="form-control" type="date" required></div></div>
        <div class="col"><div class="field"><label class="form-label" for="salaryReturnEmployee">Staff Name *</label><select id="salaryReturnEmployee" name="employee_ref" class="form-select" required><option value="">Select Staff</option></select></div></div>
        <div class="col"><div class="field"><label class="form-label" for="salaryReturnMode">Payment Mode *</label><select id="salaryReturnMode" name="payment_mode" class="form-select" required><option value="Cash">Cash</option><option value="UPI">UPI</option><option value="Cheque">Cheque</option><option value="NEFT">NEFT</option><option value="RTGS">RTGS</option><option value="IMPS">IMPS</option><option value="Bank Transfer">Bank Transfer</option></select></div></div>
        <div class="col" data-salary-bank-field><div class="field"><label class="form-label" for="salaryReturnBank">Bank Name *</label><input id="salaryReturnBank" name="bank_name" class="form-control" maxlength="120"></div></div>
        <div class="col" data-salary-reference-field><div class="field"><label class="form-label" for="salaryReturnReference">Cheque / Transaction Reference *</label><input id="salaryReturnReference" name="payment_reference" class="form-control" maxlength="120"></div></div>
        <div class="col" data-salary-cheque-field><div class="field"><label class="form-label" for="salaryReturnChequeDate">Cheque Date *</label><input id="salaryReturnChequeDate" name="cheque_date" class="form-control" type="date"></div></div>
        <div class="col"><div class="field"><label class="form-label" for="salaryReturnAmount">Amount Returned (₹) *</label><input id="salaryReturnAmount" name="amount" class="form-control" type="text" inputmode="decimal" data-validation="number" min="0.01" step="0.01" required></div></div>
        <div class="col"><div class="field"><label class="form-label" for="salaryReturnNotes">Notes</label><input id="salaryReturnNotes" name="notes" class="form-control" maxlength="255"></div></div>
      </div>
    </div><div class="modal-footer"><button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button><button id="salaryReturnSave" class="btn btn-primary" type="submit"><i data-lucide="save"></i> Save Return</button></div></form>
  </div></div>
</div>
<!-- Salary adjustment against advance (NOT gross salary disbursement). -->
<div class="modal fade" id="salarySettlementModal" tabindex="-1" aria-labelledby="salarySettlementTitle" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable modal-lg"><div class="modal-content">
    <div class="modal-header"><div><h5 id="salarySettlementTitle" class="modal-title">Update Salary / Settle Advance</h5><p class="mb-0 mt-1 text-body-secondary small">Enter ONLY the amount recovered from an outstanding advance, not the full salary paid.</p></div><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button></div>
    <form id="salarySettlementForm" novalidate><div class="modal-body">
      <div class="row row-cols-1 row-cols-md-2 g-3">
        <div class="col"><div class="field"><label class="form-label" for="salarySettlementDate">Date *</label><input id="salarySettlementDate" name="date" class="form-control" type="date" required></div></div>
        <div class="col"><div class="field"><label class="form-label" for="salarySettlementEmployee">Staff Name *</label><select id="salarySettlementEmployee" name="employee_ref" class="form-select" required><option value="">Select Staff</option></select></div></div>
        <div class="col"><div class="field"><label class="form-label" for="salarySettlementAmount">Recovery / Waiver Amount (₹) *</label><input id="salarySettlementAmount" name="amount" class="form-control" type="text" inputmode="decimal" data-validation="number" min="0.01" step="0.01" required></div></div>
        <div class="col"><div class="field"><label class="form-label" for="salarySettlementType">Type *</label><select id="salarySettlementType" name="settlement_type" class="form-select"><option value="settled">Salary Settled (advance adjusted)</option><option value="waived">Waived Off (forgiven)</option></select></div></div>
        <div class="col"><div class="field"><label class="form-label" for="salarySettlementNotes">Notes *</label><textarea id="salarySettlementNotes" name="notes" class="form-control" rows="2" maxlength="255" required placeholder="E.g. Recovered from October 2026 net salary"></textarea></div></div>
      </div>
    </div><div class="modal-footer"><button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button><button id="salarySettlementSave" class="btn btn-primary" type="submit"><i data-lucide="save"></i> Save Settlement</button></div></form>
  </div></div>
</div>
