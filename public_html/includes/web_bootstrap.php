<?php
declare(strict_types=1);
if (defined('ERP_WEB_BOOTSTRAPPED')) {
    return;
}
define('ERP_WEB_BOOTSTRAPPED', true);
if (!defined('ERP_ROOT')) {
    define('ERP_ROOT', dirname(__DIR__));
}
set_include_path(ERP_ROOT . DIRECTORY_SEPARATOR . 'includes' . PATH_SEPARATOR . ERP_ROOT . PATH_SEPARATOR . get_include_path());
