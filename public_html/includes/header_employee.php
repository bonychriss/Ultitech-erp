<?php
// Immediate theme loading to prevent style flashing
echo '<script>
(function() {
    try {
        var p = localStorage.getItem("theme") || "light";
        if (p !== "light" && p !== "dark" && p !== "system") p = "light";
        var t = p === "system"
            ? (window.matchMedia && matchMedia("(prefers-color-scheme: dark)").matches ? "dark" : "light")
            : p;
        document.documentElement.setAttribute("data-theme-pref", p);
        document.documentElement.setAttribute("data-theme", t);
    } catch (e) {
        document.documentElement.setAttribute("data-theme-pref", "light");
        document.documentElement.setAttribute("data-theme", "light");
    }
})();
</script>';

// Employee header with logo and notifications dropdown
if (!function_exists('isLoggedIn')) { require_once __DIR__ . '/functions.php'; }
requireLogin();
$initial = strtoupper(substr($_SESSION['full_name'] ?? 'U', 0, 1));
$script = $_SERVER['SCRIPT_NAME'] ?? '';
// Resolve logo path to work from employee/ pages and root pages (e.g., /notifications.php)
if (!isset($rootPath)) {
    if (strpos($script, '/modules/') !== false) {
        $rootPath = '../../';
    } elseif (preg_match('#/(employee|todo|attendance|deliveries|dispatch|stock|weekly_tasks|driver-kpi)(/|$)#', $script)) {
        $rootPath = '../';
    } else {
        $rootPath = '';
    }
}
if (!isset($logoBase)) {
    $logoBase = $rootPath;
}
$includeVoucherHeaderNotifs = empty($suppressHeaderPaymentVoucherNotifications);

// Module-specific header notification behavior:
// - Sales: show only sales-related system notifications; suppress core voucher feed.
$onlySystemModuleKey = null;
$scriptPath = (string)($_SERVER['SCRIPT_NAME'] ?? '');
$moduleKey = (string)($_GET['module'] ?? '');
if ($moduleKey === 'sales' || strpos($scriptPath, '/modules/sales/') !== false) {
    $includeVoucherHeaderNotifs = false;
    $onlySystemModuleKey = 'sales';
}

$unread = getTotalHeaderUnreadNotificationCount($includeVoucherHeaderNotifs, $onlySystemModuleKey);
$headerNotifFeed = getHeaderNotificationsMerged(12, $includeVoucherHeaderNotifs, $onlySystemModuleKey);
$notifApiPath = function_exists('app_url') ? app_url('/api/get_notifications.php') : ($rootPath . 'api/get_notifications.php');
$notificationsListUrl = function_exists('company_url')
    ? company_url('notifications.php')
    : (function_exists('app_url') ? app_url('/notifications.php') : '/notifications.php');
