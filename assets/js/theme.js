(function (window, document) {
    "use strict";

    var runtime = window.AppRuntime || {
        key: function (name) { return "erp_" + name; },
        event: function (name) { return "erp:" + name; }
    };

    var CACHE_PREFIX = runtime.key("theme_color_v1_");
    var appliedVariableNames = {};

    function scopeKey(branchId) {
        return CACHE_PREFIX + (Number(branchId || 0) > 0
            ? String(Number(branchId))
            : "platform");
    }

    function currentBranchId() {
        if (!window.App) return null;

        var user = App.getUser() || {};
        return Number(user.branch_id || 0) > 0
            ? Number(user.branch_id)
            : null;
    }

    function normalizeHex(value) {
        value = String(value || "").trim();

        if (/^#[0-9a-fA-F]{6}$/.test(value)) {
            return value.toLowerCase();
        }

        if (/^#[0-9a-fA-F]{3}$/.test(value)) {
            return (
                "#" +
                value[1] + value[1] +
                value[2] + value[2] +
                value[3] + value[3]
            ).toLowerCase();
        }

        return null;
    }

    function normalizeVariables(cssVariables) {
        var output = {};

        if (!cssVariables || typeof cssVariables !== "object") {
            return output;
        }

        Object.keys(cssVariables).forEach(function (name) {
            if (name !== "--primary") return;
            var clean = normalizeHex(cssVariables[name]);
            if (clean) output[name] = clean;
        });

        return output;
    }

    function clearCssVariables(names) {
        var root = document.documentElement;

        (names || Object.keys(appliedVariableNames)).forEach(function (name) {
            if (String(name).indexOf("--") !== 0) return;

            root.style.removeProperty(name);
            delete appliedVariableNames[name];
        });
    }

    function applyCssVariables(cssVariables, replace) {
        var values = normalizeVariables(cssVariables);
        var root = document.documentElement;

        if (replace) {
            clearCssVariables();
        }

        Object.keys(values).forEach(function (name) {
            root.style.setProperty(name, values[name]);
            appliedVariableNames[name] = true;
        });
    }

    function setThemeColor(color) {
        var normalized = normalizeHex(color);

        if (!normalized) {
            return null;
        }

        document.documentElement.style.setProperty("--primary", normalized);
        appliedVariableNames["--primary"] = true;

        var meta = document.querySelector('meta[name="theme-color"]');
        if (meta) {
            meta.setAttribute("content", normalized);
        }

        return normalized;
    }

    function computedValue(name) {
        return window.getComputedStyle(document.documentElement)
            .getPropertyValue(name)
            .trim();
    }

    function computedHex(name) {
        var value = computedValue(name);

        if (/^#[0-9a-fA-F]{6}$/.test(value)) {
            return value.toLowerCase();
        }

        var probe = document.createElement("span");
        probe.style.position = "fixed";
        probe.style.visibility = "hidden";
        probe.style.color = "var(" + name + ")";
        document.body.appendChild(probe);

        var rgb = window.getComputedStyle(probe).color;
        probe.remove();

        var match = rgb.match(
            /^rgba?\((\d+),\s*(\d+),\s*(\d+)/i
        );

        if (!match) {
            return value;
        }

        return "#" + [match[1], match[2], match[3]]
            .map(function (part) {
                return Number(part)
                    .toString(16)
                    .padStart(2, "0");
            })
            .join("");
    }

    function payloadColor(payload) {
        payload = payload || {};

        return normalizeHex(
            payload.theme_color ||
            (payload.values && payload.values.theme_color) ||
            (payload.css_variables && payload.css_variables["--primary"])
        );
    }

    function cacheTheme(branchId, payload) {
        try {
            var color = payloadColor(payload);

            if (!color) return;

            localStorage.setItem(
                scopeKey(branchId),
                JSON.stringify({
                    theme_color: color,
                    css_variables: {
                        "--primary": color
                    }
                })
            );
        } catch (error) {}
    }

    function readCache(branchId) {
        try {
            var parsed = JSON.parse(
                localStorage.getItem(scopeKey(branchId)) || "{}"
            ) || {};

            var color = payloadColor(parsed);

            return color
                ? {
                    theme_color: color,
                    css_variables: {"--primary": color}
                }
                : null;
        } catch (error) {
            return null;
        }
    }

    function applyPayload(payload, replace) {
        payload = payload || {};

        var color = payloadColor(payload);

        if (replace) {
            clearCssVariables();
        }

        if (color) {
            setThemeColor(color);
        }

        document.documentElement.setAttribute(
            "data-theme-preset",
            "single"
        );

        document.dispatchEvent(
            new CustomEvent(runtime.event("theme-applied"), {
                detail: payload
            })
        );
    }

    async function loadCurrent(force) {
        if (!window.App || !App.getToken()) {
            return null;
        }

        var branchId = currentBranchId();

        if (!force) {
            var cached = readCache(branchId);
            if (cached) {
                applyPayload(cached, true);
            }
        }

        try {
            var result = await App.api("api/theme-settings.php");

            applyPayload(result.data, true);
            cacheTheme(result.data.branch_id, result.data);

            document.dispatchEvent(
                new CustomEvent(runtime.event("theme-loaded"), {
                    detail: result.data
                })
            );

            return result.data;
        } catch (error) {
            if (window.App) {
                App.showError(error, "Unable to load theme.");
            }

            return null;
        }
    }

    /* Compatibility helpers retained for existing code. */
    function setPreset() {
        document.documentElement.setAttribute(
            "data-theme-preset",
            "single"
        );
        return "single";
    }

    function currentPreset() {
        return "single";
    }

    function applyValues(values) {
        values = values || {};

        if (values.theme_color) {
            setThemeColor(values.theme_color);
        }
    }

    window.Theme = {
        version: "branch-database-v3",
        applyCssVariables: applyCssVariables,
        clearCssVariables: clearCssVariables,
        applyValues: applyValues,
        setThemeColor: setThemeColor,
        setPreset: setPreset,
        currentPreset: currentPreset,
        computedValue: computedValue,
        computedHex: computedHex,
        applyPayload: applyPayload,
        loadCurrent: loadCurrent,
        cacheTheme: cacheTheme,
        currentBranchId: currentBranchId
    };

    if (document.readyState === "loading") {
        document.addEventListener(
            "DOMContentLoaded",
            function () { loadCurrent(false); },
            { once: true }
        );
    } else {
        loadCurrent(false);
    }

})(window, document);
