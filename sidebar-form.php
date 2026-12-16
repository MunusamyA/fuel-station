<?php

require_once __DIR__ . '/include/web-config.php';

$pageTitle = 'Sidebar Menu Form';

?>

<!doctype html>

<html lang="en">

<head>

    <meta charset="utf-8">

    <meta name="viewport" content="width=device-width,initial-scale=1">

    <meta name="theme-color" content="<?php echo web_h(app_theme_color()); ?>">

    <title>

        <?php echo web_h((string)($pageTitle ?? app_name())); ?>

        ·

        <?php echo web_h(app_name()); ?>

    </title>

    <?php render_frontend_config_script(); ?>

    <script src="assets/js/runtime.js"></script>

    <?php foreach ((isset($headStyles) && is_array($headStyles) ? $headStyles : []) as $styleUrl): ?>

    <link

        rel="stylesheet"

        href="<?php echo htmlspecialchars((string)$styleUrl, ENT_QUOTES, 'UTF-8'); ?>"

    >

    <?php endforeach; ?>

    <link rel="stylesheet" href="assets/css/style.css">

    <script

        src="https://unpkg.com/lucide@0.468.0/dist/umd/lucide.min.js"

        defer

    ></script>

    <?php foreach ((isset($headScripts) && is_array($headScripts) ? $headScripts : []) as $scriptUrl): ?>

    <script

        src="<?php echo htmlspecialchars((string)$scriptUrl, ENT_QUOTES, 'UTF-8'); ?>"

    ></script>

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

<script src="assets/js/global-select.js"></script>

<div class="page-head">

    <div>

        <h1 id="title">Add Sidebar Menu</h1>

        <p>Configure the menu hierarchy, page path and available actions.</p>

    </div>

    <a class="btn btn-outline-secondary" href="sidebar-list.php">

        Menu List

    </a>

</div>

<div class="card form-card">

<form id="menuForm" novalidate>

    <div class="card-header">

        <div>

            <h2>Menu Details</h2>

            <p>

                Select an optional parent menu. No management section is required.

            </p>

        </div>

    </div>

    <div class="card-body p-3 p-lg-4">

        <div class="row row-cols-1 row-cols-md-2 row-cols-xl-3 g-3">

            <div class="col">

                <div class="field">

                    <label class="form-label" for="menuName">

                        Menu Name

                    </label>

                    <input

                        id="menuName"

                        class="form-control"

                        name="menu_name"

                        required

                    >

                </div>

            </div>

            <div class="col">

                <div class="field">

                    <label class="form-label" for="parentMenu">

                        Parent Menu

                    </label>

                    <select

                        id="parentMenu"

                        class="form-select"

                        name="parent_id"

                    >

                        <option value="">Main Menu</option>

                    </select>

                </div>

            </div>

            <div class="col">

                <div class="field">

                    <label class="form-label" for="menuPath">

                        Menu Path / Page

                    </label>

                    <input

                        id="menuPath"

                        class="form-control"

                        name="menu_path"

                        required

                        placeholder="example-list.php"

                    >

                </div>

            </div>

            <div class="col">

                <div class="field">

                    <label class="form-label" for="menuIcon">

                        Sidebar Icon Name

                    </label>

                    <input

                        id="menuIcon"

                        class="form-control"

                        name="icon"

                        placeholder="users"

                    >

                </div>

            </div>

            <div class="col">
                <div class="field">
                    <label class="form-label" for="menuImageFile">Submenu Card Image</label>
                    <input type="hidden" id="menuImage" name="menu_image" value="">
                    <input type="hidden" id="removeMenuImage" name="remove_menu_image" value="0">
                    <input id="menuImageFile" name="menu_image_file" type="file"
                           accept="image/jpeg,image/png,image/webp,image/gif">
                    <small class="muted">Choose or drop a JPG, PNG, WebP or GIF (up to 5 MB).
                        The image is used on submenu cards only. Existing sidebar icons are unchanged.</small>
                </div>
            </div>

            <div class="col">

                <div class="field">

                    <label class="form-label" for="sortOrder">

                        Sort Order

                    </label>

                    <input

                        id="sortOrder"

                        class="form-control"

                        name="sort_order"

                        type="text" inputmode="numeric"

                        value="" placeholder="0"

                        data-validation="number"

                    >

                </div>

            </div>

            <div class="col">

                <div class="field">

                    <label class="form-label" for="menuStatus">

                        Status

                    </label>

                    <select

                        id="menuStatus"

                        class="form-select"

                        name="status">

                        <option value="1">Active</option>

                        <option value="0">Inactive</option>

                    </select>

                </div>

            </div>

        </div>

        <div class="row g-3 mt-0">

            <div class="col-12">

                <div class="field">

                    <label class="form-label">

                        Available Actions

                    </label>

                    <div class="buttons" id="actionChecks"></div>

                </div>

            </div>

        </div>

    </div>

    <div class="card-footer">

        <div class="buttons">

            <button

                class="btn btn-primary"

                id="saveButton"

                type="submit"

            >

                Save Menu

            </button>

            <a class="btn btn-outline-secondary" href="sidebar-list.php">

                Cancel

            </a>

        </div>

    </div>

