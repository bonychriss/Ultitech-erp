<?php

declare(strict_types=1);

function invoicesDeskBootstrap(): void
{
    static $booted = false;
    if (!$booted) {
        require_once dirname(__DIR__, 4) . '/includes/config.php';
        require_once dirname(__DIR__, 4) . '/includes/functions.php';
        require_once dirname(__DIR__, 2) . '/functions.php';
        $booted = true;
    }
}

function invoicesDeskRequireAccess(): void
{
    invoicesDeskBootstrap();
    if (session_status() === PHP_SESSION_NONE) {
        session_start();
    }
    requireLogin();
}

function invoicesDeskWebBasePath(): string
{
    if (function_exists('app_url')) {
        return app_url('/modules/sales/invoices');
    }

    $script = str_replace('\\', '/', (string) ($_SERVER['SCRIPT_NAME'] ?? ''));
    if ($script !== '') {
        return rtrim(dirname($script), '/');
    }

    return rtrim(str_replace('\\', '/', dirname(__DIR__)), '/');
}

/**
 * @return array{distHtml:string,assetBase:string,apiUrl:string,cssFile:string,jsFile:string,cssVersion:string,jsVersion:string}|null
 */
function invoicesDeskLoadReactAssets(): ?array
{
    $uiDir = dirname(__DIR__) . '/frontend';
    $distIndex = $uiDir . '/dist/index.html';
    if (!is_file($distIndex)) {
        return null;
    }

    $distHtml = file_get_contents($distIndex) ?: '';
    preg_match('/src="\.\/assets\/([^"]+\.js)"/', $distHtml, $jsMatch);
    preg_match('/href="\.\/assets\/([^"]+\.css)"/', $distHtml, $cssMatch);
    $jsFile = $jsMatch[1] ?? '';
    $cssFile = $cssMatch[1] ?? '';
    if ($jsFile === '' || $cssFile === '') {
        return null;
    }

    $assetBase = invoicesDeskPublicUrl('frontend/dist/assets/');
    $apiUrl = invoicesDeskPublicUrl('api');
    $cssPath = $uiDir . '/dist/assets/' . $cssFile;
    $jsPath = $uiDir . '/dist/assets/' . $jsFile;

    return [
        'distHtml' => $distHtml,
        'assetBase' => $assetBase,
        'apiUrl' => $apiUrl,
        'cssFile' => $cssFile,
        'jsFile' => $jsFile,
        'cssVersion' => is_file($cssPath) ? (string) filemtime($cssPath) : (string) time(),
        'jsVersion' => is_file($jsPath) ? (string) filemtime($jsPath) : (string) time(),
    ];
}

/**
 * Asset + API URLs anchored to the invoices module (safe when shell is included from orders/).
 *
 * @return array{distHtml:string,assetBase:string,apiUrl:string,cssFile:string,jsFile:string,cssVersion:string,jsVersion:string}|null
 */
function invoicesDeskModuleAssetUrls(): ?array
{
    $assets = invoicesDeskLoadReactAssets();
    if ($assets === null) {
        return null;
    }

    // Static dist is served from document root (tenant-prefixed /roadmaster/.../dist 404s).
    // PHP API must keep the company slug so session cookies resolve under /{slug}/...
    if (function_exists('sales_app_url')) {
        $assets['assetBase'] = sales_app_url('modules/sales/invoices/frontend/dist/assets/');
    }
    if (function_exists('sales_module_url')) {
        $assets['apiUrl'] = rtrim(sales_module_url('invoices/api'), '/');
    } elseif (function_exists('sales_app_url')) {
        $assets['apiUrl'] = sales_app_url('modules/sales/invoices/api');
    }

    return $assets;
}

/**
 * Send HTML after discarding outer ERP output buffers (system-font injector can blank pages).
 */
function invoicesDeskEmitHtmlAndExit(string $html): void
{
    while (ob_get_level() > 0) {
        ob_end_clean();
    }

    if ($html === '') {
        http_response_code(500);
        header('Content-Type: text/html; charset=utf-8');
        echo '<!DOCTYPE html><html><head><meta charset="utf-8"><title>Blank shell</title></head>';
        echo '<body style="font-family:sans-serif;padding:2rem;"><h1>Invoice UI shell rendered empty</h1>';
        echo '<p>The React shell template produced no HTML. Check invoices-react-shell.php and header_employee.php.</p>';
        echo '</body></html>';
        exit;
    }

    if (!headers_sent()) {
        header('Content-Type: text/html; charset=utf-8');
    }
    echo $html;
    exit;
}

function salesQuoteCreateHeaderSubtitle(string $pageTitle, string $module): string
{
    $homeUrl = function_exists('company_url') ? company_url('select-module') : '/select-module';
    $salesUrl = sales_module_url('index.php', ['module' => $module]);
    $quotationsUrl = function_exists('company_url')
        ? rtrim((string) company_url('sales/quotations'), '/') . '?module=' . rawurlencode($module)
        : sales_module_url('orders/create.php', ['module' => $module]);
    return '<nav class="vv-breadcrumb sales-desk-breadcrumb quote-create-breadcrumb" aria-label="Breadcrumb">'
        . '<a class="vv-breadcrumb-link erp-nav-back-ignore" href="' . htmlspecialchars($homeUrl, ENT_QUOTES, 'UTF-8') . '">Home</a>'
        . '<span class="vv-breadcrumb-sep">/</span>'
        . '<a class="vv-breadcrumb-link erp-nav-back-ignore" href="' . htmlspecialchars($salesUrl, ENT_QUOTES, 'UTF-8') . '">Sales</a>'
        . '<span class="vv-breadcrumb-sep">/</span>'
        . '<a class="vv-breadcrumb-link erp-nav-back-ignore" href="' . htmlspecialchars($quotationsUrl, ENT_QUOTES, 'UTF-8') . '">Quotations</a>'
        . '<span class="vv-breadcrumb-sep">/</span>'
        . '<span class="vv-breadcrumb-current">' . htmlspecialchars($pageTitle, ENT_QUOTES, 'UTF-8') . '</span></nav>';
}

/**
 * Render the shared React document-create shell, or return false when dist is missing.
 * require() stays in this function so $assets / $invoicesHeadMarkup remain in scope.
 */
