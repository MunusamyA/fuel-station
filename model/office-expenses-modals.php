<?php /** Settings / Office Expenses modals. Templates only; no extra CSS or strict-types declaration. */ ?>
<div class="modal fade" id="boeEditModal" tabindex="-1" aria-labelledby="boeEditTitle" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered">
    <div class="modal-content">
      <form id="boeEditForm">
        <div class="modal-header">
          <h5 class="modal-title" id="boeEditTitle"><i data-lucide="square-pen"></i> Edit Office Expense</h5>
          <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
        </div>
        <div class="modal-body">
          <div id="boeEditError" class="alert alert-danger" role="alert" hidden></div>
          <label for="boeEditName" class="form-label fw-semibold">Expense Type Name <span class="text-danger">*</span></label>
          <input id="boeEditName" class="form-control" type="text" maxlength="120" required autocomplete="off">
        </div>
        <div class="modal-footer">
          <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
          <button type="submit" id="boeEditSave" class="btn btn-primary"><i data-lucide="save"></i> Save Changes</button>
        </div>
      </form>
    </div>
  </div>
</div>
<div class="modal fade" id="boeDeleteModal" tabindex="-1" aria-labelledby="boeDeleteTitle" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered">
    <div class="modal-content">
      <div class="modal-header">
        <h5 class="modal-title" id="boeDeleteTitle"><i data-lucide="trash-2"></i> Delete Office Expense</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
      </div>
      <div class="modal-body">
        <div id="boeDeleteError" class="alert alert-danger" role="alert" hidden></div>
        <p id="boeDeleteMessage" class="mb-2"></p>
        <p class="small muted mb-0">This removes only the expense type from Settings. Existing expense transactions and financial reports are not deleted.</p>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
        <button type="button" id="boeDeleteConfirm" class="btn btn-danger"><i data-lucide="trash-2"></i> Delete</button>
      </div>
    </div>
  </div>
</div>
  