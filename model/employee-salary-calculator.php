<?php
/** Employee Salary Calculator: Bootstrap modal using existing form and theme classes. */
declare(strict_types=1);
?>
<div class="modal fade" id="employeeSalaryCalculatorModal" tabindex="-1" aria-labelledby="employeeSalaryCalculatorTitle" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable modal-lg">
        <div class="modal-content">
            <div class="modal-header">
                <div>
                    <h5 class="modal-title" id="employeeSalaryCalculatorTitle">Salary Calculator</h5>
                    <p class="mb-0 mt-1 text-body-secondary small" id="calculatorEmployeeName">Based on recorded attendance and salary settings</p>
                </div>
                <button class="btn-close" type="button" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <form id="employeeSalaryCalculatorForm" novalidate>
                <div class="modal-body">
                    <div class="row row-cols-1 row-cols-md-2 g-3">
                        <div class="col"><div class="field"><label for="calculatorFrom" class="form-label">Start Date</label>
                            <input id="calculatorFrom" name="from" class="form-control" type="date" required></div></div>
                        <div class="col"><div class="field"><label for="calculatorTo" class="form-label">End Date</label>
                            <input id="calculatorTo" name="to" class="form-control" type="date" required></div></div>
                        <div class="col"><div class="field"><label for="calculatorPresentDays" class="form-label">Days Present (Half Day = 0.5)</label>
                            <input id="calculatorPresentDays" class="form-control" readonly></div></div>
                        <div class="col"><div class="field"><label for="calculatorBaseSalary" class="form-label">Salary Earned (₹)</label>
                            <input id="calculatorBaseSalary" class="form-control" readonly></div></div>
                        <div class="col"><div class="field"><label for="calculatorBata" class="form-label">Bata Per Duty Total (₹)</label>
                            <input id="calculatorBata" class="form-control" readonly></div></div>
                        <div class="col"><div class="field"><label for="calculatorIncentive" class="form-label">Other Incentives (₹)</label>
                            <input id="calculatorIncentive" class="form-control" type="text" inputmode="decimal" data-validation="number" min="0" max="999999999" step="0.01" value="" placeholder="0"></div></div>
                        <div class="col"><div class="field"><label for="calculatorAdvance" class="form-label">Outstanding Salary Advance (₹)</label>
                            <input id="calculatorAdvance" class="form-control" readonly></div></div>
                        <div class="col"><div class="field"><label for="calculatorAdjustmentType" class="form-label">Excess / Shortage</label>
                            <select id="calculatorAdjustmentType" class="form-select"><option value="none">No adjustment</option><option value="excess">Excess (+)</option><option value="shortage">Shortage (−)</option></select></div></div>
                        <div class="col"><div class="field"><label for="calculatorAdjustmentAmount" class="form-label">Excess / Shortage Amount (₹)</label>
                            <input id="calculatorAdjustmentAmount" class="form-control" type="text" inputmode="decimal" data-validation="number" min="0" max="999999999" step="0.01" value="" placeholder="0"></div></div>
                        <div class="col"><div class="field"><label for="calculatorDeduction" class="form-label">Other Deduction (₹)</label>
                            <input id="calculatorDeduction" class="form-control" type="text" inputmode="decimal" data-validation="number" min="0" max="999999999" step="0.01" value="" placeholder="0"></div></div>
                    </div>
                    <div class="field mt-3"><label class="d-flex align-items-center gap-2">
                        <input type="checkbox" id="calculatorAdjustAdvance" checked>
                        <span>Deduct outstanding salary advance (up to available salary)</span>
                    </label></div>
                    <div class="card mt-3"><div class="card-body d-flex flex-wrap justify-content-between align-items-center gap-3">
                        <div><div class="kpi-label">Net Estimated Salary</div><div class="kpi-value" id="calculatorNetSalary">₹0.00</div></div>
                        <div><div class="kpi-label">Advance to Adjust</div><div class="kpi-value" id="calculatorAdvanceAdjusted">₹0.00</div></div>
                    </div></div>
                    <p id="calculatorAttendanceHint" class="text-body-secondary small mt-3 mb-0" role="status"></p>
                    <p class="text-body-secondary small mt-2 mb-0">Preview only. This does not pay salary, save payroll, or post an advance settlement to the ledger.</p>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Close</button>
                    <button type="submit" class="btn btn-primary" id="calculatorLoadButton"><i data-lucide="calculator"></i> Calculate</button>
                </div>
            </form>
        </div>
    </div>
</div>
