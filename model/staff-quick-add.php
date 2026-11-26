<?php
/** Staff quick-add: markup only. Behavior lives in employee-list.php. */
declare(strict_types=1);
?>
<div class="modal fade" id="staffQuickAddModal" tabindex="-1"
     aria-labelledby="quickAddTitle" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable modal-lg">
        <div class="modal-content">
            <div class="modal-header">
                <div>
                    <h5 class="modal-title" id="quickAddTitle">Quick Add Staff Names</h5>
                    <p class="mb-0 mt-1 text-body-secondary small">Add multiple staff names in one step.</p>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <form id="quickAddForm" novalidate>
                <div class="modal-body">
                    <div class="row row-cols-1 row-cols-md-1 g-3 mb-3">
                        <div class="col">
                            <div class="field">
                                <label class="form-label" for="quickStaffType">Designation <span class="text-danger">*</span></label>
                                <select class="form-select" name="staff_type" id="quickStaffType" required>
                                    <option value="1">Manager</option>
                                    <option value="2">Supervisor</option>
                                    <option value="3">Cashier</option>
                                    <option value="4">Attender</option>
                                    <option value="5">Other Staff</option>
                                    <option value="6">Auditor</option>
                                </select>
                            </div>
                        </div>

                    </div>
                    <label class="form-label">Employee names (leave unused rows empty)</label>
                    <div id="quickNameRows" class="d-grid gap-2"></div>
                    <button type="button" class="btn btn-outline-secondary btn-sm mt-2" id="quickAddRow">
                        <i data-lucide="plus"></i> Add Row
                    </button>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-primary" id="quickSaveButton">
                        <i data-lucide="save"></i> Save Staff
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>
