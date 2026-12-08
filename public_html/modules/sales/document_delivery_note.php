<?php

declare(strict_types=1);

/**
 * Public delivery-note view opened from the invoice/quotation advertise page.
 * Authenticated by the same advertise token (no staff login required).
 */
require_once __DIR__ . '/../../includes/config.php';
require_once __DIR__ . '/../../includes/functions.php';
require_once __DIR__ . '/functions.php';
require_once __DIR__ . '/includes/document-advertise-lib.php';

header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: DENY');
header('Referrer-Policy: no-referrer');

$docType = sales_document_advertise_normalize_doc_type((string) ($_GET['doc'] ?? 'invoice'));
$docId = isset($_GET['id']) ? (int) $_GET['id'] : 0;
$token = isset($_GET['t']) ? trim((string) $_GET['t']) : '';

if ($token !== '' && !preg_match('/^[a-f0-9]{32,64}$/i', $token)) {
    http_response_code(400);
    echo 'Invalid delivery note link.';
    exit;
}

$pdoDb = null;
if (function_exists('sales_pdo')) {
    try {
        $pdoDb = sales_pdo();
    } catch (Throwable $e) {
        $pdoDb = null;
    }
}
if (!($pdoDb instanceof PDO) && isset($pdo) && $pdo instanceof PDO) {
    $pdoDb = $pdo;
}

if (!($pdoDb instanceof PDO) || $docType === '' || $docId <= 0 || $token === '') {
    http_response_code(400);
    echo 'Invalid delivery note link.';
    exit;
}

if (!sales_document_advertise_token_valid($pdoDb, $docType, $docId, $token)) {
    http_response_code(403);
    echo 'This delivery note link is invalid or has expired.';
    exit;
}

$ensured = sales_document_advertise_ensure_delivery_note($pdoDb, $docType, $docId);
if (empty($ensured['ok']) || (int) ($ensured['note_id'] ?? 0) <= 0) {
    http_response_code(404);
    echo htmlspecialchars((string) ($ensured['error'] ?? 'Delivery note not found.'), ENT_QUOTES, 'UTF-8');
    exit;
}

$noteId = (int) $ensured['note_id'];

// Delivery-note view helpers read the global $pdo connection.
$GLOBALS['pdo'] = $pdoDb;
$pdo = $pdoDb;

require_once __DIR__ . '/../../deliveries/deliveries-ui/includes/delivery-note-view-lib.php';

try {
    $ctx = deliveryNoteViewLoadNote($pdoDb, $noteId, false, null);
    $preview = deliveryNoteViewLoadContext($noteId, false, null);
} catch (Throwable $e) {
    http_response_code(500);
    echo 'Could not load the delivery note.';
    exit;
}

$note = $ctx['note'];
$salesSettings = $ctx['sales_settings'];
$documentHtml = deliveryNoteViewRenderDocumentHtml($ctx);
$docFontStack = function_exists('sales_document_font_family_css')
    ? sales_document_font_family_css($salesSettings)
    : "'Inter', sans-serif";
// Advertise-token viewers may always download the note.
$signed = true;

$wantsJson = (isset($_GET['format']) && strtolower((string) $_GET['format']) === 'json')
    || (isset($_SERVER['HTTP_ACCEPT']) && stripos((string) $_SERVER['HTTP_ACCEPT'], 'application/json') !== false);

if ($wantsJson) {
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode([
        'ok' => true,
        'note_id' => $noteId,
        'note_number' => (string) ($note['note_number'] ?? ('DN-' . $noteId)),
        'document_html' => (string) $documentHtml,
        'font_stylesheets' => function_exists('sales_document_font_stylesheet_links')
            ? (string) sales_document_font_stylesheet_links($salesSettings)
            : '',
        'document_font_family' => (string) $docFontStack,
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

$backQuery = [
    'doc' => $docType,
    'id' => $docId,
    't' => $token,
    'module' => 'sales',
];
if (!empty($_GET['company_slug'])) {
    $backQuery['company_slug'] = (string) $_GET['company_slug'];
}
$backUrl = 'document_advertise.php?' . http_build_query($backQuery);

require __DIR__ . '/../../deliveries/deliveries-ui/view-delivery-note-public.php';
exit;
