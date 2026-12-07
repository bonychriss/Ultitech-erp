<?php
/**
 * Same-origin QR PNG for delivery-note print/PDF.
 * Avoids external hosts (quickchart) that some office networks block.
 *
 * Query: text (required), size (optional, 96320)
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

$lib = __DIR__ . '/lib/phpqrcode/qrlib.php';
if (!is_file($lib) || !function_exists('imagepng') || !extension_loaded('gd')) {
    http_response_code(503);
    header('Content-Type: text/plain; charset=utf-8');
    echo 'QR generator unavailable';
    exit;
}

$prev = error_reporting(E_ALL & ~E_DEPRECATED & ~E_USER_DEPRECATED);
require_once $lib;
error_reporting($prev);

$pixel = max(2, (int) floor($size / 33));
$margin = 1;

header('Content-Type: image/png');
header('Cache-Control: public, max-age=86400');
header('Access-Control-Allow-Origin: *');
header('X-Content-Type-Options: nosniff');

$prev = error_reporting(E_ALL & ~E_DEPRECATED & ~E_USER_DEPRECATED);
QRcode::png($text, false, QR_ECLEVEL_M, $pixel, $margin);
error_reporting($prev);
exit;
