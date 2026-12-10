<?php
/**
 * Same-origin styled QR PNG for invoice/quotation print & PDF.
 * Query: text (required), size (optional 96ù320), company_id (recommended), logo (optional relative path)
 */
declare(strict_types=1);

$text = isset($_GET['text']) ? (string) $_GET['text'] : '';
$text = trim($text);
if ($text === '' || strlen($text) > 2048) {
    http_response_code(400);
    header('Content-Type: text/plain; charset=utf-8');
    echo 'Missing or invalid text';
    exit;
}

$size = isset($_GET['size']) ? (int) $_GET['size'] : 148;
$size = max(96, min(320, $size));
$companyId = isset($_GET['company_id']) ? (int) $_GET['company_id'] : 0;
$logoHint = isset($_GET['logo']) ? trim(str_replace('\\', '/', (string) $_GET['logo'])) : '';

// Soft bootstrap ù keep this endpoint usable from <img> without a full desk session.
if (session_status() !== PHP_SESSION_ACTIVE) {
    @session_start();
}

$root = dirname(__DIR__, 2);
require_once $root . '/includes/functions.php';
require_once __DIR__ . '/functions.php';

// Prefer explicit company from the invoice/quote page. This endpoint is not under
// /{company}/..., so ambient session alone often resolves the wrong (or default) logo.
if ($companyId > 0) {
    $_SESSION['company_id'] = $companyId;
}

$companySettings = null;
if (function_exists('getCompanySettings')) {
    try {
        $raw = getCompanySettings();
        $companySettings = is_array($raw) ? $raw : null;
    } catch (Throwable $e) {
        $companySettings = null;
    }
}
if (!is_array($companySettings)) {
    $companySettings = [];
}
if ($companyId > 0) {
    $companySettings['company_id'] = $companyId;
}

// Pin the logo from query or company_id so we never fall back to assets/images/logo.png
// (shared default that currently is Roadmaster branding).
$pinnedLogo = '';
if ($logoHint !== ''
    && !str_contains($logoHint, '..')
    && preg_match('#^(assets|uploads|stock)/#i', $logoHint)
) {
    $disk = $root . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $logoHint);
    if (is_file($disk)) {
        $pinnedLogo = $logoHint;
    }
}
if ($pinnedLogo === '' && $companyId > 0 && function_exists('getCompanyLogoUrl')) {
    $logoUrl = trim((string) getCompanyLogoUrl($companyId));
    if ($logoUrl !== '' && preg_match('#/(assets/|uploads/|stock/)#i', $logoUrl, $m)) {
        $pos = stripos($logoUrl, $m[1]);
        if ($pos !== false) {
            $rel = ltrim(substr($logoUrl, $pos), '/');
            $disk = $root . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $rel);
            if (is_file($disk)) {
                $pinnedLogo = $rel;
            }
        }
    }
}
if ($pinnedLogo !== '') {
    $companySettings['company_logo'] = '/' . ltrim($pinnedLogo, '/');
    $companySettings['company_logo_url'] = function_exists('app_url')
        ? (string) app_url('/' . ltrim($pinnedLogo, '/'))
        : '/' . ltrim($pinnedLogo, '/');
}

$dataUri = function_exists('sales_document_qr_styled_data_uri')
    ? sales_document_qr_styled_data_uri($text, $size, $companySettings)
    : '';

$bytes = '';
if (is_string($dataUri) && strncmp($dataUri, 'data:image/png;base64,', 22) === 0) {
    $decoded = base64_decode(substr($dataUri, 22), true);
    $bytes = is_string($decoded) ? $decoded : '';
}

if ($bytes === '' || strncmp($bytes, "\x89PNG", 4) !== 0) {
    $lib = $root . '/deliveries/lib/phpqrcode/qrlib.php';
    if (!is_file($lib) || !extension_loaded('gd') || !function_exists('imagepng')) {
        http_response_code(503);
        header('Content-Type: text/plain; charset=utf-8');
        echo 'QR generator unavailable';
        exit;
    }
    $prev = error_reporting(E_ALL & ~E_DEPRECATED & ~E_USER_DEPRECATED);
    require_once $lib;
    error_reporting($prev);
    header('Content-Type: image/png');
    header('Cache-Control: public, max-age=3600');
    header('Access-Control-Allow-Origin: *');
    header('X-Content-Type-Options: nosniff');
    $pixel = max(2, (int) floor($size / 33));
    $prev = error_reporting(E_ALL & ~E_DEPRECATED & ~E_USER_DEPRECATED);
    QRcode::png($text, false, QR_ECLEVEL_H, $pixel, 1);
    error_reporting($prev);
    exit;
}

header('Content-Type: image/png');
header('Cache-Control: public, max-age=3600');
header('Access-Control-Allow-Origin: *');
header('X-Content-Type-Options: nosniff');
header('Content-Length: ' . (string) strlen($bytes));
echo $bytes;
exit;