$unreadMsgs = getUnreadMessagesCountForCurrentUser();
if (!isset($modulesLink)) { $modulesLink = company_url('select-module'); }
$headerCompany = function_exists('getCurrentCompany') ? (getCurrentCompany() ?: null) : null;
$headerCompanyName = (string) ($headerCompany['company_name'] ?? ($_SESSION['company_name'] ?? (defined('COMPANY_NAME') ? COMPANY_NAME : 'Company')));
$headerCompanyLogoSrc = '';
if (function_exists('getCompanyLogoUrl')) {
    $headerCompanyLogoSrc = getCompanyLogoUrl();
}
if ($headerCompanyLogoSrc === '') {
    $headerCompanyLogo = trim((string) getCompanySetting('company_logo', ''));
    if ($headerCompanyLogo !== '') {
        $logoRel = ltrim(str_replace('\\', '/', $headerCompanyLogo), '/');
        $logoDisk = dirname(__DIR__) . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $logoRel);
        if (is_file($logoDisk) && function_exists('app_url')) {
            $headerCompanyLogoSrc = app_url('/' . $logoRel);
        }
    }
}
$headerEnabledModules = function_exists('getCompanyModules') ? getCompanyModules(true) : [];
if (!isset($employeeHeaderTitle)) {
    $employeeHeaderTitle = null;
}
if (!isset($employeeHeaderSubtitle)) {
    $employeeHeaderSubtitle = null;
}
if (!isset($employeeHeaderCenterHtml)) {
    $employeeHeaderCenterHtml = null;
}
if (!isset($employeeHeaderRightHtml)) {
    $employeeHeaderRightHtml = null;
}
if (!isset($employeeHeaderExtraClass)) {
    $employeeHeaderExtraClass = '';
}
if (!isset($hideHeaderCompanyBranding)) {
    $headerScriptPath = (string) ($_SERVER['SCRIPT_NAME'] ?? '');
    $headerModuleKey = strtolower((string) ($_GET['module'] ?? ''));
    $hideHeaderCompanyBranding = (
        strpos($headerScriptPath, '/attendance/') !== false
        || strpos($headerScriptPath, '/employee/') !== false
        || $headerModuleKey === 'voucher'
    );
}
if (!isset($hideHeaderThemeAndNotifications)) {
    $hideHeaderThemeAndNotifications = true;
}
$__employeeHeaderShowHeading = ($employeeHeaderTitle !== null && $employeeHeaderTitle !== '');
$__employeeHeaderCenter = ($employeeHeaderCenterHtml !== null && $employeeHeaderCenterHtml !== '');
$__employeeHeaderHasTray = (
    (empty($hideHeaderCompanyBranding) && ($headerCompanyName !== '' || $headerCompanyLogoSrc !== '' || !empty($headerEnabledModules)))
    || ($employeeHeaderRightHtml !== null && $employeeHeaderRightHtml !== '')
    || empty($hideHeaderThemeAndNotifications)
);
$__employeeHeaderIsEmpty = !$__employeeHeaderShowHeading && !$__employeeHeaderCenter && !$__employeeHeaderHasTray;

