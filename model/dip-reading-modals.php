<?php /** Fuel Station ERP | Dip Reading modals, loaded by dip-reading.php */ ?>
<div class="modal fade" id="dipReadingModal" tabindex="-1" aria-labelledby="dipReadingModalTitle" aria-hidden="true">
  <div class="modal-dialog modal-xxl modal-dialog-scrollable"><form class="modal-content" id="dipReadingForm">
    <div class="modal-header"><h2 class="modal-title fs-5" id="dipReadingModalTitle"><i data-lucide="ruler"></i> Enter Opening / Closing Dip Reading</h2><button class="btn-close" type="button" data-bs-dismiss="modal" aria-label="Close"></button></div>
    <div class="modal-body">
      <p class="small text-secondary mb-3">Litres (L). Opening defaults to the previous day's measured closing when available. Purchases, finalized meter readings and testing are loaded automatically. <strong>Enter actual measured closing dip litres manually</strong>; calculated closing stock is only an estimate. Blank inputs do not change saved readings.</p>
      <div class="table-scroll"><table class="table app-table align-middle" id="dipEntryTable"><thead><tr><th>SL No</th><th>Tank Name</th><th>Capacity (L)</th><th>Fuel</th><th>Opening (L)</th><th>Purchases (L)</th><th>Meter / Testing (L)</th><th>Calculated Closing (L)</th><th>Measured Closing (L)</th><th>Dip Sales (L)</th><th>Variation (L)</th></tr></thead><tbody id="dipEntryRows"></tbody></table></div>
      <div id="dipEntryTotals" class="small mt-3" aria-live="polite"></div>
      <div class="row g-3 mt-2 align-items-end"><div class="col-md-6"><label class="form-label fw-semibold" for="dipReadingStaff">Staff Name *</label><select required class="form-select" id="dipReadingStaff"><option value="">Select Staff</option></select></div>
      <div class="col-md-6"><button type="submit" class="btn btn-success" id="dipSaveReadings"><i data-lucide="save"></i> Save Dip Reading</button></div></div>
    </div><div class="modal-footer"><button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Close</button></div>
  </form></div>
</div>
<div class="modal fade" id="dipAdjustmentModal" tabindex="-1" aria-labelledby="dipAdjustmentTitle" aria-hidden="true"><div class="modal-dialog modal-lg"><form id="dipAdjustmentForm" class="modal-content">
    <div class="modal-header"><h2 class="modal-title fs-5" id="dipAdjustmentTitle">Tank Stock Adjustment</h2><button class="btn-close" type="button" data-bs-dismiss="modal" aria-label="Close"></button></div>
    <div class="modal-body"><p class="small text-secondary" id="dipAdjustmentHint"></p><div class="row g-3">
      <div class="col-md-6"><label class="form-label fw-semibold" for="dipAdjTank">Tank *</label><select class="form-select" id="dipAdjTank" required></select></div>
      <div class="col-md-6"><label class="form-label fw-semibold" for="dipAdjStaff">Staff *</label><select class="form-select" id="dipAdjStaff" required></select></div>
      <div class="col-md-6"><label class="form-label fw-semibold" for="dipAdjQty">Quantity (L) *</label><input type="text" inputmode="decimal" data-validation="number" class="form-control" id="dipAdjQty" min="0.001" step="0.001" required></div>
      <div class="col-md-6"><label class="form-label fw-semibold" for="dipAdjReason">Reason / Note *</label><input type="text" class="form-control" id="dipAdjReason" maxlength="250" required placeholder="Why is stock changing?"></div>
      <div id="dipAdjustmentPreview" class="alert alert-light border small mt-3 mb-0" aria-live="polite">Select a tank to preview the calculated stock after adjustment.</div>
    </div></div><div class="modal-footer"><button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button><button class="btn btn-success" type="submit" id="dipAdjSave"><i data-lucide="check"></i> Save Adjustment</button></div>
  </form></div></div>
