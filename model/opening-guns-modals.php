<?php /** Fuel Station ERP | Guns opening readings Bootstrap modals only. No independent CSS or scripts. */ ?>
<div class="modal fade" id="ogunWarningModal" tabindex="-1" aria-labelledby="ogunWarningTitle" aria-hidden="true" data-bs-backdrop="static" data-bs-keyboard="false">
 <div class="modal-dialog modal-dialog-centered modal-lg"><div class="modal-content">
  <div class="modal-header"><h5 class="modal-title" id="ogunWarningTitle"><i data-lucide="alert-triangle"></i> Opening Gun Readings</h5></div>
  <div class="modal-body text-center py-4">
   <p class="fs-5 fw-semibold">Enter the opening totaliser reading before the first duty shift.</p>
   <p>If the reading applies from <strong>1 January</strong>, select <strong>31 December</strong> as the baseline date.</p>
   <p class="small muted mb-0">These are cumulative meter readings, not litres sold. Existing shift readings are not deleted or altered.</p>
  </div>
  <div class="modal-footer justify-content-center"><button type="button" class="btn btn-primary" data-bs-dismiss="modal" id="ogunWarningOk">OK, I Understand</button></div>
 </div></div>
</div>

<div class="modal fade" id="ogunEditModal" tabindex="-1" aria-labelledby="ogunEditTitle" aria-hidden="true">
 <div class="modal-dialog modal-dialog-centered modal-lg modal-dialog-scrollable"><div class="modal-content">
  <div class="modal-header"><h5 class="modal-title" id="ogunEditTitle"><i data-lucide="fuel"></i> Change Opening Readings</h5><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button></div>
  <div class="modal-body">
   <form id="ogunForm">
    <div class="row g-2 align-items-end mb-3">
     <div class="col-sm-auto"><label class="form-label fw-semibold" for="ogunDate">Baseline Date <span class="text-danger">*</span></label><input class="form-control" id="ogunDate" type="date" required></div>
     <div class="col"><span class="small muted">Choose the day before these totaliser values become the next day's opening readings.</span></div>
    </div>
    <div class="d-flex flex-wrap gap-2 align-items-center justify-content-between mb-2">
     <div>
      <button type="button" class="btn btn-success" id="ogunImport"><i data-lucide="file-spreadsheet"></i> Import Opening Reading From Excel</button>

     </div>
     <label class="d-flex align-items-center gap-2"><input class="form-check-input m-0" type="checkbox" id="ogunDeleteAll"> Delete All Opening Readings</label>
    </div>
    <div id="ogunClearConfirmBox" class="alert alert-warning" hidden>
      <label class="form-label fw-semibold" for="ogunClearConfirm">To remove all saved initial gun baselines, type CLEAR below.</label>
      <input class="form-control" id="ogunClearConfirm" type="text" autocomplete="off" placeholder="Type CLEAR to confirm">
    </div>
    <div class="alert alert-danger" role="alert" id="ogunModalError" hidden></div>
    <div class="alert alert-info" role="status" id="ogunImportInfo" hidden></div>
    <div class="table-responsive border rounded"><table class="table table-hover align-middle mb-0">
      <thead class="table-light"><tr><th scope="col">SL No</th><th scope="col">Gun Name</th><th scope="col">Opening Reading</th></tr></thead>
      <tbody id="ogunEditRows"><tr><td colspan="3" class="text-center muted">Loading guns...</td></tr></tbody>
    </table></div>
    <p class="small muted mt-3 mb-0">Blank values are left unchanged. Enter 0 for a zero baseline. Delete All clears only these saved initial baselines; it never deletes duty/shift reading history.</p>
   </form>
  </div>
  <div class="modal-footer"><button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button><button type="submit" form="ogunForm" class="btn btn-success" id="ogunSave" disabled><i data-lucide="save"></i> Save</button></div>
 </div></div>
</div>

<!-- Four-step Excel guide. All controls use the existing ERP / Bootstrap classes. -->
<div class="modal fade" id="ogunImportGuideModal" tabindex="-1" aria-labelledby="ogunImportGuideTitle" aria-hidden="true" data-bs-backdrop="static">
 <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable"><div class="modal-content">
  <div class="modal-header">
   <h5 class="modal-title" id="ogunImportGuideTitle"><i data-lucide="file-spreadsheet"></i> Import Opening Reading From Excel</h5>
   <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
  </div>
  <div class="modal-body">
   <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3">
    <label class="form-label fw-semibold mb-0" for="ogunDownloadExcel">Step 1: Download the Excel sheet</label>
    <button type="button" class="btn btn-success" id="ogunDownloadExcel"><i data-lucide="download"></i> Download Excel</button>
   </div>
   <p class="fw-semibold mb-3">Step 2: Enter all guns' opening readings in the downloaded Excel sheet.</p>
   <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3">
    <span class="fw-semibold">Step 3: Import the completed Excel sheet</span>
    <button type="button" class="btn btn-primary" id="ogunChooseImport"><i data-lucide="upload"></i> Import Excel</button>
    <input type="file" id="ogunFile" accept=".xlsx,.csv,text/csv,application/vnd.openxmlformats-officedocument.spreadsheetml.sheet" hidden>
   </div>
   <div id="ogunGuideError" class="alert alert-danger" role="alert" hidden></div>
   <div id="ogunGuideInfo" class="alert alert-info" role="status" hidden></div>
   <p class="small muted mb-0">Import fills the opening-reading form for review. No readings are posted until Save. The baseline date is the date already selected in Change Opening Readings.</p>
  </div>
  <div class="modal-footer justify-content-between flex-wrap gap-2">
   <button type="button" class="btn btn-outline-secondary" id="ogunGuideBack" data-bs-dismiss="modal"><i data-lucide="arrow-left"></i> Back</button>
   <div class="d-flex align-items-center gap-2">
    <span class="fw-semibold">Step 4: Save the imported readings</span>
    <button type="button" class="btn btn-success" id="ogunGuideSave" disabled><i data-lucide="save"></i> Save</button>
   </div>
  </div>
 </div></div>
</div>
