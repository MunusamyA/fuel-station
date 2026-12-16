<?php
require_once __DIR__ . '/include/web-config.php';

$pageTitle = 'Employee Form';
// Full standalone employee form. Edit in the list uses a native Bootstrap modal (no iframe).
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">

    <meta
        name="viewport"
        content="width=device-width,initial-scale=1"
    >

    <meta
        name="theme-color"
        content="<?php echo web_h(app_theme_color()); ?>"
    >

    <title>
        <?php echo web_h($pageTitle); ?>
        ·
        <?php echo web_h(app_name()); ?>
    </title>

    <?php render_frontend_config_script(); ?>

    <script src="assets/js/runtime.js"></script>

    <link
        rel="stylesheet"
        href="assets/css/style.css"
    >

    <script
        src="https://unpkg.com/lucide@0.468.0/dist/umd/lucide.min.js"
        defer
    ></script>
</head>

<body>

<div class="app-shell">

    <?php require __DIR__ . '/include/sidebar.php'; ?>

    <main class="main-stage">

        <?php require __DIR__ . '/include/topbar.php'; ?>

        <section class="page-content">

            <script src="assets/js/toaster.js"></script>
            <script src="assets/js/app.js"></script>
            <script src="assets/js/theme.js"></script>
            <script src="assets/js/layout.js"></script>
            <script src="assets/js/global-select.js"></script>
            <script src="assets/js/validation.js"></script>
            <script src="assets/js/file-upload.js"></script>


            <div class="page-head">

                <div>

                    <h1 id="pageHeading">
                        Add Employee
                    </h1>

                    <p>
                        Maintain employee details, role, login account and documents.
                    </p>

                </div>


                <a
                    class="btn btn-outline-secondary"
                    href="employee-list.php"
                >
                    <i data-lucide="list"></i>
                    Employee List
                </a>

            </div>


            <form
                id="employeeForm"
                novalidate
                enctype="multipart/form-data"
            >

                <input
                    id="employeeRef"
                    name="ref"
                    type="hidden"
                >


                <div class="card mb-3">

                    <div class="card-header">

                        <div>
                            <h2>
                                Employee Access
                            </h2>

                            <p>
                                Role, employee code and account status.
                            </p>
                        </div>

                    </div>


                    <div class="card-body">

                        <div
                            class="row row-cols-1 row-cols-md-2 row-cols-xl-4 g-3"
                        >

                            <!-- Branch is resolved from the logged-in account, not selected on this form. -->
                            <input type="hidden" id="branchSelect" name="branch_id" value="">

                            <div class="col">

                                <div class="field">

                                    <label
                                        class="form-label"
                                        for="roleSelect"
                                    >
                                        Role
                                    </label>

                                    <select
                                        class="form-select"
                                        id="roleSelect"
                                        name="role_id"
                                        data-global-select
                                        data-placeholder="Select Role"
                                        data-required-message="Please select an employee role."
                                        required
                                    >
                                        <option value="">
                                            Select Role
                                        </option>
                                    </select>

                                </div>

                            </div>


                            <div class="col">
                                <div class="field">
                                    <label class="form-label" for="staffTypeSelect">Staff Designation</label>
                                    <select class="form-select" id="staffTypeSelect" name="staff_type" required>
                                        <option value="1">Manager</option><option value="2">Supervisor</option>
                                        <option value="3">Cashier</option><option value="4">Attender</option>
                                        <option value="5" selected>Other Staff</option><option value="6">Auditor</option>
                                    </select>
                                </div>
                            </div>

                            <div class="col">

                                <div class="field">

                                    <label
                                        class="form-label"
                                        for="employeeCode"
                                    >
                                        Employee Code
                                    </label>

                                    <input
                                        class="form-control"
                                        id="employeeCode"
                                        name="employee_code"
                                        type="text"
                                        maxlength="50"
                                        autocomplete="off"
                                        data-required-message="Employee code is required."
                                        required
                                    >

                                </div>

                            </div>


                            <div class="col">

                                <div class="field">

                                    <label
                                        class="form-label"
                                        for="employeeStatus"
                                    >
                                        Status
                                    </label>

                                    <select
                                        class="form-select"
                                        id="employeeStatus"
                                        name="status"
                                        data-global-select
                                        data-placeholder="Select Status"
                                        required
                                    >
                                        <option value="1">
                                            Active
                                        </option>

                                        <option value="0">
                                            Inactive
                                        </option>
                                    </select>

                                </div>

                            </div>

                        </div>

                    </div>

                </div>


                <div class="card mb-3">

                    <div class="card-header">

                        <div>
                            <h2>
                                Employee Details
                            </h2>

                            <p>
                                Basic employee identity and contact information.
                            </p>
                        </div>

                    </div>


                    <div class="card-body">

                        <div
                            class="row row-cols-1 row-cols-md-2 row-cols-xl-3 g-3"
                        >

                            <div class="col">

                                <div class="field">

                                    <label
                                        class="form-label"
                                        for="employeeName"
                                    >
                                        Employee Name
                                    </label>

                                    <input
                                        class="form-control"
                                        id="employeeName"
                                        name="name"
                                        type="text"
                                        maxlength="150"
                                        autocomplete="name"
                                        data-required-message="Employee name is required."
                                        required
                                    >

                                </div>

                            </div>


                            <div class="col">

                                <div class="field">

                                    <label
                                        class="form-label"
                                        for="employeeMobile"
                                    >
                                        Mobile
                                    </label>

                                    <input
                                        class="form-control"
                                        id="employeeMobile"
                                        name="mobile"
                                        type="text"
                                        maxlength="10"
                                        inputmode="numeric"
                                        autocomplete="tel"
                                        data-validation="mobile"
                                        data-mobile-message="Enter a valid 10-digit employee mobile number."
                                    >

                                </div>

                            </div>


                            <div class="col">

                                <div class="field">

                                    <label
                                        class="form-label"
                                        for="employeeEmail"
                                    >
                                        Email
                                    </label>

                                    <input
                                        class="form-control"
                                        id="employeeEmail"
                                        name="email"
                                        type="text"
                                        maxlength="190"
                                        inputmode="email"
                                        autocomplete="email"
                                        data-validation="email"
                                        data-email-message="Enter a valid employee email address."
                                    >

                                </div>

                            </div>


                            <div class="col">

                                <div class="field">

                                    <label
                                        class="form-label"
                                        for="employeePan"
                                    >
                                        PAN
                                    </label>

                                    <input
                                        class="form-control"
                                        id="employeePan"
                                        name="pan"
                                        type="text"
                                        maxlength="10"
                                        autocomplete="off"
                                        placeholder="ABCDE1234F"
                                        data-validation="pan"
                                        data-pan-message="PAN format must be ABCDE1234F."
                                    >

                                </div>

                            </div>


                            <div class="col">

                                <div class="field">

                                    <label
                                        class="form-label"
                                        for="employeeAadhaar"
                                    >
                                        Aadhaar
                                    </label>

                                    <input
                                        class="form-control"
                                        id="employeeAadhaar"
                                        name="aadhaar"
                                        type="text"
                                        maxlength="14"
                                        inputmode="numeric"
                                        autocomplete="off"
                                        placeholder="2345 6789 0123"
                                        data-validation="aadhaar"
                                        data-aadhaar-message="Enter a valid 12-digit Aadhaar number."
                                    >

                                </div>

                            </div>

                        </div>

                    </div>

                </div>


                <div class="card mb-3" id="employeeSalaryCard">
                    <div class="card-header"><div><h2>Employment & Salary</h2>
                        <p>Joining date, salary, incentives and duty bata.</p></div></div>
                    <div class="card-body">
                        <div class="row row-cols-1 row-cols-md-2 row-cols-xl-3 g-3">
                            <div class="col"><div class="field">
                                <label class="form-label" for="joiningDate">Joining Date</label>
                                <input class="form-control" type="date" id="joiningDate" name="joining_date">
                            </div></div>
                            <div class="col" id="salaryTypeField"><div class="field">
                                <label class="form-label" for="salaryType">Salary Type</label>
                                <select class="form-select" id="salaryType" name="salary_type">
                                    <option value="1">Fixed Monthly Salary</option>
                                    <option value="2">Salary Per Shift</option>
                                </select>
                            </div></div>
                            <div class="col"><div class="field">
                                <label class="form-label" id="salaryAmountLabel" for="salaryAmount">Fixed Salary (₹ / month)</label>
                                <input class="form-control" type="text" data-validation="number" inputmode="decimal" id="salaryAmount"
                                    name="salary_amount" min="0" max="9999999999.99" step="0.01" placeholder="0.00">
                            </div></div>
                            <div class="col" id="incentiveField"><div class="field">
                                <label class="form-label" for="incentiveStatus">Incentive Status <span class="text-danger">*</span></label>
                                <select class="form-select" id="incentiveStatus" name="incentive_status">
                                    <option value="">Select incentive status</option>
                                    <option value="0">Disabled</option><option value="1">Enabled</option>
                                </select>
                            </div></div>
                            <div class="col" id="bataField"><div class="field">
                                <label class="form-label" for="bataPerDuty">Bata Per Duty (₹) <span class="text-danger">*</span></label>
                                <input class="form-control" id="bataPerDuty" name="bata_per_duty"
                                    type="text" data-validation="number" inputmode="decimal" min="0" max="9999999999.99" step="0.01" placeholder="0.00">
                            </div></div>
                        </div>
                    </div>
                </div>


                <div class="card mb-3">

                    <div class="card-header">

                        <div>
                            <h2>
                                Login Account
                            </h2>

                            <p>
                                Username and password used by this employee to sign in.
                            </p>
                        </div>

                    </div>


                    <div class="card-body">
                        <div class="field mb-3">
                            <label class="form-check-label" for="createLogin">
                                <input class="form-check-input" id="createLogin" name="create_login" type="checkbox" value="1" checked>
                                Enable login account for this employee
                            </label>
                            <div class="muted">Uncheck to register staff without a username or password.</div>
                        </div>


                        <div
                            class="row row-cols-1 row-cols-md-2 g-3"
                        >

                            <div class="col">

                                <div class="field">

                                    <label
                                        class="form-label"
                                        for="employeeUsername"
                                    >
                                        Username
                                    </label>

                                    <input
                                        class="form-control"
                                        id="employeeUsername"
                                        name="username"
                                        type="text"
                                        maxlength="100"
                                        autocomplete="username"
                                        data-required-message="Login username is required."
                                        required
                                    >

                                </div>

                            </div>


                            <div class="col">

                                <div class="field">

                                    <label
                                        class="form-label"
                                        id="passwordLabel"
                                        for="employeePassword"
                                    >
                                        Password
                                    </label>

                                    <div class="password-wrap">

                                        <input
                                            class="form-control"
                                            id="employeePassword"
                                            name="password"
                                            type="password"
                                            autocomplete="new-password"
                                            data-validation="password"
                                            data-required-message="Login password is required."
                                            data-password-message="Use at least 8 characters with uppercase, lowercase, number and special character."
                                            required
                                        >

                                        <button
                                            class="password-toggle"
                                            type="button"
                                            data-password-toggle="employeePassword"
                                            aria-label="Show password"
                                        ></button>

                                    </div>

                                    <small
                                        class="text-body-secondary"
                                        id="passwordHelp"
                                    >
                                        Use 8+ characters with uppercase, lowercase, number and special character.
                                    </small>

                                </div>

                            </div>

                        </div>

                    </div>

                </div>


                <div class="card mb-3">

                    <div class="card-header">

                        <div>
                            <h2>
                                Files
                            </h2>

                            <p>
                                Employee images or supporting documents.
                            </p>
                        </div>

                    </div>


                    <div class="card-body">

                        <div class="row g-3">

                            <div class="col-12">

                                <div class="field">

                                    <label
                                        class="form-label"
                                        for="mediaFiles"
                                    >
                                        Upload Files
                                    </label>

                                    <input
                                        id="mediaFiles"
                                        name="media_files[]"
                                        type="file"
                                        multiple
                                        accept="image/jpeg,image/png,image/webp,image/gif,video/mp4,video/webm,video/quicktime"
                                        data-image-preview
                                    >

                                    <small class="text-body-secondary">
                                        Maximum 10 files. Images up to 10 MB; videos up to 50 MB.
                                    </small>

                                </div>

                            </div>


                            <div
                                class="col-12 d-none"
                                id="existingMediaField"
                            >

                                <div class="field">

                                    <label class="form-label">
                                        Existing Files
                                    </label>

                                    <div
                                        class="d-flex flex-wrap gap-2"
                                        id="existingMedia"
                                    ></div>

                                </div>

                            </div>

                        </div>

                    </div>

                </div>


                <div
                    class="d-flex flex-wrap justify-content-end gap-2 mb-3"
                >

                    
                    <a class="btn btn-outline-secondary" href="employee-list.php">Cancel</a>
                    

                    <button class="btn btn-outline-primary" type="button" id="promoteSupervisorButton" hidden>
                        <i data-lucide="user-round-check"></i> Promote as Supervisor
                    </button>

                    <button
                        class="btn btn-primary"
                        id="saveButton"
                        type="submit"
                    >
                        <i data-lucide="save"></i>
                        Save Employee
                    </button>

                </div>

            </form>

        </section>

        <?php require __DIR__ . '/include/footer.php'; ?>

    </main>

