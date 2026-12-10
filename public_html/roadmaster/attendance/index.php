<?php
/**
 * Physical alias so /roadmaster/attendance works (on-disk roadmaster/ folder).
 * Prefer entries/attendance.php; fall back to legacy root attendance.php when entries/ is absent.
 */
if (empty($_GET['company_slug'])) {
    $_GET['company_slug'] = 'roadmaster';
}
if (!isset($_GET['module']) || (string) $_GET['module'] === '') {
    $_GET['module'] = 'attendance';
}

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
