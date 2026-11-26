<?php /** DSR Cashier Collection Summary — shared read-only detail modal. */ ?>
<!-- Cashier Collection Summary read-only drill-down modal -->
<div class="modal fade dsr-collection-modal" id="dsrCollectionModal" tabindex="-1" aria-labelledby="dsrCollectionHeading" aria-hidden="true">
  <div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable"><div class="modal-content">
    <div class="modal-header">
      <h2 class="modal-title" id="dsrCollectionHeading"><img id="dsrCollectionIcon" class="dsr-modal-image" src="<?= web_h(dsr_ui_icon('payment')) ?>" alt="" aria-hidden="true"><span id="dsrCollectionTitle"></span><a id="dsrCollectionReport" class="dsr-collection-arrow" href="#" target="_self" title="Open full report" aria-label="Open full report"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m9 6 6 6-6 6"/></svg></a></h2>
      <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
    </div>
    <div class="modal-body"><p class="dsr-collection-date" id="dsrCollectionDate"></p><div id="dsrCollectionDetails"></div></div>
  </div></div>
</div>

<!-- Credit Sale read-only report: same theme and reusable modal folder. -->
<div class="modal fade dsr-collection-modal" id="dsrCreditModal" tabindex="-1" aria-labelledby="dsrCreditModalTitle" aria-hidden="true">
  <div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable"><div class="modal-content">
    <div class="modal-header">
      <h2 class="modal-title"><img class="dsr-modal-image" src="<?= web_h(dsr_ui_icon('slip')) ?>" alt="" aria-hidden="true"><span id="dsrCreditModalTitle">Credit Sale</span><a id="dsrCreditModalReport" class="dsr-collection-arrow" href="credit-slips.php?view=list" target="_self" title="Open Credit Slips report" aria-label="Open Credit Slips report"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4 12h15m-6-6 6 6-6 6"/></svg></a></h2>
      <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
    </div>
    <div class="modal-body">
      <p id="dsrCreditModalDate" class="dsr-collection-date"></p>
      <div id="dsrCreditRange" class="dsr-credit-modal-tools" hidden>
        <label>From <input type="date" class="form-control form-control-sm" id="dsrCreditFrom" min="2000-01-01"></label>
        <label>To <input type="date" class="form-control form-control-sm" id="dsrCreditTo" min="2000-01-01"></label>
        <button type="button" class="btn btn-primary btn-sm align-self-end" id="dsrCreditRangeShow">Show</button>
      </div>
      <div class="dsr-credit-modal-tools">
        <button type="button" id="dsrCreditBack" class="btn btn-outline-secondary btn-sm" hidden>Back to cumulative</button>
        <span class="ms-auto"></span>
        <button type="button" id="dsrCreditModalCustomerExport" class="btn btn-outline-primary btn-sm dsr-credit-tool">Customer Report (CSV)</button>
        <button type="button" id="dsrCreditModalDetailExport" class="btn btn-outline-primary btn-sm dsr-credit-tool">Detailed Report (CSV)</button>
      </div>
      <div id="dsrCreditModalBody" aria-live="polite"></div>
    </div>
  </div></div>
</div>
