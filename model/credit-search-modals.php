<?php /** Credit Search - existing Bootstrap modal pattern; no page-specific CSS. */ ?>
<div class="modal fade" id="crsSlipModal" tabindex="-1" aria-hidden="true">
 <div class="modal-dialog modal-dialog-centered modal-lg modal-dialog-scrollable">
  <div class="modal-content">
   <div class="modal-header"><h5 class="modal-title">Credit Slip Details</h5><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button></div>
   <div class="modal-body"><div class="row row-cols-1 row-cols-md-2 g-3" id="crsSlipDetails"></div></div>
   <div class="modal-footer"><a id="crsCustomerOpen" class="btn btn-outline-primary" href="credit-customers.php"><i data-lucide="user-round"></i> Customer Details</a><a id="crsBillOpen" class="btn btn-primary" href="credit-invoices.php" hidden><i data-lucide="file-text"></i> View Bill</a><button class="btn btn-secondary" type="button" data-bs-dismiss="modal">Close</button></div>
  </div>
 </div>
</div>
