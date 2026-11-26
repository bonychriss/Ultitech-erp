<?php

declare(strict_types=1);

namespace App\Domains\Attendance;

/**
 * Attendance React shell: Vite dist under attendance/attendance-ui + ERP Blade chrome.
 */
final class AttendanceShell
{
    /**
     * @param array<string,mixed> $cfg
     * @return array{
     *   pageTitle:string,
     *   bodyClass:string,
     *   headMarkup:string,
     *   footerScripts:string,
     *   employeeHeaderTitle:?string,
     *   hideHeaderCompanyBranding:bool,
     *   employeeHeaderExtraClass:string,
     *   mainRootClass:string
     * }|null
     */
    public function viewData(array $cfg = []): ?array
    {
        $assets = $this->loadAssets();
        if ($assets === null) {
            return null;
        }

        $erp = is_array($cfg['erp'] ?? null) ? $cfg['erp'] : [];
        $page = strtolower(trim((string) ($cfg['page'] ?? 'clock')));
        if (!in_array($page, ['analytics', 'overtime', 'logs'], true)) {
            $page = 'clock';
        }

        if ($page === 'analytics' || $page === 'overtime') {
            $period = isset($cfg['period']) ? (int) $cfg['period'] : null;
            $boot = (new AnalyticsBoot())->build($erp, $period);
            $boot['page'] = $page;
            $wallpaperUrl = (new ClockBoot())->wallpaperUrl();
            if ($page === 'overtime') {
                $pageTitle = 'Overtime';
                $headerTitle = 'Overtime';
            } else {
                $pageTitle = 'Stats';
                $headerTitle = 'Stats';
            }
            $bodyClass = 'page-products-desk page-attendance-desk page-attendance-analytics page-attendance-laravel page-erp-laravel';
            if ($page === 'overtime') {
                $bodyClass .= ' page-attendance-overtime';
            }
        } elseif ($page === 'logs') {
            $boot = (new LogsBoot())->build($erp);
            $wallpaperUrl = (new ClockBoot())->wallpaperUrl();
            $pageTitle = 'Logs';
            $headerTitle = 'Logs';
            $bodyClass = 'page-products-desk page-attendance-desk page-attendance-analytics page-attendance-logs page-attendance-laravel page-erp-laravel';
        } else {
            $boot = (new ClockBoot())->build($erp);
            $wallpaperUrl = (new ClockBoot())->wallpaperUrl();
            $pageTitle = 'Attendance';
            $headerTitle = null;
            $bodyClass = 'page-products-desk page-attendance-desk page-attendance-laravel page-erp-laravel';
        }

        $cssUrl = $assets['assetBase'] . $assets['cssFile'] . '?v=' . $assets['cssVersion'];
        $jsUrl = $assets['assetBase'] . $assets['jsFile'] . '?v=' . $assets['jsVersion'];

        $bootJson = json_encode(
            $boot,
            JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | (defined('JSON_INVALID_UTF8_SUBSTITUTE') ? JSON_INVALID_UTF8_SUBSTITUTE : 0)
        );
        if ($bootJson === false) {
            $bootJson = '{"page":"' . $page . '","data":{}}';
        }

        $headMarkup = $this->commonHeadExtras()
            . '<link href="https://fonts.googleapis.com/css2?family=Outfit:wght@300;400;500;600;700&family=Space+Grotesk:wght@500;600;700&family=Manrope:wght@400;500;600;700&display=swap" rel="stylesheet">' . "\n"
            . '<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">' . "\n"
            . '<link rel="stylesheet" crossorigin href="' . htmlspecialchars($cssUrl, ENT_QUOTES, 'UTF-8') . '">' . "\n"
            . $this->deskChromeCss($wallpaperUrl) . "\n"
            . '<script>window.__ATTENDANCE_PAGE__ = ' . $bootJson . ';</script>';

        $footerScripts = '<script type="module" crossorigin src="'
            . htmlspecialchars($jsUrl, ENT_QUOTES, 'UTF-8')
            . '"></script>';

        return [
            'pageTitle' => $pageTitle,
            'bodyClass' => $bodyClass,
            'headMarkup' => $headMarkup,
            'footerScripts' => $footerScripts,
            'employeeHeaderTitle' => $headerTitle,
            'hideHeaderCompanyBranding' => true,
            'hideErpBreadcrumbs' => $page === 'clock' || $page === 'logs',
            'employeeHeaderExtraClass' => 'employee-header--products-desk',
            'mainRootClass' => 'att-react-root',
        ];
    }

