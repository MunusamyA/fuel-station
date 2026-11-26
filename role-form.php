<?php
require_once __DIR__ . '/include/web-config.php';

$pageTitle = 'Role Form';
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width,initial-scale=1">
    <meta name="theme-color" content="<?php echo web_h(app_theme_color()); ?>">
    <title><?php echo web_h($pageTitle); ?> · <?php echo web_h(app_name()); ?></title>

    <?php render_frontend_config_script(); ?>
    <script src="assets/js/runtime.js"></script>

    <link rel="stylesheet" href="assets/css/style.css">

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

<div class="page-head">
    <div>
        <h1 id="title">Add Role</h1>
        <p>Configure role name, category and status.</p>
    </div>

    <a class="btn btn-outline-secondary" href="role-list.php">
        <i data-lucide="list"></i>
        Role List
    </a>
</div>

<div class="card form-card mx-auto" style="max-width:760px">

<form id="form" novalidate>

    <div class="card-header">
        <div>
            <h2>Role Details</h2>
            <p>Configure the role name, category and status.</p>
        </div>
    </div>

    <div class="card-body">

        <div class="row row-cols-1 row-cols-md-2 g-3">

            <div class="col">
                <div class="field">
                    <label class="form-label" for="roleName">Role Name</label>
                    <input
                        class="form-control"
                        id="roleName"
                        name="role_name"
                        type="text"
                        maxlength="150"
                        required
                        data-required-message="Role name is required."
                    >
                </div>
            </div>

            <div class="col d-none" id="categoryField">
                <div class="field">
                    <label class="form-label" for="roleType">Role Category</label>
                    <select
                        class="form-select"
                        id="roleType"
                        name="role_type"
                        required
                        data-required-message="Please select a role category."
                    >
                        <option value="1">Plan</option>
                        <option value="2">Platform Role</option>
                    </select>
                </div>
            </div>

            <div class="col">
                <div class="field">
                    <label class="form-label" for="roleStatus">Status</label>
                    <select
                        class="form-select"
                        id="roleStatus"
                        name="status"
                        required
                        data-required-message="Please select a status."
                    >
                        <option value="1">Active</option>
                        <option value="0">Inactive</option>
                    </select>
                </div>
            </div>

        </div>

    </div>

    <div class="card-footer">
        <div class="d-flex flex-wrap justify-content-end gap-2">
            <a class="btn btn-outline-secondary" href="role-list.php">Cancel</a>

            <button class="btn btn-primary" id="save" type="submit">
                <i data-lucide="save"></i>
                Save Role
            </button>
        </div>
    </div>

</form>

</div>

<script>
(function () {
    "use strict";

    var form = document.getElementById("form");
    var reference = new URLSearchParams(location.search).get("ref") || "";
    var current = {};
    var roleTypeSelect = GlobalSelect.init("#roleType", { placeholder: "Select Role Category" });
    var statusSelect = GlobalSelect.init("#roleStatus", { placeholder: "Select Status" });

    async function load() {
        try {
            var result;

            if (reference) {
                result = await App.api(
                    "api/roles.php?ref=" + encodeURIComponent(reference)
                );

                current = result.data.current_user || {};

                var role = result.data.role;

                document.getElementById("title").textContent = "Edit Role";

                form.role_name.value = role.role_name;
                statusSelect.selectValue(String(role.status));
                roleTypeSelect.selectValue(String(role.role_type));

                form.role_type.disabled = true;
                roleTypeSelect.refresh();

                if (Number(current.role_type) === 2) {
                    document.getElementById("categoryField").classList.remove("d-none");
                }

                if (role.is_current_role) {
                    form.status.disabled = true;
                    form.status.title = "Your current role cannot be deactivated.";
                    statusSelect.refresh();
                }
            } else {
                result = await App.api("api/roles.php");
                current = result.data.current_user || {};

                if (Number(current.role_type) === 2) {
                    document.getElementById("categoryField").classList.remove("d-none");
                }
            }
        } catch (error) {
            App.showError(error, "Unable to load role form.");
        }
    }

    form.addEventListener("submit", async function (event) {
        event.preventDefault();

        Validation.clearForm(form);

        if (!Validation.validateForm(form)) {
            return;
        }

        var data = {
            ref: reference || undefined,
            role_name: form.role_name.value.trim(),
            status: Number(form.status.value)
        };

        if (!reference && Number(current.role_type) === 2) {
            data.role_type = Number(form.role_type.value);
        }

        var button = document.getElementById("save");
        button.disabled = true;

        try {
            var result = await App.api("api/roles.php", {
                method: reference ? "PUT" : "POST",
                body: data
            });

            showToast(result.message, {
                type: "success",
                duration: 2
            });

            if (App.clearSidebarCache) {
                App.clearSidebarCache();
            }

            setTimeout(function () {
                location.href =
                    !reference && result.data.permission_url
                        ? result.data.permission_url
                        : "role-list.php";
            }, 650);
        } catch (error) {
            Validation.applyErrors(form, error.errors || {});
            App.showError(error, "Unable to save role.");
            button.disabled = false;
        }
    });

    load();
})();
</script>

</section>

<?php require __DIR__ . '/include/footer.php'; ?>

</main>
</div>

<script>
if (window.lucide) {
    window.lucide.createIcons();
}
</script>

</body>
</html>
