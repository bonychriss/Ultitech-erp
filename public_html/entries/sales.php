<?php
declare(strict_types=1);

/**
 * ERP entry for Sales � full module via Laravel bridge + React desks.
 * URL: /{company}/sales[/{desk}] ? sales.php
 */
require_once dirname(__DIR__) . '/includes/functions.php';
requireLogin();

$userId = (int) ($_SESSION['user_id'] ?? 0);
if ($userId <= 0) {
    header('Location: ' . app_url('/login.php'));
    exit;
}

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

$salesPublicUrl = (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off' ? 'https' : 'http')
    . '://' . ($_SERVER['HTTP_HOST'] ?? 'localhost')
    . (string) ($_SERVER['REQUEST_URI'] ?? '/sales.php');
$salesPublicUrl = strtok($salesPublicUrl, '?') ?: $salesPublicUrl;

$GLOBALS['ERP_SALES_CONTEXT'] = [
    'user_id' => $userId,
    'full_name' => (string) ($_SESSION['full_name'] ?? ''),
    'company_id' => (int) ($_SESSION['company_id'] ?? 0),
    'company_slug' => $slug,
    'back_url' => $backUrl,
    'sales_url' => $salesPublicUrl,
    'app_root' => rtrim((string) (function_exists('app_url') ? app_url('/') : '/public_html'), '/'),
    'db_name' => $dbName !== '' ? $dbName : (defined('DB_NAME') ? (string) DB_NAME : ''),
];
$GLOBALS['ERP_CONTEXT'] = $GLOBALS['ERP_SALES_CONTEXT'];
$GLOBALS['ERP_CONTEXT']['module'] = 'sales';

/** @var array<string,string> $salesDeskEntries */
$salesDeskEntries = [
    'invoices' => dirname(__DIR__) . '/modules/sales/invoices/index.php',
    'wrong-invoices' => dirname(__DIR__) . '/modules/sales/invoices/corrections.php',
    'orders' => dirname(__DIR__) . '/modules/sales/orders/index.php',
    'customers' => dirname(__DIR__) . '/modules/sales/customers/index.php',
    'customer-performance' => dirname(__DIR__) . '/modules/sales/customer-performance/index.php',
    'my-sales' => dirname(__DIR__) . '/modules/sales/my-sales/index.php',
    'catalogue' => dirname(__DIR__) . '/modules/sales/catalogue.php',
    'customer-catalogue' => dirname(__DIR__) . '/modules/sales/customers/catalogue.php',
    'pricelist' => dirname(__DIR__) . '/modules/sales/pricelist.php',
    'settings' => dirname(__DIR__) . '/modules/sales/settings/index.php',
    'quotations' => dirname(__DIR__) . '/modules/sales/orders/create.php',
    'quote-requests' => dirname(__DIR__) . '/modules/sales/quote-requests/index.php',
    'quote-create' => dirname(__DIR__) . '/modules/sales/orders/create.php',
    'quote-create-spare' => dirname(__DIR__) . '/modules/sales/orders/create.php',
    'quote-create-truck' => dirname(__DIR__) . '/modules/sales/orders/create.php',
    'invoice-create' => dirname(__DIR__) . '/modules/sales/invoices/create.php',
    'order-view' => dirname(__DIR__) . '/modules/sales/orders/view.php',
    'invoice-view' => dirname(__DIR__) . '/modules/sales/invoices/view.php',
    'invoice-edit' => dirname(__DIR__) . '/modules/sales/invoices/edit.php',
    'quote-edit' => dirname(__DIR__) . '/modules/sales/orders/edit.php',
    'payment-create' => dirname(__DIR__) . '/modules/sales/payments/create.php',
    'print-order' => dirname(__DIR__) . '/modules/sales/orders/print.php',
    'print-invoice' => dirname(__DIR__) . '/modules/sales/invoices/print.php',
    'send-doc' => dirname(__DIR__) . '/modules/sales/send_doc.php',
    'products-view' => dirname(__DIR__) . '/modules/sales/products_view.php',
    'admin-targets' => dirname(__DIR__) . '/modules/sales/admin/targets.php',
    'admin-reassign' => dirname(__DIR__) . '/modules/sales/admin/reassign-sales.php',
    'delivery-note' => dirname(__DIR__) . '/modules/sales/orders/delivery_note.php',
];

/** @var array<string,string> $salesDeskApiFiles */
$salesDeskApiFiles = [
    'statistics' => dirname(__DIR__) . '/modules/sales/dashboard/api/statistics.php',
    'dashboard' => dirname(__DIR__) . '/modules/sales/dashboard/api/init.php',
    'init' => dirname(__DIR__) . '/modules/sales/dashboard/api/init.php',
    'my-sales' => dirname(__DIR__) . '/modules/sales/my-sales/api/init.php',
    'invoices' => dirname(__DIR__) . '/modules/sales/invoices/api/list-init.php',
    'orders' => dirname(__DIR__) . '/modules/sales/orders/api/sales-orders-init.php',
    'customers' => dirname(__DIR__) . '/modules/sales/customers/api/index-init.php',
    'catalogue' => dirname(__DIR__) . '/modules/sales/catalogue-ui/api/init.php',
    'pricelist' => dirname(__DIR__) . '/modules/sales/pricelist/api/init.php',
    'settings' => dirname(__DIR__) . '/modules/sales/settings/api/init.php',
    'quotations' => dirname(__DIR__) . '/modules/sales/orders/api/init.php',
    'quote-requests' => dirname(__DIR__) . '/modules/sales/quote-requests/api/init.php',
    'create-init' => dirname(__DIR__) . '/modules/sales/invoices/api/create-init.php',
    'create-quote' => dirname(__DIR__) . '/modules/sales/invoices/api/create-quote.php',
    'create-invoice' => dirname(__DIR__) . '/modules/sales/invoices/api/create-invoice.php',
    'create-quick-product' => dirname(__DIR__) . '/modules/sales/invoices/api/create-quick-product.php',
    'order-view-init' => dirname(__DIR__) . '/modules/sales/orders/api/view-init.php',
    'order-view-status' => dirname(__DIR__) . '/modules/sales/orders/api/view-status.php',
    'invoice-view-init' => dirname(__DIR__) . '/modules/sales/invoices/api/view-init.php',
    'quote-edit-init' => dirname(__DIR__) . '/modules/sales/invoices/api/quote-edit-init.php',
    'quote-edit-save' => dirname(__DIR__) . '/modules/sales/invoices/api/quote-edit-save.php',
    'invoice-edit-init' => dirname(__DIR__) . '/modules/sales/invoices/api/invoice-edit-init.php',
    'invoice-edit-save' => dirname(__DIR__) . '/modules/sales/invoices/api/invoice-edit-save.php',
    'convert-invoice' => dirname(__DIR__) . '/modules/sales/orders/api/convert-invoice.php',
    'exchange-rate' => dirname(__DIR__) . '/modules/sales/payments/exchange_rate.php',
];

$api = strtolower(trim((string) ($_GET['api'] ?? '')));
$desk = strtolower(trim((string) ($_GET['desk'] ?? '')));

if ($api !== '') {
    $laravelRoot = dirname(__DIR__) . '/erp-laravel';
    $laravelAutoload = $laravelRoot . '/vendor/autoload.php';
    if (!is_file($laravelAutoload)) {
        header('Content-Type: application/json; charset=utf-8');
        http_response_code(503);
        echo json_encode([
            'ok' => false,
            'error' => 'erp-laravel vendor is missing. Run composer install in erp-laravel/.',
        ]);
        exit;
    }

    $laravelRouteMap = [
        'dashboard' => '/api/dashboard',
        'init' => '/api/dashboard',
        '1' => '/api/dashboard',
        'my-sales' => '/api/desk/my-sales',
        'invoices' => '/api/desk/invoices',
        'orders' => '/api/desk/orders',
        'customers' => '/api/desk/customers',
        'catalogue' => '/api/desk/catalogue',
        'pricelist' => '/api/desk/pricelist',
        'settings' => '/api/desk/settings',
        'quotations' => '/api/desk/quotations',
        'quote-requests' => '/api/desk/quote-requests',
        'create-init' => '/api/desk/create-init',
        'create-quote' => '/api/desk/create-quote',
        'create-invoice' => '/api/desk/create-invoice',
        'create-quick-product' => '/api/desk/create-quick-product',
        'order-view-init' => '/api/desk/order-view-init',
        'order-view-status' => '/api/desk/order-view-status',
        'invoice-view-init' => '/api/desk/invoice-view-init',
        'quote-edit-init' => '/api/desk/quote-edit-init',
        'quote-edit-save' => '/api/desk/quote-edit-save',
        'invoice-edit-init' => '/api/desk/invoice-edit-init',
        'invoice-edit-save' => '/api/desk/invoice-edit-save',
        'convert-invoice' => '/api/desk/convert-invoice',
        'exchange-rate' => '/api/desk/exchange-rate',
    ];

    if (isset($laravelRouteMap[$api])) {
        $GLOBALS['ERP_SALES_ROUTE'] = $laravelRouteMap[$api];
        require $laravelRoot . '/bootstrap/erp-bridge.php';
        exit;
    }

    $apiKey = $api === '1' ? 'dashboard' : $api;
    if (isset($salesDeskApiFiles[$apiKey]) && is_file($salesDeskApiFiles[$apiKey])) {
        require $salesDeskApiFiles[$apiKey];
        exit;
    }

    header('Content-Type: application/json; charset=utf-8');
    http_response_code(404);
    echo json_encode(['ok' => false, 'error' => 'Unknown sales API: ' . $api]);
    exit;
}

$_SESSION['active_module'] = 'sales';
if (!isset($_GET['module']) || (string) $_GET['module'] === '') {
    $_GET['module'] = 'sales';
}

$laravelRoot = dirname(__DIR__) . '/erp-laravel';
$laravelEnv = $laravelRoot . '/.env';
$laravelEnvExample = $laravelRoot . '/.env.example';
if (!is_file($laravelEnv) && is_file($laravelEnvExample)) {
    @copy($laravelEnvExample, $laravelEnv);
}

// List + create/view/edit desks: Blade via erp-laravel (print/payment/admin stay legacy).
$laravelListDesks = [
    'invoices',
    'wrong-invoices',
    'orders',
    'quotations',
    'quote-requests',
    'customers',
    'my-sales',
    'pricelist',
    'settings',
    'catalogue',
    'customer-catalogue',
    'quote-create',
    'quote-create-spare',
    'quote-create-truck',
    'invoice-create',
    'order-view',
    'invoice-view',
    'invoice-edit',
    'quote-edit',
];
if ($desk !== '' && in_array($desk, $laravelListDesks, true)) {
    // Quotation delete is a POST to this desk. The Laravel page route is GET-only,
    // so run the legacy create.php handler (it redirects back after delete).
    if (
        $desk === 'quotations'
        && strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET')) === 'POST'
        && isset($_POST['delete_ids'])
    ) {
        $entry = $salesDeskEntries['quotations'] ?? '';
        if ($entry !== '' && is_file($entry)) {
            require $entry;
            exit;
        }
    }

    // Order→invoice conversion still needs legacy create.php (GET + order_id).
    if ($desk === 'invoice-create' && (int) ($_GET['order_id'] ?? 0) > 0) {
        // fall through to legacy entry
    } else {
        if ($desk === 'quote-create' || $desk === 'quote-create-spare' || $desk === 'quote-create-truck') {
            $_GET['mode'] = 'new';
            $_GET['document'] = 'quote';
            if ($desk === 'quote-create-spare') {
                $_GET['type'] = 'spare';
            } elseif ($desk === 'quote-create-truck') {
                $_GET['type'] = 'truck';
            } elseif (!isset($_GET['type']) || !in_array(strtolower(trim((string) $_GET['type'])), ['spare', 'truck'], true)) {
                $_GET['type'] = 'spare';
            }
        }
        if (!is_file($laravelRoot . '/vendor/autoload.php')) {
            http_response_code(503);
            echo '<!DOCTYPE html><html><body style="font-family:sans-serif;padding:2rem;">';
            echo '<h1>erp-laravel required</h1>';
            echo '<p>Run <code>composer install</code> in <code>erp-laravel/</code>.</p>';
            echo '</body></html>';
            exit;
        }
        $GLOBALS['ERP_SALES_ROUTE'] = '/sales/desk/' . $desk;
        require $laravelRoot . '/bootstrap/erp-bridge.php';
        exit;
    }
}

if ($desk === 'admin-targets') {
    $target = company_url('sales/settings', $slug);
    $target .= (str_contains($target, '?') ? '&' : '?') . 'module=sales&tab=targets';
    header('Location: ' . $target, true, 302);
    exit;
}

if ($desk !== '' && isset($salesDeskEntries[$desk])) {
    if ($desk === 'quote-create' || $desk === 'quote-create-spare' || $desk === 'quote-create-truck') {
        $_GET['mode'] = 'new';
        $_GET['document'] = 'quote';
        if ($desk === 'quote-create-spare') {
            $_GET['type'] = 'spare';
        } elseif ($desk === 'quote-create-truck') {
            $_GET['type'] = 'truck';
        } elseif (!isset($_GET['type']) || !in_array(strtolower(trim((string) $_GET['type'])), ['spare', 'truck'], true)) {
            $_GET['type'] = 'spare';
        }
    }

    $entry = $salesDeskEntries[$desk];
    if (!is_file($entry)) {
        http_response_code(404);
        echo 'Sales desk not found.';
        exit;
    }
    require $entry;
    exit;
}

// Default Sales dashboard: Blade shell via erp-laravel Domains/Sales
if (!is_file($laravelRoot . '/vendor/autoload.php')) {
    http_response_code(503);
    echo '<!DOCTYPE html><html><body style="font-family:sans-serif;padding:2rem;">';
    echo '<h1>erp-laravel required</h1>';
    echo '<p>Run <code>composer install</code> in <code>erp-laravel/</code>.</p>';
    echo '</body></html>';
    exit;
}

$GLOBALS['ERP_SALES_ROUTE'] = '/sales/dashboard';
require $laravelRoot . '/bootstrap/erp-bridge.php';
exit;