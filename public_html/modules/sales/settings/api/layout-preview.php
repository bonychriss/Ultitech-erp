<?php

require_once __DIR__ . '/../includes/settings-lib.php';

settingsDeskRequireAccess();
settingsDeskBootstrap();

$type = strtolower(trim((string) ($_GET['type'] ?? 'truck')));
$layoutId = isset($_GET['layout']) ? (int) $_GET['layout'] : 0;

if (!in_array($type, ['truck', 'spare'], true)) {
    http_response_code(400);
    header('Content-Type: text/plain; charset=utf-8');
    echo 'Invalid layout type.';
    exit;
}

global $pdo;

$companyId = (int) (currentCompanyId() ?? 0);
$settings = sales_settings_fetch($pdo, $companyId);
$layoutField = $type === 'spare' ? 'spare_part_layout' : 'truck_layout';

if ($layoutId <= 0) {
    $layoutId = (int) ($settings[$layoutField] ?? 1);
}

$settings[$layoutField] = $layoutId;

// Optional accent override for layout 12 preview while picking a color.
$previewColor = trim((string) ($_GET['color'] ?? ''));
if ($previewColor !== '') {
    $hex = ltrim($previewColor, '#');
    if (preg_match('/^[0-9a-fA-F]{6}$/', $hex)) {
        $settings['library_layout_12_color'] = '#' . strtolower($hex);
    }
}

$isTruck = $type === 'truck';
$layoutPath = function_exists('sales_branded_document_layout_inner_path')
    ? sales_branded_document_layout_inner_path($isTruck, $settings, 'invoice')
    : null;
if ($layoutPath === null) {
    $layoutPath = function_exists('sales_standard_document_view_inner_path')
        ? sales_standard_document_view_inner_path('invoice')
        : null;
}

$fullView = isset($_GET['full']) && (string) $_GET['full'] === '1';
$modalView = !$fullView && isset($_GET['modal']) && (string) $_GET['modal'] === '1';
$cardView = !$fullView && !$modalView && isset($_GET['card']) && (string) $_GET['card'] === '1';

header('Content-Type: text/html; charset=utf-8');
header('X-Frame-Options: SAMEORIGIN');

echo sales_settings_render_layout_preview_html($isTruck, $settings, $layoutPath, $fullView, $cardView, $modalView);
