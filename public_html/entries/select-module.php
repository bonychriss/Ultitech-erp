<?php
require_once dirname(__DIR__) . '/includes/config.php';
requireLogin();
require_once dirname(__DIR__) . '/select-module-ui/lib.php';

$userName = $_SESSION['full_name'] ?? 'User';
if (!is_string($userName)) {
    $userName = 'User';
}

$isAdmin = function_exists('isAdmin') ? isAdmin() : (($_SESSION['role'] ?? '') === 'admin');
$isRootAdminUsername = isset($_SESSION['username']) && $_SESSION['username'] === 'admin';
$requestedCompany = function_exists('getRequestedCompany') ? getRequestedCompany() : null;
$currentCompany = getCurrentCompany();
if ($requestedCompany && is_array($currentCompany)) {
    $currentCompany = array_merge($currentCompany, $requestedCompany);
} elseif ($requestedCompany) {
    $currentCompany = $requestedCompany;
}
$currentCompanyName = (string) ($currentCompany['company_name'] ?? ($_SESSION['company_name'] ?? (defined('COMPANY_NAME') ? COMPANY_NAME : 'Company')));
$currentCompanySlug = (string) ($currentCompany['company_slug'] ?? ($_SESSION['company_slug'] ?? (function_exists('getRequestedCompanySlug') ? getRequestedCompanySlug() : '')));
$companyRoute = static function (string $path) use ($currentCompanySlug): string {
    return company_url($path, $currentCompanySlug !== '' ? $currentCompanySlug : null);
};

$enabledModules = function_exists('getCompanyModules') ? getCompanyModules(true) : [];
$enabledModuleNames = array_map(static function ($m) {
    return (string) ($m['custom_label'] ?: $m['module_name']);
}, $enabledModules);

$logoCompanyId = (int) ($currentCompany['id'] ?? $requestedCompany['id'] ?? currentCompanyId() ?? 0);
$modulePageLogoUrl = '';
if (function_exists('resolveCompanyBrandingLogoUrl')) {
    $modulePageLogoUrl = resolveCompanyBrandingLogoUrl($logoCompanyId > 0 ? $logoCompanyId : null);
}
if ($modulePageLogoUrl === '' && function_exists('getCompanyLogoUrl')) {
    $modulePageLogoUrl = getCompanyLogoUrl($logoCompanyId > 0 ? $logoCompanyId : null);
}

if (isset($_SESSION['active_module'])) {
    $returnedFromEmail = ($_SESSION['active_module'] === 'email');
    unset($_SESSION['active_module']);
} else {
    $returnedFromEmail = false;
}

$expensesModuleUpdateBadge = null;
$expensesUpdateBadgePath = dirname(__DIR__) . '/modules/expenses/includes/update-badge.php';
if (is_file($expensesUpdateBadgePath)) {
    require_once $expensesUpdateBadgePath;
    if (function_exists('expenses_module_update_badge')) {
        $expensesModuleUpdateBadge = expenses_module_update_badge();
    }
}

$emailModuleUpdateBadge = null;
$emailModuleUpdateCampaign = null;
$emailUpdateBadgePath = dirname(__DIR__) . '/modules/email/includes/update-badge.php';
if (is_file($emailUpdateBadgePath)) {
    require_once $emailUpdateBadgePath;
    if (function_exists('email_module_update_badge')) {
        $emailModuleUpdateBadge = email_module_update_badge();
    }
    if (function_exists('email_module_update_campaign')) {
        $emailModuleUpdateCampaign = email_module_update_campaign((bool) $returnedFromEmail);
    }
}

// Admins land on the voucher admin dashboard; employees on their PV desk.
$voucherIsAdmin = $isAdmin || $isRootAdminUsername;
$voucherModuleUrl = $voucherIsAdmin
    ? ($companyRoute('admin/dashboard.php') . '?module=voucher')
    : ($companyRoute('employee/dashboard.php') . '?module=voucher');

$pvTaskCount = 0;
if (function_exists('countPendingPaymentVoucherTasks')) {
    try {
        $pvTaskCount = (int) countPendingPaymentVoucherTasks();
    } catch (Throwable $e) {
        $pvTaskCount = 0;
    }
}

$pvTasksListUrl = $companyRoute('employee/pending-voucher-tasks.php') . '?module=voucher';

