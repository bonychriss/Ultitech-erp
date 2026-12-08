<?php
/**
 * Physical alias so /roadmaster/stock works (on-disk roadmaster/ folder).
 */
if (empty($_GET['company_slug'])) {
    $_GET['company_slug'] = 'roadmaster';
}
if (!isset($_GET['module']) || (string) $_GET['module'] === '') {
    $_GET['module'] = 'stocks';
}

require dirname(__DIR__) . DIRECTORY_SEPARATOR . 'entries' . DIRECTORY_SEPARATOR . 'stock.php';
