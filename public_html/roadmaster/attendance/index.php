<?php
/**
 * Physical alias so /roadmaster/attendance works (on-disk roadmaster/ folder).
 * Bridges into entries/attendance.php (Laravel + React attendance desk).
 */
if (empty($_GET['company_slug'])) {
    $_GET['company_slug'] = 'roadmaster';
}
if (!isset($_GET['module']) || (string) $_GET['module'] === '') {
    $_GET['module'] = 'attendance';
}
require dirname(__DIR__, 2) . DIRECTORY_SEPARATOR . 'entries' . DIRECTORY_SEPARATOR . 'attendance.php';