if ($isAdmin || $isRootAdminUsername) {
    $salesSettingsLib = dirname(__DIR__) . '/modules/sales/settings/includes/settings-lib.php';
    $salesFunctions = dirname(__DIR__) . '/modules/sales/functions.php';
    if (is_file($salesFunctions)) {
        require_once $salesFunctions;
    }
    if (is_file($salesSettingsLib)) {
        require_once $salesSettingsLib;
        if (function_exists('sales_settings_sales_target_needs_entry') && isset($pdo) && $pdo instanceof PDO) {
            try {
                sales_settings_sales_target_needs_entry($pdo);
            } catch (Throwable $e) {
            }
        }
    }
}

$deliveriesHubUrl = $companyRoute('deliveries/hub') . '?module=deliveries';
if ($currentCompanySlug !== '') {
    $deliveriesHubUrl .= '&company_slug=' . rawurlencode($currentCompanySlug);
}

$modules = [];
$push = static function (array $mod) use (&$modules): void {
    $modules[] = $mod;
};

$push([
    'id' => 'voucher',
    'label' => 'Payment Voucher',
    'desc' => 'Process & Approve Expenses',
    'href' => $voucherModuleUrl,
    'icon' => 'voucher',
    'color' => '#0f766e',
    // Vouchers where it is this user's turn to sign (Applicant -> Dept Manager -> Checked By -> final approval).
    'count' => $pvTaskCount > 0 ? $pvTaskCount : null,
    'countTitle' => $pvTaskCount === 1 ? '1 voucher waiting for your signature' : $pvTaskCount . ' vouchers waiting for your signature',
    'countHref' => $pvTaskCount > 0 ? $pvTasksListUrl : null,
]);
$push([
    'id' => 'attendance',
    'label' => 'Attendance',
    'desc' => 'Monitor Employee Time Logs',
    'href' => $companyRoute('attendance'),
    'icon' => 'attendance',
    'color' => '#c2410c',
]);
$push([
    'id' => 'deliveries',
    'label' => 'Delivery Logistics',
    'desc' => 'Fleet, Manifests & POD Tracking',
    'href' => $deliveriesHubUrl,
    'icon' => 'deliveries',
    'color' => '#0369a1',
]);
$push([
    'id' => 'outstanding',
    'label' => 'Outstanding Invoices',
    'desc' => 'Track Unpaid Bills & Debts',
    'href' => $companyRoute('erp/outstanding-invoices/index') . '?module=outstanding',
    'icon' => 'outstanding',
    'color' => '#be123c',
]);
$companySlugLower = strtolower(trim($currentCompanySlug));
$mailExternalCompanies = ['ultimate', 'roadmaster'];
$mailIsExternalCompany = in_array($companySlugLower, $mailExternalCompanies, true);
$mailHref = $mailIsExternalCompany
    ? ((function_exists('app_url') ? app_url('/mail-sso-launch.php') : '/mail-sso-launch.php')
        . '?company=' . rawurlencode($companySlugLower))
    : ($companyRoute('modules/email/index') . '?module=email');
$push([
    'id' => 'email',
    'label' => 'Mail',
    'desc' => 'Manage Communications',
    'href' => $mailHref,
    'icon' => 'email',
    'color' => '#2563eb',
    'badge' => $emailModuleUpdateBadge ? (string) ($emailModuleUpdateBadge['label'] ?? 'New') : null,
    // Same-window: requires Ultitech session, then SSO into Mail (no re-register).
    'external' => false,
]);
$push([
    'id' => 'petty_cash',
    'label' => 'Cash Book',
    'desc' => 'Daily cash in / cash out recording',
    'href' => $companyRoute('modules/petty-cash/index') . '?module=petty_cash',
    'icon' => 'petty_cash',
    'color' => '#0d9488',
]);
$push([
    'id' => 'payroll',
    'label' => 'Payroll',
    'desc' => 'Process Salaries & Payslips',
    'href' => $companyRoute('modules/payroll/index') . '?module=payroll',
    'icon' => 'payroll',
    'color' => '#1d4ed8',
]);
$push([
    'id' => 'accounting',
    'label' => 'Accounting',
    'desc' => 'Balances, revenue, expenses, journals & reports',
    // Prefer accounting.php — physical ultimate/accounting/ dir otherwise 301s to
    // /ultimate/accounting/ (no index) and requireLogin bounces to login.
    'href' => $companyRoute('accounting.php'),
    'icon' => 'accounting',
    'color' => '#0f172a',
    'badge' => $expensesModuleUpdateBadge ? (string) ($expensesModuleUpdateBadge['label'] ?? 'New') : null,
]);

