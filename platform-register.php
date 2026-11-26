<?php
declare(strict_types=1);

require_once __DIR__ . '/include/web-config.php';
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width,initial-scale=1">
    <meta name="theme-color" content="<?php echo web_h(app_theme_color()); ?>">
    <title>Initial Platform Owner Registration · <?php echo web_h(app_name()); ?></title>

    <?php render_frontend_config_script(); ?>

    <script src="assets/js/runtime.js"></script>

    <link rel="stylesheet" href="assets/css/style.css">
</head>

<body class="auth-page">

<main class="container py-4">

    <div class="card shadow-sm mx-auto" style="max-width:760px">

        <div class="card-header">
            <div>
                <h1 class="h5 mb-1">Register Platform Owner</h1>
                <p class="mb-0 text-body-secondary">
                    This one-time form creates the first platform account and initializes the reusable system masters.
                </p>
            </div>
        </div>

        <div class="card-body">

            <div
                class="alert alert-info d-none"
                id="registrationNotice"
                role="alert"
            ></div>

            <form id="registerForm" novalidate>

                <div class="row row-cols-1 row-cols-md-2 g-3">

                    <div class="col">
                        <div class="auth-field">
                            <label class="form-label" for="name">Full Name</label>
                            <input
                                class="form-control"
                                id="name"
                                name="name"
                                type="text"
                                autocomplete="name"
                                required
                                data-required-message="Full name is required."
                            >
                        </div>
                    </div>

                    <div class="col">
                        <div class="auth-field">
                            <label class="form-label" for="username">Username</label>
                            <input
                                class="form-control"
                                id="username"
                                name="username"
                                type="text"
                                autocomplete="username"
                                required
                                data-required-message="Username is required."
                            >
                        </div>
                    </div>

                    <div class="col">
                        <div class="auth-field">
                            <label class="form-label" for="mobile">Mobile</label>
                            <input
                                class="form-control"
                                id="mobile"
                                name="mobile"
                                type="text"
                                inputmode="numeric"
                                maxlength="10"
                                data-validation="mobile"
                            >
                        </div>
                    </div>

                    <div class="col">
                        <div class="auth-field">
                            <label class="form-label" for="email">Email</label>
                            <input
                                class="form-control"
                                id="email"
                                name="email"
                                type="text"
                                inputmode="email"
                                autocomplete="email"
                                data-validation="email"
                                required
                            >
                        </div>
                    </div>

                    <div class="col">
                        <div class="auth-field">
                            <label class="form-label" for="password">Password</label>

                            <div class="password-wrap">
                                <input
                                    class="form-control"
                                    id="password"
                                    name="password"
                                    type="password"
                                    autocomplete="new-password"
                                    data-validation="password"
                                    required
                                >

                                <button
                                    class="password-toggle"
                                    type="button"
                                    data-password-toggle="password"
                                    aria-label="Show password"
                                ></button>
                            </div>
                        </div>
                    </div>

                    <div class="col">
                        <div class="auth-field">
                            <label class="form-label" for="confirmPassword">Confirm Password</label>

                            <div class="password-wrap">
                                <input
                                    class="form-control"
                                    id="confirmPassword"
                                    name="confirmPassword"
                                    type="password"
                                    autocomplete="new-password"
                                    required
                                >

                                <button
                                    class="password-toggle"
                                    type="button"
                                    data-password-toggle="confirmPassword"
                                    aria-label="Show password"
                                ></button>
                            </div>
                        </div>
                    </div>

                </div>

                <div class="d-flex justify-content-end mt-3">
                    <button
                        class="btn btn-primary"
                        id="registerButton"
                        type="submit"
                    >
                        Create Platform Owner
                    </button>
                </div>

            </form>

        </div>

        <div class="card-footer">
            <a href="login.php">Back to Login</a>
        </div>

    </div>

</main>

<script src="assets/js/toaster.js"></script>
<script src="assets/js/app.js"></script>
<script src="assets/js/validation.js"></script>

<script>
(function () {
    "use strict";

    var form = document.getElementById("registerForm");
    var button = document.getElementById("registerButton");
    var notice = document.getElementById("registrationNotice");

    async function checkAvailability() {
        try {
            var result = await App.api(
                "api/platform-register.php",
                { auth: false }
            );

            if (
                result.success &&
                !result.data.registration_available
            ) {
                form.classList.add("d-none");
                notice.classList.remove("d-none");
                notice.textContent =
                    "Platform Owner is already registered. Please use the login page.";
            }
        } catch (error) {
            App.showError(
                error,
                "Unable to check registration status."
            );
        }
    }

    form.addEventListener("submit", async function (event) {
        event.preventDefault();

        Validation.clearForm(form);

        if (!Validation.validateForm(form)) {
            return;
        }

        if (form.password.value !== form.confirmPassword.value) {
            showToast("Passwords do not match.", {
                type: "warning",
                duration: 4
            });

            form.confirmPassword.focus();
            return;
        }

        button.disabled = true;
        button.textContent = "Creating account...";

        try {
            var result = await App.api(
                "api/platform-register.php",
                {
                    method: "POST",
                    auth: false,
                    body: {
                        name: form.name.value.trim(),
                        username: form.username.value.trim(),
                        email: form.email.value.trim(),
                        mobile: form.mobile.value.trim(),
                        password: form.password.value
                    }
                }
            );

            showToast(result.message, {
                type: "success",
                duration: 2
            });

            window.setTimeout(function () {
                window.location.href = "login.php";
            }, 700);
        } catch (error) {
            Validation.applyErrors(form, error.errors || {});
            App.showError(error, "Unable to register.");
        } finally {
            button.disabled = false;
            button.textContent = "Create Platform Owner";
        }
    });

    checkAvailability();
})();
</script>

</body>
</html>
