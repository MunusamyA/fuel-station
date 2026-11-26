<?php
require_once __DIR__ . '/include/web-config.php';

$pageTitle = 'Sidebar Menus';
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

<div class="page-head">
    <div>
        <h1>Sidebar Menu List</h1>
        <p>Manage sidebar hierarchy, paths, order and available actions.</p>
    </div>

    <a
        class="btn btn-primary"
        id="addButton"
        href="sidebar-form.php"
    >
        <i data-lucide="plus"></i>
        Add Menu
    </a>
</div>

<div class="card table-card">

    <div class="table-scroll">

        <table class="table align-middle mb-0 data-table">

            <thead>
                <tr>
                    <th>Order</th>
                    <th>Menu</th>
                    <th>Parent</th>
                    <th>Path</th>
                    <th>Available Actions</th>
                    <th>Status</th>
                    <th>Actions</th>
                </tr>
            </thead>

            <tbody id="menuRows">
                <tr>
                    <td colspan="7" class="text-center text-body-secondary py-4">
                        Loading...
                    </td>
                </tr>
            </tbody>

        </table>

    </div>

</div>

<script>
(function () {
    "use strict";

    var allowed = [];
    var menus = [];

    function has(id) {
        return allowed.indexOf(Number(id)) !== -1;
    }

    function icons() {
        if (window.lucide) {
            window.lucide.createIcons();
        }
    }

    function emptyRow(message) {
        return (
            '<tr>' +
                '<td colspan="7" class="text-center text-body-secondary py-4">' +
                    message +
                '</td>' +
            '</tr>'
        );
    }

    function draw() {
        var body = document.getElementById("menuRows");
        body.innerHTML = "";

        menus.forEach(function (menu) {
            var row = document.createElement("tr");

            [
                menu.sort_order,
                menu.menu_name,
                menu.parent_name || "Main Menu",
                menu.menu_path,
                menu.available_action_ids
            ].forEach(function (item) {
                var cell = document.createElement("td");
                cell.textContent = item === null ? "" : item;
                row.appendChild(cell);
            });

            var status = document.createElement("td");
            status.innerHTML =
                Number(menu.status) === 1
                    ? '<span class="dt-status active">Active</span>'
                    : '<span class="dt-status inactive">Inactive</span>';
            row.appendChild(status);

            var actions = document.createElement("td");
            actions.className = "table-action-icons";

            if (has(3)) {
                var editAction = App.createIconAction({
                    href: "sidebar-form.php?id=" + menu.id,
                    icon: "pencil",
                    label: "Edit menu"
                });

                editAction.classList.add("edit");
                actions.appendChild(editAction);
            }

            row.appendChild(actions);
            body.appendChild(row);
        });

        if (!menus.length) {
            body.innerHTML = emptyRow("No menus found.");
        }

        icons();
    }

    async function load() {
        try {
            var result = await App.api("api/menus.php");

            allowed = (result.data.allowed_actions || []).map(Number);
            menus = result.data.menus || [];

            document.getElementById("addButton").style.display =
                has(2) ? "inline-flex" : "none";

            draw();
        } catch (error) {
            document.getElementById("menuRows").innerHTML =
                emptyRow("Unable to load menus.");

            App.showError(error, "Unable to load menus.");
        }
    }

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