if (empty($GLOBALS['_erp_header_style_linked']) && function_exists('app_url')) {
    $GLOBALS['_erp_header_style_linked'] = true;
    $erpStylePath = dirname(__DIR__) . '/assets/css/style.css';
    $erpStyleVer = is_file($erpStylePath) ? (int) filemtime($erpStylePath) : time();
    echo '<link rel="stylesheet" href="' . htmlspecialchars(app_url('/assets/css/style.css')) . '?v=' . $erpStyleVer . '">' . "\n";
    if (function_exists('erp_dark_theme_css_url')) {
        echo '<link rel="stylesheet" id="erp-dark-theme" href="' . htmlspecialchars(erp_dark_theme_css_url()) . '">' . "\n";
    }
    $fontPartial = __DIR__ . '/partials/system_font.php';
    if (is_file($fontPartial)) {
        require $fontPartial;
    }
}
?>
<?php
$isSettingsEmbed = isset($_GET['embed']) && (string) $_GET['embed'] === '1';
if ($isSettingsEmbed) {
    $hideSidebar = true;
}
?>
<?php if ($isSettingsEmbed): ?>
<style id="erp-settings-embed-chrome">
body.dashboard #native-sidebar,
body.dashboard .sidebar-overlay,
body.dashboard .employee-header,
body.dashboard .employee-header-menu-btn,
body.dashboard .mobile-footer,
body.dashboard .erp-auto-breadcrumb,
body.dashboard nav[aria-label="Breadcrumb"],
body.dashboard .ts-back,
body.dashboard .ts-topbar,
body.dashboard .es-back,
body.dashboard .ws-back,
body.dashboard .sp-btn-outline[href*="company-settings"],
body.dashboard a.btn-back,
body.dashboard #erp-chatbot-root,
body.dashboard .erp-chatbot,
body.dashboard [data-erp-chatbot],
body.dashboard .ai-agent-alert,
body.dashboard #ai-agent-alert,
body.dashboard .partial-ai-agent-alert {
    display: none !important;
}
html,
html[data-settings-embed='1'],
body.dashboard {
    background: #fff !important;
    min-height: 0 !important;
    height: 100% !important;
    max-height: 100% !important;
    overflow: hidden !important;
    scrollbar-width: none !important;
}
html::-webkit-scrollbar,
body.dashboard::-webkit-scrollbar {
    width: 0 !important;
    height: 0 !important;
    display: none !important;
}
body.dashboard .layout-main-wrapper {
    min-height: 0 !important;
    height: 100% !important;
    max-height: 100% !important;
    overflow: hidden !important;
}
body.dashboard .layout-main-wrapper > .flex-grow-1 {
    padding-top: 0 !important;
    min-height: 0 !important;
    height: 100% !important;
    max-height: 100% !important;
    overflow: hidden !important;
}
body.dashboard main.main-content,
body.dashboard main.main-content.exp-desk-react-root,
body.dashboard main.main-content.exp-desk-react-root #root {
    background: #fff !important;
    padding: 0 !important;
    margin: 0 !important;
    min-height: 0 !important;
    height: 100% !important;
    max-height: 100% !important;
    overflow: hidden !important;
    width: 100% !important;
    max-width: 100% !important;
    box-sizing: border-box !important;
    scrollbar-width: none !important;
}
body.dashboard main.main-content::-webkit-scrollbar,
body.dashboard main.main-content.exp-desk-react-root::-webkit-scrollbar,
body.dashboard main.main-content.exp-desk-react-root #root::-webkit-scrollbar {
    width: 0 !important;
    height: 0 !important;
    display: none !important;
}
body.dashboard .ts-page,
body.dashboard .wizard,
body.dashboard .wizard-body {
    max-width: 100% !important;
    width: 100% !important;
    margin: 0 !important;
    padding: 0 !important;
    box-sizing: border-box !important;
}
body.dashboard .wizard-row,
body.dashboard .wizard-auth-fields,
body.dashboard .field-line {
    max-width: 100% !important;
    min-width: 0 !important;
    box-sizing: border-box !important;
}
</style>
<script>document.documentElement.setAttribute('data-settings-embed', '1');</script>
<?php endif; ?>
<div class="d-flex w-100 min-vh-100 layout-main-wrapper">
    <?php 
    $hideSidebar = !empty($hideSidebar ?? false);
    if (!$hideSidebar && !isset($_GET['print'])) {
        // Prefer includes/sidebar.php; fall back to legacy root sidebar.php on older deploys.
        $sidebarPath = __DIR__ . '/sidebar.php';
        if (!is_file($sidebarPath)) {
            $sidebarPath = dirname(__DIR__) . '/sidebar.php';
        }
        if (is_file($sidebarPath)) {
            include_once $sidebarPath;
        }
    }
    ?>
    <div class="flex-grow-1 d-flex flex-column" style="min-width: 0;">
        <header class="header employee-header<?= $__employeeHeaderShowHeading ? ' employee-header--page-context' : '' ?><?= $__employeeHeaderCenter ? ' employee-header--has-center-slot' : '' ?><?= $__employeeHeaderIsEmpty ? ' employee-header--empty' : '' ?><?= $employeeHeaderExtraClass !== '' ? ' ' . htmlspecialchars((string) $employeeHeaderExtraClass, ENT_QUOTES, 'UTF-8') : '' ?>" <?= $__employeeHeaderShowHeading ? 'style="background: transparent; border: none; box-shadow: none; padding-bottom: 0;"' : '' ?>>
    <div class="header-content">
        <div class="header-left" style="display: flex; align-items: center; gap: 16px;">
            <!-- Mobile Toggle Button -->
            <?php if (!$hideSidebar): ?>
            <button type="button" class="btn btn-link d-lg-none p-0 me-2 employee-header-menu-btn" onclick="toggleNativeSidebar()" style="color: #333; text-decoration: none;" aria-label="Open menu">
                <span class="erp-hamburger" aria-hidden="true"><span></span><span></span><span></span></span>
            </button>
            <?php endif; ?>
        </div>

        <?php if ($__employeeHeaderShowHeading): ?>
        <div class="employee-header-page-heading px-1 px-md-2 text-start <?= $__employeeHeaderCenter ? 'employee-header-page-heading--with-center flex-shrink-0' : 'flex-grow-1' ?>" style="margin-left: 10px; display: flex; flex-direction: column; gap: 4px;">
            <h1 class="employee-header-page-title mb-0" style="font-size: 22px; font-weight: 700; color: #111827; letter-spacing: -0.01em; line-height: 1.2;"><?= htmlspecialchars((string) $employeeHeaderTitle) ?></h1>
            <?php if ($employeeHeaderSubtitle !== null && $employeeHeaderSubtitle !== ''): ?>
                <p class="employee-header-page-subtitle mb-0" style="font-size: 13px; color: #9ca3af; display: flex; gap: 8px; align-items: center; line-height: 1;">
                    <?= $employeeHeaderSubtitle ?>
                </p>
            <?php endif; ?>
        </div>
        <?php endif; ?>

        <?php if ($__employeeHeaderCenter): ?>
        <div class="employee-header-center-slot flex-grow-1 d-flex justify-content-center align-items-center px-1 px-md-2" style="min-width: 0;">
            <?= $employeeHeaderCenterHtml ?>
        </div>
        <?php endif; ?>

        <div class="header-right header-actions-tray" style="margin-left:auto; display:flex; align-items:center; justify-content:flex-end; gap:16px;">
            <?php if (empty($hideHeaderCompanyBranding)): ?>
            <div class="d-none d-md-flex align-items-center gap-2 text-muted small" title="<?= htmlspecialchars($headerCompanyName) ?>">
                <?php if ($headerCompanyLogoSrc !== ''): ?>
                    <img src="<?= htmlspecialchars($headerCompanyLogoSrc) ?>" alt="" width="20" height="20" style="width:20px;height:20px;border-radius:50%;object-fit:cover;">
                <?php endif; ?>
                <span><?= htmlspecialchars($headerCompanyName) ?></span>
                <?php if (!empty($headerEnabledModules)): ?>
                    <span class="badge bg-light text-secondary border"><?= count($headerEnabledModules) ?> modules</span>
                <?php endif; ?>
            </div>
            <?php endif; ?>
            <?php if (!empty($employeeHeaderRightHtml)): ?>
                <?= $employeeHeaderRightHtml ?>
            <?php endif; ?>
            <?php if (empty($hideHeaderThemeAndNotifications)): ?>
            <?php
            if (function_exists('erp_render_theme_toggle_html')) {
                echo erp_render_theme_toggle_html();
            } else {
                require __DIR__ . '/partials/theme_toggle.php';
            }
            ?>
            <?php require __DIR__ . '/partials/header_pv_tasks.php'; ?>
            <?php require __DIR__ . '/partials/header_quote_requests.php'; ?>
            <?php require __DIR__ . '/partials/header_notifications.php'; ?>
            <?php endif; ?>
        </div>
    </div>
