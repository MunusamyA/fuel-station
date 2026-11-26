<?php /** Loyalty Draw confirmation modal; existing Bootstrap UI, no extra JS or CSS. */ ?>
<div class="modal fade" id="ldConfirmModal" tabindex="-1" aria-hidden="true">
 <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable">
  <div class="modal-content">
   <div class="modal-header"><h2 class="modal-title fs-5">Confirm Lucky Draw</h2><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button></div>
   <div class="modal-body"><p id="ldConfirmSummary" class="mb-0"></p></div>
   <div class="modal-footer"><button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button><button type="button" class="btn btn-success" id="ldConfirmDraw"><i data-lucide="dice-5"></i> Confirm Draw</button></div>
  </div>
 </div>
</div>