function salesDocumentCreateRenderReactShell(string $pageTitle, string $page = 'create', string $documentType = 'invoice', int $orderId = 0): bool
{
    $assets = invoicesDeskModuleAssetUrls();
    if ($assets === null) {
        return false;
    }

    $documentType = strtolower(trim($documentType)) === 'quote' ? 'quote' : 'invoice';
    if ($page === 'quote_edit') {
        $documentType = 'quote';
    }
    if ($page === 'invoice_edit') {
        $documentType = 'invoice';
    }
    $page_title = $pageTitle;
    $employeeHeaderTitle = $pageTitle;
    $hideHeaderCompanyBranding = true;
    $employeeHeaderExtraClass = 'employee-header--inv-desk';
    $bodyExtraClass = 'page-inv-desk';
    $invoicesPage = $page;
    if ($page === 'create' && $documentType === 'quote') {
        $module = isset($_GET['module']) ? (string) $_GET['module'] : 'sales';
        $employeeHeaderSubtitle = salesQuoteCreateHeaderSubtitle($pageTitle, $module);
        $employeeHeaderExtraClass .= ' employee-header--quote-create';
    }

    $predefinedType = strtolower(trim((string) ($_GET['type'] ?? 'spare')));
    if (!in_array($predefinedType, ['truck', 'spare'], true)) {
        $predefinedType = 'spare';
    }

    $script = 'window.__INVOICES_API_BASE__ = ' . json_encode($assets['apiUrl'], JSON_UNESCAPED_SLASHES) . ';'
        . 'window.__INVOICES_PAGE__ = ' . json_encode($invoicesPage, JSON_UNESCAPED_SLASHES) . ';'
        . 'window.__INVOICES_DOCUMENT_TYPE__ = ' . json_encode($documentType, JSON_UNESCAPED_SLASHES) . ';'
        . 'window.__INVOICES_PREDEFINED_TYPE__ = ' . json_encode($predefinedType, JSON_UNESCAPED_SLASHES) . ';';
    if ($orderId > 0) {
        $script .= 'window.__INVOICES_ORDER_ID__ = ' . (int) $orderId . ';';
    }
    if ($page === 'quote_edit' && $orderId > 0 && function_exists('sales_laravel_api_url')) {
        $script .= 'window.__INVOICES_QUOTE_EDIT_INIT_URL__ = ' . json_encode(
            sales_laravel_api_url('quote-edit-init', ['id' => $orderId, 'module' => 'sales']),
            JSON_UNESCAPED_SLASHES
        ) . ';'
            . 'window.__INVOICES_QUOTE_EDIT_SAVE_URL__ = ' . json_encode(
                sales_laravel_api_url('quote-edit-save', ['id' => $orderId, 'module' => 'sales']),
                JSON_UNESCAPED_SLASHES
            ) . ';';
    }
    if ($page === 'invoice_edit' && function_exists('sales_laravel_api_url')) {
        $invoiceId = (int) ($_GET['id'] ?? 0);
        $script .= 'window.__INVOICES_INVOICE_ID__ = ' . $invoiceId . ';'
            . 'window.__INVOICES_INVOICE_EDIT_INIT_URL__ = ' . json_encode(
                sales_laravel_api_url('invoice-edit-init', ['id' => $invoiceId, 'module' => 'sales']),
                JSON_UNESCAPED_SLASHES
            ) . ';'
            . 'window.__INVOICES_INVOICE_EDIT_SAVE_URL__ = ' . json_encode(
                sales_laravel_api_url('invoice-edit-save', ['id' => $invoiceId, 'module' => 'sales']),
                JSON_UNESCAPED_SLASHES
            ) . ';';
    }

    $invoicesHeadMarkup = '<link rel="stylesheet" crossorigin href="' . htmlspecialchars($assets['assetBase'] . $assets['cssFile'] . '?v=' . $assets['cssVersion'], ENT_QUOTES, 'UTF-8') . '">'
        . "\n" . '<script>' . $script . '</script>';

    ob_start();
    try {
        require dirname(__FILE__) . '/invoices-react-shell.php';
        $html = (string) ob_get_clean();
    } catch (Throwable $e) {
        if (ob_get_level() > 0) {
            ob_end_clean();
        }
        throw $e;
    }

    invoicesDeskEmitHtmlAndExit($html);
}

/**
 * Render the invoices list React shell.
 */
function salesInvoicesListRenderReactShell(): void
{
    $assets = invoicesDeskModuleAssetUrls();
    if ($assets === null) {
        http_response_code(503);
        header('Content-Type: text/html; charset=utf-8');
        echo '<!DOCTYPE html><html><head><title>Invoices</title></head><body style="font-family:sans-serif;padding:2rem;">';
        echo '<h1>Invoices</h1>';
        echo '<p>The React UI has not been built yet. Run <code>npm install</code> and <code>npm run build</code> inside <code>modules/sales/invoices/frontend/</code>.</p>';
        echo '</body></html>';
        exit;
    }

    $page_title = 'Invoices';
    $employeeHeaderTitle = 'Invoices';
    $hideHeaderCompanyBranding = true;
    $employeeHeaderExtraClass = 'employee-header--exp-desk';
    $bodyExtraClass = 'page-exp-desk exp-dashboard-page page-invoices-desk invoices-dashboard-page';
    $invoicesPage = 'list';
    $invoicesHeadMarkup = '<link rel="stylesheet" crossorigin href="' . htmlspecialchars($assets['assetBase'] . $assets['cssFile'] . '?v=' . $assets['cssVersion'], ENT_QUOTES, 'UTF-8') . '">'
        . "\n" . '<script>window.__INVOICES_API_BASE__ = ' . json_encode($assets['apiUrl'], JSON_UNESCAPED_SLASHES) . ';'
        . 'window.__INVOICES_PAGE__ = ' . json_encode('list', JSON_UNESCAPED_SLASHES) . ';</script>';

    ob_start();
    try {
        require dirname(__FILE__) . '/invoices-react-shell.php';
        $html = (string) ob_get_clean();
    } catch (Throwable $e) {
        if (ob_get_level() > 0) {
            ob_end_clean();
        }
        throw $e;
    }

    invoicesDeskEmitHtmlAndExit($html);
}

/**
 * Render the wrong-invoices React shell, separate from the invoice list.
 */
function salesInvoicesCorrectionsRenderReactShell(): void
{
    $assets = invoicesDeskModuleAssetUrls();
    if ($assets === null) {
        http_response_code(503);
        header('Content-Type: text/html; charset=utf-8');
        echo '<!DOCTYPE html><html><head><title>Wrong invoices</title></head><body style="font-family:sans-serif;padding:2rem;">';
        echo '<h1>Wrong invoices</h1>';
        echo '<p>The React UI has not been built yet. Run <code>npm install</code> and <code>npm run build</code> inside <code>modules/sales/invoices/frontend/</code>.</p>';
        echo '</body></html>';
        exit;
    }

    $page_title = 'Wrong invoices';
    $employeeHeaderTitle = 'Wrong invoices';
    $hideHeaderCompanyBranding = true;
    $employeeHeaderExtraClass = 'employee-header--exp-desk';
    $bodyExtraClass = 'page-exp-desk exp-dashboard-page page-invoices-desk invoices-dashboard-page';
    $invoicesPage = 'corrections';
    $invoicesHeadMarkup = '<link rel="stylesheet" crossorigin href="' . htmlspecialchars($assets['assetBase'] . $assets['cssFile'] . '?v=' . $assets['cssVersion'], ENT_QUOTES, 'UTF-8') . '">'
        . "\n" . '<script>window.__INVOICES_API_BASE__ = ' . json_encode($assets['apiUrl'], JSON_UNESCAPED_SLASHES) . ';'
        . 'window.__INVOICES_PAGE__ = ' . json_encode('corrections', JSON_UNESCAPED_SLASHES) . ';</script>';

    ob_start();
    try {
        require dirname(__FILE__) . '/invoices-react-shell.php';
        $html = (string) ob_get_clean();
    } catch (Throwable $e) {
        if (ob_get_level() > 0) {
            ob_end_clean();
        }
        throw $e;
    }

    invoicesDeskEmitHtmlAndExit($html);
}

