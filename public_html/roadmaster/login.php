<?php
/**
 * Physical alias so /roadmaster/login and /roadmaster/login.php work (on-disk roadmaster/ folder).
 */
if (!defined('ERP_SKIP_SYSTEM_FONT_OB')) {
    define('ERP_SKIP_SYSTEM_FONT_OB', true);
}
if (empty($_GET['company_slug'])) {
    $_GET['company_slug'] = 'roadmaster';
}

require dirname(__DIR__) . DIRECTORY_SEPARATOR . 'entries' . DIRECTORY_SEPARATOR . 'login.php';
