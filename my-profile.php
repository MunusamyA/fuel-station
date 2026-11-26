<?php
require_once __DIR__ . '/include/web-config.php';

$pageTitle = 'My Profile';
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
<script src="assets/js/validation.js"></script>

<div class="page-head">
    <div>
        <h1>My Profile</h1>
        <p>Update your personal details and optionally change your password.</p>
    </div>
</div>

<div class="card form-card mx-auto" style="max-width:960px">

<form id="profileForm" novalidate>

    <div class="card-header">
        <div>
            <h2>Profile Details</h2>
            <p>Update your account information and security details.</p>
        </div>
    </div>

    <div class="card-body">

        <h3 class="h6 mb-3">Account</h3>

        <div class="row row-cols-1 row-cols-md-2 g-3">

            <div class="col">
                <div class="field">
                    <label class="form-label" for="profileName">Name</label>
                    <input
                        class="form-control"
                        id="profileName"
                        name="name"
                        type="text"
                        required
                        data-required-message="Name is required."
                    >
                </div>
            </div>

            <div class="col">
                <div class="field">
                    <label class="form-label" for="profileUsername">Username</label>
                    <input
                        class="form-control"
                        id="profileUsername"
                        name="username"
                        type="text"
                        readonly
                    >
                </div>
            </div>

            <div class="col">
                <div class="field">
                    <label class="form-label" for="profileEmail">Email</label>
                    <input
                        class="form-control"
                        id="profileEmail"
                        name="email"
                        type="text"
                        inputmode="email"
                        data-validation="email"
                    >
                </div>
            </div>

            <div class="col">
                <div class="field">
                    <label class="form-label" for="profileMobile">Mobile</label>
                    <input
                        class="form-control"
                        id="profileMobile"
                        name="mobile"
                        type="text"
                        inputmode="numeric"
                        maxlength="10"
                        data-validation="mobile"
                    >
                </div>
            </div>

            <div class="col">
                <div class="field">
                    <label class="form-label" for="profileRole">Role</label>
                    <input
                        class="form-control"
                        id="profileRole"
                        type="text"
                        readonly
                    >
                </div>
            </div>

            <div class="col">
                <div class="field">
                    <label class="form-label" for="profileScope">Company / Branch</label>
                    <input
                        class="form-control"
                        id="profileScope"
                        type="text"
                        readonly
                    >
                </div>
            </div>

        </div>

        <hr class="my-4">

        <h3 class="h6 mb-3">Security</h3>

        <div class="row g-3">
            <div class="col-12 col-md-6">
                <div class="field">
                    <label class="form-label" for="profileCurrentPassword">Current Password</label>
                    <input class="form-control" id="profileCurrentPassword" name="current_password"
                        type="password" autocomplete="current-password"
                        placeholder="Required only when changing password">
                </div>
            </div>
            <div class="col-12 col-md-6">
                <div class="field">
                    <label class="form-label" for="profilePassword">
                        New Password
                    </label>

                    <div class="password-wrap">
                        <input
                            class="form-control"
                            id="profilePassword"
                            name="password"
                            type="password"
                            autocomplete="new-password"
                            data-validation="password"
                        >

                        <button
                            class="password-toggle"
                            type="button"
                            data-password-toggle="profilePassword"
                            aria-label="Show password"
                        ></button>
                    </div>

                    <small class="text-body-secondary">
                        Leave blank to keep your current password.
                    </small>
                </div>
            </div>
        </div>

    </div>

    <div class="card-footer">
        <div class="d-flex justify-content-end">
            <button
                class="btn btn-primary"
                id="profileSave"
                type="submit"
            >
                <i data-lucide="save"></i>
                Save Profile
            </button>
        </div>
    </div>

</form>

</div>

<script>
(function () {
    "use strict";

    var form = document.getElementById("profileForm");
    var button = document.getElementById("profileSave");

    function fill(profile) {
        form.name.value = profile.name || "";
        form.username.value = profile.username || "";
        form.email.value = profile.email || "";
        form.mobile.value = profile.mobile || "";

        document.getElementById("profileRole").value =
            profile.role_name || "";

        document.getElementById("profileScope").value =
            [profile.company_name, profile.branch_name]
                .filter(Boolean)
                .join(" · ") || "Platform";
    }

    async function load() {
        try {
            var result = await App.api("api/profile.php");
            fill(result.data.profile);
        } catch (error) {
            App.showError(error, "Unable to load profile.");
        }
    }

    form.addEventListener("submit", async function (event) {
        event.preventDefault();

        Validation.clearForm(form);

        if (!Validation.validateForm(form)) {
            return;
        }

        button.disabled = true;

        try {
            var body = {
                name: form.name.value.trim(),
                email: form.email.value.trim(),
                mobile: form.mobile.value.trim(),
                password: form.password.value,
                current_password: form.current_password.value
            };

            var result = await App.api(
                "api/profile.php",
                {
                    method: "PUT",
                    body: body
                }
            );

            fill(result.data.profile);
            form.password.value = "";
            form.current_password.value = "";

            var user = App.getUser();

            user.name = result.data.profile.name;
            user.email = result.data.profile.email;
            user.mobile = result.data.profile.mobile;

            App.saveLogin(
                result.data.token || App.getToken(),
                user
            );

            var userName =
                document.getElementById("appUserName");

            if (userName) {
                userName.textContent = user.name;
            }

            showToast(result.message, {
                type: "success",
                duration: 3
            });
        } catch (error) {
            Validation.applyErrors(
                form,
                error.errors || {}
            );

            App.showError(
                error,
                "Unable to update profile."
            );
        } finally {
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
