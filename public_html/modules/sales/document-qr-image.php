<?php
/**
 * Same-origin styled QR PNG for invoice/quotation print & PDF.
 * Query: text (required), size (optional 96–320)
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

// Soft bootstrap — keep this endpoint usable from <img> without a full desk session.
if (session_status() !== PHP_SESSION_ACTIVE) {
    @session_start();
}

$root = dirname(__DIR__, 2);
require_once $root . '/includes/functions.php';
require_once __DIR__ . '/functions.php';

$companySettings = null;
if (function_exists('getCompanySettings')) {
    try {
        $raw = getCompanySettings();
        $companySettings = is_array($raw) ? $raw : null;
    } catch (Throwable $e) {
        $companySettings = null;
    }
}

$dataUri = function_exists('sales_document_qr_styled_data_uri')
    ? sales_document_qr_styled_data_uri($text, $size, is_array($companySettings) ? $companySettings : null)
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
