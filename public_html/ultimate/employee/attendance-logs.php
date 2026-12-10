<?php
/**
 * Attendance Logs — Laravel + React entry (ultimate mirror).
 * Prefer entries/attendance.php; fall back to legacy root attendance.php when entries/ is absent.
 */
declare(strict_types=1);

if (!isset($_GET['module']) || (string) $_GET['module'] === '') {
    $_GET['module'] = 'attendance';
}
$_GET['desk'] = 'logs';

$root = dirname(__DIR__, 2);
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
