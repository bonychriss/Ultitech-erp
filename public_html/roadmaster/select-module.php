<?php
/**
 * Physical alias so /roadmaster/select-module works (on-disk roadmaster/ folder).
 */
if (empty($_GET['company_slug'])) {
    $_GET['company_slug'] = 'roadmaster';
}

require dirname(__DIR__) . DIRECTORY_SEPARATOR . 'entries' . DIRECTORY_SEPARATOR . 'select-module.php';
