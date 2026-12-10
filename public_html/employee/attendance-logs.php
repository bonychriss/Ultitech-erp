<?php
/**
 * Attendance Logs — Laravel + React entry.
 * URL: /employee/attendance-logs.php?module=attendance
 *      /{company}/employee/attendance-logs.php?module=attendance
 */
declare(strict_types=1);

if (!isset($_GET['module']) || (string) $_GET['module'] === '') {
    $_GET['module'] = 'attendance';
}
$_GET['desk'] = 'logs';

$root = dirname(__DIR__);
$entry = $root . DIRECTORY_SEPARATOR . 'entries' . DIRECTORY_SEPARATOR . 'attendance.php';
$legacy = $root . DIRECTORY_SEPARATOR . 'attendance.php';
if (is_file($entry)) {
    require $entry;
} elseif (is_file($legacy)) {
    require $legacy;
} else {
    http_response_code(500);
    header('Content-Type: text/plain; charset=utf-8');
    echo 'Attendance entry not found (entries/attendance.php or attendance.php).';
    exit;
}
