<?php

require_once __DIR__ . '/../includes/invoices-lib.php';

invoicesDeskRequireAccess();

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
    http_response_code(405);
    echo json_encode(['ok' => false, 'error' => 'Method not allowed'], JSON_UNESCAPED_UNICODE);
    exit;
}

$input = $_POST;
$raw = isset($GLOBALS['ERP_SALES_RAW_BODY']) ? (string) $GLOBALS['ERP_SALES_RAW_BODY'] : '';
if ($raw === '' && function_exists('file_get_contents')) {
    $raw = (string) file_get_contents('php://input');
}
if ($raw !== '') {
    $decoded = json_decode($raw, true);
    if (is_array($decoded)) {
        $input = array_merge($input, $decoded);
    }
}

try {
    $result = sales_quick_create_spare_product($input);
    if (empty($result['ok'])) {
        http_response_code(422);
    }
    echo json_encode($result, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode(['ok' => false, 'error' => $e->getMessage()], JSON_UNESCAPED_UNICODE);
}
