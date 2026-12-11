<?php

declare(strict_types=1);

namespace App\Domains\AiAssistant;

/**
 * ChatGPT-style AI Assistant shell. Messages go to modules/ai-agent/api.php.
 */
final class AiAssistantShell
{
    /**
     * @param array<string,mixed> $cfg
     * @return array<string,mixed>|null
     */
    public function viewData(array $cfg = []): ?array
    {
        $root = rtrim((string) config('erp.app_root'), '\\/');
        $assets = $this->loadReactAssets($root);
        if ($assets === null) {
            return null;
        }

        $erp = is_array($cfg['erp'] ?? null) ? $cfg['erp'] : [];
        $full = trim((string) ($erp['full_name'] ?? ''));
        $first = $full !== '' ? (string) (preg_split('/\s+/', $full)[0] ?? '') : '';
        $boot = [
            'csrf' => (string) ($erp['csrf'] ?? ''),
            'apiUrl' => (string) ($erp['api_url'] ?? ''),
            'firstName' => $first,
            'module' => (string) ($erp['module'] ?? ''),
        ];
        $bootJson = json_encode(
            $boot,
            JSON_UNESCAPED_SLASHES
            | JSON_UNESCAPED_UNICODE
            | JSON_HEX_TAG
            | JSON_HEX_AMP
            | (defined('JSON_INVALID_UTF8_SUBSTITUTE') ? JSON_INVALID_UTF8_SUBSTITUTE : 0)
        );
        if ($bootJson === false) {
            $bootJson = '{"csrf":"","apiUrl":"","firstName":"","module":""}';
        }

        $uiJs = $assets['assetBase'] . $assets['jsFile'] . '?v=' . $assets['jsVersion'];
        $uiCssTag = '';
        if (($assets['cssFile'] ?? '') !== '') {
            $uiCss = $assets['assetBase'] . $assets['cssFile'] . '?v=' . $assets['cssVersion'];
            $uiCssTag = '<link rel="stylesheet" crossorigin href="' . htmlspecialchars($uiCss, ENT_QUOTES, 'UTF-8') . '">' . "\n";
        }

        $companySlug = trim((string) ($erp['company_slug'] ?? ''));
        $homeUrl = function_exists('company_url') && $companySlug !== ''
            ? company_url('select-module', $companySlug)
            : (function_exists('app_url') ? app_url('/select-module.php') : '/select-module.php');
        $adminUrl = function_exists('company_url')
            ? company_url('admin/dashboard.php', $companySlug !== '' ? $companySlug : null)
            : (function_exists('app_url') ? app_url('/admin/dashboard.php') : '/admin/dashboard.php');
        $employeeHeaderSubtitle = '<nav class="vv-breadcrumb ai-assistant-breadcrumb" aria-label="Breadcrumb">'
            . '<a class="vv-breadcrumb-link erp-nav-back-ignore" href="' . htmlspecialchars($homeUrl, ENT_QUOTES, 'UTF-8') . '">Home</a>'
            . '<span class="vv-breadcrumb-sep">/</span>'
            . '<a class="vv-breadcrumb-link erp-nav-back-ignore" href="' . htmlspecialchars($adminUrl . '?module=' . rawurlencode((string) ($erp['module'] ?? '')), ENT_QUOTES, 'UTF-8') . '">Vouchers</a>'
            . '<span class="vv-breadcrumb-sep">/</span>'
            . '<span class="vv-breadcrumb-current">AI Assistant</span>'
            . '</nav>';

        $headMarkup = '<link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600&display=swap" rel="stylesheet">' . "\n"
            . $uiCssTag
            . $this->pageChromeCss() . "\n"
            . '<script>window.__AI_ASSISTANT__ = ' . $bootJson . ';</script>';

        return [
            'pageTitle' => 'AI Assistant',
            'bodyClass' => 'page-ai-assistant page-erp-laravel',
            'headMarkup' => $headMarkup,
            'footerScripts' => '<script type="module" crossorigin src="'
                . htmlspecialchars($uiJs, ENT_QUOTES, 'UTF-8')
                . '"></script>',
            'employeeHeaderTitle' => 'AI Assistant',
            'employeeHeaderSubtitle' => $employeeHeaderSubtitle,
            'hideHeaderCompanyBranding' => true,
            'employeeHeaderExtraClass' => 'employee-header--ai-assistant',
            'mainRootClass' => 'ai-assistant-react-root',
        ];
    }

