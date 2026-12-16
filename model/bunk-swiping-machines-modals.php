<!-- Fuel Station ERP | Bunk Swiping Machines modals: HTML partial only, no PHP declarations. -->
<!-- Configured bank/provider names only. Real bank accounts have their own master. -->
<div class="modal fade" id="bsmBankModal" tabindex="-1" aria-labelledby="bsmBankTitle" aria-hidden="true">
 <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable"><form id="bsmBankForm" class="modal-content">
  <div class="modal-header"><h5 class="modal-title" id="bsmBankTitle"><i data-lucide="landmark"></i> Select Bank / Company Providers</h5><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button></div>
  <div class="modal-body">
    <p class="small muted">Choose providers used at this bunk. This list is not a bank account or a financial ledger entry.</p>
    <div class="d-flex gap-2 mb-2"><input type="search" class="form-control" id="bsmBankSearch" placeholder="Search bank or company..."><span class="badge bg-secondary align-self-center" id="bsmBankSelectedCount">0 selected</span></div>
    <div class="table-responsive border rounded"><table class="table table-hover align-middle mb-0"><thead class="table-light"><tr><th style="width:65px">Select</th><th>Bank / Company Provider</th></tr></thead><tbody id="bsmBankRows"></tbody></table></div>
    <div class="d-flex align-items-center justify-content-between gap-2 flex-wrap mt-2"><span class="muted small" id="bsmBankPageLabel"></span><div class="btn-group btn-group-sm"><button type="button" class="btn btn-outline-secondary" id="bsmBankPrev">Previous</button><button type="button" class="btn btn-outline-secondary" id="bsmBankNext">Next</button></div></div>
    <!-- Common custom-name action; visible only on the LAST catalog page. -->
    <div id="bsmBankCustomBox" class="border rounded p-3 mt-3" hidden>
      <label for="bsmBankCustom" class="form-label fw-semibold">Add another bank / company name</label>
      <div class="d-flex gap-2 flex-wrap">
        <input class="form-control flex-grow-1" id="bsmBankCustom" type="text" maxlength="120" placeholder="Enter bank / company name">
        <button type="button" class="btn btn-outline-primary" id="bsmBankCustomAdd"><i data-lucide="plus"></i> Add Name</button>
      </div>
      <div class="small muted mt-2">Add your name to the selected list, then click Save below.</div>
    </div>
  </div><div class="modal-footer"><button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button><button type="submit" class="btn btn-success" id="bsmBankSave"><i data-lucide="check"></i> Save</button></div></form>
 </div>
</div>

<!-- Step 1: choose provider; Step 2: enter mandatory real Terminal IDs. -->
<div class="modal fade" id="bsmAddModal" tabindex="-1" aria-labelledby="bsmAddTitle" aria-hidden="true">
 <div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable"><form id="bsmAddForm" class="modal-content">
  <div class="modal-header"><h5 class="modal-title" id="bsmAddTitle"><i data-lucide="credit-card"></i> Add EDC / Swiping Machines</h5><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button></div>
  <div class="modal-body">
    <div id="bsmAddChoose">
     <p class="small muted">Select the banks or EDC providers you have. Use Next to enter the actual Terminal ID for each machine.</p>
     <div class="d-flex gap-2 mb-2"><input type="search" class="form-control" id="bsmEdcSearch" placeholder="Search machines, banks or providers..."><span class="badge bg-secondary align-self-center" id="bsmEdcSelectedCount">0 selected</span></div>
     <div class="table-responsive border rounded"><table class="table table-hover align-middle mb-0"><thead class="table-light"><tr><th style="width:65px">Select</th><th>EDC Provider</th></tr></thead><tbody id="bsmEdcRows"></tbody></table></div>
     <div class="d-flex align-items-center justify-content-between flex-wrap gap-2 mt-2"><span class="muted small" id="bsmEdcPageLabel"></span><div class="btn-group btn-group-sm"><button type="button" class="btn btn-outline-secondary" id="bsmEdcPrev">Previous</button><button type="button" class="btn btn-outline-secondary" id="bsmEdcNext">Next</button></div></div>
     <!-- Same last-page custom-name control as the bank/provider modal. -->
     <div id="bsmEdcCustomBox" class="border rounded p-3 mt-3" hidden>
       <label class="form-label fw-semibold" for="bsmEdcCustom">Add another bank / company name</label>
       <div class="d-flex gap-2 flex-wrap">
         <input class="form-control flex-grow-1" id="bsmEdcCustom" maxlength="120" placeholder="Enter bank / company / EDC provider name">
         <button type="button" class="btn btn-outline-primary" id="bsmEdcCustomAdd"><i data-lucide="plus"></i> Add Name</button>
       </div>
       <div class="small muted mt-2">Click Add Name to select it, then Next to enter the machine details and Save.</div>
     </div>
    </div>
    <div id="bsmAddDetails" hidden>
     <div class="alert alert-info">A Terminal ID identifies an actual POS/EDC device. Enter the real ID supplied by its provider; the system will not invent one. You can edit other machine details later.</div>
     <div class="table-responsive border rounded" style="max-height:min(50vh,450px);overflow:auto"><table class="table table-hover align-middle mb-0" style="min-width:700px"><thead class="table-light"><tr><th>Provider</th><th>Card / Machine Name *</th><th>Actual Terminal ID *</th><th>Card Type</th><th>Settlement Bank (optional)</th></tr></thead><tbody id="bsmAddRows"></tbody></table></div>
    </div>
  </div><div class="modal-footer"><button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button><button type="button" class="btn btn-outline-secondary" id="bsmAddPrevious" hidden>Previous</button><button type="button" class="btn btn-primary" id="bsmAddNext">Next</button><button type="submit" class="btn btn-success" id="bsmAddSave" hidden><i data-lucide="save"></i> Save Machines</button></div></form>
 </div>
