<?php
declare(strict_types=1);

/**
 * ERP entry for Attendance � erp-laravel Domains/Attendance + React UI.
 * URL: /{company}/attendance/?module=attendance&company_slug=�
 */
require_once dirname(__DIR__) . '/includes/functions.php';
requireLogin();

$userId = (int) ($_SESSION['user_id'] ?? 0);
if ($userId <= 0) {
    header('Location: ' . app_url('/login.php'));
    exit;
}

if (!isset($_GET['module']) || (string) $_GET['module'] === '') {
    $_GET['module'] = 'attendance';
}
$_SESSION['active_module'] = 'attendance';

$slug = trim((string) ($_SESSION['company_slug'] ?? (function_exists('getRequestedCompanySlug') ? getRequestedCompanySlug() : '')));
if ($slug === '' && function_exists('getRequestedCompanySlug')) {
    $slug = trim((string) getRequestedCompanySlug());
}
$backUrl = $slug !== ''
    ? company_url('select-module', $slug)
    : app_url('/select-module.php');

$dbName = '';
try {
    global $pdo;
    if ($pdo instanceof PDO) {
        $dbName = (string) $pdo->query('SELECT DATABASE()')->fetchColumn();
    }
} catch (Throwable $e) {
    $dbName = '';
}

$attendancePublicUrl = (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off' ? 'https' : 'http')
    . '://' . ($_SERVER['HTTP_HOST'] ?? 'localhost')
    . (string) ($_SERVER['REQUEST_URI'] ?? '/attendance.php');
$attendancePublicUrl = strtok($attendancePublicUrl, '?') ?: $attendancePublicUrl;

$GLOBALS['ERP_ATTENDANCE_CONTEXT'] = [
    'user_id' => $userId,
    'full_name' => (string) ($_SESSION['full_name'] ?? ''),
    'company_id' => (int) ($_SESSION['company_id'] ?? 0),
    'company_slug' => $slug,
    'back_url' => $backUrl,
    'attendance_url' => $attendancePublicUrl,
    'app_root' => rtrim((string) (function_exists('app_url') ? app_url('/') : '/public_html'), '/'),
    'db_name' => $dbName !== '' ? $dbName : (defined('DB_NAME') ? (string) DB_NAME : ''),
];
$GLOBALS['ERP_CONTEXT'] = $GLOBALS['ERP_ATTENDANCE_CONTEXT'];
$GLOBALS['ERP_CONTEXT']['module'] = 'attendance';

$laravelRoot = dirname(__DIR__) . '/erp-laravel';
$laravelAutoload = $laravelRoot . '/vendor/autoload.php';

$laravelEnv = $laravelRoot . '/.env';
$laravelEnvExample = $laravelRoot . '/.env.example';
if (!is_file($laravelEnv) && is_file($laravelEnvExample)) {
    @copy($laravelEnvExample, $laravelEnv);
}

if (!is_file($laravelAutoload)) {
    http_response_code(503);
    echo '<!DOCTYPE html><html><body style="font-family:sans-serif;padding:2rem;">';
    echo '<h1>erp-laravel required</h1>';
    echo '<p>Run <code>composer install</code> in <code>erp-laravel/</code>.</p>';
    echo '</body></html>';
    exit;
}

$desk = strtolower(trim((string) ($_GET['desk'] ?? '')));
if ($desk === 'analytics' || $desk === 'stats') {
    $GLOBALS['ERP_ROUTE'] = '/attendance/analytics';
    $GLOBALS['ERP_ATTENDANCE_ROUTE'] = '/attendance/analytics';
    require $laravelRoot . '/bootstrap/erp-bridge.php';
    exit;
}
if ($desk === 'overtime' || $desk === 'ot') {
    $GLOBALS['ERP_ROUTE'] = '/attendance/overtime';
    $GLOBALS['ERP_ATTENDANCE_ROUTE'] = '/attendance/overtime';
    require $laravelRoot . '/bootstrap/erp-bridge.php';
    exit;
}
if ($desk === 'logs' || $desk === 'log') {
    $GLOBALS['ERP_ROUTE'] = '/attendance/logs';
    $GLOBALS['ERP_ATTENDANCE_ROUTE'] = '/attendance/logs';
    require $laravelRoot . '/bootstrap/erp-bridge.php';
    exit;
}

$GLOBALS['ERP_ROUTE'] = '/attendance';
$GLOBALS['ERP_ATTENDANCE_ROUTE'] = '/attendance';
require $laravelRoot . '/bootstrap/erp-bridge.php';
exit;