    /**
     * @return array{assetBase:string,cssFile:string,jsFile:string,cssVersion:string,jsVersion:string}|null
     */
    public function loadAssets(): ?array
    {
        $root = rtrim((string) config('erp.app_root'), '\\/');
        $distRel = (string) (config('erp.react_dist.attendance') ?: 'attendance/attendance-ui/dist');
        $jsFile = 'attendance-ui.js';
        $cssFile = 'attendance-ui.css';
        $jsPath = $root . '/' . $distRel . '/assets/' . $jsFile;
        $cssPath = $root . '/' . $distRel . '/assets/' . $cssFile;

        if (!is_file($jsPath) || !is_file($cssPath)) {
            // Fallback: parse Vite index.html for hashed asset names.
            $distIndex = $root . '/' . $distRel . '/index.html';
            if (!is_file($distIndex)) {
                return null;
            }
            $distHtml = file_get_contents($distIndex) ?: '';
            preg_match('/src="\.\/assets\/([^"]+\.js)"/', $distHtml, $jsMatch);
            preg_match('/href="\.\/assets\/([^"]+\.css)"/', $distHtml, $cssMatch);
            $jsFile = $jsMatch[1] ?? '';
            $cssFile = $cssMatch[1] ?? '';
            if ($jsFile === '' || $cssFile === '') {
                return null;
            }
            $jsPath = $root . '/' . $distRel . '/assets/' . $jsFile;
            $cssPath = $root . '/' . $distRel . '/assets/' . $cssFile;
            if (!is_file($jsPath) || !is_file($cssPath)) {
                return null;
            }
        }

        $assetBase = function_exists('app_url')
            ? rtrim((string) app_url('/' . $distRel . '/assets/'), '/') . '/'
            : '/public_html/' . $distRel . '/assets/';

        return [
            'assetBase' => $assetBase,
            'cssFile' => $cssFile,
            'jsFile' => $jsFile,
            'cssVersion' => (string) filemtime($cssPath),
            'jsVersion' => (string) filemtime($jsPath),
        ];
    }

    private function commonHeadExtras(): string
    {
        $parts = [
            '<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">',
        ];
        if (function_exists('app_url')) {
            $erpStylePath = rtrim((string) config('erp.app_root'), '\\/') . '/assets/css/style.css';
            $erpStyleVer = is_file($erpStylePath) ? (int) filemtime($erpStylePath) : time();
            $parts[] = '<link rel="stylesheet" href="' . htmlspecialchars(app_url('/assets/css/style.css'), ENT_QUOTES, 'UTF-8') . '?v=' . $erpStyleVer . '">';
            if (function_exists('erp_dark_theme_css_url')) {
                $parts[] = '<link rel="stylesheet" id="erp-dark-theme" href="' . htmlspecialchars(erp_dark_theme_css_url(), ENT_QUOTES, 'UTF-8') . '">';
            }
        }

        return implode("\n", $parts) . "\n";
    }

