<?php

require_once __DIR__ . '/include/web-config.php'; $pageTitle = 'Role Permissions'; ?>

<!doctype html>

<html lang="en">

<head>

    <meta charset="utf-8">

    <meta name="viewport" content="width=device-width,initial-scale=1">

    <meta name="theme-color" content="<?php echo web_h(app_theme_color()); ?>">

    <title><?php echo web_h((string)($pageTitle ?? app_name())); ?> · <?php echo web_h(app_name()); ?></title>

    <?php render_frontend_config_script(); ?>

    <script src="assets/js/runtime.js"></script>

    <?php foreach ((isset($headStyles) && is_array($headStyles) ? $headStyles : []) as $styleUrl): ?>

    <link rel="stylesheet" href="<?php echo htmlspecialchars((string)$styleUrl, ENT_QUOTES, 'UTF-8'); ?>">

    <?php endforeach; ?>

    <link rel="stylesheet" href="assets/css/style.css">

    <script src="https://unpkg.com/lucide@0.468.0/dist/umd/lucide.min.js" defer></script>

    <?php foreach ((isset($headScripts) && is_array($headScripts) ? $headScripts : []) as $scriptUrl): ?>

    <script src="<?php echo htmlspecialchars((string)$scriptUrl, ENT_QUOTES, 'UTF-8'); ?>"></script>

    <?php endforeach; ?>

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




<div class="page-head">

    <div>

        <h1>Role Permissions</h1>

        <p id="roleLabel">Select a role to view or update menu permissions.</p>

    </div>

</div>



<div class="card form-card mb-3">

    <div class="card-body p-3">

        <div class="row row-cols-1 row-cols-md-2 g-3 align-items-end">

            <div class="col">

                <div class="field mb-0">

                    <label for="roleSelect" class="form-label">Role</label>

                    <select id="roleSelect" class="form-select" data-placeholder="Select role">

                        <option value="">Select role</option>

                    </select>

                </div>

            </div>

        </div>

    </div>

</div>



<div class="card form-card permission-card">

    <div class="card-header"><div><h2>Menu Permissions</h2><p>Select the numeric actions allowed for each menu.</p></div></div>

    <div class="card-body table-body">

        <div class="table-scroll">

            <table class="data-table">

                <thead>

                    <tr>

                        <th>Menu</th>

                        <th>Available Permissions</th>

                    </tr>

                </thead>

                <tbody id="permissionRows">

                    <tr><td colspan="2" class="empty">Select a role.</td></tr>

                </tbody>

            </table>

        </div>

    </div>

    <div class="card-footer"><div class="buttons">

        <button class="btn btn-primary" id="saveButton" type="button" disabled>Update Permissions</button>

        <a class="btn btn-outline-secondary" href="role-list.php">Role List</a>

    </div></div>

</div>

<script src="assets/js/global-select.js"></script>

<script>