function invoicesDeskPublicUrl(string $relativePath): string
{
    $relativePath = ltrim(str_replace('\\', '/', $relativePath), '/');
    $base = invoicesDeskWebBasePath();

    return $base . '/' . $relativePath;
}

function invoicesDeskShellHeadExtras(): string
{
    $parts = [
        '<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">',
        '<script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>',
    ];

    if (function_exists('app_url')) {
        $erpStylePath = dirname(__DIR__, 4) . '/assets/css/style.css';
        $erpStyleVer = is_file($erpStylePath) ? (int) filemtime($erpStylePath) : time();
        $parts[] = '<link rel="stylesheet" href="' . htmlspecialchars(app_url('/assets/css/style.css'), ENT_QUOTES, 'UTF-8') . '?v=' . $erpStyleVer . '">';
        if (function_exists('erp_dark_theme_css_url')) {
            $parts[] = '<link rel="stylesheet" id="erp-dark-theme" href="' . htmlspecialchars(erp_dark_theme_css_url(), ENT_QUOTES, 'UTF-8') . '">';
        }
    }

    return implode("\n    ", $parts);
}

/**
 * @return array<string, mixed>
 */
function sales_invoice_create_init_data(): array
{
    invoicesDeskBootstrap();

    global $pdo;
    $salesDb = function_exists('sales_pdo') ? sales_pdo() : $pdo;
    $company_id = (int) (currentCompanyId() ?? 0);

    $products = [];
    try {
        $prodCols = $salesDb->query('SHOW COLUMNS FROM products')->fetchAll(PDO::FETCH_COLUMN, 0) ?: [];
        $imgSelect = 'NULL AS main_image';
        if (in_array('main_image', $prodCols, true) && in_array('image', $prodCols, true)) {
            $imgSelect = 'COALESCE(p.main_image, p.image) AS main_image';
        } elseif (in_array('main_image', $prodCols, true)) {
            $imgSelect = 'p.main_image AS main_image';
        } elseif (in_array('image', $prodCols, true)) {
            $imgSelect = 'p.image AS main_image';
        }
        $itemTypeSelect = in_array('item_type', $prodCols, true) ? 'p.item_type' : "'' AS item_type";
        $oemSelect = in_array('oem_number', $prodCols, true) ? 'p.oem_number' : 'NULL AS oem_number';
        $truckDocumentFields = sales_product_document_fields_sql($prodCols);
        $hasProductCompanyId = in_array('company_id', $prodCols, true);
        $whereCompanySql = ($company_id > 0 && $hasProductCompanyId) ? (' WHERE p.company_id = ' . (int) $company_id . ' ') : ' ';
        $stockUploadsBase = function_exists('app_url') ? app_url('/stock/uploads/products') : '/stock/uploads/products';

        $sql = "
            SELECT p.id, p.product_code, p.name, p.description, p.unit_price as selling_price, $oemSelect, $itemTypeSelect, $truckDocumentFields, $imgSelect,
                   (
                       COALESCE((SELECT SUM(quantity) FROM stock WHERE product_id = p.id), 0) -
                       COALESCE((
                           SELECT SUM(soi.quantity)
                           FROM sales_order_items soi
                           JOIN sales_orders so ON soi.order_id = so.id
                           WHERE soi.product_id = p.id
                           AND so.status IN ('confirmed', 'invoiced', 'paid')
                           AND so.status NOT IN ('shipped', 'delivered', 'cancelled')
                           AND (so.shipped_at IS NULL OR so.shipped_at = '0000-00-00 00:00:00')
                       ), 0)
                   ) as stock_quantity
            FROM products p
            $whereCompanySql
            ORDER BY p.name
        ";
        $products = $salesDb->query($sql)->fetchAll(PDO::FETCH_ASSOC) ?: [];
        if ($products === [] && $whereCompanySql !== ' ') {
            $products = $salesDb->query(str_replace($whereCompanySql, ' ', $sql))->fetchAll(PDO::FETCH_ASSOC) ?: [];
        }
        $products = sales_apply_product_document_descriptions($products);
        foreach ($products as $pIdx => $productRow) {
            $pId = (int) ($productRow['id'] ?? 0);
            if ($pId < 1) {
                $products[$pIdx]['image_url'] = '';
                continue;
            }
            if (function_exists('sales_product_image_url')) {
                $line = [
                    'product_id' => $pId,
                    'main_image' => (string) ($productRow['main_image'] ?? ''),
                ];
                if (function_exists('sales_order_item_image_name')) {
                    $line['main_image'] = sales_order_item_image_name($line, $salesDb);
                }
                $products[$pIdx]['image_url'] = sales_product_image_url($pId, (string) ($line['main_image'] ?? ''), 'thumbnail');
            } else {
                $mainImage = (string) ($productRow['main_image'] ?? '');
                $products[$pIdx]['image_url'] = $mainImage !== ''
                    ? $stockUploadsBase . '/' . $pId . '/thumbnail/' . $mainImage
                    : '';
            }
        }
        unset($pIdx, $productRow);
    } catch (Throwable $e) {
        $products = [];
    }

    $customers = [];
    try {
        $customerCols = $salesDb->query('SHOW COLUMNS FROM customers')->fetchAll(PDO::FETCH_COLUMN, 0) ?: [];
        $hasCustomerNotes = in_array('notes', $customerCols, true);
        $customerSelect = $hasCustomerNotes
            ? 'id, customer_code, company_name, contact_person, phone, email, notes'
            : 'id, customer_code, company_name, contact_person, phone, email';
        $customerSql = "SELECT {$customerSelect} FROM customers WHERE status = 'active'";
        $customerParams = [];
        if ($company_id > 0 && in_array('company_id', $customerCols, true)) {
            $customerSql .= ' AND company_id = ?';
            $customerParams[] = $company_id;
        }
        $customerSql .= ' ORDER BY company_name';
        $stmtCustomers = $salesDb->prepare($customerSql);
        $stmtCustomers->execute($customerParams);
        $customers = $stmtCustomers->fetchAll(PDO::FETCH_ASSOC) ?: [];
        if ($customers === []) {
            $stmtCustomers = $salesDb->prepare("SELECT {$customerSelect} FROM customers WHERE status = 'active' ORDER BY company_name");
            $stmtCustomers->execute();
            $customers = $stmtCustomers->fetchAll(PDO::FETCH_ASSOC) ?: [];
        }
    } catch (Throwable $e) {
        $customers = [];
    }

    $marketCustomerIds = [];
    try {
        $crmDb = $pdo instanceof PDO ? $pdo : $salesDb;
        if ($company_id > 0 && $crmDb instanceof PDO) {
            $stmtMarket = $crmDb->prepare("
                SELECT DISTINCT customer_id
                FROM crm_contacts
                WHERE company_id = ?
                  AND notes LIKE '%market_id:%'
                  AND COALESCE(customer_id, 0) > 0
            ");
            $stmtMarket->execute([$company_id]);
            foreach ($stmtMarket->fetchAll(PDO::FETCH_COLUMN, 0) ?: [] as $marketCustomerId) {
                $id = (int) $marketCustomerId;
                if ($id > 0) {
                    $marketCustomerIds[$id] = true;
                }
            }
        }
    } catch (Throwable $e) {
        $marketCustomerIds = [];
    }

    foreach ($customers as $cIdx => $customerRow) {
        $cid = (int) ($customerRow['id'] ?? 0);
        $notes = (string) ($customerRow['notes'] ?? '');
        $fromMarket = isset($marketCustomerIds[$cid])
            || stripos($notes, 'market_id:') !== false
            || stripos($notes, 'CRM Market') !== false
            || stripos($notes, 'Client Market') !== false
            || stripos($notes, 'Imported from CRM Market') !== false;
        $customers[$cIdx]['from_market'] = $fromMarket;
        unset($customers[$cIdx]['notes']);
    }
    unset($cIdx, $customerRow);

    $predefinedType = strtolower(trim((string) ($_GET['type'] ?? 'spare')));
    if (!in_array($predefinedType, ['truck', 'spare'], true)) {
        $predefinedType = 'spare';
    }
    if (function_exists('salesSupportsTruckInvoices') && !salesSupportsTruckInvoices() && $predefinedType === 'truck') {
        $predefinedType = 'spare';
    }

    $documentType = strtolower(trim((string) ($_GET['document'] ?? '')));
    if ($documentType !== 'quote' && isset($_GET['mode']) && strtolower(trim((string) $_GET['mode'])) === 'new') {
        $documentType = 'quote';
    }
    if (!in_array($documentType, ['invoice', 'quote'], true)) {
        $documentType = 'invoice';
    }
    $isQuote = $documentType === 'quote';
    $catalogueKind = $isQuote ? 'quote' : 'invoice';
    // Explicit return path — never use REQUEST_URI here (create-init is an API endpoint).
    $createReturnParams = ['module' => 'sales'];
    if ($predefinedType === 'truck') {
        $createReturnParams['type'] = 'truck';
    }
    if ($isQuote) {
        $createReturnParams['mode'] = 'new';
        $createReturnPath = sales_module_url('orders/create.php', $createReturnParams);
    } else {
        $createReturnPath = sales_module_url('invoices/create.php', $createReturnParams);
    }

    $users = [];
    if ($isQuote) {
        try {
            $userCols = $salesDb->query('SHOW COLUMNS FROM users')->fetchAll(PDO::FETCH_COLUMN, 0) ?: [];
            $hasNameCol = in_array('name', $userCols, true);
            $hasActiveCol = in_array('is_active', $userCols, true);
            $displayExpr = $hasNameCol
                ? "TRIM(COALESCE(NULLIF(TRIM(full_name), ''), NULLIF(TRIM(name), ''), username, ''))"
                : "TRIM(COALESCE(NULLIF(TRIM(full_name), ''), username, ''))";
            $usersSql = 'SELECT id, username, ' . $displayExpr . ' AS full_name FROM users';
            if ($hasActiveCol) {
                $usersSql .= ' WHERE is_active = 1';
            }
            $usersSql .= " HAVING full_name <> '' ORDER BY full_name ASC";
            $users = $salesDb->query($usersSql)->fetchAll(PDO::FETCH_ASSOC) ?: [];
        } catch (Throwable $e) {
            $users = [];
        }
        $currentUserId = (int) ($_SESSION['user_id'] ?? 0);
        $currentUserName = trim((string) ($_SESSION['full_name'] ?? $_SESSION['username'] ?? ''));
        if ($currentUserId > 0 && $currentUserName !== '') {
            $hasCurrentUser = false;
            foreach ($users as $existingUser) {
                if ((int) ($existingUser['id'] ?? 0) === $currentUserId) {
                    $hasCurrentUser = true;
                    break;
                }
            }
            if (!$hasCurrentUser) {
                array_unshift($users, [
                    'id' => $currentUserId,
                    'username' => (string) ($_SESSION['username'] ?? ''),
                    'full_name' => $currentUserName,
                ]);
            }
        }
    }

    $companyTaxMode = strtolower(trim((string) getCompanySetting('tax_calculation_mode', '')));
    if (!in_array($companyTaxMode, ['exclusive', 'inclusive'], true)) {
        // Fall back to Sales Settings toggles when company tax mode is unset.
        $companyTaxMode = 'exclusive';
        try {
            if ($company_id > 0) {
                $stTax = $salesDb->prepare('SELECT enable_tax_inclusive, enable_tax_exclusive FROM sales_settings WHERE company_id = ? LIMIT 1');
                $stTax->execute([$company_id]);
            } else {
                $stTax = $salesDb->query('SELECT enable_tax_inclusive, enable_tax_exclusive FROM sales_settings LIMIT 1');
            }
            $taxRow = $stTax ? $stTax->fetch(PDO::FETCH_ASSOC) : false;
            if ($taxRow && (int) ($taxRow['enable_tax_inclusive'] ?? 0) === 1 && (int) ($taxRow['enable_tax_exclusive'] ?? 0) !== 1) {
                $companyTaxMode = 'inclusive';
            }
        } catch (Throwable $e) {
            $companyTaxMode = 'exclusive';
        }
    }

    if (is_file(dirname(__DIR__, 4) . '/includes/bot_exchange_rates.php')) {
        require_once dirname(__DIR__, 4) . '/includes/bot_exchange_rates.php';
    }

    $defaultCurrency = 'TZS';
    try {
        if ($company_id > 0) {
            $stCur = $salesDb->prepare('SELECT default_currency FROM sales_settings WHERE company_id = ? LIMIT 1');
            $stCur->execute([$company_id]);
            $rowCur = $stCur->fetch(PDO::FETCH_ASSOC);
            if (!empty($rowCur['default_currency'])) {
                $defaultCurrency = strtoupper(trim((string) $rowCur['default_currency']));
            }
        } else {
            $rowCur = $salesDb->query('SELECT default_currency FROM sales_settings LIMIT 1')->fetch(PDO::FETCH_ASSOC);
            if (!empty($rowCur['default_currency'])) {
                $defaultCurrency = strtoupper(trim((string) $rowCur['default_currency']));
            }
        }
    } catch (Throwable $e) {
        $defaultCurrency = 'TZS';
    }

    $invoiceCurrencyOptions = sales_invoice_currency_options();
    if (!isset($invoiceCurrencyOptions[$defaultCurrency])) {
        $defaultCurrency = 'TZS';
    }

    $initialExchangeRates = ['TZS' => '1.0000'];
    $seedRateCurrencies = [strtoupper($defaultCurrency)];
    if (function_exists('isRoadmaster') && isRoadmaster() && $predefinedType !== 'truck') {
        foreach (['TZS', 'USD'] as $seedCode) {
            if (!in_array($seedCode, $seedRateCurrencies, true)) {
                $seedRateCurrencies[] = $seedCode;
            }
        }
    }
    if (function_exists('sales_invoice_bot_exchange_rates')) {
        $initialExchangeRates = sales_invoice_bot_exchange_rates($seedRateCurrencies);
    }

    $initialExchangeRate = '1.0000';
    if ($defaultCurrency !== 'TZS' && !empty($initialExchangeRates[$defaultCurrency])) {
        $initialExchangeRate = number_format((float) $initialExchangeRates[$defaultCurrency], 4, '.', '');
    }

    $nextInvoiceNumber = '';
    try {
        $nextInvoiceNumber = function_exists('sales_next_invoice_number')
            ? sales_next_invoice_number($salesDb, $company_id)
            : '';
    } catch (Throwable $e) {
        $nextInvoiceNumber = '';
    }

    $exchangeRateApiUrl = function_exists('sales_module_url')
        ? sales_module_url('payments/exchange_rate.php')
        : '../payments/exchange_rate.php';

    $pageTitle = $isQuote
        ? (function_exists('salesQuoteCreatePageTitle') ? salesQuoteCreatePageTitle($predefinedType) : 'Create Quotation')
        : (function_exists('salesInvoiceCreatePageTitle') ? salesInvoiceCreatePageTitle($predefinedType) : 'Create Invoice');

    $showDocumentImageColumn = sales_invoice_create_show_image_column($salesDb, $company_id, $predefinedType);

    $defaultTermsConditions = '';
    try {
        if (function_exists('ensureSalesOrderMultiCurrencyColumns')) {
            ensureSalesOrderMultiCurrencyColumns();
        }
        $settingsLib = dirname(__DIR__, 2) . '/settings/includes/settings-lib.php';
        if (is_file($settingsLib)) {
            require_once $settingsLib;
        }
        if (function_exists('sales_settings_fetch')) {
            $salesSettings = sales_settings_fetch($salesDb, $company_id);
            $defaultTermsConditions = $predefinedType === 'truck'
                ? trim((string) ($salesSettings['truck_terms'] ?? ''))
                : trim((string) ($salesSettings['spare_terms'] ?? ''));
        }
    } catch (Throwable $e) {
        $defaultTermsConditions = '';
    }

    return [
        'document_type' => $documentType,
        'products' => $products,
        'customers' => $customers,
        'users' => $users,
        'current_user_id' => (int) ($_SESSION['user_id'] ?? 0),
        'current_user_name' => (string) ($_SESSION['full_name'] ?? $_SESSION['username'] ?? 'System Admin'),
        'catalogue_url' => sales_catalogue_url($catalogueKind, $createReturnPath),
        'customer_catalogue_url' => sales_customer_catalogue_url($catalogueKind, $createReturnPath),
        'stock_uploads_base' => function_exists('app_url') ? app_url('/stock/uploads/products') : '/stock/uploads/products',
        'is_roadmaster' => function_exists('isRoadmaster') ? isRoadmaster() : false,
        'is_ultimate' => function_exists('isUltimate') ? isUltimate() : false,
        'supports_truck_invoices' => function_exists('salesSupportsTruckInvoices') ? salesSupportsTruckInvoices() : false,
        'predefined_type' => $predefinedType,
        'next_invoice_number' => $nextInvoiceNumber,
        'tax_mode' => $companyTaxMode,
        'default_currency' => $defaultCurrency,
        'currency_options' => $invoiceCurrencyOptions,
        'initial_exchange_rate' => $initialExchangeRate,
        'initial_exchange_rates' => $initialExchangeRates,
        'exchange_rate_api_url' => $exchangeRateApiUrl,
        'invoices_index_url' => sales_module_url('invoices/index.php'),
        'quotations_index_url' => sales_module_url('orders/create.php', ['module' => 'sales']),
        'index_url' => $isQuote ? sales_module_url('orders/create.php', ['module' => 'sales']) : sales_module_url('invoices/index.php'),
        'customers_index_url' => sales_module_url('customers/index.php'),
        'page_title' => $pageTitle,
        'submit_label' => $isQuote ? 'Create Quotation' : 'Create Invoice',
        'money_animation_url' => function_exists('app_url')
            ? app_url('/assets/animations/Money.lottie')
            : '/assets/animations/Money.lottie',
        'show_document_image_column' => $showDocumentImageColumn ? 1 : 0,
        'allow_quick_spare_product' => (!$showDocumentImageColumn && $predefinedType !== 'truck') ? 1 : 0,
        'default_terms_conditions' => $defaultTermsConditions,
    ];
}

/**
 * Resolve whether sales documents/create form should show the product image column.
 */
function sales_invoice_create_show_image_column(PDO $salesDb, int $companyId, string $documentKind = 'spare'): bool
{
    $kind = strtolower(trim($documentKind));
    if ($kind === '') {
        $kind = 'spare';
    }
    try {
        $select = 'SELECT show_document_image_column, show_spare_document_image_column, show_truck_document_image_column
                   FROM sales_settings';
        if ($companyId > 0) {
            $st = $salesDb->prepare($select . ' WHERE company_id = ? LIMIT 1');
            $st->execute([$companyId]);
        } else {
            $st = $salesDb->query($select . ' LIMIT 1');
        }
        $row = $st ? $st->fetch(PDO::FETCH_ASSOC) : false;
        if (is_array($row)) {
            return function_exists('sales_document_show_image_column')
                ? sales_document_show_image_column($row, $kind)
                : ((int) ($row['show_document_image_column'] ?? 1) === 1);
        }
    } catch (Throwable $e) {
        // Older DBs may only have the legacy column.
        try {
            if ($companyId > 0) {
                $st = $salesDb->prepare('SELECT show_document_image_column FROM sales_settings WHERE company_id = ? LIMIT 1');
                $st->execute([$companyId]);
            } else {
                $st = $salesDb->query('SELECT show_document_image_column FROM sales_settings LIMIT 1');
            }
            $row = $st ? $st->fetch(PDO::FETCH_ASSOC) : false;
            if (is_array($row)) {
                return function_exists('sales_document_show_image_column')
                    ? sales_document_show_image_column($row, $kind)
                    : ((int) ($row['show_document_image_column'] ?? 1) === 1);
            }
        } catch (Throwable $e2) {
            // default on
        }
    }

    return true;
}

/**
 * Quick-create a spare product from quote/invoice create (name + part number, no image required).
 *
 * @param array<string, mixed> $input
 * @return array{ok:bool,product?:array<string,mixed>,error?:string}
 */
function sales_quick_create_spare_product(array $input): array
{
    global $pdo;
    $salesDb = function_exists('sales_pdo') ? sales_pdo() : $pdo;
    if (!($salesDb instanceof PDO)) {
        return ['ok' => false, 'error' => 'Database unavailable.'];
    }

    $name = trim((string) ($input['name'] ?? ''));
    $partNumber = trim((string) ($input['part_number'] ?? $input['oem_number'] ?? ''));
    $unitPrice = max(0.0, (float) ($input['unit_price'] ?? 0));
    $description = trim((string) ($input['description'] ?? ''));

    if ($name === '') {
        return ['ok' => false, 'error' => 'Product name is required.'];
    }
    if ($partNumber === '') {
        return ['ok' => false, 'error' => 'Part number is required.'];
    }

    $companyId = (int) (function_exists('currentCompanyId') ? (currentCompanyId() ?? 0) : 0);
    if (sales_invoice_create_show_image_column($salesDb, $companyId, 'spare')) {
        return ['ok' => false, 'error' => 'Quick product create is only available when the spare product image column is turned off in Sales Settings.'];
    }

    try {
        $cols = $salesDb->query('SHOW COLUMNS FROM products')->fetchAll(PDO::FETCH_COLUMN, 0) ?: [];
    } catch (Throwable $e) {
        return ['ok' => false, 'error' => 'Could not read products table.'];
    }

    $has = static function (string $column) use ($cols): bool {
        return in_array($column, $cols, true);
    };

    // Prefer existing product with same OEM / code.
    try {
        if ($has('oem_number')) {
            $stExist = $salesDb->prepare('SELECT id FROM products WHERE oem_number = ? LIMIT 1');
            $stExist->execute([$partNumber]);
            $existingId = (int) ($stExist->fetchColumn() ?: 0);
            if ($existingId > 0) {
                return sales_quick_create_spare_product_payload($salesDb, $existingId, 'Product already exists and was selected.');
            }
        }
        $stCode = $salesDb->prepare('SELECT id FROM products WHERE product_code = ? LIMIT 1');
        $stCode->execute([$partNumber]);
        $existingByCode = (int) ($stCode->fetchColumn() ?: 0);
        if ($existingByCode > 0) {
            return sales_quick_create_spare_product_payload($salesDb, $existingByCode, 'Product already exists and was selected.');
        }
    } catch (Throwable $e) {
        // continue to create
    }

    $categoryId = 0;
    try {
        $catStmt = $salesDb->query("SELECT id FROM categories WHERE LOWER(name) LIKE '%spare%' OR LOWER(name) LIKE '%part%' ORDER BY id ASC LIMIT 1");
        $categoryId = (int) ($catStmt ? ($catStmt->fetchColumn() ?: 0) : 0);
        if ($categoryId < 1) {
            $categoryId = (int) ($salesDb->query('SELECT id FROM categories ORDER BY id ASC LIMIT 1')->fetchColumn() ?: 0);
        }
        if ($categoryId < 1) {
            $salesDb->exec("INSERT INTO categories (name) VALUES ('Spare Parts')");
            $categoryId = (int) $salesDb->lastInsertId();
        }
    } catch (Throwable $e) {
        $categoryId = 0;
    }
    if ($categoryId < 1 && $has('category_id')) {
        return ['ok' => false, 'error' => 'No product category found. Add a category in Stock first.'];
    }

    $year = date('Y');
    $productCode = $partNumber;
    try {
        $stDup = $salesDb->prepare('SELECT COUNT(*) FROM products WHERE product_code = ?');
        $stDup->execute([$productCode]);
        if ((int) $stDup->fetchColumn() > 0) {
            $productCode = '';
        }
    } catch (Throwable $e) {
        $productCode = '';
    }
    if ($productCode === '') {
        $prefix = 'PRD-' . $year . '-';
        try {
            $stMax = $salesDb->prepare(
                "SELECT MAX(CAST(SUBSTRING_INDEX(product_code, '-', -1) AS UNSIGNED)) FROM products WHERE product_code LIKE ?"
            );
            $stMax->execute([$prefix . '%']);
            $maxNum = (int) ($stMax->fetchColumn() ?: 0);
            $productCode = $prefix . str_pad((string) ($maxNum + 1), 3, '0', STR_PAD_LEFT);
        } catch (Throwable $e) {
            $productCode = 'PRD-' . $year . '-' . substr((string) time(), -4);
        }
    }

    $insertCols = ['product_code', 'name', 'unit_price'];
    $insertVals = [$productCode, $name, $unitPrice];
    if ($has('description')) {
        $insertCols[] = 'description';
        $insertVals[] = $description;
    }
    if ($has('category_id')) {
        $insertCols[] = 'category_id';
        $insertVals[] = $categoryId;
    }
    if ($has('oem_number')) {
        $insertCols[] = 'oem_number';
        $insertVals[] = $partNumber;
    }
    if ($has('item_type')) {
        $insertCols[] = 'item_type';
        $insertVals[] = 'spare_part';
    }
    if ($has('status')) {
        $insertCols[] = 'status';
        $insertVals[] = 'active';
    }
    if ($has('currency')) {
        $insertCols[] = 'currency';
        $insertVals[] = 'TZS';
    }
    if ($has('unit_of_measure')) {
        $insertCols[] = 'unit_of_measure';
        $insertVals[] = 'pcs';
    }
    if ($has('company_id') && $companyId > 0) {
        $insertCols[] = 'company_id';
        $insertVals[] = $companyId;
    }

    $ownsTransaction = !$salesDb->inTransaction();
    try {
        if ($ownsTransaction) {
            $salesDb->beginTransaction();
        }
        $placeholders = implode(', ', array_fill(0, count($insertCols), '?'));
        $quoted = implode(', ', array_map(static fn ($c) => '`' . str_replace('`', '``', $c) . '`', $insertCols));
        $ins = $salesDb->prepare("INSERT INTO products ({$quoted}) VALUES ({$placeholders})");
        $ins->execute($insertVals);
        $productId = (int) $salesDb->lastInsertId();
        if ($productId < 1) {
            throw new RuntimeException('Product insert failed.');
        }

        try {
            $stockCols = $salesDb->query('SHOW COLUMNS FROM stock')->fetchAll(PDO::FETCH_COLUMN, 0) ?: [];
            if (in_array('product_id', $stockCols, true) && in_array('quantity', $stockCols, true)) {
                if (in_array('location', $stockCols, true)) {
                    $salesDb->prepare('INSERT INTO stock (product_id, quantity, location) VALUES (?, 0, ?)')
                        ->execute([$productId, '']);
                } else {
                    $salesDb->prepare('INSERT INTO stock (product_id, quantity) VALUES (?, 0)')
                        ->execute([$productId]);
                }
            }
        } catch (Throwable $e) {
            // Product is still usable without a stock row.
        }

        if ($ownsTransaction) {
            $salesDb->commit();
        }
    } catch (Throwable $e) {
        if ($ownsTransaction && $salesDb->inTransaction()) {
            $salesDb->rollBack();
        }

        return ['ok' => false, 'error' => 'Could not save product: ' . $e->getMessage()];
    }

    return sales_quick_create_spare_product_payload($salesDb, $productId, 'Product saved to stock.');
}

/**
 * Ensure a quote/invoice line has a product_id, creating a spare stock product when needed.
 *
 * @param array<string, mixed> $item
 * @return array{product_id:int, description:string, error?:string}
 */
function sales_resolve_spare_line_product(array $item, string $orderType = 'spare'): array
{
    $productId = (int) ($item['product_id'] ?? 0);
    $description = trim((string) ($item['description'] ?? ''));
    $partNumber = trim((string) ($item['part_number'] ?? ''));
    $productName = trim((string) ($item['product_name'] ?? $item['name'] ?? $item['searchQuery'] ?? ''));

    if ($partNumber === '' && $description !== '' && preg_match('/\[([^\[\]]+)\]\s*$/u', $description, $m)) {
        $partNumber = trim((string) $m[1]);
    }

    if ($productId > 0) {
        if ($partNumber !== '' && $description !== '' && !preg_match('/\[[^\[\]]+\]\s*$/u', $description)) {
            $description = trim($description . ' [' . $partNumber . ']');
        } elseif ($partNumber !== '' && $description === '') {
            $description = '[' . $partNumber . ']';
        }

        return ['product_id' => $productId, 'description' => $description];
    }

    $orderType = strtolower(trim($orderType));
    if ($orderType === 'truck' || $orderType === 'vehicle') {
        return ['product_id' => 0, 'description' => $description, 'error' => 'Product is required.'];
    }

    if ($productName === '' || $partNumber === '') {
        return [
            'product_id' => 0,
            'description' => $description,
            'error' => 'Each new spare line needs a product name and part number.',
        ];
    }

    $created = sales_quick_create_spare_product([
        'name' => $productName,
        'part_number' => $partNumber,
        'unit_price' => (float) ($item['unit_price'] ?? 0),
        'description' => preg_replace('/\s*\[[^\[\]]*\]\s*$/u', '', $description) ?: '',
    ]);
    if (empty($created['ok']) || empty($created['product']['id'])) {
        return [
            'product_id' => 0,
            'description' => $description,
            'error' => (string) ($created['error'] ?? 'Could not save product to stock.'),
        ];
    }

    $productId = (int) $created['product']['id'];
    $baseDesc = preg_replace('/\s*\[[^\[\]]*\]\s*$/u', '', $description) ?: '';
    $description = $baseDesc !== '' ? ($baseDesc . ' [' . $partNumber . ']') : ('[' . $partNumber . ']');

    return ['product_id' => $productId, 'description' => $description];
}

/**
 * @return array{ok:bool,product?:array<string,mixed>,error?:string,message?:string}
 */
function sales_quick_create_spare_product_payload(PDO $salesDb, int $productId, string $message = ''): array
{
    if ($productId < 1) {
        return ['ok' => false, 'error' => 'Invalid product.'];
    }
    try {
        $cols = $salesDb->query('SHOW COLUMNS FROM products')->fetchAll(PDO::FETCH_COLUMN, 0) ?: [];
        $oemSelect = in_array('oem_number', $cols, true) ? 'oem_number' : "'' AS oem_number";
        $modelSelect = in_array('model_number', $cols, true) ? 'model_number' : "'' AS model_number";
        $typeSelect = in_array('item_type', $cols, true) ? 'item_type' : "'' AS item_type";
        $st = $salesDb->prepare("SELECT id, product_code, name, description, unit_price AS selling_price, {$oemSelect}, {$modelSelect}, {$typeSelect} FROM products WHERE id = ? LIMIT 1");
        $st->execute([$productId]);
        $row = $st->fetch(PDO::FETCH_ASSOC);
        if (!$row) {
            return ['ok' => false, 'error' => 'Product not found after save.'];
        }

        return [
            'ok' => true,
            'message' => $message,
            'product' => [
                'id' => (int) $row['id'],
                'product_code' => (string) ($row['product_code'] ?? ''),
                'name' => (string) ($row['name'] ?? ''),
                'description' => (string) ($row['description'] ?? ''),
                'selling_price' => (float) ($row['selling_price'] ?? 0),
                'oem_number' => (string) ($row['oem_number'] ?? ''),
                'model_number' => (string) ($row['model_number'] ?? ''),
                'item_type' => (string) ($row['item_type'] ?? 'spare_part'),
                'image_url' => '',
                'stock_quantity' => 0,
            ],
        ];
    } catch (Throwable $e) {
        return ['ok' => false, 'error' => $e->getMessage()];
    }
}

/**
 * @param list<array<string, mixed>> $rows
 * @return list<array<string, mixed>>
 */
function invoices_desk_invoices_for_api(array $rows): array
{
    $includeOrderType = function_exists('salesSupportsTruckInvoices') && salesSupportsTruckInvoices();
    $out = [];
    foreach ($rows as $row) {
        $entry = [
            'id' => (int) ($row['id'] ?? 0),
            'invoice_number' => (string) ($row['invoice_number'] ?? ''),
            'order_number' => (string) ($row['order_number'] ?? ''),
            'created_at' => (string) ($row['created_at'] ?? ''),
            'invoice_date' => (string) ($row['invoice_date'] ?? ''),
            'due_date' => (string) ($row['due_date'] ?? ''),
            'customer_name' => (string) ($row['customer_name'] ?? ''),
            'salesperson' => (string) ($row['salesperson'] ?? ''),
            'total_amount' => (float) ($row['total_amount'] ?? 0),
            'balance_due' => (float) ($row['balance_due'] ?? 0),
            'status' => (string) ($row['status'] ?? ''),
            'created_by' => (int) ($row['created_by'] ?? 0),
        ];
        if ($includeOrderType) {
            $entry['order_type'] = (string) ($row['order_type'] ?? 'spare');
        }
        $out[] = $entry;
    }

    return $out;
}

/**
 * @return array<string, mixed>
 */
function sales_invoices_list_init_data(): array
{
    invoicesDeskBootstrap();

    global $pdo;
    $salesDb = function_exists('sales_pdo') ? sales_pdo() : $pdo;
    $module = isset($_GET['module']) ? (string) $_GET['module'] : 'sales';

    $soHasOrderType = false;
    $productsHasItemType = false;
    $soHasOrderNumber = false;
    $soCols = [];

    try {
        $soCols = $salesDb->query('SHOW COLUMNS FROM sales_orders')->fetchAll(PDO::FETCH_COLUMN) ?: [];
        $soHasOrderType = in_array('order_type', $soCols, true);
        $soHasOrderNumber = in_array('order_number', $soCols, true);
        $prodCols = $salesDb->query('SHOW COLUMNS FROM products')->fetchAll(PDO::FETCH_COLUMN) ?: [];
        $productsHasItemType = in_array('item_type', $prodCols, true);
    } catch (Throwable $e) {
        error_log('sales invoices list init schema: ' . $e->getMessage());
    }

    $orderTypeSelect = $soHasOrderType ? 'so.order_type' : 'NULL AS order_type';
    if ($soHasOrderNumber) {
        $orderNumberSelect = 'so.order_number';
    } elseif (in_array('formatted_number', $soCols, true)) {
        $orderNumberSelect = 'so.formatted_number AS order_number';
    } else {
        $orderNumberSelect = "CONCAT('SO-', so.id) AS order_number";
    }
    $vehicleLineSelect = $productsHasItemType
        ? "(SELECT COUNT(*) FROM sales_order_items soi INNER JOIN products p ON p.id = soi.product_id WHERE soi.order_id = so.id AND LOWER(TRIM(COALESCE(p.item_type, ''))) IN ('vehicle', 'truck')) AS _rm_vehicle_lines"
        : '0 AS _rm_vehicle_lines';

    $sql = "SELECT i.*, c.company_name AS customer_name, {$orderNumberSelect}, {$orderTypeSelect}, u.full_name AS salesperson,
            {$vehicleLineSelect}
            FROM invoices i
            LEFT JOIN customers c ON i.customer_id = c.id
            LEFT JOIN sales_orders so ON i.order_id = so.id
            LEFT JOIN users u ON i.created_by = u.id";
    $scope = function_exists('salesCompanyScopeSql') ? salesCompanyScopeSql('invoices', 'i') : ['', []];
    if (!empty($scope[0])) {
        $sql .= ' WHERE 1=1' . $scope[0];
    }
    $sql .= ' ORDER BY i.id DESC';

    if (function_exists('sales_fixup_random_invoice_numbers')) {
        sales_fixup_random_invoice_numbers($salesDb);
    }

    $invoices = [];
    try {
        if (function_exists('sales_connection_has_table') && !sales_connection_has_table($salesDb, 'invoices')) {
            $invoices = [];
        } else {
            $params = isset($scope[1]) && is_array($scope[1]) ? $scope[1] : [];
            if (!empty($params)) {
                $stmtInvoices = $salesDb->prepare($sql);
                $stmtInvoices->execute($params);
                $invoices = $stmtInvoices->fetchAll(PDO::FETCH_ASSOC) ?: [];
            } else {
                $invoices = $salesDb->query($sql)->fetchAll(PDO::FETCH_ASSOC) ?: [];
            }
        }
    } catch (Throwable $e) {
        error_log('sales invoices list init query: ' . $e->getMessage());
        $invoices = [];
    }

    foreach ($invoices as &$invRow) {
        $vehicleLines = (int) ($invRow['_rm_vehicle_lines'] ?? 0);
        unset($invRow['_rm_vehicle_lines']);
        if (function_exists('salesSupportsTruckInvoices') && salesSupportsTruckInvoices()) {
            $ot = isset($invRow['order_type']) ? trim((string) $invRow['order_type']) : '';
            $storedTruck = (strtolower($ot) === 'truck');
            $invRow['order_type'] = ($storedTruck || $vehicleLines > 0) ? 'truck' : 'spare';
        } else {
            unset($invRow['order_type']);
        }
    }
    unset($invRow);

    $defaultCurrency = 'TZS';
    $settingsDb = $salesDb;
    try {
        if (function_exists('sales_connection_has_table') && !sales_connection_has_table($settingsDb, 'sales_settings')) {
            $settingsDb = $pdo;
        }
        if (function_exists('currentCompanyId')) {
            $cidInv = (int) currentCompanyId();
            if ($cidInv > 0) {
                $stInv = $settingsDb->prepare('SELECT default_currency FROM sales_settings WHERE company_id = ? LIMIT 1');
                $stInv->execute([$cidInv]);
                $rowInv = $stInv->fetch(PDO::FETCH_ASSOC);
                if (!empty($rowInv['default_currency'])) {
                    $defaultCurrency = strtoupper(trim((string) $rowInv['default_currency']));
                }
            }
        }
        if ($defaultCurrency === 'TZS') {
            $rowInv = $settingsDb->query('SELECT default_currency FROM sales_settings LIMIT 1')->fetch(PDO::FETCH_ASSOC);
            if (!empty($rowInv['default_currency'])) {
                $defaultCurrency = strtoupper(trim((string) $rowInv['default_currency']));
            }
        }
    } catch (Throwable $e) {
        $defaultCurrency = 'TZS';
    }

    $isRoadmaster = function_exists('isRoadmaster') && isRoadmaster();
    $isUltimate = function_exists('isUltimate') && isUltimate();
    $supportsOrderTypeSplit = function_exists('salesSupportsTruckInvoices') && salesSupportsTruckInvoices();

    $apiInvoices = invoices_desk_invoices_for_api($invoices);
    $correctionMap = [];
    $correctionPending = 0;
    $correctionsFile = dirname(__DIR__, 2) . '/includes/invoice-corrections-lib.php';
    if (is_file($correctionsFile)) {
        require_once $correctionsFile;
        if ($salesDb instanceof PDO && function_exists('salesInvoiceCorrectionsStatusMap')) {
            $correctionMap = salesInvoiceCorrectionsStatusMap($salesDb);
            $correctionPending = salesInvoiceCorrectionsPendingCount($salesDb);
        }
    }
    foreach ($apiInvoices as &$apiInvoice) {
        $apiInvoice['correction_status'] = (string) ($correctionMap[(int) ($apiInvoice['id'] ?? 0)] ?? '');
    }
    unset($apiInvoice);

    return [
        'invoices' => $apiInvoices,
        'wrong_invoice_pending' => $correctionPending,
        'current_user_id' => (int) ($_SESSION['user_id'] ?? 0),
        'is_admin' => function_exists('isAdmin') && isAdmin(),
        'can_register_payment' => (function_exists('isFinance') && isFinance())
            || (function_exists('isAdmin') && isAdmin()),
        'is_roadmaster' => $isRoadmaster,
        'is_ultimate' => $isUltimate,
        'supports_order_type_split' => $supportsOrderTypeSplit,
        'use_rm_shell_layout' => $isRoadmaster || $isUltimate,
        'default_currency' => $defaultCurrency,
        'module' => $module,
        'urls' => [
            'create' => sales_module_url('invoices/create.php', ['module' => $module]),
            'create_truck' => $supportsOrderTypeSplit
                ? sales_module_url('invoices/create.php', ['type' => 'truck', 'module' => $module])
                : '',
            'create_spare' => $supportsOrderTypeSplit
                ? sales_module_url('invoices/create.php', ['type' => 'spare', 'module' => $module])
                : sales_module_url('invoices/create.php', ['module' => $module]),
            'view' => sales_module_url('invoices/view.php', ['module' => $module]),
            'print' => sales_module_url('invoices/print.php', ['module' => $module]),
            'delete' => sales_module_url('invoices/delete.php', ['module' => $module]),
            'corrections' => sales_module_url('invoices/api/corrections.php', ['module' => $module]),
            'wrong_invoices' => sales_module_url('invoices/corrections.php', ['module' => $module]),
            'settings' => sales_module_url('settings/index.php', ['module' => $module]),
            'list' => sales_module_url('invoices/index.php', ['module' => $module]),
        ],
    ];
}
