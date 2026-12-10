<?php
declare(strict_types=1);

/**
 * Legacy root bridge for Payment Voucher view.
 * Canonical page: pages/view-voucher.php (entries/ first when present).
 */
$entry = __DIR__ . DIRECTORY_SEPARATOR . 'entries' . DIRECTORY_SEPARATOR . 'view-voucher.php';
$pages = __DIR__ . DIRECTORY_SEPARATOR . 'pages' . DIRECTORY_SEPARATOR . 'view-voucher.php';

if (is_file($entry)) {
    require $entry;
} elseif (is_file($pages)) {
    require $pages;
} else {
    http_response_code(500);
    header('Content-Type: text/plain; charset=utf-8');
    echo 'Voucher view entry not found (entries/view-voucher.php or pages/view-voucher.php).';
    exit;
}
