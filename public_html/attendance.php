<?php
declare(strict_types=1);

/**
 * Legacy root bridge for Attendance.
 * Canonical entry: entries/attendance.php
 */
$entry = __DIR__ . DIRECTORY_SEPARATOR . 'entries' . DIRECTORY_SEPARATOR . 'attendance.php';
if (!is_file($entry)) {
    http_response_code(500);
    header('Content-Type: text/plain; charset=utf-8');
    echo 'Attendance entry not found (entries/attendance.php).';
    exit;
}
require $entry;
