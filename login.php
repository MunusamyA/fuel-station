<?php
declare(strict_types=1);

require_once __DIR__ . '/include/web-config.php';

/* The login page has no authenticated branch yet.
 * app_theme_color() reads the Platform Default theme_color in app_settings,
 * falling back to --primary / #2563EB if missing or invalid.
 * After login, theme.js uses the authenticated user's branch automatically.
 */
$loginThemeColor = app_theme_color();

?>
<!doctype html>
<html
    lang="en"
    style="--primary: <?php echo web_h($loginThemeColor); ?>;"
>
<head>
    <meta charset="utf-8">

    <meta
        name="viewport"
        content="width=device-width, initial-scale=1"
    >

    <meta
        name="theme-color"
        content="<?php echo web_h($loginThemeColor); ?>"
    >

    <title>
        Login · <?php echo web_h(app_name()); ?>
    </title>

    <?php render_frontend_config_script(); ?>

    <!--
        runtime.js runs before paint.
        It restores appearance (light/dark) and other UI runtime state.
    -->
    <script src="assets/js/runtime.js"></script>

    <!-- Main reusable ERP design system -->
    <link rel="stylesheet" href="assets/css/style.css">
</head>

<body class="auth-page">

<main class="auth-grid">

    <!-- ================================================================
         BRAND PANEL
         ================================================================ -->
    <section class="auth-brand" aria-label="<?php echo web_h(app_name()); ?>">

        <div class="auth-brand-mark">
            <?php echo web_h(substr(app_short_name(), 0, 3)); ?>
        </div>

        <h1>
            <?php echo web_h(app_name()); ?>
        </h1>

        <p class="auth-sub">
            <?php echo web_h(app_subtitle()); ?>
        </p>

    </section>


    <!-- ================================================================
         LOGIN PANEL
         ================================================================ -->
    <section class="auth-card">

        <h2>Welcome back</h2>

        <p>
            Sign in using your username and password.
        </p>

        <form
            id="loginForm"
            novalidate
        >

            <!-- Username -->
            <div class="auth-field">

                <label for="username">
                    Username
                </label>

                <input
                    id="username"
                    name="username"
                    class="form-control"
                    type="text"
                    autocomplete="username"
                    required
                    data-required-message="Username is required."
                    placeholder="Enter your username"
                >

            </div>


            <!-- Password -->
            <div class="auth-field">

                <label for="password">
                    Password
                </label>

                <div class="password-wrap">

                    <input
                        id="password"
                        name="password"
                        class="form-control"
                        type="password"
                        autocomplete="current-password"
                        required
                        data-required-message="Password is required."
                        placeholder="Enter your password"
                    >

                    <button
                        class="password-toggle"
                        type="button"
                        data-password-toggle="password"
                        aria-label="Show password"
                    ></button>

                </div>

            </div>


            <!-- Login -->
            <button
                class="btn btn-primary auth-submit"
                id="loginButton"
                type="submit"
            >
                Login
            </button>

        </form>


        <div class="auth-footer">
            First installation?
            <a href="platform-register.php">
                Register Platform Owner
            </a>
        </div>

    </section>

</main>


<!-- ======================================================================
     FUEL STATION ERP LOGIN FUNCTIONAL LOGIC
     ====================================================================== -->

<script src="assets/js/toaster.js"></script>
<script src="assets/js/app.js"></script>
<script src="assets/js/validation.js"></script>

<script>
(function () {
    "use strict";

    var form = document.getElementById("loginForm");
    var button = document.getElementById("loginButton");

    var runtime = window.AppRuntime || {
        key: function (name) {
            return "fuel_station_" + name;
        }
    };

    var logoutKey = runtime.key("logout_message");


    /* --------------------------------------------------------------
       SHOW LOGOUT MESSAGE
       -------------------------------------------------------------- */
    var logoutMessage = sessionStorage.getItem(logoutKey);

    if (logoutMessage) {
        sessionStorage.removeItem(logoutKey);

        showToast(logoutMessage, {
            type: "info",
            duration: 3
        });
    }


    /* --------------------------------------------------------------
       LOGIN
       -------------------------------------------------------------- */
    form.addEventListener("submit", async function (event) {

        event.preventDefault();

        if (!Validation.validateForm(form)) {
            return;
        }

        button.disabled = true;
        button.textContent = "Signing in...";

        try {

            var result = await App.api("api/login.php", {
                method: "POST",
                auth: false,
                body: {
                    username: form.username.value.trim(),
                    password: form.password.value
                }
            });

            /*
             * Existing token authentication is preserved.
             */
            App.saveLogin(
                result.data.token,
                result.data.user
            );

            // Apply DB-resolved theme to the very first Dashboard paint.
            // runtime.js reads the same cache key before the page is drawn.
            try {
                var color = String(result.data.theme_color || "").trim();
                var branchId = Number(result.data.user.branch_id || 0);
                var scope = branchId > 0 ? String(branchId) : "platform";
                if (/^#[0-9a-fA-F]{6}$/.test(color)) {
                    localStorage.setItem(
                        runtime.key("theme_color_v1_" + scope),
                        JSON.stringify({
                            theme_color: color.toLowerCase(),
                            css_variables: {"--primary": color.toLowerCase()}
                        })
                    );
                    document.documentElement.style.setProperty("--primary", color);
                }
            } catch (error) {}

            showToast(result.message, {
                type: "success",
                duration: 2
            });

            window.setTimeout(function () {
                window.location.href = "dashboard.php";
            }, 500);

        } catch (error) {

            App.showError(
                error,
                "Unable to connect to the server."
            );

        } finally {

            button.disabled = false;
            button.textContent = "Login";

        }

    });

})();
</script>

</body>
</html>
