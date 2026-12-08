<?php
/**
 * Physical alias so /roadmaster/sales works (on-disk roadmaster/ folder).
 * Prefer entries/sales.php; fall back to legacy root sales.php when entries/ is absent.
 */
if (empty($_GET['company_slug'])) {
    $_GET['company_slug'] = 'roadmaster';
}
if (!isset($_GET['module']) || (string) $_GET['module'] === '') {
    $_GET['module'] = 'sales';
}

$root = dirname(__DIR__);
$entry = $root . DIRECTORY_SEPARATOR . 'entries' . DIRECTORY_SEPARATOR . 'sales.php';
$legacy = $root . DIRECTORY_SEPARATOR . 'sales.php';

if (is_file($entry)) {
    require $entry;
} elseif (is_file($legacy)) {
    require $legacy;
} else {
    http_response_code(500);
    header('Content-Type: text/plain; charset=utf-8');
    echo 'Sales entry not found (entries/sales.php or sales.php).';
    exit;
}
