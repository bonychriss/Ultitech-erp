<?php

declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/includes/voucher_tax_types.php';

/**
 * Build window.__CV_CFG__ for the Create Voucher React app.
 *
 * @param array{
 *   payees?: list<array<string,mixed>>,
 *   users?: list<array<string,mixed>>,
 *   financeUsers?: list<array<string,mixed>>,
 *   salesOrders?: list<array<string,mixed>>,
 *   customerInvoices?: list<array<string,mixed>>,
 *   purchaseOrders?: list<array<string,mixed>>,
 *   flash?: array{title?:string,message?:string,variant?:string}|null,
 *   error?: string,
 *   module?: string,
 * } $data
 * @return array<string,mixed>
 */
function createVoucherBuildClientCfg(array $data = []): array
{
    $mapUserNames = static function (array $rows): array {
        $out = [];
        foreach ($rows as $r) {
            $name = trim((string) ($r['full_name'] ?? ''));
            if ($name !== '') {
                $out[] = ['full_name' => $name];
            }
        }
        return $out;
    };

    $mapPayees = static function (array $rows): array {
        $out = [];
        foreach ($rows as $r) {
            $name = trim((string) ($r['name'] ?? ''));
            $id = (int) ($r['id'] ?? 0);
            if ($name === '' || $id <= 0) {
                continue;
            }
            $out[] = [
                'id' => $id,
                'name' => $name,
                'type' => (string) ($r['type'] ?? 'Other'),
            ];
        }
        return $out;
    };

    $mapSalesOrders = static function (array $rows): array {
        $out = [];
        foreach ($rows as $r) {
            $out[] = [
                'id' => (int) ($r['id'] ?? 0),
                'order_number' => (string) ($r['order_number'] ?? ''),
                'customer_name' => (string) ($r['customer_name'] ?? ''),
                'salesperson_name' => (string) ($r['salesperson_name'] ?? ''),
                'status' => (string) ($r['status'] ?? ''),
            ];
        }
        return $out;
    };

    $mapCustomerInvoices = static function (array $rows): array {
        $out = [];
        foreach ($rows as $r) {
            $out[] = [
                'id' => (int) ($r['id'] ?? 0),
                'invoice_number' => (string) ($r['invoice_number'] ?? ''),
                'customer_name' => (string) ($r['customer_name'] ?? ''),
                'status' => (string) ($r['status'] ?? ''),
                'order_id' => (int) ($r['order_id'] ?? 0),
            ];
        }
        return $out;
    };

    $mapPurchaseOrders = static function (array $rows): array {
        $out = [];
        foreach ($rows as $r) {
            $out[] = [
                'id' => (int) ($r['id'] ?? 0),
                'po_number' => (string) ($r['po_number'] ?? ''),
                'supplier_name' => (string) ($r['supplier_name'] ?? ''),
                'status' => (string) ($r['status'] ?? ''),
            ];
        }
        return $out;
    };

    $module = (string) ($data['module'] ?? ($_GET['module'] ?? 'voucher'));
    if ($module === '') {
        $module = 'voucher';
    }
    $moduleQs = '?module=' . rawurlencode($module);

    $cvPostUrl = function_exists('company_url')
        ? company_url('employee/create-voucher.php')
        : 'create-voucher.php';
    $qs = (string) ($_SERVER['QUERY_STRING'] ?? '');
    if ($qs !== '') {
        $cvPostUrl .= (str_contains($cvPostUrl, '?') ? '&' : '?') . $qs;
    } elseif (!str_contains($cvPostUrl, 'module=')) {
        $cvPostUrl .= $moduleQs;
    }

    $cvCancelUrl = function_exists('company_url')
        ? company_url('employee/my-vouchers.php')
        : 'my-vouchers.php';
    $cvCancelUrl .= (str_contains($cvCancelUrl, '?') ? '&' : '?') . 'module=' . rawurlencode($module);

    $canRestrict = false;
    if (function_exists('isAdmin') && function_exists('isFinance')) {
        $canRestrict = isAdmin() || isFinance();
    } elseif (function_exists('isAdmin')) {
        $canRestrict = isAdmin();
    }

    $defaultPurpose = 'general';
    if (isset($_GET['purpose']) && (string) $_GET['purpose'] !== '') {
        $defaultPurpose = function_exists('normalizePaymentVoucherPurpose')
            ? normalizePaymentVoucherPurpose($_GET['purpose'])
            : (in_array((string) $_GET['purpose'], ['general', 'stock_purchase'], true)
                ? (string) $_GET['purpose']
                : 'general');
    }

    $fromDesk = strtolower(trim((string) ($_GET['from'] ?? '')));
    $fromPurchases = ($fromDesk === 'purchases' || $module === 'purchases');
    $fromExpenses = ($fromDesk === 'expenses' || $module === 'expenses');
    $lockPurpose = ($fromPurchases && $defaultPurpose === 'stock_purchase')
        || ($fromExpenses && $defaultPurpose === 'general');

    if ($fromPurchases) {
        // Prefer New Accounting Purchases desk; fall back to classic purchases index.
        $bridgeCancel = function_exists('company_url')
            ? company_url('accounting/ultitech-bridge') . '?module=accounting#/purchases'
            : (function_exists('app_url')
                ? app_url('/accounting/ultitech-bridge.php') . '?module=accounting#/purchases'
                : '../accounting/ultitech-bridge.php?module=accounting#/purchases');
        $classicCancel = function_exists('company_url')
            ? company_url('modules/purchases/index') . '?module=purchases'
            : (function_exists('app_url')
                ? app_url('/modules/purchases/index.php') . '?module=purchases'
                : '../modules/purchases/index.php?module=purchases');
        $cvCancelUrl = $bridgeCancel !== '' ? $bridgeCancel : $classicCancel;
    } elseif ($fromExpenses) {
        // Prefer New Accounting Expenses desk; fall back to classic expenses index.
        $bridgeCancel = function_exists('company_url')
            ? company_url('accounting/ultitech-bridge') . '?module=accounting#/expenses'
            : (function_exists('app_url')
                ? app_url('/accounting/ultitech-bridge.php') . '?module=accounting#/expenses'
                : '../accounting/ultitech-bridge.php?module=accounting#/expenses');
        $classicCancel = function_exists('company_url')
            ? company_url('modules/expenses/index') . '?module=expenses'
            : (function_exists('app_url')
                ? app_url('/modules/expenses/index.php') . '?module=expenses'
                : '../modules/expenses/index.php?module=expenses');
        $cvCancelUrl = $bridgeCancel !== '' ? $bridgeCancel : $classicCancel;
        $module = 'accounting';
    }

    return [
        'postUrl' => $cvPostUrl,
        'cancelUrl' => $cvCancelUrl,
        'fromPurchases' => $fromPurchases,
        'fromExpenses' => $fromExpenses,
        'lockPurpose' => $lockPurpose,
        'module' => $module,
        'preparedBy' => trim((string) ($_SESSION['full_name'] ?? $_SESSION['username'] ?? '')),
        'today' => date('Y-m-d'),
        'canRestrict' => $canRestrict,
        'defaultPurpose' => $defaultPurpose,
        'currencies' => ['TZS', 'USD', 'CNY'],
        'purposes' => [
            ['value' => 'general', 'label' => 'General Payment'],
            ['value' => 'stock_purchase', 'label' => 'Stock Purchase'],
        ],
        'paymentTypes' => ['Bank Transfer', 'Cash Payment', 'Cheque', 'Mobile Payment', 'Credit'],
        'budgetTypes' => [
            'Operational Expenses',
            'Procurement & Supplies',
            'Employee Costs',
            'Sales & Marketing',
            'Logistics & Delivery',
            'Administration & Management',
            'Projects & Capital Expenditure (CAPEX)',
            'Financial Obligations',
            'Tax & Compliance',
            'Others / Miscellaneous',
        ],
        'taxTypes' => voucher_tax_types(),
        'taxBudgetTypes' => voucher_tax_budget_types(),
        'payees' => $mapPayees(is_array($data['payees'] ?? null) ? $data['payees'] : []),
        'payeesRefreshUrl' => function_exists('company_url')
            ? company_url('employee/create-voucher-ui/api/payees.php')
            : (function_exists('app_url')
                ? app_url('/employee/create-voucher-ui/api/payees.php')
                : 'create-voucher-ui/api/payees.php'),
        'checkInvoiceUrl' => function_exists('company_url')
            ? company_url('employee/create-voucher-ui/api/check-customer-invoice.php')
            : (function_exists('app_url')
                ? app_url('/employee/create-voucher-ui/api/check-customer-invoice.php')
                : 'create-voucher-ui/api/check-customer-invoice.php'),
        'users' => $mapUserNames(is_array($data['users'] ?? null) ? $data['users'] : []),
        'financeUsers' => $mapUserNames(is_array($data['financeUsers'] ?? null) ? $data['financeUsers'] : []),
        'salesOrders' => $mapSalesOrders(is_array($data['salesOrders'] ?? null) ? $data['salesOrders'] : []),
        'customerInvoices' => $mapCustomerInvoices(is_array($data['customerInvoices'] ?? null) ? $data['customerInvoices'] : []),
        'purchaseOrders' => $mapPurchaseOrders(is_array($data['purchaseOrders'] ?? null) ? $data['purchaseOrders'] : []),
        'poViewBaseUrl' => function_exists('company_url')
            ? company_url('stock/modules/purchases/view_po.php')
            : (function_exists('app_url')
                ? app_url('/stock/modules/purchases/view_po.php')
                : '/stock/modules/purchases/view_po.php'),
        'poDocumentUrl' => function_exists('company_url')
            ? company_url('employee/create-voucher-ui/po-document.php')
            : (function_exists('app_url')
                ? app_url('/employee/create-voucher-ui/po-document.php')
                : 'create-voucher-ui/po-document.php'),
        'soDocumentUrl' => function_exists('company_url')
            ? company_url('modules/sales/orders/print.php')
            : (function_exists('app_url')
                ? app_url('/modules/sales/orders/print.php')
                : '../modules/sales/orders/print.php'),
        'invoiceDocumentUrl' => function_exists('company_url')
            ? company_url('modules/sales/invoices/print.php')
            : (function_exists('app_url')
                ? app_url('/modules/sales/invoices/print.php')
                : '../modules/sales/invoices/print.php'),
        'flash' => $data['flash'] ?? null,
        'error' => (string) ($data['error'] ?? ''),
    ];
}
