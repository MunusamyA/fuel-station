<?php /** EDC Machine Accounts Ledger — shared Bootstrap modal shell. */ ?>
<div class="modal fade" id="elModal" tabindex="-1" aria-labelledby="elModalTitle" aria-hidden="true">
 <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable"><div class="modal-content">
  <div class="modal-header"><h2 class="modal-title ui-visual-heading" id="elModalTitle"><img src="assets/img/common/ledger.webp" alt="" aria-hidden="true"><span id="elModalText"></span></h2><button class="btn-close" type="button" data-bs-dismiss="modal" aria-label="Close"></button></div>
  <div class="modal-body"><div class="alert alert-danger" id="elModalError" role="alert" hidden></div><div id="elModalBody"></div></div>
  <div class="modal-footer"><button class="btn btn-secondary" type="button" data-bs-dismiss="modal">Close</button></div>
 </div></div>
</div>