(function () {

    "use strict";

    var select = document.getElementById("roleSelect");

    var roleSelect = GlobalSelect.init(select, { placeholder: "Select role" });

    var save = document.getElementById("saveButton");

    var selectedRole = new URLSearchParams(location.search).get("ref") || "";

    var canUpdate = false;
    var revision = "";
    var loadVersion = 0;
    var saving = false;
    var rows = document.getElementById("permissionRows");
    var roleLabel = document.getElementById("roleLabel");

    function rowMessage(message, retry) {
        rows.innerHTML = "";
        var tr = document.createElement("tr");
        var td = document.createElement("td");
        td.colSpan = 2;
        td.className = "empty";
        td.textContent = message;
        if (retry) {
            var button = document.createElement("button");
            button.type = "button";
            button.className = "btn btn-outline-secondary";
            button.style.marginLeft = "12px";
            button.textContent = "Retry";
            button.addEventListener("click", retry);
            td.appendChild(button);
        }
        tr.appendChild(td);
        rows.appendChild(tr);
    }

    function reportError(error, endpoint, fallback) {
        var message = (error && error.message) || fallback;
        if (message === "Request failed.") message = fallback;
        var status = error && error.status ? " (HTTP " + error.status + ")" : "";
        message = endpoint + status + ": " + message;
        if (!error || !error.silent) showToast(message, {type: "danger", duration: 0});
        return message;
    }

    async function loadRoles() {
        save.disabled = true;
        canUpdate = false;
        rowMessage("Loading roles...");
        try {
            var url = "api/roles.php" + (selectedRole ? "?selected_ref=" + encodeURIComponent(selectedRole) : "");
            var result = await App.api(url);
            var current = result.data.current_user || {};
            var options = [];
            (result.data.roles || []).forEach(function (role) {
                if (Number(current.role_type) !== 2 && Number(role.role_type) !== 3 && role.ref !== selectedRole) return;
                options.push({value: role.ref, text: role.role_name + (Number(role.status) === 1 ? "" : " (Inactive)")});
            });
            roleSelect.setOptions(options, selectedRole);
            if (selectedRole && options.some(function (o) { return o.value === selectedRole; })) await loadPermissions(selectedRole);
            else rowMessage("Select a role.");
        } catch (error) {
            rowMessage(reportError(error, "api/roles.php", "Unable to load roles."), loadRoles);
        }
    }

    async function loadPermissions(reference) {
        selectedRole = String(reference || "");
        var version = ++loadVersion;
        canUpdate = false;
        revision = "";
        save.disabled = true;
        roleLabel.textContent = "Select a role to view or update menu permissions.";
        if (!selectedRole) { rowMessage("Select a role."); return; }
        rowMessage("Loading permissions...");
        try {
            var result = await App.api("api/permissions.php?ref=" + encodeURIComponent(selectedRole));
            if (version !== loadVersion) return;
            var data = result.data;
            if (!data || !data.role || !Array.isArray(data.menus) || !data.revision) throw new Error("Incomplete permissions response.");
            canUpdate = (data.allowed_actions || []).map(Number).indexOf(53) !== -1 && !data.target_locked;
            revision = data.revision;
            roleLabel.textContent = (canUpdate ? "Updating: " : "Viewing: ") + data.role.role_name + (data.lock_reason ? " — " + data.lock_reason : "");
            rows.innerHTML = "";
            var actionById = {};
            (data.actions || []).forEach(function (action) { actionById[Number(action.id)] = action; });
            data.menus.forEach(function (menu) {
                var row = document.createElement("tr");
                row.dataset.menuId = menu.id;
                var name = document.createElement("td");
                name.textContent = menu.menu_name;
                row.appendChild(name);
                var actions = document.createElement("td");
                var groups = Object.create(null);
                menu.available_action_ids.forEach(function (actionId) {
                    var action = actionById[Number(actionId)] || {id: Number(actionId), action_name: "Action", purpose: "", group_name: "Other"};
                    if (!groups[action.group_name]) {
                        var group = document.createElement("div");
                        group.style.cssText = "margin-bottom:8px";
                        var title = document.createElement("div");
                        title.className = "muted";
                        title.style.cssText = "font-weight:700;margin-bottom:4px";
                        title.textContent = action.group_name;
                        group.appendChild(title);
                        actions.appendChild(group);
                        groups[action.group_name] = group;
                    }
                    var label = document.createElement("label");
                    label.style.cssText = "display:inline-flex;align-items:center;gap:5px;margin:0 14px 6px 0";
                    label.title = action.purpose || "";
                    var box = document.createElement("input");
                    box.type = "checkbox";
                    box.style.cssText = "width:17px;height:17px";
                    box.value = actionId;
                    box.checked = menu.selected_action_ids.map(Number).indexOf(Number(actionId)) !== -1;
                    box.disabled = !canUpdate;
                    box.onchange = function () {
                        if (Number(actionId) !== 1 && box.checked) {
                            var view = row.querySelector('input[value="1"]');
                            if (view) view.checked = true;
                        } else if (Number(actionId) === 1 && !box.checked) {
                            Array.prototype.forEach.call(row.querySelectorAll("input:checked"), function (other) { other.checked = false; });
                        }
                    };
                    label.appendChild(box);
                    label.appendChild(document.createTextNode(actionId + " - " + action.action_name));
                    groups[action.group_name].appendChild(label);
                });
                row.appendChild(actions);
                rows.appendChild(row);
            });
            if (!data.menus.length) rowMessage("No menus are available within your permission scope.");
            save.disabled = !canUpdate || !data.menus.length || saving;
        } catch (error) {
            if (version !== loadVersion) return;
            canUpdate = false;
            revision = "";
            save.disabled = true;
            rowMessage(reportError(error, "api/permissions.php", "Unable to load permissions."), function () { loadPermissions(selectedRole); });
        }
    }

    select.addEventListener("change", function () {
        if (saving) return;
        selectedRole = select.value;
        history.replaceState(null, "", "permission-form.php" + (selectedRole ? "?ref=" + encodeURIComponent(selectedRole) : ""));
        loadPermissions(selectedRole);
    });

    save.addEventListener("click", async function () {
        if (!canUpdate || !revision || saving) return;
        var permissions = [];
        Array.prototype.forEach.call(rows.querySelectorAll("tr[data-menu-id]"), function (row) {
            var ids = [];
            Array.prototype.forEach.call(row.querySelectorAll("input:checked"), function (input) { ids.push(Number(input.value)); });
            permissions.push({menu_id: Number(row.dataset.menuId), action_ids: ids});
        });
        if (!permissions.length) return;
        var reference = selectedRole;
        saving = true;
        save.disabled = true;
        select.disabled = true;
        Array.prototype.forEach.call(rows.querySelectorAll("input"), function (box) { box.disabled = true; });
        try {
            var result = await App.api("api/permissions.php", {method: "PUT", body: {ref: reference, revision: revision, permissions: permissions}});
            showToast(result.message, {type: "success", duration: 3});
            if (App.clearSidebarCache) App.clearSidebarCache();
            saving = false;
            await loadPermissions(reference);
        } catch (error) {
            reportError(error, "api/permissions.php", "Unable to update permissions.");
            if (error && Number(error.status) === 409) {
                canUpdate = false;
                revision = "";
                rowMessage("Permissions changed. Reload and review before saving.", function () { loadPermissions(reference); });
            } else {
                Array.prototype.forEach.call(rows.querySelectorAll("input"), function (box) { box.disabled = !canUpdate; });
            }
        } finally {
            saving = false;
            select.disabled = false;
            save.disabled = !canUpdate || !revision;
        }
    });

    loadRoles();

})();

</script>

        </section>

<?php require __DIR__ . '/include/footer.php'; ?>

    </main>

</div>

<script>if(window.lucide){window.lucide.createIcons();}</script>

</body>

</html>
