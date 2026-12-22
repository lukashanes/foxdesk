/**
 * FoxDesk - Header JS (sidebar, dropdowns, theme)
 * Extracted from includes/header.php for defer loading
 */

/* =============================
   Sidebar Management
   ============================= */

function setSidebarOpen(isOpen) {
    var sidebar = document.getElementById('sidebar');
    var overlay = document.getElementById('sidebar-overlay');
    if (!sidebar || !overlay) return;

    sidebar.classList.toggle('open', isOpen);
    overlay.classList.toggle('open', isOpen);
    document.body.classList.toggle('overflow-hidden', isOpen);

    // Update aria-expanded on mobile menu button
    var mobileMenuBtn = document.getElementById('mobile-menu-btn');
    if (mobileMenuBtn) mobileMenuBtn.setAttribute('aria-expanded', isOpen ? 'true' : 'false');
    if (mobileMenuBtn && mobileMenuBtn.getClientRects().length) {
        if (isOpen) {
            var firstControl = sidebar.querySelector('button, a[href]');
            if (firstControl) firstControl.focus();
        } else if (sidebar.contains(document.activeElement)) {
            mobileMenuBtn.focus();
        }
    }

    try {
        localStorage.setItem('sidebar_open', isOpen ? '1' : '0');
    } catch (e) {}
}

function toggleSidebar(forceState) {
    var sidebar = document.getElementById('sidebar');
    if (!sidebar) return;
    var shouldOpen = typeof forceState === 'boolean' ? forceState : !sidebar.classList.contains('open');
    setSidebarOpen(shouldOpen);
}

document.addEventListener('keydown', function (event) {
    var sidebar = document.getElementById('sidebar');
    var mobileMenuBtn = document.getElementById('mobile-menu-btn');
    if (!sidebar || !sidebar.classList.contains('open') || !mobileMenuBtn || !mobileMenuBtn.getClientRects().length) return;
    if (event.key === 'Escape') {
        event.preventDefault();
        setSidebarOpen(false);
        mobileMenuBtn.focus();
        return;
    }
    if (event.key !== 'Tab') return;
    var controls = Array.prototype.filter.call(sidebar.querySelectorAll('a[href], button:not([disabled]), input:not([disabled]), select:not([disabled]), [tabindex="0"]'), function (element) {
        return element.getClientRects().length > 0;
    });
    if (!controls.length) return;
    var first = controls[0];
    var last = controls[controls.length - 1];
    if (event.shiftKey && (document.activeElement === first || !sidebar.contains(document.activeElement))) {
        event.preventDefault();
        last.focus();
    } else if (!event.shiftKey && (document.activeElement === last || !sidebar.contains(document.activeElement))) {
        event.preventDefault();
        first.focus();
    }
});

function setSidebarCompact(isCompact, persist) {
    var sidebar = document.getElementById('sidebar');
    var mainContent = document.getElementById('main-content');
    var button = document.getElementById('sidebar-collapse-btn');
    var shouldCompact = !!isCompact && window.innerWidth >= 1025;
    var compactWidth = '76px';
    if (window.getAppShellVar) {
        compactWidth = window.getAppShellVar('--app-sidebar-compact-width', compactWidth);
    } else {
        compactWidth = getComputedStyle(document.documentElement).getPropertyValue('--app-sidebar-compact-width').trim() || compactWidth;
    }

    document.body.classList.toggle('sidebar-compact', shouldCompact);
    if (sidebar) {
        sidebar.classList.toggle('is-compact', shouldCompact);
        sidebar.style.width = shouldCompact ? compactWidth : '';
    }
    if (window.syncSidebarCompactLayout) window.syncSidebarCompactLayout();

    if (button) {
        var expandedIcon = button.querySelector('.sidebar-collapse-icon-expanded');
        var collapsedIcon = button.querySelector('.sidebar-collapse-icon-collapsed');
        var label = shouldCompact
            ? (button.dataset.expandLabel || 'Expand sidebar')
            : (button.dataset.collapseLabel || 'Collapse sidebar');
        button.setAttribute('aria-pressed', shouldCompact ? 'true' : 'false');
        button.setAttribute('aria-label', label);
        button.setAttribute('title', label);
        if (expandedIcon) expandedIcon.classList.toggle('hidden', shouldCompact);
        if (collapsedIcon) collapsedIcon.classList.toggle('hidden', !shouldCompact);
    }

    if (persist !== false && window.innerWidth >= 1025) {
        try {
            localStorage.setItem('sidebar_compact', shouldCompact ? '1' : '0');
        } catch (e) {}
    }
}

function toggleSidebarCompact(forceState) {
    var shouldCompact = typeof forceState === 'boolean'
        ? forceState
        : !document.body.classList.contains('sidebar-compact');
    setSidebarCompact(shouldCompact, true);
}

function applySidebarCompactPreference() {
    if (window.innerWidth < 1025) {
        setSidebarCompact(false, false);
        return;
    }
    try {
        // Flight deck UI: the icon rail is the default until the user expands it. The demo opens with labels.
        var stored = localStorage.getItem('sidebar_compact');
        var expandedByDefault = document.body.dataset.sidebarDefault === 'expanded';
        setSidebarCompact(stored === null ? !expandedByDefault : stored !== '0', false);
    } catch (e) {
        setSidebarCompact(false, false);
    }
}