    private function deskChromeCss(string $wallpaperUrl): string
    {
        $wp = htmlspecialchars($wallpaperUrl, ENT_QUOTES, 'UTF-8');

        return <<<CSS
<style>
body.page-attendance-desk.dashboard .layout-main-wrapper { align-items: stretch; }
body.page-attendance-desk.dashboard .layout-main-wrapper > .flex-grow-1 {
    min-height: 0;
    display: flex;
    flex-direction: column;
}
@media (min-width: 992px) {
    body.page-attendance-desk .layout-main-wrapper { gap: 12px !important; }
}
body.page-attendance-desk,
body.page-attendance-desk.dashboard,
body.page-attendance-desk .layout-main-wrapper,
body.page-attendance-desk .layout-main-wrapper > .flex-grow-1 {
    background: #f8fafc !important;
}
/* Light sidebar nav (company-settings style) */
body.page-attendance-desk #native-sidebar,
body.page-attendance-desk .sidebar-container {
    background: #ffffff !important;
    border-right: 1px solid #e5e7eb !important;
    --sidebar-bg: #ffffff;
    --sidebar-text: #475569;
    --sidebar-icon-color: #64748b;
    --sidebar-hover-bg: transparent;
    --sidebar-hover-text: #0f172a;
    --sidebar-hover-icon: #0f172a;
    --sidebar-active-bg: transparent;
    --sidebar-active-text: #0f172a;
    --sidebar-border: #e5e7eb;
}
body.page-attendance-desk #native-sidebar .nav-pills {
    position: relative;
    margin-left: 0;
    padding-left: 0;
    border-left: 0 !important;
}
body.page-attendance-desk #native-sidebar .nav-pills .nav-link {
    position: relative;
    color: #475569 !important;
    font-weight: 400 !important;
    font-size: 0.875rem !important;
    line-height: 1.35 !important;
    background: transparent !important;
    border: 0 !important;
    border-radius: 0.55rem !important;
    box-shadow: none !important;
    transform: none !important;
    padding: 0.52rem 0.7rem !important;
    margin: 0.12rem 0 !important;
    gap: 0.55rem !important;
    overflow: visible !important;
}
body.page-attendance-desk #native-sidebar .nav-pills .nav-link::before {
    content: '' !important;
    display: block !important;
    position: absolute;
    left: 0.2rem;
    top: 50%;
    width: 2.5px;
    height: 0;
    border-radius: 999px;
    background: #94a3b8;
    transform: translateY(-50%);
    opacity: 0;
    transition: height 0.18s ease, opacity 0.18s ease, background 0.18s ease;
}
body.page-attendance-desk #native-sidebar .nav-pills .nav-link i {
    color: #64748b !important;
    font-size: 0.9rem !important;
    width: 1.05rem !important;
    transform: none !important;
    filter: none !important;
}
body.page-attendance-desk #native-sidebar .nav-pills .nav-link:hover {
    color: #0f172a !important;
    background: transparent !important;
    box-shadow: none !important;
    padding-left: 0.7rem !important;
}
body.page-attendance-desk #native-sidebar .nav-pills .nav-link:hover::before {
    height: 1.05rem;
    opacity: 1;
    background: #64748b;
}
body.page-attendance-desk #native-sidebar .nav-pills .nav-link:hover i {
    color: #0f172a !important;
    transform: none !important;
    filter: none !important;
}
body.page-attendance-desk #native-sidebar .nav-pills .nav-link.active {
    color: #0f172a !important;
    font-weight: 600 !important;
    background: transparent !important;
    box-shadow: none !important;
    transform: none !important;
}
body.page-attendance-desk #native-sidebar .nav-pills .nav-link.active::before {
    content: '' !important;
    display: block !important;
    height: 1.15rem;
    opacity: 1;
    background: #0f172a;
}
body.page-attendance-desk #native-sidebar .nav-pills .nav-link.active i {
    color: #0f172a !important;
}
body.page-attendance-desk #native-sidebar .sidebar-text,
body.page-attendance-desk #native-sidebar .nav-link span {
    font-weight: inherit !important;
}
body.page-attendance-desk #native-sidebar .nav-section-label,
body.page-attendance-desk #native-sidebar .sidebar-section-title,
body.page-attendance-desk #native-sidebar .text-uppercase {
    color: #94a3b8 !important;
    font-size: 0.68rem !important;
    letter-spacing: 0.05em !important;
    margin: 0.85rem 0 0.35rem !important;
    padding-top: 0.15rem !important;
}
body.page-attendance-desk #native-sidebar .user-profile-link,
body.page-attendance-desk #native-sidebar .sidebar-user-name {
    font-size: 0.875rem !important;
}
body.page-attendance-desk #native-sidebar .user-profile-link {
    margin-bottom: 0.35rem !important;
    padding-top: 0.35rem !important;
    padding-bottom: 0.35rem !important;
}
body.page-attendance-desk #native-sidebar .nav-pills .nav-item {
    margin: 0 !important;
}
body.page-attendance-desk .employee-header.employee-header--products-desk {
    background: #f8fafc !important;
    border: none !important;
    box-shadow: none !important;
    padding: 0 1.25rem !important;
    margin-bottom: 0;
    height: auto !important;
    min-height: 0;
    position: sticky !important;
    top: 0 !important;
    z-index: 1020 !important;
}
@media (max-width: 991.98px) {
    /* Let global mobile top chrome paint the header / status bar */
    body.page-attendance-desk .employee-header.employee-header--products-desk,
    html[data-theme="dark"] body.page-attendance-desk .employee-header.employee-header--products-desk,
    html[data-theme="dark"] body.page-attendance-analytics .employee-header.employee-header--products-desk {
        background: transparent !important;
    }
    body.page-attendance-desk .layout-main-wrapper,
    body.page-attendance-desk .layout-main-wrapper > .flex-grow-1 {
        background: transparent !important;
    }
}
body.page-attendance-desk .employee-header--products-desk::after { display: none !important; }
body.page-attendance-desk .employee-header--products-desk .header-content {
    display: flex !important;
    flex-wrap: nowrap !important;
    align-items: center !important;
    padding: 0.65rem 0 !important;
    min-height: 0;
    width: 100%;
    background: transparent !important;
    gap: 0.5rem;
}
body.page-attendance-desk .employee-header--products-desk .header-right.header-actions-tray {
    margin-left: auto !important;
}
body.page-attendance-desk .employee-header-menu-btn,
body.page-attendance-desk .employee-header-menu-btn.btn,
body.page-attendance-desk .employee-header-menu-btn.btn-link,
body.page-attendance-desk .employee-header-menu-btn[style] {
    background: transparent !important;
    background-color: transparent !important;
    border: 0 !important;
    box-shadow: none !important;
    outline: none !important;
    border-radius: 0 !important;
}
body.page-attendance-desk .employee-header-menu-btn .erp-hamburger {
    background: transparent !important;
    border: 0 !important;
    box-shadow: none !important;
}
body.page-attendance-analytics .employee-header--products-desk .employee-header-page-title {
    font-weight: 500 !important;
}
main.main-content.att-react-root {
    flex: 1 1 auto;
    width: 100% !important;
    max-width: none !important;
    margin: 0 !important;
    padding: 0 1.25rem 2.5rem !important;
    overflow: auto !important;
    box-sizing: border-box;
    background: #f8fafc !important;
}
main.main-content.att-react-root #root {
    width: 100%;
    max-width: none;
    margin: 0;
    min-height: 320px;
}
@media (max-width: 767.98px) {
    body.page-attendance-desk .employee-header.employee-header--products-desk { padding: 0 0.75rem !important; }
    main.main-content.att-react-root {
        padding: 0 0.75rem 1.25rem !important;
        overflow-x: hidden !important;
        width: 100% !important;
        max-width: 100% !important;
    }
    main.main-content.att-react-root #root,
    body.page-attendance-desk .att-shell,
    body.page-attendance-desk .att-main,
    body.page-attendance-desk .att-grid,
    body.page-attendance-desk .att-col-left,
    body.page-attendance-desk .clock-card-v2,
    body.page-attendance-desk .sig-card {
        width: 100% !important;
        max-width: 100% !important;
        box-sizing: border-box !important;
    }
    body.page-attendance-desk .att-grid {
        display: flex !important;
        flex-direction: column !important;
        grid-template-columns: none !important;
    }
}
@media (max-width: 575.98px) {
    main.main-content.att-react-root {
        padding: 0 0.6rem 1rem !important;
    }
}
/* Safety: never show floating mobile footer on Stats */
@media (max-width: 991.98px) {
    body.page-attendance-analytics .mobile-footer {
        display: none !important;
    }
    body.page-attendance-analytics.has-mobile-footer {
        padding-bottom: 0 !important;
    }
}
body.page-attendance-analytics #erp-nav-back-control {
    display: none !important;
}
html[data-theme="dark"] body.page-attendance-desk,
html[data-theme="dark"] body.page-attendance-desk.dashboard,
html[data-theme="dark"] body.page-attendance-analytics,
html[data-theme="dark"] body.page-attendance-desk .layout-main-wrapper,
html[data-theme="dark"] body.page-attendance-desk .layout-main-wrapper > .flex-grow-1,
html[data-theme="dark"] body.page-attendance-desk main.main-content,
html[data-theme="dark"] body.page-attendance-desk main.main-content.att-react-root,
html[data-theme="dark"] body.page-attendance-analytics main.main-content.att-react-root {
    background: #020617 !important;
}
html[data-theme="dark"] body.page-attendance-desk .employee-header.employee-header--products-desk,
html[data-theme="dark"] body.page-attendance-analytics .employee-header.employee-header--products-desk {
    background: #020617 !important;
    border-bottom-color: #1e293b !important;
}
html[data-theme="dark"] body.page-attendance-desk .att-shell,
html[data-theme="dark"] body.page-attendance-analytics .att-shell {
    background: #020617 !important;
    color: #e2e8f0 !important;
}
html[data-theme="dark"] body.page-attendance-analytics .att-shell.att-page-analytics {
    background: transparent !important;
}
/* Pro hero cover: photo on .clock-card-v2-photo, dark overlay in attendance-ui.css */
body.page-attendance-desk .clock-card-v2 {
    --att-clock-photo: url('{$wp}');
    background-color: #0f172a !important;
    background-image: none !important;
    box-shadow: 0 14px 36px rgba(15, 23, 42, 0.22) !important;
}
body.page-attendance-desk .clock-card-v2-photo--base:not([style*="background-image"]) {
    background-image: var(--att-clock-photo);
}
body.page-attendance-desk .clock-card-v2-photo {
    background-position: center center !important;
    background-size: cover !important;
    background-repeat: no-repeat !important;
    background-color: transparent !important;
}
/* Always hide clock-desk breadcrumbs/title (match local attendance desk). */
body.page-attendance-desk:not(.page-attendance-analytics) .employee-header--products-desk .employee-header-page-title,
body.page-attendance-desk:not(.page-attendance-analytics) .employee-header--products-desk .employee-header-page-heading,
body.page-attendance-desk:not(.page-attendance-analytics) .erp-auto-breadcrumb,
body.page-attendance-desk:not(.page-attendance-analytics) #erp-auto-breadcrumb,
body.page-attendance-desk:not(.page-attendance-analytics) .att-page-clock .att-top-bar {
    display: none !important;
}
/* Logs keeps one header title; hide breadcrumb trail (Home / Logs / Logs). */
body.page-attendance-logs .erp-auto-breadcrumb,
body.page-attendance-logs #erp-auto-breadcrumb,
body.page-attendance-logs .employee-header--products-desk .erp-auto-breadcrumb {
    display: none !important;
}
/* Keep Logs page background constant (no white/transparent cut at bottom). */
body.page-attendance-logs,
body.page-attendance-logs.dashboard,
body.page-attendance-logs .layout-main-wrapper,
body.page-attendance-logs .layout-main-wrapper > .flex-grow-1,
body.page-attendance-logs main.main-content.att-react-root,
body.page-attendance-logs main.main-content.att-react-root #root,
body.page-attendance-logs .att-shell.att-page-logs {
    background: #f8fafc !important;
}
body.page-attendance-logs .employee-header.employee-header--products-desk {
    background: #f8fafc !important;
}
@media (max-width: 991.98px) {
    body.page-attendance-logs .layout-main-wrapper,
    body.page-attendance-logs .layout-main-wrapper > .flex-grow-1,
    body.page-attendance-logs .employee-header.employee-header--products-desk {
        background: #f8fafc !important;
    }
}
html[data-theme="dark"] body.page-attendance-logs,
html[data-theme="dark"] body.page-attendance-logs.dashboard,
html[data-theme="dark"] body.page-attendance-logs .layout-main-wrapper,
html[data-theme="dark"] body.page-attendance-logs .layout-main-wrapper > .flex-grow-1,
html[data-theme="dark"] body.page-attendance-logs main.main-content.att-react-root,
html[data-theme="dark"] body.page-attendance-logs main.main-content.att-react-root #root,
html[data-theme="dark"] body.page-attendance-logs .att-shell.att-page-logs,
html[data-theme="dark"] body.page-attendance-logs .employee-header.employee-header--products-desk {
    background: #020617 !important;
}
@media (min-width: 768px) {
    body.page-attendance-desk:not(.page-attendance-analytics) .employee-header.employee-header--products-desk .header-content {
        padding: 0.35rem 0 !important;
    }
    body.page-attendance-desk:not(.page-attendance-analytics) main.main-content.att-react-root {
        padding-top: 0.35rem !important;
    }
    body.page-attendance-desk:not(.page-attendance-analytics) .att-shell.att-page-clock {
        padding-top: 0 !important;
    }
}
</style>
CSS;
    }
}
