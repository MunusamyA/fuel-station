<?php /** Fuel Station ERP | Loan Payment History reversal confirmation. */ ?>
<div class="modal fade" id="lphReverseModal" tabindex="-1" aria-labelledby="lphReverseTitle" aria-hidden="true">
  <div class="modal-dialog modal-md modal-dialog-centered modal-dialog-scrollable">
    <div class="modal-content">
      <div class="modal-header">
        <h5 class="modal-title" id="lphReverseTitle">Reverse Loan Payment</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
      </div>
      <form id="lphReverseForm">
        <input type="hidden" id="lphReverseId">
        <div class="modal-body">
          <div class="mb-3"><label for="lphReverseParty" class="form-label">Loan Party</label><input id="lphReverseParty" class="form-control" readonly></div>
          <div class="row g-3 mb-3">
            <div class="col-12 col-sm-6"><label class="form-label" for="lphReverseLoan">Loan No</label><input id="lphReverseLoan" class="form-control" readonly></div>
            <div class="col-12 col-sm-6"><label class="form-label" for="lphReverseAmount">Amount</label><input id="lphReverseAmount" class="form-control" readonly></div>
          </div>
          <div><label for="lphReverseReason" class="form-label">Reason *</label>
          <textarea id="lphReverseReason" class="form-control" maxlength="500" rows="3" required placeholder="Enter why this payment must be reversed"></textarea></div>
        </div>
        <div class="modal-footer">
          <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
          <button type="submit" id="lphConfirmReverse" class="btn btn-danger"><i data-lucide="rotate-ccw"></i> Reverse Payment</button>
        </div>
      </form>
    </div>
  </div>
</div>
