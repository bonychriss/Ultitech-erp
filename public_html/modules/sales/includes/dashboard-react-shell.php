<?php
/**
 * React shell for sales dashboard (exp-desk layout).
 */
$GLOBALS['_erp_header_style_linked'] = true;
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= htmlspecialchars($page_title) ?> - ERP</title>
    <script>
    (function() {
        var t = localStorage.getItem('theme') || 'light';
        document.documentElement.setAttribute('data-theme', t);
    })();
    </script>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <?= dashboardDeskShellHeadExtras() ?>
    <?= $dashboardHeadMarkup ?>
</head>
<body class="dashboard sales-dashboard page-sales-module page-exp-desk exp-dashboard-page page-sales-dashboard-desk<?= !empty($isStatisticsDesk) ? ' page-sales-statistics-desk' : '' ?>">

<?php include __DIR__ . '/../../../includes/header_employee.php'; ?>

<style>
body.page-exp-desk.dashboard .layout-main-wrapper { align-items: stretch; }
body.page-sales-dashboard-desk #erp-auto-breadcrumb {
    display: none !important;
}
body.page-sales-dashboard-desk .employee-header--exp-desk .employee-header-page-heading {
    display: flex !important;
    flex-direction: column !important;
    align-items: flex-start !important;
    gap: 0.2rem !important;
    margin-left: 0 !important;
    min-width: 0;
    flex: 1 1 auto;
}
body.page-sales-dashboard-desk .employee-header--exp-desk .employee-header-page-subtitle {
    display: flex !important;
    gap: 0 !important;
    align-items: center;
    margin: 0 !important;
    line-height: 1.3 !important;
}
body.page-sales-dashboard-desk .employee-header--exp-desk .sales-desk-breadcrumb,
body.page-sales-dashboard-desk .employee-header--exp-desk .sales-stat-breadcrumb {
    display: inline-flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 0.35rem;
    margin: 0;
    padding: 0;
    font-size: 0.8rem;
    line-height: 1.3;
}
body.page-sales-dashboard-desk .employee-header--exp-desk .vv-breadcrumb-link {
    color: #64748b !important;
    font-weight: 500;
    text-decoration: none !important;
}
body.page-sales-dashboard-desk .employee-header--exp-desk .vv-breadcrumb-link:hover {
    color: #0f172a !important;
}
body.page-sales-dashboard-desk .employee-header--exp-desk .vv-breadcrumb-sep {
    color: #cbd5e1;
}
body.page-sales-dashboard-desk .employee-header--exp-desk .vv-breadcrumb-current {
    color: #475569;
    font-weight: 600;
}
body.page-sales-statistics-desk .employee-header.employee-header--exp-desk {
    position: relative !important;
}
body.page-sales-statistics-desk .employee-header--exp-desk .header-content {
    position: relative !important;
}
body.page-sales-statistics-desk .employee-header--exp-desk .employee-header-page-heading {
    display: flex !important;
    margin-left: 0 !important;
    min-width: 0;
    flex: 1 1 auto;
}
body.page-sales-statistics-desk .employee-header--exp-desk .header-right.header-actions-tray {
    display: flex !important;
    align-items: center !important;
    justify-content: flex-end !important;
    margin-left: auto !important;
    flex: 0 0 auto !important;
    gap: 0.5rem !important;
}
body.page-exp-desk.dashboard .layout-main-wrapper > .flex-grow-1 {
    min-height: 0;
    display: flex;
    flex-direction: column;
}
body.page-exp-desk,
body.page-exp-desk.dashboard,
body.page-exp-desk .layout-main-wrapper,
body.page-exp-desk .layout-main-wrapper > .flex-grow-1 {
    background: #f1f5f9 !important;
}
body.page-exp-desk .employee-header.employee-header--exp-desk {
    background: #f1f5f9 !important;
    border: none !important;
    box-shadow: none !important;
    padding: 0 1.25rem !important;
    margin-bottom: 0;
    height: auto !important;
    min-height: 0;
    position: static !important;
}
body.page-sales-statistics-desk .employee-header.employee-header--exp-desk {
    position: relative !important;
}
html body.dashboard.page-exp-desk:not(.att-top-chrome-hidden) header.employee-header.employee-header--exp-desk,
html body.dashboard.page-exp-desk.att-top-chrome-hidden header.employee-header.employee-header--exp-desk {
    position: static !important;
    top: auto !important;
    z-index: auto !important;
}
html body.dashboard.page-exp-desk.page-sales-statistics-desk:not(.att-top-chrome-hidden) header.employee-header.employee-header--exp-desk,
html body.dashboard.page-exp-desk.page-sales-statistics-desk.att-top-chrome-hidden header.employee-header.employee-header--exp-desk {
    position: relative !important;
}
body.page-exp-desk .employee-header--exp-desk::after { display: none !important; }
body.page-exp-desk .employee-header--exp-desk .header-content {
    display: flex !important;
    flex-wrap: nowrap !important;
    align-items: center !important;
    padding: 0.75rem 0 0.5rem !important;
    width: 100%;
    background: transparent !important;
    gap: 0.5rem 1rem;
}
body.page-exp-desk .employee-header--exp-desk .employee-header-page-title {
    font-size: clamp(1.125rem, 2vw, 1.5rem) !important;
    font-weight: 700 !important;
    color: #0f172a !important;
}
main.main-content.exp-desk-react-root {
    flex: 1 1 auto;
    width: 100% !important;
    max-width: none !important;
    margin: 0 !important;
    padding: 0 1.25rem 2rem !important;
    overflow: auto !important;
    background: #f1f5f9 !important;
}
main.main-content.exp-desk-react-root #root {
    width: 100%;
    max-width: none;
    margin: 0;
    min-height: 320px;
}
@media (max-width: 767.98px) {
    main.main-content.exp-desk-react-root { padding: 0 0.75rem 1.5rem !important; }
}
html[data-theme="dark"] body.page-exp-desk,
html[data-theme="dark"] body.page-exp-desk main.main-content.exp-desk-react-root {
    background: #0f172a !important;
}
html[data-theme="dark"] body.page-exp-desk .employee-header.employee-header--exp-desk {
    background: #0f172a !important;
}
html[data-theme="dark"] body.page-exp-desk .employee-header--exp-desk .employee-header-page-title {
    color: #f8fafc !important;
}
</style>

<main class="main-content exp-desk-react-root">
    <noscript>
        <div style="padding:1rem;border:1px solid #fecaca;background:#fef2f2;color:#991b1b;border-radius:10px;">
            <strong>JavaScript is required</strong>
            <p style="margin:0.35rem 0 0;">Enable JavaScript to view the sales dashboard.</p>
        </div>
    </noscript>
    <div id="root"></div>
</main>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script type="module" crossorigin src="<?= htmlspecialchars($assets['assetBase'] . $assets['jsFile'] . '?v=' . $assets['jsVersion'], ENT_QUOTES, 'UTF-8') ?>"></script>

</div><!-- /.flex-grow-1 -->
</div><!-- /.layout-main-wrapper -->
</body>
</html>