</header>
<?php
require_once __DIR__ . '/partials/erp_breadcrumbs.php';
erp_header_breadcrumbs(
    !empty($hideErpBreadcrumbs) || $hideSidebar,
    (string) ($employeeHeaderSubtitle ?? '') . (string) ($employeeHeaderCenterHtml ?? ''),
    [$employeeHeaderTitle ?? null, $page_title ?? null, $pageTitle ?? null]
);
?>

<div id="notif-backdrop" class="notif-backdrop" onclick="closeNotif()" aria-hidden="true"></div>
<script>
    // Unified Sidebar Toggle
    function toggleHeaderMenu(){
        // Check if mobile (using same breakpoint as CSS media query usually, or just check window width)
        // CSS says min-width: 1024px is desktop. So < 1024 is mobile.
        if (window.innerWidth < 1024) { 
            document.body.classList.toggle('sidebar-mobile-open');
        } else {
            var collapsed = document.body.classList.toggle('sidebar-collapsed');
            try{ localStorage.setItem('sidebarCollapsed', collapsed ? '1' : '0'); }catch(e){}
        }
    }

    // Initialize collapse state from storage
    (function(){
        try{
            var saved = localStorage.getItem('sidebarCollapsed');
            if(saved === '1' && window.innerWidth >= 1024){ document.body.classList.add('sidebar-collapsed'); }
        }catch(e){}
    })();

    // Auto-close mobile menu when resizing to desktop
    window.addEventListener('resize', function() {
        if (window.innerWidth >= 1024) {
            document.body.classList.remove('sidebar-mobile-open');
        }
    });
    
    // Header Search functionality
    function toggleHeaderSearch(e) {
        if(e) e.stopPropagation();
        var container = document.getElementById('headerSearchContainer');
        var input = document.getElementById('headerSearchInput');
        if(!container) return;
        
        var isOpen = container.classList.contains('show');
        if(isOpen) {
            container.classList.remove('show');
        } else {
            container.classList.add('show');
            setTimeout(function() { if(input) input.focus(); }, 100);
        }
    }
    
    function handleHeaderSearch(value) {
        var pageSearchInput = document.getElementById('searchInput');
        if(pageSearchInput) {
            pageSearchInput.value = value;
            if(typeof performAdvancedSearch === 'function') performAdvancedSearch();
            if(typeof updateActiveFiltersCount === 'function') updateActiveFiltersCount();
        } else {
            // If not on my-vouchers page, redirect to it with search query
            if(value.trim() !== '') {
                var currentPath = window.location.pathname;
                if(currentPath.indexOf('/employee/my-vouchers.php') === -1) {
                    // Could redirect or store for later
                    // For now, just show in header search
                }
            }
        }
    }
    
    document.addEventListener('click', function(e) {
        var container = document.getElementById('headerSearchContainer');
        var searchBtn = e.target.closest('.header-search-btn');
        if(container && !container.contains(e.target) && !searchBtn) {
            container.classList.remove('show');
        }
    });
    
    // Close on Escape key
    document.addEventListener('keydown', function(e) {
        if(e.key === 'Escape') {
            var container = document.getElementById('headerSearchContainer');
            if(container && container.classList.contains('show')) {
                container.classList.remove('show');
            }
            var nd = document.getElementById('notif-dd');
            if(nd && nd.classList.contains('open')) { nd.classList.remove('open'); }
        }
    });


    // Clock Function Removed
    function positionMobileNotifDropdown() {
        /* Right drawer uses fixed CSS; no anchor positioning. */
        var dd = document.getElementById('notif-dd');
        if (!dd) return;
        dd.style.top = '';
        dd.style.right = '';
        dd.style.left = '';
        dd.style.bottom = '';
        dd.style.position = '';
    }

    function ensureNotifPanelOnBody() {
        var dd = document.getElementById('notif-dd');
        if (dd && dd.parentElement !== document.body) {
            document.body.appendChild(dd);
        }
        var bd = document.getElementById('notif-backdrop');
        if (bd && bd.parentElement !== document.body) {
            document.body.appendChild(bd);
        }
    }

    function persistNotifDrawerOpen(isOpen) {
        try {
            sessionStorage.setItem('ultitech_notif_drawer_open', isOpen ? '1' : '0');
        } catch (e) {}
    }

    function setNotifDrawerOpen(isOpen) {
        ensureNotifPanelOnBody();
        var dd = document.getElementById('notif-dd');
        var btn = document.querySelector('.sidebar-notif-trigger') || document.querySelector('.header-notif-bell-btn');
        if (!dd) return false;
        if (typeof positionMobileNotifDropdown === 'function') {
            positionMobileNotifDropdown();
        }
        dd.classList.toggle('open', !!isOpen);
        dd.setAttribute('aria-hidden', isOpen ? 'false' : 'true');
        if (btn) btn.setAttribute('aria-expanded', isOpen ? 'true' : 'false');
        syncNotifBackdrop(!!isOpen);
        document.body.classList.toggle('notif-panel-open', !!isOpen);
        persistNotifDrawerOpen(!!isOpen);
        return true;
    }

    function restoreNotifDrawerOpen() {
        // Never auto-open the peek drawer on the full notifications centre page.
        if (document.body && (
            document.body.classList.contains('page-notifications-react')
            || document.body.classList.contains('page-notifications-settings')
            || /\/notifications(?:\.php)?(?:\?|$)/i.test(window.location.pathname)
        )) {
            try { sessionStorage.setItem('ultitech_notif_drawer_open', '0'); } catch (e) {}
            setNotifDrawerOpen(false);
            return;
        }
        var shouldOpen = false;
        try {
            shouldOpen = sessionStorage.getItem('ultitech_notif_drawer_open') === '1';
        } catch (e) {}
        if (!shouldOpen) return;
        if (!setNotifDrawerOpen(true)) {
            setTimeout(restoreNotifDrawerOpen, 50);
        }
    }

    function syncNotifBackdrop(isOpen) {
        var bd = document.getElementById('notif-backdrop');
        if (!bd) return;
        if (isOpen) {
            bd.classList.add('is-open');
            bd.style.display = 'block';
        } else {
            bd.classList.remove('is-open');
            bd.style.display = 'none';
        }
    }

    function toggleNotif(e){
        if (e) { e.preventDefault(); e.stopPropagation(); }
        ensureNotifPanelOnBody();
        var dd=document.getElementById('notif-dd');
        if(!dd) return;
        setNotifDrawerOpen(!dd.classList.contains('open'));
    }
    function closeNotif(){
        setNotifDrawerOpen(false);
    }

    window.setNotifDrawerOpen = setNotifDrawerOpen;
    window.toggleNotif = toggleNotif;
    window.closeNotif = closeNotif;

    ensureNotifPanelOnBody();
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', restoreNotifDrawerOpen);
    } else {
        restoreNotifDrawerOpen();
    }

    window.addEventListener('resize', function () {
        var dd = document.getElementById('notif-dd');
        if (dd && dd.classList.contains('open')) {
            positionMobileNotifDropdown();
        }
    });
    
    // Close drawer when clicking outside
    document.addEventListener('click', function(e) {
        if (window.__ultitechIgnoreNotifOutsideClickUntil
            && Date.now() < window.__ultitechIgnoreNotifOutsideClickUntil) {
            return;
        }
        var dd = document.getElementById('notif-dd');
        var btn = e.target.closest('.header-notif-bell-btn, .notif .icon-btn, .sidebar-notif-trigger');
        
        if (dd && dd.classList.contains('open') && !dd.contains(e.target) && !btn) {
            closeNotif();
        }
    });
    
    // Header Search functionality
    function toggleHeaderSearch(e) {
        if(e) e.stopPropagation();
        var container = document.getElementById('headerSearchContainer');
        var input = document.getElementById('headerSearchInput');
        if(!container) return;
        
        var isOpen = container.classList.contains('show');
        if(isOpen) {
            container.classList.remove('show');
        } else {
            container.classList.add('show');
            // Focus input after animation
            setTimeout(function() {
                if(input) input.focus();
            }, 100);
        }
    }
    
    function handleHeaderSearch(value) {
        // Sync with page search if it exists (for my-vouchers.php)
        var pageSearchInput = document.getElementById('searchInput');
        if(pageSearchInput) {
            pageSearchInput.value = value;
            // Trigger search if function exists
            if(typeof performAdvancedSearch === 'function') {
                performAdvancedSearch();
            }
            if(typeof updateActiveFiltersCount === 'function') {
                updateActiveFiltersCount();
            }
        } else {
            // If not on my-vouchers page, redirect to it with search query
            if(value.trim() !== '') {
                var currentPath = window.location.pathname;
                if(currentPath.indexOf('/employee/my-vouchers.php') === -1) {
                    // Could redirect or store for later
                    // For now, just show in header search
                }
            }
        }
    }
    
    // Close header search when clicking outside
    document.addEventListener('click', function(e) {
        var container = document.getElementById('headerSearchContainer');
        var searchBtn = e.target.closest('.header-search-btn');
        if(container && !container.contains(e.target) && !searchBtn) {
            container.classList.remove('show');
        }
    });
    
    // Close on Escape key
    document.addEventListener('keydown', function(e) {
        if(e.key === 'Escape') {
            var container = document.getElementById('headerSearchContainer');
            if(container && container.classList.contains('show')) {
                container.classList.remove('show');
            }
            var nd = document.getElementById('notif-dd');
            if(nd && nd.classList.contains('open')) { nd.classList.remove('open'); }
        }
    });