function applySidebarPreference() {
    var sidebar = document.getElementById('sidebar');
    if (!sidebar) return;
    if (window.innerWidth >= 1025) {
        setSidebarOpen(false);
        return;
    }
    try {
        var saved = localStorage.getItem('sidebar_open');
        if (saved === '1') {
            setSidebarOpen(true);
        }
    } catch (e) {}
}

// Close sidebar when clicking a link (mobile)
document.querySelectorAll('#sidebar a').forEach(function(link) {
    link.addEventListener('click', function() {
        if (window.innerWidth < 1025) {
            setSidebarOpen(false);
        }
    });
});

function applySidebarSectionPreference() {
    var sections = document.querySelectorAll('.sidebar-section');
    sections.forEach(function(section, index) {
        var key = 'sidebar_section_' + (section.dataset.section || index);
        try {
            var saved = localStorage.getItem(key);
            if (saved === '0') {
                section.removeAttribute('open');
            } else if (saved === '1') {
                section.setAttribute('open', 'open');
            }
        } catch (e) {}

        section.addEventListener('toggle', function() {
            try {
                localStorage.setItem(key, section.open ? '1' : '0');
            } catch (e) {}
        });
    });
}

window.addEventListener('resize', function() {
    applySidebarPreference();
    applySidebarCompactPreference();
});
applySidebarPreference();
applySidebarCompactPreference();
applySidebarSectionPreference();

/* =============================
   User Menu / Dropdowns
   ============================= */

function toggleSidebarUserMenu() {
    var menu = document.getElementById('sidebar-user-menu');
    var btn = document.getElementById('sidebar-user-btn');
    var chevron = document.querySelector('.sidebar-user-chevron');
    if (menu) {
        menu.classList.toggle('hidden');
        var isOpen = !menu.classList.contains('hidden');
        if (chevron) {
            chevron.style.transform = isOpen ? 'rotate(180deg)' : 'rotate(0deg)';
        }
        if (btn) btn.setAttribute('aria-expanded', isOpen ? 'true' : 'false');
    }
}

function toggleUserDropdownMobile() {
    var dropdown = document.getElementById('user-dropdown-mobile');
    var btn = document.getElementById('mobile-user-btn');
    if (dropdown) {
        dropdown.classList.toggle('hidden');
        var isOpen = !dropdown.classList.contains('hidden');
        if (btn) btn.setAttribute('aria-expanded', isOpen ? 'true' : 'false');
    }
}

// Close dropdowns when clicking outside
document.addEventListener('click', function(event) {
    var userDropdownMobile = document.getElementById('user-dropdown-mobile');
    var sidebarUserMenu = document.getElementById('sidebar-user-menu');
    var sidebarUserBtn = document.getElementById('sidebar-user-btn');

    // Close mobile dropdown
    if (userDropdownMobile && !event.target.closest('#user-dropdown-mobile') && !event.target.closest('#mobile-user-btn')) {
        userDropdownMobile.classList.add('hidden');
        var mobileBtn = document.getElementById('mobile-user-btn');
        if (mobileBtn) mobileBtn.setAttribute('aria-expanded', 'false');
    }

    // Close sidebar user menu
    if (sidebarUserMenu && sidebarUserBtn && !sidebarUserBtn.contains(event.target) && !sidebarUserMenu.contains(event.target)) {
        sidebarUserMenu.classList.add('hidden');
        sidebarUserBtn.setAttribute('aria-expanded', 'false');
        var chevron = document.querySelector('.sidebar-user-chevron');
        if (chevron) chevron.style.transform = 'rotate(0deg)';
    }
});

/* =============================
   Theme Toggle
   ============================= */

function toggleTheme() {
    var html = document.documentElement;
    var current = html.getAttribute('data-theme');
    var next = current === 'dark' ? 'light' : 'dark';
    html.setAttribute('data-theme', next);
    localStorage.setItem('theme', next);
    updateThemeIcons(next);
    
    var fpThemeLink = document.getElementById('flatpickr-theme-css');
    if (fpThemeLink) {
        var versionSuffix = window.appVersion ? '?v=' + encodeURIComponent(window.appVersion) : '';
        fpThemeLink.href = next === 'dark'
            ? 'assets/vendor/flatpickr/4.6.13/themes/dark.css' + versionSuffix
            : 'assets/vendor/flatpickr/4.6.13/flatpickr.min.css' + versionSuffix;
    }
}

function updateThemeIcons(theme) {
    var isDark = theme === 'dark';
    document.querySelectorAll('.theme-icon-light').forEach(function(el) { el.classList.toggle('hidden', isDark); });
    document.querySelectorAll('.theme-icon-dark').forEach(function(el) { el.classList.toggle('hidden', !isDark); });
    document.querySelectorAll('.theme-text-light').forEach(function(el) { el.classList.toggle('hidden', isDark); });
    document.querySelectorAll('.theme-text-dark').forEach(function(el) { el.classList.toggle('hidden', !isDark); });
}

// Initialize theme icons on page load
updateThemeIcons(document.documentElement.getAttribute('data-theme') || 'light');