if (function_exists('isFinanceOrAdmin') && isFinanceOrAdmin()) {
    $push([
        'id' => 'budgets',
        'label' => 'Budgets',
        'desc' => 'Plans, actuals & variance tracking',
        'href' => $companyRoute('modules/finance/budgets/index') . '?module=finance',
        'icon' => 'budgets',
        'color' => '#0f766e',
    ]);
}

$push([
    'id' => 'stock',
    'label' => 'Stock Management',
    'desc' => 'Inventory Control & Audits',
    'href' => $companyRoute('stock'),
    'icon' => 'stock',
    'color' => '#1e3a8a',
]);
if ((function_exists('isUltimate') && isUltimate()) || (function_exists('isRoadmaster') && isRoadmaster())) {
    $websiteDesc = (function_exists('isRoadmaster') && isRoadmaster())
        ? 'Send Roadmaster products to roadmasterspares.com'
        : 'Send Ultimate products to ultimate.co.tz';
    $push([
        'id' => 'website',
        'label' => 'Website',
        'desc' => $websiteDesc,
        'href' => $companyRoute('website/dashboard'),
        'icon' => 'website',
        'color' => '#0f766e',
    ]);
}
$push([
    'id' => 'warehouses',
    'label' => 'Warehouses / Stores',
    'desc' => 'Manage storage centers & stock transfers',
    'href' => $companyRoute('store-management-system/index.php') . '?module=warehouses',
    'icon' => 'warehouses',
    'color' => '#4f46e5',
]);
$push([
    'id' => 'sales',
    'label' => 'Sales',
    'desc' => 'Manage Quotes, Orders & Billing',
    'href' => $companyRoute('sales'),
    'icon' => 'sales',
    'color' => '#15803d',
]);
$push([
    'id' => 'crm',
    'label' => 'CRM',
    'desc' => 'Manage Leads, Prospects & Customers',
    'href' => $companyRoute('modules/crm/my-clients/index') . '?module=crm',
    'icon' => 'crm',
    'color' => '#6366f1',
]);
$push([
    'id' => 'statement',
    'label' => 'Statement',
    'desc' => 'Customer balances, statements & exports',
    'href' => $companyRoute('customer_statement/index') . '?module=sales',
    'icon' => 'statement',
    'color' => '#111827',
]);
$push([
    'id' => 'dispatch',
    'label' => 'Dispatch',
    'desc' => 'Create Dispatch Notes',
    'href' => $companyRoute('dispatch/index') . '?module=dispatch',
    'icon' => 'dispatch',
    'color' => '#2563eb',
]);
$push([
    'id' => 'todo',
    'label' => 'To-Do List',
    'desc' => 'Manage Personal Tasks',
    'href' => $companyRoute('todo/index') . '?module=todo',
    'icon' => 'todo',
    'color' => '#6366f1',
]);
$push([
    'id' => 'performance',
    'label' => 'Smart KPI',
    'desc' => '',
    'href' => $companyRoute('weekly_tasks/index.php') . '?module=tasks',
    'icon' => 'performance',
    'color' => '#e11d48',
]);

if ($isAdmin || $isRootAdminUsername) {
    $settingsHubQs = ['module' => 'settings'];
    if ($logoCompanyId > 0) {
        $settingsHubQs['company_id'] = $logoCompanyId;
    }
    if ($currentCompanySlug !== '') {
        $settingsHubQs['company_slug'] = $currentCompanySlug;
    }
    $push([
        'id' => 'settings',
        'label' => 'General Settings',
        'desc' => 'Manage Global Preferences',
        'href' => $companyRoute('admin/company-settings.php') . '?' . http_build_query($settingsHubQs),
        'icon' => 'settings_admin',
        'color' => '#4b5563',
    ]);
} else {
    $push([
        'id' => 'settings',
        'label' => 'Settings',
        'desc' => 'Manage Account & System Settings',
        'href' => $companyRoute('employee/system-settings') . '?module=account',
        'icon' => 'settings',
        'color' => '#4b5563',
    ]);
}

$push([
    'id' => 'backup',
    'label' => 'Backup',
    'desc' => 'Download full company database & file backups',
    'href' => $companyRoute('modules/backup/index') . '?module=backup',
    'icon' => 'backup',
    'color' => '#0f766e',
]);

$push([
    'id' => 'suggestions',
    'label' => 'Suggestions',
    'desc' => 'Submit System Improvements',
    'href' => $companyRoute('suggest'),
    'icon' => 'suggestions',
    'color' => '#ca8a04',
]);
$push([
    'id' => 'analytics',
    'label' => 'Data Analysis & Reports',
    'desc' => 'KPIs, charts & business insights',
    'href' => $companyRoute('modules/analytics/index.php') . '?module=analytics',
    'icon' => 'analytics',
    'color' => '#6366f1',
]);