</div>


<script>
(function () {
    "use strict";

    var form =
        document.getElementById(
            "employeeForm"
        );

    var saveButton =
        document.getElementById(
            "saveButton"
        );

    var reference =
        new URLSearchParams(
            window.location.search
        ).get("ref") || "";
    var returnStaff = new URLSearchParams(window.location.search).get('staff') || '';
    var returnListUrl = 'employee-list.php' + (/^(manager|supervisor|cashier|attender|other|auditor)$/.test(returnStaff) ? '?staff='+encodeURIComponent(returnStaff) : '');
    var backLink = document.querySelector('a[href="employee-list.php"]');
    document.querySelectorAll('a[href="employee-list.php"]').forEach(function(link){link.href=returnListUrl;});

    var isLoading =
        false;


    var branchSelect = document.getElementById("branchSelect");


    var roleSelect =
        GlobalSelect.init(
            "#roleSelect",
            {
                placeholder:
                    "Select Role"
            }
        );


    var statusSelect =
        GlobalSelect.init(
            "#employeeStatus",
            {
                placeholder:
                    "Select Status"
            }
        );


    var loginToggle = document.getElementById('createLogin');
    var hasExistingLogin = false;
    var staffTypeSelect = document.getElementById('staffTypeSelect');
    var initialStaff = new URLSearchParams(window.location.search).get('staff');
    var staffMap = {manager:1, supervisor:2, cashier:3, attender:4, other:5, auditor:6};
    if (!reference && Object.prototype.hasOwnProperty.call(staffMap, initialStaff)) {
        staffTypeSelect.value = String(staffMap[initialStaff]);
    }
    var salaryTypeField=document.getElementById('salaryTypeField');
    var salaryType=document.getElementById('salaryType');
    var salaryAmount=document.getElementById('salaryAmount');
    var salaryAmountLabel=document.getElementById('salaryAmountLabel');
    var joiningDate=document.getElementById('joiningDate');
    var incentiveField=document.getElementById('incentiveField');
    var incentiveStatus=document.getElementById('incentiveStatus');
    var bataField=document.getElementById('bataField');
    var bataPerDuty=document.getElementById('bataPerDuty');
    var promoteButton=document.getElementById('promoteSupervisorButton');
    

    function syncSalaryFields() {
        var kind=Number(staffTypeSelect.value);
        var manager=kind===1, cashier=kind===3;
        salaryTypeField.hidden=manager;
        incentiveField.hidden=!cashier;
        bataField.hidden=!cashier;
        if(manager) salaryType.value='1';
        salaryAmountLabel.textContent=(salaryType.value==='2' && !manager)
            ? 'Salary Per Shift (₹)' : 'Fixed Salary (₹ / month)';
        joiningDate.required=manager || cashier;
        salaryAmount.required=manager || cashier;
        incentiveStatus.required=cashier;
        bataPerDuty.required=cashier;
        promoteButton.hidden=!(cashier && !!reference);
    }
    staffTypeSelect.addEventListener('change',syncSalaryFields);
    salaryType.addEventListener('change',syncSalaryFields);
    syncSalaryFields();

    promoteButton.addEventListener('click', async function(){
        if(!reference || Number(staffTypeSelect.value)!==3) return;
        var confirmed = window.AppModal && await AppModal.confirm({
            title:'Promote cashier to Supervisor?',
            message:'This will save the full employee form and change the designation to Supervisor. Existing records and login access are retained.',
            confirmText:'Promote & Save'
        });
        if(!confirmed) return;
        staffTypeSelect.value='2';
        syncSalaryFields();
        form.requestSubmit();
    });

    function syncLoginFields() {
        var enabled = loginToggle.checked;
        form.role_id.required = enabled;
        form.username.required = enabled;
        form.password.required = enabled && !hasExistingLogin;
        form.role_id.disabled = !enabled;
        form.username.disabled = !enabled;
        form.password.disabled = !enabled;
        document.getElementById('passwordHelp').textContent = enabled
            ? (reference ? 'Leave blank to keep the current password.' : 'Use a strong password (8+ characters).')
            : 'No login credentials are needed for this employee.';
    }
    loginToggle.addEventListener('change', syncLoginFields);
    syncLoginFields();

    var uploader =
        FileUpload.init(
            "#mediaFiles",
            {
                multiple:
                    true,

                minFiles:
                    0,

                maxFiles:
                    10,

                minSizeMB:
                    0,

                maxSizeMB:
                    50,

                maxImageSizeMB:
                    10,

                maxVideoSizeMB:
                    50,

                allowedTypes: [
                    "jpg",
                    "jpeg",
                    "png",
                    "webp",
                    "gif",
                    "mp4",
                    "webm",
                    "mov"
                ]
            }
        );


    function optionItems(
        rows,
        valueKey,
        textBuilder
    ) {

        return (rows || [])
            .map(
                function (row) {

                    return {
                        value:
                            String(
                                row[valueKey]
                            ),

                        text:
                            textBuilder(
                                row
                            )
                    };

                }
            );

    }


    async function loadOptions(
        branchId,
        selectedRoleId
    ) {

        var url =
            "api/employees.php?options=1";


        // Roles are scoped server-side to the employee or logged-in session.
        if (reference) url += "&ref=" + encodeURIComponent(reference);

        var result =
            await App.api(
                url
            );


        var data =
            result.data || {};


        var selectedBranch =
            branchId ||
            data.selected_branch_id ||
            "";


        branchSelect.value = String(selectedBranch || "");

        roleSelect.setOptions(
            optionItems(
                data.roles,
                "id",
                function (row) {
                    return (
                        row.role_name ||
                        "-"
                    );
                }
            ),
            selectedRoleId || ""
        );




        return data;

    }


    function renderExistingMedia(
        files
    ) {

        var field =
            document.getElementById(
                "existingMediaField"
            );

        var target =
            document.getElementById(
                "existingMedia"
            );


        target.innerHTML =
            "";


        if (
            !Array.isArray(files) ||
            files.length === 0
        ) {

            field.classList.add(
                "d-none"
            );

            return;

        }


        field.classList.remove(
            "d-none"
        );


        files.forEach(
            function (file) {

                var url =
                    file.url ||
                    file.path ||
                    "";


                if (!url || !/^(?:https?:\/\/|\/[^\/]|uploads\/)/i.test(String(url))) {
                    return;
                }


                var link =
                    document.createElement(
                        "a"
                    );


                link.className =
                    "btn btn-sm btn-outline-secondary";

                link.href =
                    url;

                link.target =
                    "_blank";

                link.rel =
                    "noopener";

                link.textContent =
                    file.name ||
                    "View File";


                target.appendChild(
                    link
                );

            }
        );

    }


    function fillEmployee(
        employee
    ) {

        document
            .getElementById(
                "employeeRef"
            )
            .value =
                employee.ref || "";


        staffTypeSelect.value = String(employee.staff_type || 5);
        joiningDate.value=employee.joining_date || '';
        salaryType.value=String(employee.salary_type || 1);
        salaryAmount.value=String(employee.salary_amount ?? '0.00');
        incentiveStatus.value=String(employee.incentive_status ?? 0);
        bataPerDuty.value=String(employee.bata_per_duty ?? '0.00');
        syncSalaryFields();
        hasExistingLogin = !!employee.user_id;
        loginToggle.checked = hasExistingLogin;
        // Existing linked logins are preserved; disabling is handled via employee status.
        loginToggle.disabled = !!employee.user_id;

        form.employee_code.value =
            employee.employee_code || "";

        form.name.value =
            employee.name || "";

        form.email.value =
            employee.email || "";

        form.mobile.value =
            employee.mobile || "";

        form.pan.value =
            employee.pan || "";

        form.aadhaar.value =
            employee.aadhaar || "";

        form.username.value =
            employee.username || "";


        Validation.formatField(
            form.pan
        );

        Validation.formatField(
            form.aadhaar
        );


        statusSelect.selectValue(
            String(
                Number(
                    employee.status
                ) === 0
                    ? 0
                    : 1
            )
        );


        var password =
            document.getElementById(
                "employeePassword"
            );

        var passwordLabel =
            document.getElementById(
                "passwordLabel"
            );

        var passwordHelp =
            document.getElementById(
                "passwordHelp"
            );


        password.required =
            loginToggle.checked && !employee.user_id;


        if (employee.user_id) {

            passwordLabel.textContent =
                "New Password";

            passwordHelp.textContent =
                "Leave blank to keep the current password.";

        } else {

            passwordLabel.textContent =
                "Password";

            passwordHelp.textContent =
                "Password is required because this employee does not have a login account.";

        }


        syncLoginFields();
        renderExistingMedia(
            employee.media_files || []
        );

    }


    async function load() {

        if (isLoading) {
            return;
        }


        isLoading =
            true;


        try {

            if (reference) {

                var heading = document.getElementById('pageHeading');
                if (heading) heading.textContent = 'Edit Employee';


                var result =
                    await App.api(
                        "api/employees.php?ref=" +
                        encodeURIComponent(
                            reference
                        )
                    );


                var employee =
                    result.data.employee;


                await loadOptions(
                    employee.branch_id,
                    employee.role_id
                );


                fillEmployee(
                    employee
                );


                if (
                    (result.data.allowed_actions || [])
                        .map(Number)
                        .indexOf(3) === -1
                ) {

                    saveButton.disabled =
                        true;

                }

            } else {

                await loadOptions(
                    "",
                    ""
                );


                statusSelect.selectValue(
                    "1"
                );
                syncSalaryFields();

            }

        } catch (error) {

            App.showError(
                error,
                "Unable to load employee form."
            );

        } finally {

            isLoading =
                false;

        }

    }




    form.addEventListener(
        "submit",
        async function (event) {

            event.preventDefault();


            Validation.clearForm(
                form
            );


            if (
                !Validation.validateForm(
                    form
                )
            ) {
                return;
            }


            var data =
                new FormData(
                    form
                );
            data.set('create_login', loginToggle.checked ? '1' : '0');


            if (reference) {

                data.set(
                    "_method",
                    "PUT"
                );

            }


            saveButton.disabled =
                true;


            try {

                var result =
                    await App.api(
                        "api/employees.php",
                        {
                            method:
                                "POST",

                            body:
                                data
                        }
                    );


                showToast(
                    result.message,
                    {
                        type:
                            "success",

                        duration:
                            2
                    }
                );


                setTimeout(function(){window.location.href=returnListUrl;},600);

            } catch (error) {

                Validation.applyErrors(
                    form,
                    error.errors || {}
                );


                App.showError(
                    error,
                    "Unable to save employee."
                );


                saveButton.disabled =
                    false;

            }

        }
    );


    load();

})();
</script>


<script>
if (window.lucide) {
    window.lucide.createIcons();
}
</script>

</body>
</html>
