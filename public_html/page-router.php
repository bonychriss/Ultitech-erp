<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/web_bootstrap.php';
$page = basename((string)($_GET['__page'] ?? ''));
if ($page === '' || !preg_match('/^[A-Za-z0-9_.-]+\.php$/', $page)) {
    http_response_code(404);
    echo 'Page not found.';
    exit;
}
$file = ERP_ROOT . '/entries/' . $page;
if (!is_file($file)) {
    $file = ERP_ROOT . '/pages/' . $page;
}
if (!is_file($file)) {
    http_response_code(404);
    echo 'Page not found.';
    exit;
}
chdir(ERP_ROOT);
require $file;