$push([
    'id' => 'letter',
    'label' => 'Letter',
    'desc' => 'Compose official letters on company letterhead',
    'href' => $companyRoute('modules/letter/index') . '?module=letter',
    'icon' => 'letter',
    'color' => '#E6B800',
]);
$push([
    'id' => 'cover_page',
    'label' => 'Cover Page',
    'desc' => 'Ready cover pages for your files & documents',
    'href' => $companyRoute('modules/cover-page/index') . '?module=cover_page',
    'icon' => 'cover_page',
    'color' => '#b8860b',
]);

if ($isAdmin) {
    $push([
        'id' => 'letters',
        'label' => 'Inbox',
        'desc' => 'View Internal Correspondence',
        'href' => $companyRoute('modules/letter/inbox') . '?module=letter',
        'icon' => 'inbox',
        'color' => '#4338ca',
    ]);
}

if ($isAdmin || $isRootAdminUsername) {
    $push([
        'id' => 'users',
        'label' => 'Users',
        'desc' => 'Manage Staff Accounts & Access',
        'href' => $companyRoute('admin/manage-users.php') . '?module=users',
        'icon' => 'users',
        'color' => '#1d4ed8',
    ]);
}

$push([
    'id' => 'layout',
    'label' => 'Layout',
    'desc' => 'Customize Interface Theme',
    'href' => $companyRoute('layout'),
    'icon' => 'layout',
    'color' => '#a21caf',
]);

$assets = selectModuleUiLoadReactAssets();
if ($assets === null) {
    http_response_code(503);
    header('Content-Type: text/html; charset=utf-8');
    echo '<!DOCTYPE html><html><head><title>Select Module</title></head><body style="font-family:sans-serif;padding:2rem;">';
    echo '<h1>Select Module</h1>';
    echo '<p>The React UI has not been built yet. Run <code>npm install</code> and <code>npm run build</code> inside <code>select-module-ui/frontend/</code>.</p>';
    echo '</body></html>';
    exit;
}

$logoutUrl = function_exists('app_url') ? app_url('/logout.php') : 'logout.php';
$statusUrl = function_exists('app_url') ? app_url('/system-status.php') : 'system-status.php';
$desktopAppDownloadUrl = function_exists('app_url') ? app_url('/client-apps/download-desktop.php') : '/client-apps/download-desktop.php';
$desktopLatestVersion = selectModuleDesktopLatestVersion();

$showTrialGuide = false;
if (isset($_GET['welcome']) && (string) $_GET['welcome'] === '1') {
    $showTrialGuide = true;
}
if (!empty($_SESSION['show_trial_guide'])) {
    $showTrialGuide = true;
    unset($_SESSION['show_trial_guide']);
}
if (!empty($_SESSION['trial_signup_done'])) {
    $showTrialGuide = true;
    unset($_SESSION['trial_signup_done']);
}

$trialDaysLeft = null;
$companyIdForPlan = (int) ($currentCompany['id'] ?? currentCompanyId() ?? 0);
if ($showTrialGuide && $companyIdForPlan > 0 && function_exists('getCompanyPlanInfo')) {
    $plan = getCompanyPlanInfo($companyIdForPlan);
    if (!empty($plan['is_trial']) && isset($plan['days_remaining'])) {
        $trialDaysLeft = (int) $plan['days_remaining'];
    }
}

$poReminders = [];
if (function_exists('fetchUnreadPoVerifyReminders')) {
    try {
        $poReminders = fetchUnreadPoVerifyReminders((int) ($_SESSION['user_id'] ?? 0), 8);
    } catch (Throwable $e) {
        $poReminders = [];
    }
}