<!-- Return Testing Litres To Tank — separate from the Reduce Stock modal. -->
<div class="modal fade" id="dipReturnTestingModal" tabindex="-1" aria-labelledby="dipReturnTitle" aria-hidden="true">
  <div class="modal-dialog modal-lg modal-dialog-scrollable">
    <form class="modal-content" id="dipReturnForm" autocomplete="off">
      <div class="modal-header">
        <h2 class="modal-title fs-5" id="dipReturnTitle">Return Testing Litres To Tank</h2>
        <button class="btn-close" type="button" data-bs-dismiss="modal" aria-label="Close"></button>
      </div>
      <div class="modal-body">
        <div class="table-scroll">
          <table class="table app-table align-middle mb-0" aria-label="Tank-wise testing litres return">
            <thead><tr>
              <th scope="col" style="width:65px">SL No</th>
              <th scope="col">Tank Name</th>
              <th scope="col">Fuel Type</th>
              <th scope="col" class="text-end">Total Testing</th>
              <th scope="col" style="min-width:150px">Testing Return Litres</th>
            </tr></thead>
            <tbody id="dipReturnRows"></tbody>
          </table>
        </div>
        <div class="row g-2 mt-3 align-items-end">
          <div class="col-sm-6">
            <label for="dipReturnStaff" class="form-label fw-semibold text-body">Staff Name <span class="text-danger">*</span></label>
            <select id="dipReturnStaff" class="form-select" required><option value="">Select Staff</option></select>
          </div>
          <div class="col-sm-6"><div class="small text-secondary">All quantities are in litres. Return quantity cannot exceed unreturned testing fuel.</div></div>
        </div>
        <div id="dipReturnTotals" class="alert alert-light border small mt-3 mb-0" aria-live="polite"></div>
        <div id="dipReturnError" class="alert alert-danger small mt-3 mb-0" role="alert" hidden></div>
      </div>
      <div class="modal-footer justify-content-center">
        <button type="submit" class="btn btn-success px-5" id="dipReturnSave"><i data-lucide="save"></i> Save</button>
        <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Close</button>
      </div>
    </form>
  </div>
</div>
<div class="modal fade" id="dipVariationModal" tabindex="-1" aria-labelledby="dipVariationTitle" aria-hidden="true"><div class="modal-dialog modal-lg modal-dialog-scrollable"><div class="modal-content">
    <div class="modal-header"><h2 class="modal-title fs-5" id="dipVariationTitle">Tank Variation</h2><button class="btn-close" type="button" data-bs-dismiss="modal" aria-label="Close"></button></div>
    <div class="modal-body"><div id="dipVariationBody"></div></div><div class="modal-footer"><button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Close</button></div>
  </div></div></div>
<div class="modal fade" id="dipStockBookModal" tabindex="-1" aria-labelledby="dipStockBookTitle" aria-hidden="true"><div class="modal-dialog modal-xxl modal-dialog-scrollable"><div class="modal-content">
  <div class="modal-header"><h2 class="modal-title fs-5" id="dipStockBookTitle"><i data-lucide="book-open"></i> Stock Book — Editable Worksheet</h2><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button></div>
  <div class="modal-body" id="dipStockBookBody"></div>
  <div class="modal-footer d-flex flex-wrap gap-2"><div class="d-flex align-items-center gap-2 me-auto" id="dipStockBookStaffWrap"><label class="form-label mb-0 fw-semibold text-nowrap" for="dipStockBookStaff">Staff *</label><select class="form-select" id="dipStockBookStaff" style="min-width:160px"><option value="">Select Staff</option></select><button type="button" class="btn btn-success text-nowrap" id="dipStockBookSave"><i data-lucide="save"></i> Save Dip Readings</button></div><button type="button" class="btn btn-outline-secondary" id="dipStockBookReset"><i data-lucide="rotate-ccw"></i> Reset Preview</button><button type="button" class="btn btn-outline-success" id="dipStockBookCsv"><i data-lucide="file-spreadsheet"></i> Download CSV</button><button type="button" class="btn btn-primary" id="dipStockBookPrint"><i data-lucide="printer"></i> Print / PDF</button><button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Close</button></div>
</div></div></div>

