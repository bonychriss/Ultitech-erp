<?php
/**
 * Attendance Overtime chart — Laravel + React entry.
 * URL: /employee/attendance-overtime.php?module=attendance
 *      /{company}/employee/attendance-overtime.php?module=attendance
 */
declare(strict_types=1);

if (!isset($_GET['module']) || (string) $_GET['module'] === '') {
    $_GET['module'] = 'attendance';
}
$_GET['desk'] = 'overtime';
if (!isset($_GET['period']) || (string) $_GET['period'] === '') {
    $_GET['period'] = '30';
}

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