$selectModuleConfig = [
    'companyName' => $currentCompanyName,
    'logoUrl' => $modulePageLogoUrl,
    'homeUrl' => $companyRoute('select-module'),
    'logoutUrl' => $logoutUrl,
    'statusUrl' => $statusUrl,
    'showStatus' => $isRootAdminUsername,
    'desktopAppDownloadUrl' => $desktopAppDownloadUrl,
    'showDesktopAppDownload' => false,
    'desktopUpdate' => $desktopLatestVersion !== null ? [
        'latestVersion' => $desktopLatestVersion,
        'downloadUrl' => $desktopAppDownloadUrl,
    ] : null,
    'enabledModuleLabels' => $enabledModuleNames,
    'modules' => $modules,
    'mailUpdate' => $emailModuleUpdateCampaign,
    'trialGuide' => $showTrialGuide ? [
        'active' => true,
        'title' => 'Your workspace is ready',
        'body' => 'This is a fresh trial account — start by opening a module below (Stock, Sales, or Payment Voucher). Add your products and customers as you go.',
        'hint' => $trialDaysLeft !== null
            ? ($trialDaysLeft === 1 ? '1 day left on your free trial.' : $trialDaysLeft . ' days left on your free trial.')
            : 'Explore freely during your free trial.',
        'cta' => 'Got it',
    ] : null,
    'pvTasks' => [
        'url' => $pvTasksListUrl,
        'count' => $pvTaskCount,
        'title' => $pvTaskCount > 0
            ? ($pvTaskCount === 1 ? '1 voucher needs your action' : $pvTaskCount . ' vouchers need your action')
            : 'Payment voucher tasks',
    ],
    'poReminders' => array_values($poReminders),
    'notificationsUrl' => $companyRoute('notifications.php'),
    'notificationCount' => function_exists('getTotalHeaderUnreadNotificationCount')
        ? (int) getTotalHeaderUnreadNotificationCount()
        : 0,
    'userId' => (int) ($_SESSION['user_id'] ?? 0),
];
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Select Module - <?= htmlspecialchars($currentCompanyName) ?></title>
    <?php require_once dirname(__DIR__) . '/includes/partials/favicon.php'; echo erp_favicon_tags(); ?>
    <?php if (function_exists('erp_get_theme_init_html')) {
        echo erp_get_theme_init_html();
    } else { ?>
    <script>(function(){try{var t=localStorage.getItem('theme')||'light';document.documentElement.setAttribute('data-theme',t);}catch(e){document.documentElement.setAttribute('data-theme','light');}})();</script>
    <?php } ?>
    <link rel="stylesheet" crossorigin href="<?= htmlspecialchars($assets['assetBase'] . $assets['cssFile'] . '?v=' . $assets['cssVersion'], ENT_QUOTES, 'UTF-8') ?>">
    <?php if (function_exists('renderSystemFontHeadMarkup')) {
        renderSystemFontHeadMarkup();
    } ?>
    <?php if ($desktopLatestVersion !== null):
        $desktopBannerCss = dirname(__DIR__) . '/assets/css/desktop-update-banner.css';
        $desktopBannerJs = dirname(__DIR__) . '/assets/js/desktop-update-banner.js';
        $desktopBannerCssVer = is_file($desktopBannerCss) ? (int) filemtime($desktopBannerCss) : time();
        $desktopBannerJsVer = is_file($desktopBannerJs) ? (int) filemtime($desktopBannerJs) : time();
    ?>
    <link rel="stylesheet" href="<?= htmlspecialchars(function_exists('app_url') ? app_url('/assets/css/desktop-update-banner.css') : '/assets/css/desktop-update-banner.css') ?>?v=<?= $desktopBannerCssVer ?>">
    <script>
    window.__ERP_DESKTOP_UPDATE__ = <?= json_encode([
        'latestVersion' => $desktopLatestVersion,
        'downloadUrl' => $desktopAppDownloadUrl,
    ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) ?>;
    </script>
    <script src="<?= htmlspecialchars(function_exists('app_url') ? app_url('/assets/js/desktop-update-banner.js') : '/assets/js/desktop-update-banner.js') ?>?v=<?= $desktopBannerJsVer ?>" defer></script>
    <?php endif; ?>
    <script>
        window.__SELECT_MODULE_CFG__ = <?= json_encode($selectModuleConfig, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) ?>;
    </script>
    <?php if (function_exists('erp_get_nav_back_script_html')) {
        echo erp_get_nav_back_script_html();
    } elseif (is_file(dirname(__DIR__) . '/includes/nav-back-script.php')) {
        require dirname(__DIR__) . '/includes/nav-back-script.php';
    } ?>
    <?php require dirname(__DIR__) . '/includes/text-selection-copy-assets.php'; ?>
</head>
<body>
    <noscript><div style="padding:2rem;font-family:sans-serif;">JavaScript is required to select a module.</div></noscript>
    <div id="root"></div>
    <script type="module" crossorigin src="<?= htmlspecialchars($assets['assetBase'] . $assets['jsFile'] . '?v=' . $assets['jsVersion'], ENT_QUOTES, 'UTF-8') ?>"></script>
    <?php
    $poVerifyReminderPartial = dirname(__DIR__) . '/includes/partials/po_verify_reminder_popup.php';
    if (is_file($poVerifyReminderPartial)) {
        require $poVerifyReminderPartial;
    }
    ?>
</body>
</html>
