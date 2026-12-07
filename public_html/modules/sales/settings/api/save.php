<?php

declare(strict_types=1);

require_once __DIR__ . '/../includes/settings-lib.php';

settingsDeskRequireAccess();

header('Content-Type: application/json; charset=utf-8');

if (strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET')) !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false, 'error' => 'Method not allowed'], JSON_UNESCAPED_UNICODE);
    exit;
}

global $pdo;

$companyId = (int) (currentCompanyId() ?? 0);
$result = sales_settings_save($pdo, $companyId, $_POST, $_FILES);
if (empty($result['success'])) {
    http_response_code(500);
}
echo json_encode($result, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