<div class="modal fade" id="dipSummaryModal" tabindex="-1" aria-labelledby="dipSummaryTitle" aria-hidden="true">
  <div class="modal-dialog modal-xxl modal-dialog-scrollable"><div class="modal-content">
    <div class="modal-header">
      <h2 class="modal-title fs-5 d-flex align-items-center gap-2" id="dipSummaryTitle">
        <img src="assets/img/common/ledger.webp" width="36" height="36" style="width:36px;height:36px;object-fit:contain;flex-shrink:0" alt="" aria-hidden="true">
        Dip Summary Report
      </h2>
      <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
    </div>
    <div class="modal-body" id="dipSummaryBody">
      <form id="dipHistoryFilterForm" class="mb-3" autocomplete="off">
        <div class="row row-cols-1 row-cols-md-2 row-cols-xl-5 g-3 align-items-end">
          <div class="col">
            <label class="form-label fw-bold text-body" for="dipHistoryFrom">Start Date <span class="text-danger">*</span></label>
            <div class="d-flex gap-2 align-items-center">
              <img src="assets/img/common/calendar.webp" width="31" height="31" style="width:31px;height:31px;object-fit:contain;flex-shrink:0" alt="" aria-hidden="true">
              <input type="date" id="dipHistoryFrom" class="form-control flex-grow-1" style="min-width:0" required>
            </div>
          </div>
          <div class="col">
            <label class="form-label fw-bold text-body" for="dipHistoryTo">End Date <span class="text-danger">*</span></label>
            <div class="d-flex gap-2 align-items-center">
              <img src="assets/img/common/calendar.webp" width="31" height="31" style="width:31px;height:31px;object-fit:contain;flex-shrink:0" alt="" aria-hidden="true">
              <input type="date" id="dipHistoryTo" class="form-control flex-grow-1" style="min-width:0" required>
            </div>
          </div>
          <div class="col">
            <label class="form-label fw-bold text-body" for="dipHistoryFuel">Fuel Type <span class="text-danger">*</span></label>
            <div class="d-flex gap-2 align-items-center">
              <img src="assets/img/common/fuel-pump.webp" width="31" height="31" style="width:31px;height:31px;object-fit:contain;flex-shrink:0" alt="" aria-hidden="true">
              <select id="dipHistoryFuel" class="form-select flex-grow-1" style="min-width:0"><option value="0">All Fuel Types</option></select>
            </div>
          </div>
          <div class="col">
            <label class="form-label fw-bold text-body" for="dipHistoryTank">Tank Name <span class="text-danger">*</span></label>
            <div class="d-flex gap-2 align-items-center">
              <img src="assets/img/common/fuel-pump.webp" width="31" height="31" style="width:31px;height:31px;object-fit:contain;flex-shrink:0" alt="" aria-hidden="true">
              <select id="dipHistoryTank" class="form-select flex-grow-1" style="min-width:0"><option value="0">All Tanks</option></select>
            </div>
          </div>
          <div class="col"><button id="dipHistoryRun" class="btn btn-success w-100" type="submit"><i data-lucide="search"></i> Show Report</button></div>
        </div>
      </form>
      <div class="alert alert-danger small" id="dipHistoryError" role="alert" hidden></div>
      <div class="alert alert-warning small" id="dipHistoryWarnings" role="status" hidden></div>
      <div class="card table-card">
        <div class="card-header d-flex justify-content-between align-items-center gap-2 flex-wrap">
          <strong>Dip Summary (Litres)</strong><small class="text-secondary" id="dipHistoryState"></small>
        </div>
        <div class="table-scroll">
          <table id="dipHistoryTable" class="display data-table" style="width:100%" data-no-responsive="1">
            <thead><tr>
              <th>SL No</th><th>Date</th><th>Staff</th><th>Tank Name</th><th>Opening Litres</th><th>Purchase</th><th>Closing Litres</th><th>Dip Sales</th><th>Gun Sales</th><th>Testing Litres</th><th>Variation Litres</th><th>Carry Forward</th>
            </tr></thead><tbody></tbody>
          </table>
        </div>
      </div>
      <p class="small text-secondary mt-2 mb-0">Recorded values only. A dash (—) means that the necessary dip or finalized gun data is missing. Use Stock Book to preview editable worksheet values.</p>
    </div>
    <div class="modal-footer">
      <button type="button" class="btn btn-outline-success" id="dipSummaryCsv"><i data-lucide="download"></i> Download CSV</button>
      <button type="button" class="btn btn-primary" id="dipSummaryPrint"><i data-lucide="printer"></i> Print / PDF</button>
      <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Close</button>
    </div>
  </div></div>
</div>
