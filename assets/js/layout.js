(function (window, document) {
    "use strict";

    var runtime = window.AppRuntime || { key: function (name) { return "amirtham_" + name; }, event: function (name) { return "amirtham:" + name; }, appName: "Amirtham Integrated Management" };
    var desktopSidebarCollapsed = false;
    var notificationTimer = null;
    var sidebarSessionKey = runtime.key("sidebar_collapsed");
    var sidebarMenuCachePrefix = runtime.key("sidebar_menu_");
    var flyoutCloseTimer = null;
    var activeMenuId = 0;

    function readSidebarSessionState() {
        try {
            return sessionStorage.getItem(sidebarSessionKey) === "1";
        } catch (error) {
            return false;
        }
    }

    function writeSidebarSessionState(collapsed) {
        try {
            sessionStorage.setItem(sidebarSessionKey, collapsed ? "1" : "0");
        } catch (error) {}
    }

    function iconName(value, fallback) {
        value = String(value || "").trim().toLowerCase();
        var aliases = {
            "mail-cog": "mail",
            "mail-settings": "mail"
        };
        value = aliases[value] || value;
        return /^[a-z0-9][a-z0-9-]*$/.test(value) ? value : (fallback || "circle");
    }

    function refreshIcons() {
        if (window.lucide && typeof window.lucide.createIcons === "function") {
            window.lucide.createIcons();
        }
    }

    function currentPagePath() {
        return (window.location.pathname.split("/").pop() || "dashboard.php").split("?")[0];
    }

    function pageMatches(path) {
        return currentPagePath() === String(path || "").split("?")[0];
    }

    function menuIsActive(item) {
        var selected = Number(document.documentElement.getAttribute('data-module-menu-id') || 0);
        if (currentPagePath() === 'module-dashboard.php' && selected > 0) {
            return Number(item && item.id || 0) === selected;
        }
        if (activeMenuId > 0) return Number(item && item.id || 0) === activeMenuId;
        return pageMatches(item && item.menu_path);
    }

    function usableHref(item) {
        var path = String(item.menu_path || "").trim();
        // Internal PHP routes only. Reject javascript:, absolute URLs and traversal.
        return /^(?:[a-z0-9_-]+\/)*[a-z0-9_-]+\.php(?:\?[a-z0-9_~%&=.-]*)?$/i.test(path)
            ? path : "#";
    }


    function isDesktopCollapsed() {
        return window.innerWidth > 1024 && document.body.classList.contains("sidebar-collapsed");
    }

    function itemHasActive(item) {
        if (menuIsActive(item)) return true;
        return (item.children || []).some(itemHasActive);
    }

    function sidebarCacheKey(user) {
        user = user || {};
        return sidebarMenuCachePrefix + [Number(user.id || 0), Number(user.role_id || 0), Number(user.branch_id || 0)].join("_");
    }

    function readSidebarMenuCache(user) {
        try {
            var raw = sessionStorage.getItem(sidebarCacheKey(user));
            var parsed = raw ? JSON.parse(raw) : null;
            return parsed && Array.isArray(parsed.menus) ? parsed : null;
        } catch (error) { return null; }
    }

    function writeSidebarMenuCache(user, menus) {
        try {
            sessionStorage.setItem(sidebarCacheKey(user), JSON.stringify({ menus: menus || [], saved_at: Date.now() }));
        } catch (error) {}
    }

    function cancelFlyoutClose() {
        if (flyoutCloseTimer) window.clearTimeout(flyoutCloseTimer);
        flyoutCloseTimer = null;
    }

    function hideSidebarFlyout(immediate) {
        var flyout = document.getElementById("sidebarFlyout");
        if (!flyout) return;
        cancelFlyoutClose();
        var close = function () {
            flyout.hidden = true;
            flyout.innerHTML = "";
            flyout.removeAttribute("data-open-for");
        };
        if (immediate) close();
        else flyoutCloseTimer = window.setTimeout(close, 140);
    }

    function buildFlyoutItems(items, container, depth) {
        depth = depth || 0;
        (items || []).forEach(function (item) {
            var children = item.children || [];
            if (children.length) {
                var heading = document.createElement("div");
                heading.className = "sidebar-flyout-group";
                heading.textContent = item.menu_name || "Menu";
                heading.style.setProperty("--flyout-depth", String(depth));
                container.appendChild(heading);
                buildFlyoutItems(children, container, depth + 1);
                return;
            }
            var link = document.createElement("a");
            link.className = "sidebar-flyout-link" + (menuIsActive(item) ? " active" : "");
            link.href = usableHref(item);
            link.style.setProperty("--flyout-depth", String(depth));
            link.innerHTML = '<i data-lucide="' + iconName(item.icon, "circle") + '"></i><span></span>';
            link.querySelector("span").textContent = item.menu_name || "Menu";
            if (link.getAttribute("href") === "#") link.addEventListener("click", function (event) { event.preventDefault(); });
            container.appendChild(link);
        });
    }

    function cssPixels(name, fallback) {
        var value = window.getComputedStyle(document.documentElement).getPropertyValue(name).trim();
        var parsed = parseFloat(value);
        return Number.isFinite(parsed) ? parsed : fallback;
    }

    function showSidebarFlyout(anchor, item) {
        if (!isDesktopCollapsed() || !(item.children || []).length) return;
        var flyout = document.getElementById("sidebarFlyout");
        var sidebar = document.getElementById("appSidebar");
        var topbar = document.querySelector(".topbar");
        if (!flyout || !sidebar || !anchor) return;

        cancelFlyoutClose();
        flyout.innerHTML = "";

        var title = document.createElement("div");
        title.className = "sidebar-flyout-title";
        title.textContent = item.menu_name || "Menu";
        flyout.appendChild(title);

        var body = document.createElement("div");
        body.className = "sidebar-flyout-body";
        buildFlyoutItems(item.children || [], body, 0);
        flyout.appendChild(body);

        flyout.hidden = false;
        flyout.dataset.openFor = String(item.id || item.menu_name || "menu");

        var sideRect = sidebar.getBoundingClientRect();
        var anchorRect = anchor.getBoundingClientRect();
        var topbarRect = topbar ? topbar.getBoundingClientRect() : null;
        var configuredTopbar = cssPixels("--topbar-height", 56);
        var configuredWidth = cssPixels("--submenu-width", 238);
        var gap = cssPixels("--submenu-gap", 8);
        var viewportGap = cssPixels("--viewport-gap", 8);

        var minTop = Math.max(viewportGap, topbarRect ? topbarRect.bottom + gap : configuredTopbar + gap);
        var maxWidth = Math.max(180, window.innerWidth - sideRect.right - (viewportGap * 2));
        var width = Math.min(configuredWidth, maxWidth);

        flyout.style.width = width + "px";
        flyout.style.left = Math.min(sideRect.right + gap, window.innerWidth - width - viewportGap) + "px";

        var availableHeight = Math.max(120, window.innerHeight - minTop - viewportGap);
        flyout.style.maxHeight = availableHeight + "px";

        var flyoutHeight = Math.min(flyout.scrollHeight, availableHeight);
        var top = Math.max(minTop, anchorRect.top - gap);
        var maxTop = window.innerHeight - flyoutHeight - viewportGap;
        top = Math.min(top, Math.max(minTop, maxTop));

        flyout.style.top = top + "px";
        refreshIcons();
    }

    function paintSidebarMenus(menus) {
        var menu = document.getElementById("appSidebarMenu");
        if (!menu) return;
        menu.innerHTML = "";
        if (!(menus || []).length) menu.innerHTML = '<div class="sidebar-loading">No permitted menus</div>';
        else renderMenus(menus, menu, 0);
        updateGlobalSearch(menus);
        // Other pages reuse the same permission-filtered sidebar data.
        document.dispatchEvent(new CustomEvent("fuel:sidebar-loaded", { detail: { menus: menus || [] } }));
    }

    function scrollActiveMenuIntoView() {
        var sidebarNav = document.getElementById("appSidebarMenu");
        if (!sidebarNav || isDesktopCollapsed()) return;

        window.requestAnimationFrame(function () {
            window.requestAnimationFrame(function () {
                var activeLink = sidebarNav.querySelector(".nav-link.active");
                if (!activeLink) return;

                var navRect = sidebarNav.getBoundingClientRect();
                var activeRect = activeLink.getBoundingClientRect();

                // Scroll only when the active item is outside the visible menu area.
                if (activeRect.top < navRect.top || activeRect.bottom > navRect.bottom) {
                    var targetScroll = sidebarNav.scrollTop +
                        (activeRect.top - navRect.top) -
                        (sidebarNav.clientHeight / 2) +
                        (activeRect.height / 2);

                    sidebarNav.scrollTo({
                        top: Math.max(0, targetScroll),
                        behavior: "auto"
                    });
                }
            });
        });
    }

    function closeMenuGroup(group) {
        if (!group) return;

        var directButton = null;
        var directSubmenu = null;

        Array.prototype.forEach.call(group.children || [], function (child) {
            if (!child.classList) return;
            if (child.classList.contains("nav-parent")) directButton = child;
            if (child.classList.contains("submenu")) directSubmenu = child;
        });

        if (directSubmenu) {
            directSubmenu.classList.remove("open");

            // Reset nested accordion state as well, so reopening starts clean.
            Array.prototype.forEach.call(directSubmenu.querySelectorAll(".submenu.open"), function (nestedSubmenu) {
                nestedSubmenu.classList.remove("open");
            });
            Array.prototype.forEach.call(directSubmenu.querySelectorAll('.nav-parent[aria-expanded="true"]'), function (nestedButton) {
                nestedButton.setAttribute("aria-expanded", "false");
            });
        }

        if (directButton) directButton.setAttribute("aria-expanded", "false");
        var toggle = group.querySelector(":scope > .nav-expand-toggle");
        if (toggle) toggle.setAttribute("aria-expanded", "false");
    }

    function closeSiblingMenus(target, currentGroup) {
        Array.prototype.forEach.call(target.children || [], function (otherGroup) {
            if (otherGroup === currentGroup) return;
            if (!otherGroup.classList || !otherGroup.classList.contains("nav-group")) return;
            closeMenuGroup(otherGroup);
        });
    }

    // Only FIRST-LEVEL items are displayed in the sidebar.
    // Permission-filtered child pages appear as cards in module-dashboard.php.
    function renderMenus(items, target, depth) {
        (items || []).forEach(function (item) {
            var children = item.children || [];
            var group = document.createElement('div');
            group.className = 'nav-group' + (itemHasActive(item) ? ' has-active' : '');
            var link = document.createElement('a');
            var parent = children.length > 0;
            link.className = (parent ? 'nav-parent nav-parent-dashboard' : 'nav-link') + (itemHasActive(item) ? ' active' : '');
            link.href = parent ? safeModuleHref(item) : usableHref(item);
            link.title = item.menu_name || 'Menu';
            link.innerHTML = '<i data-lucide="' + iconName(item.icon, parent ? 'layout-grid' : 'circle') + '"></i>' +
                '<span class="nav-label"></span>' + (parent ? '<i class="nav-chevron" data-lucide="chevron-right"></i>' : '');
            link.querySelector('.nav-label').textContent = item.menu_name || 'Menu';
            if (link.getAttribute('href') === '#') link.addEventListener('click', function (e) { e.preventDefault(); });
            group.appendChild(link);
            target.appendChild(group);
        });
        refreshIcons();
    }

    function safeModuleHref(item) {
        var url = String(item && item.module_url || '');
        return /^module-dashboard\.php\?section=[A-Za-z0-9_-]{16,512}$/.test(url) ? url : '#';
    }

    // Global search is populated ONLY from the current user's permitted menus.
    var globalNavigationItems = [];
    function listGlobalItems(menus) {
        var result = [];
        (menus || []).forEach(function (m) {
            var href = (m.children || []).length ? safeModuleHref(m) : usableHref(m);
            if (href !== '#') result.push({name:String(m.menu_name || 'Menu'),url:href});
            result.push.apply(result, listGlobalItems(m.children || []));
        });
        return result;
    }
    function updateGlobalSearch(menus) {
        globalNavigationItems = listGlobalItems(menus);
        renderGlobalSearch();
    }
    function renderGlobalSearch() {
        var input=document.getElementById('appGlobalNavSearch');
        var results=document.getElementById('appGlobalSearchResults');
        if (!input || !results) return;
        var q=input.value.trim().toLowerCase();
        results.innerHTML='';
        if (!q) { results.hidden=true;return; }
        var matches=globalNavigationItems.filter(function(m){return m.name.toLowerCase().includes(q);}).slice(0,8);
        if (!matches.length){var empty=document.createElement('div');empty.className='topbar-search-empty';empty.textContent='No permitted menus match your search.';results.appendChild(empty);}
        matches.forEach(function(m){var a=document.createElement('a');a.href=m.url;a.textContent=m.name;results.appendChild(a);});
        results.hidden=false;
    }

    function closeMobileSidebar() {
        var sidebar = document.getElementById("appSidebar");
        var overlay = document.getElementById("sidebarOverlay");
        if (sidebar) sidebar.classList.remove("open");
        if (overlay) overlay.classList.remove("open");
        document.body.style.overflow = "";
    }

    function openMobileSidebar() {
        var sidebar = document.getElementById("appSidebar");
        var overlay = document.getElementById("sidebarOverlay");
        if (sidebar) sidebar.classList.add("open");
        if (overlay) overlay.classList.add("open");
        document.body.style.overflow = "hidden";
    }

    function updateCollapseButton() {
        var button = document.getElementById("sidebarCollapseToggle");
        if (!button) return;

        var collapsed = document.body.classList.contains("sidebar-collapsed") && window.innerWidth > 1024;
        var mobileOpen = false;
        var sidebar = document.getElementById("appSidebar");

        if (window.innerWidth <= 1024 && sidebar) {
            mobileOpen = sidebar.classList.contains("open");
        }

        // Always use the three-line hamburger icon in the topbar.
        button.innerHTML = '<i data-lucide="menu"></i>';
        button.setAttribute("aria-expanded", window.innerWidth <= 1024 ? (mobileOpen ? "true" : "false") : (collapsed ? "false" : "true"));
        button.setAttribute("aria-label", window.innerWidth <= 1024 ? (mobileOpen ? "Close menu" : "Open menu") : (collapsed ? "Expand sidebar" : "Collapse sidebar"));
        button.setAttribute("title", window.innerWidth <= 1024 ? (mobileOpen ? "Close menu" : "Open menu") : (collapsed ? "Expand sidebar" : "Collapse sidebar"));
        refreshIcons();
    }

    function notifyLayoutChanged() {
        window.clearTimeout(notifyLayoutChanged.timer);
        notifyLayoutChanged.timer = window.setTimeout(function () {
            window.dispatchEvent(new CustomEvent(runtime.event("layout-resize")));
        }, 240);
    }

    function setSidebarCollapsed(collapsed) {
        if (window.innerWidth <= 1024) return;
        desktopSidebarCollapsed = Boolean(collapsed);
        document.body.classList.toggle("sidebar-collapsed", desktopSidebarCollapsed);
        hideSidebarFlyout(true);
        writeSidebarSessionState(desktopSidebarCollapsed);
        document.documentElement.classList.remove("sidebar-precollapsed");
        updateCollapseButton();
        notifyLayoutChanged();
    }

    function toggleDesktopSidebar() {
        setSidebarCollapsed(!document.body.classList.contains("sidebar-collapsed"));
    }

    function restoreDesktopSidebar() {
        if (window.innerWidth <= 1024) {
            document.body.classList.remove("sidebar-collapsed");
            document.documentElement.classList.remove("sidebar-precollapsed");
            updateCollapseButton();
            return;
        }
        desktopSidebarCollapsed = readSidebarSessionState();
        document.body.classList.toggle("sidebar-collapsed", desktopSidebarCollapsed);
        document.documentElement.classList.remove("sidebar-precollapsed");
        updateCollapseButton();
    }

    function closeDropdowns(except) {
        ["notificationMenu", "profileMenu"].forEach(function (id) {
            var menu = document.getElementById(id);
            if (menu && menu !== except) menu.classList.remove("open");
        });
        ["notificationButton", "profileButton"].forEach(function (id) {
            var btn = document.getElementById(id);
            if (btn) btn.setAttribute("aria-expanded", "false");
        });
    }

    function toggleDropdown(button, menu) {
        if (!button || !menu) return;
        var open = !menu.classList.contains("open");
        closeDropdowns(menu);
        menu.classList.toggle("open", open);
        button.setAttribute("aria-expanded", open ? "true" : "false");
    }

    function notificationSeenKey() {
        var user = window.App ? App.getUser() : {};
        return runtime.key("notifications_seen_") + String(user.id || 0);
    }

    function formatNotificationTime(value) {
        if (!value) return "";
        var parsed = new Date(String(value).replace(" ", "T"));
        if (isNaN(parsed.getTime())) return value;
        return parsed.toLocaleString("en-IN", { day: "2-digit", month: "short", hour: "2-digit", minute: "2-digit" });
    }

    function renderNotifications(items) {
        var list = document.getElementById("notificationList");
        var badge = document.getElementById("notificationBadge");
        if (!list || !badge) return;
        list.innerHTML = "";
        if (!(items || []).length) {
            list.innerHTML = '<div class="dropdown-empty"><i data-lucide="bell-off"></i><span>No notifications yet</span></div>';
            badge.classList.add("hidden");
            refreshIcons();
            return;
        }

        window.__appNotificationItems = items || [];
        var lastSeen = Number(localStorage.getItem(notificationSeenKey()) || 0);
        var latestId = 0;
        var unread = 0;
        items.forEach(function (item) {
            latestId = Math.max(latestId, Number(item.id || 0));
            if (Number(item.id || 0) > lastSeen) unread += 1;
            var row = document.createElement("div");
            row.className = "notification-item" + (Number(item.id || 0) > lastSeen ? " unread" : "");
            row.innerHTML = '<span class="notification-icon"><i data-lucide="' + iconName(item.icon, "activity") + '"></i></span>' +
                '<span class="notification-copy"><strong></strong><small></small></span>';
            row.querySelector("strong").textContent = item.message || "Activity updated";
            row.querySelector("small").textContent = formatNotificationTime(item.created_at);
            list.appendChild(row);
        });
        badge.dataset.latestId = String(latestId);
        if (unread > 0) {
            badge.textContent = unread > 99 ? "99+" : String(unread);
            badge.classList.remove("hidden");
        } else {
            badge.classList.add("hidden");
        }
        refreshIcons();
    }

    async function loadNotifications(silent) {
        if (!window.App || !App.getToken()) return;
        try {
            var result = await App.api("api/notifications.php?limit=10");
            renderNotifications(result.data.notifications || []);
        } catch (error) {
            if (!silent) App.showError(error, "Unable to load notifications.");
        }
    }

    function markNotificationsSeen() {
        var badge = document.getElementById("notificationBadge");
        var highest = Number(badge && badge.dataset.latestId || 0);
        if (highest > 0) localStorage.setItem(notificationSeenKey(), String(highest));
        var badgeEl = document.getElementById("notificationBadge");
        if (badgeEl) badgeEl.classList.add("hidden");
        Array.prototype.forEach.call(document.querySelectorAll(".notification-item.unread"), function (row) { row.classList.remove("unread"); });
    }

    async function initLayout() {
        if (!window.App || !App.requireAuth()) return;

        var cached = App.getUser();
        var userName = document.getElementById("appUserName");
        var roleName = document.getElementById("appRoleName");
        var branchText = document.getElementById("appCompanyBranch");
        var profileName = document.getElementById("profileMenuName");
        var profileEmail = document.getElementById("profileMenuEmail");

        function paintUser(user) {
            if (userName) userName.textContent = user.name || "User";
            if (roleName) roleName.textContent = user.role_name || "";
            if (branchText) branchText.textContent = [user.company_name, user.branch_name].filter(Boolean).join(" · ") || runtime.appName;
            if (profileName) profileName.textContent = user.name || "User";
            if (profileEmail) profileEmail.textContent = user.email || user.username || "";
        }
        paintUser(cached);
        var cachedMenus = readSidebarMenuCache(cached);
        if (cachedMenus) {
            paintSidebarMenus(cachedMenus.menus);
            scrollActiveMenuIntoView();
        }

        try {
            var result = await App.api(
                "api/sidebar.php?page=" + encodeURIComponent(currentPagePath())
            );
            activeMenuId = Number(result.data.active_menu_id || 0);
            var user = result.data.user || {};
            App.saveLogin(App.getToken(), user);
            paintUser(user);
            paintSidebarMenus(result.data.menus || []);
            scrollActiveMenuIntoView();
            writeSidebarMenuCache(user, result.data.menus || []);
            loadNotifications(true);
        } catch (error) {
            if (!cachedMenus) paintSidebarMenus([]);
            App.showError(error, "Unable to load application layout.");
        }
    }

    document.addEventListener("DOMContentLoaded", function () {
        restoreDesktopSidebar();

        var collapse = document.getElementById("sidebarCollapseToggle");
        var overlay = document.getElementById("sidebarOverlay");
        var logout = document.getElementById("appLogoutButton");
        var notificationButton = document.getElementById("notificationButton");
        var notificationMenu = document.getElementById("notificationMenu");
        var notificationRefresh = document.getElementById("notificationRefresh");
        var profileButton = document.getElementById("profileButton");
        var profileMenu = document.getElementById("profileMenu");
        var sidebarFlyout = document.getElementById("sidebarFlyout");
        var mobileSearchButton = document.getElementById('appMobileSearchButton');
        var globalSearchWrap = document.querySelector('.topbar-search-wrap');
        var globalSearch = document.getElementById('appGlobalNavSearch');
        var globalSearchResults = document.getElementById('appGlobalSearchResults');
        if (mobileSearchButton && globalSearchWrap) mobileSearchButton.addEventListener('click', function () {
            var opened = globalSearchWrap.classList.toggle('mobile-open');
            mobileSearchButton.setAttribute('aria-expanded', opened ? 'true' : 'false');
            if (opened && globalSearch) globalSearch.focus();
        });
        document.addEventListener('keydown',function(e) {
            var typing = e.target && (e.target.matches('input,textarea,select') || e.target.isContentEditable);
            if (!typing && (e.key === '/' || ((e.ctrlKey || e.metaKey) && e.key.toLowerCase() === 'k'))) {
                if (globalSearch && globalSearchWrap) {
                    e.preventDefault();
                    if (window.innerWidth <= 767) globalSearchWrap.classList.add('mobile-open');
                    globalSearch.focus();
                }
            }
        });
        if (globalSearch) {
            globalSearch.addEventListener('input', renderGlobalSearch);
            globalSearch.addEventListener('keydown', function (e) {
                if (e.key==='Escape' && globalSearchResults) globalSearchResults.hidden=true;
                if (e.key==='Enter' && globalSearchResults) {
                    var first=globalSearchResults.querySelector('a');
                    if (first) {e.preventDefault();window.location.href=first.href;}
                }
            });
        }


        if (overlay) overlay.addEventListener("click", function () {
            closeMobileSidebar();
            updateCollapseButton();
        });

        if (collapse) collapse.addEventListener("click", function () {
            if (window.innerWidth <= 1024) {
                var sidebar = document.getElementById("appSidebar");

                if (sidebar && sidebar.classList.contains("open")) {
                    closeMobileSidebar();
                } else {
                    openMobileSidebar();
                }

                updateCollapseButton();
                return;
            }

            toggleDesktopSidebar();
        });
        if (logout) logout.addEventListener("click", function () { App.logout(); });
        if (sidebarFlyout) {
            sidebarFlyout.addEventListener("mouseenter", cancelFlyoutClose);
            sidebarFlyout.addEventListener("mouseleave", function () { hideSidebarFlyout(false); });
        }

        if (profileButton && profileMenu) profileButton.addEventListener("click", function (event) {
            event.stopPropagation();
            toggleDropdown(profileButton, profileMenu);
        });
        if (notificationButton && notificationMenu) notificationButton.addEventListener("click", function (event) {
            event.stopPropagation();
            toggleDropdown(notificationButton, notificationMenu);
            if (notificationMenu.classList.contains("open")) {
                loadNotifications(true).then(markNotificationsSeen);
            }
        });
        if (notificationRefresh) notificationRefresh.addEventListener("click", function (event) {
            event.stopPropagation();
            loadNotifications(false);
        });

        document.addEventListener("click", function (event) {
            if (!event.target.closest(".top-dropdown")) closeDropdowns(null);
            if (!event.target.closest('.topbar-search-wrap') && !event.target.closest('#appMobileSearchButton')) {
                if (globalSearchResults) globalSearchResults.hidden=true;
                if (globalSearchWrap && window.innerWidth <= 767) globalSearchWrap.classList.remove('mobile-open');
                if (mobileSearchButton) mobileSearchButton.setAttribute('aria-expanded','false');
            }
            if (!event.target.closest(".sidebar-flyout") && !event.target.closest(".nav-parent")) hideSidebarFlyout(true);
        });
        document.addEventListener("keydown", function (event) {
            if (event.key === "Escape") {
                closeDropdowns(null);
                closeMobileSidebar();
                updateCollapseButton();
                hideSidebarFlyout(true);
            }
        });

        window.addEventListener("resize", function () {
            if (window.innerWidth > 1024) closeMobileSidebar();
            restoreDesktopSidebar();
            hideSidebarFlyout(true);
            notifyLayoutChanged();
        });

        notificationTimer = window.setInterval(function () { loadNotifications(true); }, 60000);
        window.addEventListener("beforeunload", function () { if (notificationTimer) window.clearInterval(notificationTimer); });

        initLayout();
        refreshIcons();
    });
})(window, document);
