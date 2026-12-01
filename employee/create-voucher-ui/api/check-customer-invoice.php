<?php
/**
 * Duplicate check for a typed/uploaded customer invoice number on payment vouchers.
 */
require_once __DIR__ . '/../../../includes/functions.php';
requireLogin();

header('Content-Type: application/json; charset=utf-8');

if (function_exists('voucher_bootstrap_operational_pdo')) {
    voucher_bootstrap_operational_pdo();
}

$raw = trim((string) ($_GET['q'] ?? $_POST['q'] ?? ''));
$excludeId = isset($_GET['exclude']) ? (int) $_GET['exclude'] : (int) ($_POST['exclude'] ?? 0);

if ($raw === '') {
    echo json_encode(['ok' => true, 'used' => false]);
    exit;
}

global $pdo;
$hit = function_exists('voucherFindDuplicateCustomerInvoice')
    ? voucherFindDuplicateCustomerInvoice($pdo instanceof PDO ? $pdo : null, $raw, $excludeId)
    : null;

if ($hit) {
    echo json_encode([
        'ok' => true,
        'used' => true,
        'voucher_id' => (int) ($hit['id'] ?? 0),
        'voucher_no' => (string) ($hit['voucher_no'] ?? ''),
        'message' => 'This customer invoice is already used'
            . (!empty($hit['voucher_no']) ? ' on voucher ' . $hit['voucher_no'] : '')
            . '.',
    ]);
    exit;
}

echo json_encode(['ok' => true, 'used' => false]);