</script>

<?php
$erpDesktopLatestVersion = null;
$erpDesktopDownloadUrl = function_exists('app_url') ? app_url('/client-apps/download-desktop.php') : '/client-apps/download-desktop.php';
$selectModuleLib = __DIR__ . '/../select-module-ui/lib.php';
if (is_file($selectModuleLib)) {
    require_once $selectModuleLib;
    if (function_exists('selectModuleDesktopLatestVersion')) {
        $erpDesktopLatestVersion = selectModuleDesktopLatestVersion();
    }
}
if ($erpDesktopLatestVersion !== null):
    $desktopBannerCss = dirname(__DIR__) . '/assets/css/desktop-update-banner.css';
    $desktopBannerJs = dirname(__DIR__) . '/assets/js/desktop-update-banner.js';
    $desktopBannerCssVer = is_file($desktopBannerCss) ? (int) filemtime($desktopBannerCss) : time();
    $desktopBannerJsVer = is_file($desktopBannerJs) ? (int) filemtime($desktopBannerJs) : time();
?>
<link rel="stylesheet" href="<?= htmlspecialchars(app_url('/assets/css/desktop-update-banner.css')) ?>?v=<?= $desktopBannerCssVer ?>">
<script>
window.__ERP_DESKTOP_UPDATE__ = <?= json_encode([
    'latestVersion' => $erpDesktopLatestVersion,
    'downloadUrl' => $erpDesktopDownloadUrl,
], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) ?>;
</script>
<script src="<?= htmlspecialchars(app_url('/assets/js/desktop-update-banner.js')) ?>?v=<?= $desktopBannerJsVer ?>" defer></script>
<?php endif; ?>

