<?php
/** Fuel Station ERP | Change Gun Names modal partial.
 * Included from gun-change-names.php inside page-content.
 * No PHP declare or separate CSS/JS: reuses standard ERP/Bootstrap classes.
 */
?>
<div class="modal fade" id="gcnEditModal" tabindex="-1" aria-labelledby="gcnEditTitle" aria-hidden="true">
  <div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable">
    <form id="gcnForm" class="modal-content">
      <div class="modal-header">
        <h5 class="modal-title" id="gcnEditTitle"><i data-lucide="pencil-line"></i> Change Gun Names</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
      </div>
      <div class="modal-body">
          <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
              <colgroup>
                <col width="9%">
                <col width="49%">
                <col width="30%">
                <col width="12%">
              </colgroup>
              <thead class="table-light">
                <tr>
                  <th scope="col" class="text-center">SL No</th>
                  <th scope="col">Gun Name</th>
                  <th scope="col">Fuel Type</th>
                  <th scope="col" class="text-center">Actions</th>
                </tr>
              </thead>
              <tbody id="gcnRows"></tbody>
            </table>
          </div>
          <p class="small muted mt-3 mb-0">Deleting moves a gun to Inactive List. A gun with an active tank or shift assignment cannot be deactivated.</p>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
        <button type="submit" class="btn btn-success" id="gcnSave"><i data-lucide="save"></i> Save</button>
      </div>
    </form>
  </div>
</div>
<div class="modal fade" id="gcnConfirm" tabindex="-1" aria-labelledby="gcnConfirmTitle" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered">
    <div class="modal-content">
      <div class="modal-header">
        <h5 class="modal-title" id="gcnConfirmTitle">Deactivate Gun?</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
      </div>
      <div class="modal-body" id="gcnConfirmMessage"></div>
      <div class="modal-footer">
        <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
        <button type="button" class="btn btn-danger" id="gcnConfirmDo">Deactivate</button>
      </div>
    </div>
  </div>
</div>
