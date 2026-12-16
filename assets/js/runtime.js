(function (window, document) {
    "use strict";

    // The common header may reload this asset with a content-based cache key.
    // Do not register duplicate handlers if the current runtime already loaded.
    if (window.AppRuntime && window.AppRuntime.workingDateRuntimeVersion === 1 &&
        typeof window.AppRuntime.workingScope === "function" &&
        typeof window.AppRuntime.workingDate === "function") return;

    var config = window.STARTER_CONFIG || {};
    var appKey = String(config.appKey || "business-erp").toLowerCase().replace(/[^a-z0-9_-]+/g, "-").replace(/^[-_]+|[-_]+$/g, "") || "business-erp";

    function key(name) {
        return appKey + "_" + String(name || "");
    }

    function event(name) {
        return appKey + ":" + String(name || "");
    }

    function safeJson(raw, fallback) {
        try { return raw ? JSON.parse(raw) : fallback; } catch (error) { return fallback; }
    }

    function actualToday() {
        var p = new Intl.DateTimeFormat('en-GB', {timeZone:'Asia/Kolkata',year:'numeric',month:'2-digit',day:'2-digit'}).formatToParts(new Date());
        var m = {}; p.forEach(function(x){m[x.type]=x.value;}); return m.year+'-'+m.month+'-'+m.day;
    }
    function workingScope() {
        try { var u = safeJson(localStorage.getItem(key('auth_user')), {}); if(localStorage.getItem(key('auth_token')) && Number(u.id)>0 && Number(u.branch_id)>0) return key('working_date_'+u.id+'_'+u.branch_id); } catch(e) {}
        return '';
    }
    function validWorkingDate(v) {
        return /^\d{4}-\d{2}-\d{2}$/.test(v||'') && v >= '2000-01-01' && v <= actualToday() && Number.isFinite(Date.parse(v)) && new Date(v).toISOString().slice(0,10)===v;
    }
    function workingDate() {
        try { var scope=workingScope(), d=scope?sessionStorage.getItem(scope):null; if(validWorkingDate(d))return d; } catch(e) {} return actualToday();
    }
    function setWorkingDate(v) {
        var scope=workingScope(); if(!scope || !validWorkingDate(v)) return false;
        try { if(v===actualToday())sessionStorage.removeItem(scope);else sessionStorage.setItem(scope,v); return true; } catch(e) {return false;}
    }
    function applyWorkingDates() {
        document.querySelectorAll('[data-working-date-default]').forEach(function(el){
            var d=workingDate(); if(el.dataset.workingDateDefault==='month')d=d.slice(0,7)+'-01';
            el.value=d; el.defaultValue=d;
        });
    }
    window.AppRuntime = Object.assign(window.AppRuntime || {}, {
        workingDateRuntimeVersion: 1,
        config: config,
        actualToday: actualToday,
        workingDate: workingDate,
        setWorkingDate: setWorkingDate,
        workingScope: workingScope,
        validWorkingDate: validWorkingDate,
        applyWorkingDates: applyWorkingDates,
        appKey: appKey,
        key: key,
        event: event,
        appName: String(config.appName || "Amirtham Integrated Management"),
        appSubtitle: String(config.appSubtitle || "Business Management Platform")
    });

    document.addEventListener("DOMContentLoaded", applyWorkingDates, {once:true});

    // Pre-paint state so sidebar/theme do not flash between page navigations.
    try {
        if (sessionStorage.getItem(key("sidebar_collapsed")) === "1" && window.innerWidth > 1024) {
            document.documentElement.classList.add("sidebar-precollapsed");
        }
    } catch (error) {}

    try {
        var appearance = sessionStorage.getItem(key("appearance")) || "light";
        document.documentElement.setAttribute("data-appearance", appearance === "dark" ? "dark" : "light");
        document.documentElement.setAttribute("data-ui-theme", String(config.uiTheme || "default"));
    } catch (error) {}

    // The platform database theme was rendered in STARTER_CONFIG above.
    // For authenticated users, reuse the last server-validated branch theme
    // BEFORE painting. theme.js then fetches the authoritative DB value.
    try {
        var token = localStorage.getItem(key("auth_token")) || "";
        if (token) {
            var user = safeJson(localStorage.getItem(key("auth_user")), {}) || {};
            var scope = Number(user.branch_id || 0) > 0
                ? String(Number(user.branch_id))
                : "platform";
            var cached = safeJson(
                localStorage.getItem(key("theme_color_v1_" + scope)),
                {}
            ) || {};
            var color = String(cached.theme_color ||
                (cached.css_variables && cached.css_variables["--primary"]) || "").trim();

            if (/^#[0-9a-fA-F]{6}$/.test(color)) {
                document.documentElement.style.setProperty("--primary", color);
            }
        }
    } catch (error) {}

})(window, document);