<script src="<?= app_url('/assets/js/responsive-table.js') ?>"></script>
<?php require __DIR__ . '/text-selection-copy-assets.php'; ?>
<?php if (empty($isSettingsEmbed)): ?>
<?php require_once __DIR__ . '/mobile_footer.php'; ?>
<?php endif; ?>

<?php if (empty($isSettingsEmbed)): ?>
<?php require __DIR__ . '/partials/ai_agent_alert.php'; ?>
<!-- Floating Chatbot (React) -->
<?php
$chatbotUiCss = __DIR__ . '/../assets/chatbot-ui/dist/assets/chatbot-ui.css';
$chatbotUiJs = __DIR__ . '/../assets/chatbot-ui/dist/assets/chatbot-ui.js';
$chatbotUiVer = max(
    (int) (@filemtime($chatbotUiCss) ?: 0),
    (int) (@filemtime($chatbotUiJs) ?: 0)
);
?>
<div id="erp-chatbot-root"></div>
<script>
window.__CHATBOT__ = {
  apiUrl: <?= json_encode(app_url('/chatbot_api.php'), JSON_UNESCAPED_SLASHES) ?>,
  appBase: <?= json_encode(app_url('/'), JSON_UNESCAPED_SLASHES) ?>,
  cssUrl: <?= json_encode(app_url('/assets/chatbot-ui/dist/assets/chatbot-ui.css') . '?v=' . (int) $chatbotUiVer, JSON_UNESCAPED_SLASHES) ?>,
  callPhone: <?= json_encode(defined('SUPPORT_PHONE') ? (string) SUPPORT_PHONE : '', JSON_UNESCAPED_SLASHES) ?>,
  callUsersUrl: <?= json_encode(app_url('/chatbot_call_users.php'), JSON_UNESCAPED_SLASHES) ?>,
  webrtcCallUrl: <?= json_encode(app_url('/webrtc_call.php'), JSON_UNESCAPED_SLASHES) ?>
};
</script>
<?php if (is_file($chatbotUiCss)): ?>
<link rel="stylesheet" href="<?= app_url('/assets/chatbot-ui/dist/assets/chatbot-ui.css') ?>?v=<?= (int) $chatbotUiVer ?>" />
<?php endif; ?>
<?php if (is_file($chatbotUiJs)): ?>
<script type="module" src="<?= app_url('/assets/chatbot-ui/dist/assets/chatbot-ui.js') ?>?v=<?= (int) $chatbotUiVer ?>"></script>
<?php endif; ?>
<?php endif; ?>
<script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
<?php
// Global Flash Message Handler
$flashTypes = ['success', 'error', 'warning', 'info'];
foreach ($flashTypes as $ftype) {
    if (isset($_SESSION[$ftype])) {
        $msg = $_SESSION[$ftype];
        $icon = ($ftype == 'error') ? 'error' : $ftype;
        unset($_SESSION[$ftype]);
        echo "
        <script>
            document.addEventListener('DOMContentLoaded', function() {
                Swal.fire({
                    toast: true,
                    position: 'top-end',
                    icon: '$icon',
                    title: '" . addslashes($msg) . "',
                    showConfirmButton: false,
                    timer: 3000,
                    timerProgressBar: true
                });
            });
        </script>";
    }
}
?>
<?php
if (function_exists('erp_get_theme_toggle_script_html')) {
    echo erp_get_theme_toggle_script_html();
}
?>