</form>

</div>

<script src="assets/js/validation.js"></script>
<script src="assets/js/file-upload.js"></script>

<script>

(function () {

    "use strict";

    var form = document.getElementById("menuForm");

    var id = Number(

        new URLSearchParams(location.search).get("id") || 0

    );

    var actionMaster = [];

    var allMenus = [];

    var parentSelect =

        document.getElementById("parentMenu");

    var parentGlobal = null;

    var statusGlobal =

        GlobalSelect.init(

            "#menuStatus",

            { placeholder: "Select Status" }

        );

    function buildActions(selected) {

        selected = (selected || []).map(Number);

        var box =

            document.getElementById("actionChecks");

        box.innerHTML = "";

        var currentGroup = null;

        actionMaster.forEach(function (action) {

            if (currentGroup !== action.group_name) {

                currentGroup = action.group_name;

                var heading =

                    document.createElement("div");

                heading.className = "muted";

                heading.style.cssText =

                    "width:100%;font-weight:700;margin:8px 0 2px";

                heading.textContent = currentGroup;

                box.appendChild(heading);

            }

            var label =

                document.createElement("label");

            label.style.cssText =

                "display:inline-flex;align-items:center;gap:6px;" +

                "padding:9px 11px;border:1px solid var(--ui-border);" +

                "border-radius:8px;margin:0";

            label.title =

                action.purpose || "";

            var input =

                document.createElement("input");

            input.style.cssText =

                "width:auto;height:auto";

            input.type = "checkbox";

            input.name = "actions";

            input.value = String(action.id);

            input.checked =

                selected.indexOf(Number(action.id)) !== -1;

            if (Number(action.id) === 1) {

                input.checked = true;

                input.disabled = true;

            }

            label.appendChild(input);

            label.appendChild(

                document.createTextNode(

                    action.id + " - " + action.action_name

                )

            );

            box.appendChild(label);

        });

    }

    function childOfCurrent(candidate) {

        var seen = {};

        var current = candidate;

        while (

            current &&

            current.parent_id !== null &&

            !seen[current.id]

        ) {

            seen[current.id] = true;

            if (Number(current.parent_id) === id) {

                return true;

            }

            current = allMenus.find(function (menu) {

                return Number(menu.id) ===

                    Number(current.parent_id);

            });

        }

        return false;

    }

    function refreshParents(selected) {

        selected = String(selected || "");

        parentSelect.innerHTML = "";

        var root =

            document.createElement("option");

        root.value = "";

        root.textContent = "Main Menu";

        parentSelect.appendChild(root);

        /*

         * Every eligible menu can be selected as parent.

         */

        var subset = allMenus.filter(function (menu) {

            return Number(menu.id) !== id &&

                !childOfCurrent(menu);

        });

        var byId = {};

        subset.forEach(function (menu) {

            byId[menu.id] = menu;

        });

        subset.forEach(function (menu) {

            var option =

                document.createElement("option");

            option.value =

                String(menu.id);

            var depth = 0;

            var parent = byId[menu.parent_id];

            var seen = {};

            while (

                parent &&

                depth < 12 &&

                !seen[parent.id]

            ) {

                seen[parent.id] = true;

                depth++;

                parent =

                    byId[parent.parent_id];

            }

            option.textContent =

                (depth ? "— ".repeat(depth) : "") +

                menu.menu_name +

                (Number(menu.status) === 0

                    ? " (Inactive)"

                    : "");

            parentSelect.appendChild(option);

        });

        if (

            selected &&

            Array.prototype.some.call(

                parentSelect.options,

                function (option) {

                    return option.value === selected;

                }

            )

        ) {

            parentSelect.value = selected;

        }

        // Refresh options after loading menus.
        if (parentGlobal && typeof parentGlobal.destroy === "function") parentGlobal.destroy();
        parentGlobal = GlobalSelect.init(parentSelect, { placeholder: "Main Menu" });
        if (parentGlobal && typeof parentGlobal.selectValue === "function") parentGlobal.selectValue(parentSelect.value || "");
    }

    async function load() {

        try {

            var list =

                await App.api("api/menus.php");

            actionMaster =

                list.data.actions || [];

            allMenus =

                list.data.menus || [];

            if (!id) {

                refreshParents("");

                buildActions([1]);

                return;

            }

            document.getElementById("title").textContent =

                "Edit Sidebar Menu";

            var result =

                await App.api(

                    "api/menus.php?id=" +

                    encodeURIComponent(id)

                );

            actionMaster =

                result.data.actions ||

                actionMaster;

            var menu =

                result.data.menu;

            [

                "menu_name",

                "menu_path",

                "icon",

                "menu_image",

                "sort_order",

                "status"

            ].forEach(function (name) {

                if (form.elements[name]) {

                    form.elements[name].value =

                        menu[name] === null

                            ? ""

                            : menu[name];

                }

            });

            loadSavedMenuImage(menu.menu_image);

            statusGlobal.selectValue(

                String(

                    Number(menu.status) === 0

                        ? 0

                        : 1

                )

            );

            refreshParents(menu.parent_id);

            buildActions(

                String(

                    menu.available_action_ids || ""

                )

                .split(",")

                .filter(Boolean)

                .map(Number)

            );

        } catch (error) {

            App.showError(

                error,

                "Unable to load sidebar menu form."

            );

        }

    }

    // Reuse the ERP's common upload widget: drag/drop, thumbnails, preview modal,
    // and remove/replace behaviour. Never ask admins to type a file path.
    var menuImageUploader = FileUpload.init('#menuImageFile', {
        multiple: false,
        minFiles: 0,
        maxFiles: 1,
        minSizeMB: 0,
        maxSizeMB: 5,
        maxImageSizeMB: 5,
        allowedTypes: ['jpg', 'jpeg', 'png', 'webp', 'gif'],
        prompt: 'Drag and drop a submenu image here',
        chooseText: 'or click to choose',
        clearText: 'Remove image',
        removeInput: '#removeMenuImage'
    });

    function loadSavedMenuImage(path) {
        var url = String(path || '').trim();
        // The uploaded image is served from our own project. A full URL is
        // passed only for FileUpload's existing-file preview validation.
        if (/^(?:assets\/img\/menu\/[a-z0-9][a-z0-9_-]*\.(?:png|jpe?g|webp|gif|svg)|uploads\/menu-images\/[a-f0-9]{32}\.(?:png|jpe?g|webp|gif))$/i.test(url)) {
            menuImageUploader.setCurrentFile({url: new URL(url, location.href).href, name: url.split('/').pop()});
        } else {
            menuImageUploader.setCurrentFile(null);
        }
    }

    form.addEventListener(

        "submit",

        async function (event) {

            event.preventDefault();

            Validation.clearForm(form);

            if (!Validation.validateForm(form)) {

                return;

            }

            var actions = [1];

            Array.prototype.forEach.call(

                form.querySelectorAll(

                    'input[name="actions"]:checked'

                ),

                function (input) {

                    actions.push(

                        Number(input.value)

                    );

                }

            );

            actions =

                Array.from(

                    new Set(actions)

                )

                .sort(function (a, b) {

                    return a - b;

                });

            // A multipart POST also supports edits through the existing
            // request_method() _method=PUT convention (PHP parses $_FILES).
            // This saves image + menu in one request, rather than uploading
            // an orphaned file before the menu form is validated.
            var data = new FormData(form);
            if (id) {
                data.set('id', String(id));
                data.set('_method', 'PUT');
            }
            data.set('parent_id', parentSelect.value || '');
            data.set('available_action_ids', actions.join(','));
            data.delete('actions');

            var button =

                document.getElementById("saveButton");

            button.disabled = true;

            try {

                var result =

                    await App.api(

                        "api/menus.php",

                        {

                            method: "POST",

                            body: data

                        }

                    );

                showToast(

                    result.message,

                    {

                        type: "success",

                        duration: 2

                    }

                );

                if (App.clearSidebarCache) {

                    App.clearSidebarCache();

                }

                setTimeout(function () {

                    location.href =

                        "sidebar-list.php";

                }, 650);

            } catch (error) {

                App.showError(

                    error,

                    "Unable to save sidebar menu."

                );

                button.disabled = false;

            }

        }

    );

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
