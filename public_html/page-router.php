<?php
declare(strict_types=1);
$page = basename((string)($_GET['__page'] ?? ''));
if ($page === '' || !preg_match('/^[A-Za-z0-9_.-]+\.php$/', $page)) {
    http_response_code(404);
    echo 'Page not found.';
    exit;
}
$rootDir = __DIR__;
$file = $rootDir . '/entries/' . $page;
if (!is_file($file)) {
    $file = $rootDir . '/pages/' . $page;
}
if (!is_file($file)) {
    http_response_code(404);
    echo 'Page not found.';
    exit;
}
chdir($rootDir);
require $file;