    private function pageChromeCss(): string
    {
        return <<<'CSS'
<style>
body.page-ai-assistant,
body.page-ai-assistant.dashboard,
body.page-ai-assistant .layout-main-wrapper,
body.page-ai-assistant .layout-main-wrapper > .flex-grow-1,
body.page-ai-assistant main.main-content.ai-assistant-react-root {
    background: #ffffff !important;
}
body.page-ai-assistant .layout-main-wrapper {
    display: flex !important;
    flex-direction: row !important;
    align-items: stretch !important;
    min-height: 100vh;
    height: 100vh;
    overflow: hidden;
}
body.page-ai-assistant #native-sidebar {
    height: 100vh !important;
    max-height: 100vh !important;
    align-self: stretch !important;
    flex: 0 0 var(--sidebar-width) !important;
    overflow-y: auto !important;
}
body.page-ai-assistant .layout-main-wrapper > .flex-grow-1 {
    display: flex !important;
    flex-direction: column !important;
    flex: 1 1 auto;
    min-width: 0;
    min-height: 0;
    height: 100vh;
    overflow: hidden;
}
body.page-ai-assistant .employee-header.employee-header--ai-assistant {
    background: #f8fafc !important;
    border: none !important;
    box-shadow: none !important;
    min-height: 0;
    height: auto !important;
    flex: 0 0 auto !important;
    padding: 0 1.25rem !important;
    position: relative !important;
    z-index: 1020 !important;
}
body.page-ai-assistant .employee-header--ai-assistant::after {
    display: none !important;
}
body.page-ai-assistant .employee-header--ai-assistant .header-content {
    display: flex !important;
    flex-wrap: nowrap !important;
    align-items: center !important;
    padding: 0.75rem 0 0.5rem !important;
    min-height: 0;
    width: 100%;
    background: transparent !important;
    gap: 0.5rem 1rem;
}
body.page-ai-assistant .employee-header--ai-assistant .employee-header-page-heading {
    margin-left: 0 !important;
    min-width: 0;
    flex: 1 1 auto;
}
body.page-ai-assistant .employee-header--ai-assistant .employee-header-page-title {
    font-size: clamp(1.125rem, 2vw, 1.5rem) !important;
    font-weight: 700 !important;
    color: #0f172a !important;
    letter-spacing: -0.02em;
}
body.page-ai-assistant .employee-header--ai-assistant .employee-header-page-subtitle {
    color: inherit !important;
}
body.page-ai-assistant .employee-header--ai-assistant .ai-assistant-breadcrumb {
    display: inline-flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 0.35rem;
    margin: 0;
    font-size: 0.82rem;
    line-height: 1.3;
}
body.page-ai-assistant .employee-header--ai-assistant .ai-assistant-breadcrumb .vv-breadcrumb-link {
    color: #2563eb !important;
    font-weight: 600;
    text-decoration: none !important;
}
body.page-ai-assistant .employee-header--ai-assistant .ai-assistant-breadcrumb .vv-breadcrumb-link:hover {
    color: #1d4ed8 !important;
    text-decoration: underline !important;
}
body.page-ai-assistant .employee-header--ai-assistant .ai-assistant-breadcrumb .vv-breadcrumb-sep {
    color: #94a3b8;
}
body.page-ai-assistant .employee-header--ai-assistant .ai-assistant-breadcrumb .vv-breadcrumb-current {
    color: #64748b;
    font-weight: 600;
}
body.page-ai-assistant main.main-content.ai-assistant-react-root {
    flex: 1 1 auto;
    width: 100% !important;
    max-width: none !important;
    margin: 0 !important;
    padding: 0 0 72px !important;
    overflow: hidden !important;
    display: flex !important;
    flex-direction: column;
    min-height: 0;
    position: relative !important;
}
body.page-ai-assistant main.main-content.ai-assistant-react-root #root {
    flex: 1;
    min-height: 0;
    display: flex;
    flex-direction: column;
}
html[data-theme="dark"] body.page-ai-assistant,
html[data-theme="dark"] body.page-ai-assistant.dashboard,
html[data-theme="dark"] body.page-ai-assistant .layout-main-wrapper,
html[data-theme="dark"] body.page-ai-assistant .layout-main-wrapper > .flex-grow-1,
html[data-theme="dark"] body.page-ai-assistant main.main-content.ai-assistant-react-root,
html[data-theme="dark"] body.page-ai-assistant .employee-header.employee-header--ai-assistant,
html[data-theme="dark"] body.page-ai-assistant #native-sidebar {
    background: #212121 !important;
}
html[data-theme="dark"] body.page-ai-assistant .employee-header--ai-assistant .employee-header-page-title {
    color: #e9edef !important;
}
html[data-theme="dark"] body.page-ai-assistant .employee-header--ai-assistant .ai-assistant-breadcrumb .vv-breadcrumb-link {
    color: #00a884 !important;
}
html[data-theme="dark"] body.page-ai-assistant .employee-header--ai-assistant .ai-assistant-breadcrumb .vv-breadcrumb-sep,
html[data-theme="dark"] body.page-ai-assistant .employee-header--ai-assistant .ai-assistant-breadcrumb .vv-breadcrumb-current {
    color: #8696a0 !important;
}
</style>
CSS;
    }

    /**
     * @return array{assetBase:string,cssFile:string,jsFile:string,cssVersion:string,jsVersion:string}|null
     */
    private function loadReactAssets(string $root): ?array
    {
        $distIndex = $root . '/admin/ai-assistant-ui/frontend/dist/index.html';
        if (!is_file($distIndex)) {
            return null;
        }
        $distHtml = file_get_contents($distIndex) ?: '';
        preg_match('/src="\.\/assets\/([^"]+\.js)"/', $distHtml, $jsMatch);
        preg_match('/href="\.\/assets\/([^"]+\.css)"/', $distHtml, $cssMatch);
        $jsFile = $jsMatch[1] ?? '';
        $cssFile = $cssMatch[1] ?? '';
        if ($jsFile === '') {
            return null;
        }
        $base = function_exists('app_url')
            ? rtrim((string) app_url('/admin/ai-assistant-ui/frontend/dist/assets'), '/') . '/'
            : '/admin/ai-assistant-ui/frontend/dist/assets/';
        $cssPath = $root . '/admin/ai-assistant-ui/frontend/dist/assets/' . $cssFile;
        $jsPath = $root . '/admin/ai-assistant-ui/frontend/dist/assets/' . $jsFile;

        return [
            'assetBase' => $base,
            'cssFile' => $cssFile,
            'jsFile' => $jsFile,
            'cssVersion' => is_file($cssPath) ? (string) filemtime($cssPath) : (string) time(),
            'jsVersion' => is_file($jsPath) ? (string) filemtime($jsPath) : (string) time(),
        ];
    }
}
