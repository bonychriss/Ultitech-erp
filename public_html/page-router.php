<?php
declare(strict_types=1);
$page = basename((string)($_GET['__page'] ?? ''));
if ($page === '' || !preg_match('/^[A-Za-z0-9_-]+\.php$/', $page)) {
    http_response_code(404);
    echo 'Page not found.';
    exit;
}
$file = __DIR__ . '/pages/' . $page;
if (!is_file($file)) {
    http_response_code(404);
    echo 'Page not found.';
    exit;
}
chdir(__DIR__);
require $file;