</div>

<!-- Edit one actual machine. -->
<div class="modal fade" id="bsmEditModal" tabindex="-1" aria-labelledby="bsmEditTitle" aria-hidden="true">
 <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable"><form id="bsmEditForm" class="modal-content">
   <div class="modal-header"><h5 class="modal-title" id="bsmEditTitle"><i data-lucide="square-pen"></i> Edit EDC Machine</h5><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button></div>
   <div class="modal-body"><input type="hidden" id="bsmEditId">
    <div class="row g-3">
      <div class="col-md-6"><label class="form-label" for="bsmEditName">Card Name *</label><input class="form-control" id="bsmEditName" maxlength="120" required></div>
      <div class="col-md-6"><label class="form-label" for="bsmEditType">Card Type *</label><select class="form-select" id="bsmEditType"><option value="Bank">Bank</option><option value="Company">Company</option></select></div>
      <div class="col-md-6"><label class="form-label" for="bsmEditProvider">Machine Provider *</label><input class="form-control" id="bsmEditProvider" maxlength="120" required></div>
      <div class="col-md-6"><label class="form-label" for="bsmEditTerminal">Actual Terminal ID *</label><input class="form-control" id="bsmEditTerminal" maxlength="80" required></div>
      <div class="col-md-6"><label class="form-label" for="bsmEditMerchant">Merchant ID</label><input class="form-control" id="bsmEditMerchant" maxlength="100"></div>
      <div class="col-md-6"><label class="form-label" for="bsmEditAccount">Settlement Bank Account</label><select class="form-select" id="bsmEditAccount"></select></div>
      <div class="col-md-6"><label class="form-label" for="bsmEditMdr">MDR (%)</label><input class="form-control" type="text" inputmode="decimal" data-validation="number" min="0" max="100" step="0.01" id="bsmEditMdr" value="" placeholder="0"></div>
      <div class="col-md-6"><label class="form-label" for="bsmEditDays">Settlement Days</label><input class="form-control" type="text" inputmode="numeric" data-validation="number" min="0" max="365" step="1" id="bsmEditDays" value="1"></div>
    </div>
    <p class="small muted mt-3 mb-0">Machine settings only. Saving this form does not create a payment or change a bank balance.</p>
   </div><div class="modal-footer"><button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button><button type="submit" class="btn btn-success" id="bsmEditSave"><i data-lucide="save"></i> Save</button></div></form>
 </div>
</div>

<div class="modal fade" id="bsmInactiveModal" tabindex="-1" aria-labelledby="bsmInactiveTitle" aria-hidden="true">
 <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable"><div class="modal-content">
  <div class="modal-header"><h5 class="modal-title" id="bsmInactiveTitle"><i data-lucide="archive"></i> Inactive EDC Machines</h5><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button></div>
  <div class="modal-body"><div class="table-responsive border rounded"><table class="table table-hover align-middle mb-0"><thead class="table-light"><tr><th>Machine</th><th>Provider</th><th>Terminal ID</th><th>Action</th></tr></thead><tbody id="bsmInactiveRows"></tbody></table></div></div>
  <div class="modal-footer"><button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Close</button></div>
 </div></div>
</div>
