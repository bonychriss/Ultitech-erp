<?php
/**
 * Employee route — same React voucher view as /view-voucher.php
 * Prefer entries/, then pages/, then legacy root bridge.
 */
if (!defined('APP_BASE_PATH')) {
    $docRoot = rtrim(str_replace('\\', '/', (string) ($_SERVER['DOCUMENT_ROOT'] ?? '')), '/');
    $appRoot = rtrim(str_replace('\\', '/', dirname(__DIR__)), '/');
    $base = '';
    if ($docRoot !== '' && strncmp($appRoot, $docRoot, strlen($docRoot)) === 0) {
        $base = trim(substr($appRoot, strlen($docRoot)), '/');
    }
    define('APP_BASE_PATH', $base);
}

$root = dirname(__DIR__);
$entry = $root . DIRECTORY_SEPARATOR . 'entries' . DIRECTORY_SEPARATOR . 'view-voucher.php';
$pages = $root . DIRECTORY_SEPARATOR . 'pages' . DIRECTORY_SEPARATOR . 'view-voucher.php';
$legacy = $root . DIRECTORY_SEPARATOR . 'view-voucher.php';

if (is_file($entry)) {
    require $entry;
} elseif (is_file($pages)) {
    require $pages;
} elseif (is_file($legacy)) {
    require $legacy;
} else {
    http_response_code(500);
    header('Content-Type: text/plain; charset=utf-8');
    echo 'Voucher view entry not found (entries/view-voucher.php, pages/view-voucher.php, or view-voucher.php).';
    exit;
}
