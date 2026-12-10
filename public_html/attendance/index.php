<?php
/**
 * Attendance desk — Laravel + React entry.
 * URL: /{company_slug}/attendance/?module=attendance
 *
<<<<<<< HEAD
 * Canonical logic lives in /entries/attendance.php (erp-laravel Domains/Attendance).
=======
 * Prefer entries/attendance.php; fall back to legacy root attendance.php when entries/ is absent.
>>>>>>> e942f7bd (Auto-sync 2026-12-10 08:18:11)
 */
declare(strict_types=1);

$__attScript = '/' . ltrim(str_replace('\\', '/', (string) ($_SERVER['SCRIPT_NAME'] ?? '')), '/');
if (preg_match('#/([A-Za-z0-9-]+)/attendance(?:/index\.php)?$#i', $__attScript, $__attSlugMatch)) {
    $_GET['company_slug'] = $_GET['company_slug'] ?? $__attSlugMatch[1];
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
