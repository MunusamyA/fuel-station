<?php /** Shared Bootstrap modal templates; uses existing ERP CSS and global toaster only. */ ?>
<div class="modal fade" id="codOpeningModal" tabindex="-1" aria-labelledby="codOpeningTitle" aria-hidden="true">
 <div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable"><div class="modal-content">
  <div class="modal-header"><h5 id="codOpeningTitle" class="modal-title"><i data-lucide="fuel"></i> Change Opening Readings</h5>
   <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button></div>
  <div class="modal-body">
   <div class="d-flex justify-content-between align-items-center flex-wrap gap-3 mb-3">
    <div><label class="form-label fw-semibold" for="codBaselineDate">Baseline Date <span class="text-danger">*</span></label>
     <input type="date" class="form-control" id="codBaselineDate" required></div>
    <div class="d-flex flex-wrap align-items-center gap-3">
     <button id="codImportOpen" type="button" class="btn btn-success"><i data-lucide="file-spreadsheet"></i> Import Opening Reading From Excel</button>
     <label class="d-flex gap-2 align-items-center"><input id="codDeleteAll" class="form-check-input m-0" type="checkbox"> Delete All Initial Readings</label>
    </div>
   </div>
   <div class="alert alert-warning" id="codClearPanel" hidden><label for="codClearText" class="form-label">Type <strong>DELETE OPENING READINGS</strong> to confirm the removal of initial baselines.</label>
    <input id="codClearText" class="form-control" autocomplete="off"></div>
   <div id="codOpeningError" class="alert alert-danger" hidden role="alert"></div>
   <div class="table-responsive"><table class="table table-hover align-middle">
    <thead class="table-light"><tr><th>SL No</th><th>Gun Name</th><th>Opening Reading</th><th>Select Tank</th></tr></thead>
    <tbody id="codOpeningRows"></tbody>
   </table></div>
   <p class="small muted">These are the initial gun baselines (not the handover readings). Existing duties and meter-reading history are protected. Tank mappings update the existing time-effective master.</p>
  </div>
  <div class="modal-footer"><button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
   <button type="button" id="codOpeningSave" class="btn btn-success"><i data-lucide="save"></i> Save</button></div>
 </div></div>
</div>

<div class="modal fade" id="codExcelModal" tabindex="-1" aria-labelledby="codExcelTitle" aria-hidden="true">
 <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable"><div class="modal-content">
  <div class="modal-header"><h5 class="modal-title" id="codExcelTitle">Import Opening Reading From Excel</h5>
   <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button></div>
  <div class="modal-body">
   <div class="d-flex flex-wrap gap-2 justify-content-between align-items-center mb-3">
    <span class="fw-semibold">Step 1: Download the Excel sheet</span><button type="button" id="codExcelDownload" class="btn btn-success"><i data-lucide="download"></i> Download Excel</button>
   </div><p class="fw-semibold">Step 2: Enter opening readings for all required guns in that sheet.</p>
   <div class="d-flex flex-wrap gap-2 justify-content-between align-items-center mb-3"><span class="fw-semibold">Step 3: Import the completed sheet</span>
    <button type="button" id="codExcelChoose" class="btn btn-primary"><i data-lucide="upload"></i> Import Excel</button>
    <input type="file" id="codExcelFile" accept=".xlsx,.csv" hidden>
   </div>
   <div id="codExcelInfo" class="alert alert-info" hidden role="status"></div>
   <div id="codExcelError" class="alert alert-danger" hidden role="alert"></div>
   <p class="small muted">Import previews values; saving is a separate confirmed action. The same Guns Opening Readings parser is reused.</p>
  </div>
  <div class="modal-footer"><button type="button" id="codExcelBack" class="btn btn-outline-secondary">Back</button>
   <span class="fw-semibold">Step 4: </span><button type="button" id="codExcelSave" class="btn btn-success" disabled><i data-lucide="save"></i> Save</button></div>
 </div></div>
</div>

<div class="modal fade" id="codHistoryModal" tabindex="-1" aria-labelledby="codHistoryTitle" aria-hidden="true">
 <div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable"><div class="modal-content">
  <div class="modal-header"><h5 class="modal-title" id="codHistoryTitle"><i data-lucide="history"></i> Duty History</h5>
   <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button></div>
  <div class="modal-body">
   <div class="d-flex flex-wrap gap-2 align-items-end mb-3">
    <div><label for="codHistoryDate" class="form-label">Business Date</label><input type="date" class="form-control" id="codHistoryDate"></div>
    <button class="btn btn-outline-primary" type="button" id="codHistoryRefresh"><i data-lucide="search"></i> Show History</button>
   </div>
   <div class="alert alert-warning" id="codHistoryError" hidden></div>
   <div class="table-responsive"><table class="table table-hover align-middle"><thead class="table-light"><tr>
    <th>Cashier</th><th>Shift</th><th>Gun / Fuel</th><th>Opening</th><th>Closing</th><th>Assigned</th><th>Ended</th></tr></thead>
    <tbody id="codHistoryRows"></tbody></table></div>
  </div><div class="modal-footer"><button class="btn btn-outline-secondary" data-bs-dismiss="modal" type="button">Close</button></div>
 </div></div>
</div>
