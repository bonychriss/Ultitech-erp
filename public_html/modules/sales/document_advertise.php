<?php

declare(strict_types=1);

/**
 * Public product advertisement page opened from invoice / quotation QR codes.
 * Browse related products and request a price.
 */
require_once __DIR__ . '/../../includes/config.php';
require_once __DIR__ . '/../../includes/functions.php';
require_once __DIR__ . '/functions.php';
require_once __DIR__ . '/includes/document-advertise-lib.php';

header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: DENY');
header('Referrer-Policy: no-referrer');
header('Permissions-Policy: camera=(), microphone=(), geolocation=()');
header("Content-Security-Policy: default-src 'self' https: data: blob:; script-src 'self' 'unsafe-inline' https://cdnjs.cloudflare.com; style-src 'self' 'unsafe-inline' https://fonts.googleapis.com; font-src 'self' https://fonts.gstatic.com data:; img-src 'self' https: data: blob:; base-uri 'self'; form-action 'self'; frame-ancestors 'none'");

if (function_exists('sales_load_stock_image_helpers')) {
    sales_load_stock_image_helpers();
}

$docType = sales_document_advertise_normalize_doc_type((string) ($_GET['doc'] ?? 'invoice'));
$docId = isset($_GET['id']) ? (int) $_GET['id'] : 0;
$token = isset($_GET['t']) ? trim((string) $_GET['t']) : '';

if ($token !== '' && !preg_match('/^[a-f0-9]{32,64}$/i', $token)) {
    http_response_code(400);
    echo 'Invalid advertisement link.';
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
    echo 'Invalid advertisement link.';
    exit;
}

$inquiryOk = false;
$inquiryError = '';
$inquiryWhatsapp = '';
$inquiryProduct = null;

$payload = sales_document_advertise_load($pdoDb, $docType, $docId, $token);
if (empty($payload['ok'])) {
    http_response_code(403);
    echo htmlspecialchars((string) ($payload['error'] ?? 'Access denied.'), ENT_QUOTES, 'UTF-8');
    exit;
}

$doc = $payload['doc'] ?? [];
$brand = $payload['brand'] ?? [];
$similar = $payload['similar'] ?? [];
$docItems = $payload['items'] ?? [];
$companySlugHint = strtolower(trim((string) ($_GET['company_slug'] ?? '')));
$advertiseLayout = (int) ($_GET['layout'] ?? 1);
if ($advertiseLayout !== 2) {
    $advertiseLayout = 1;
}

$companyName = trim((string) ($brand['name'] ?? 'Our company'));
$logoUrl = trim((string) ($brand['logoUrl'] ?? ''));
$companyPhone = trim((string) ($brand['phone'] ?? ''));
$companyWebsite = trim((string) ($brand['website'] ?? ''));
$companyWebsiteHref = $companyWebsite;
if ($companyWebsiteHref !== '' && !preg_match('#^https?://#i', $companyWebsiteHref)) {
    $companyWebsiteHref = 'https://' . ltrim($companyWebsiteHref, '/');
}
$companyWebsiteLabel = $companyWebsite !== ''
    ? rtrim((string) preg_replace('#^https?://#i', '', $companyWebsite), '/')
    : $companyName;
$companyWishScope = strtolower(trim((string) ($_GET['company_slug'] ?? '')));
$docNumber = trim((string) ($doc['doc_number'] ?? ''));
$customerName = trim((string) ($doc['customer_name'] ?? 'Customer'));
if ($customerName === '') {
    $customerName = 'Customer';
}
$docLabel = ($docType === 'invoice') ? 'Invoice' : 'Quotation';
$waPhoneDigits = preg_replace('/\D+/', '', $companyPhone) ?? '';
if (strlen($waPhoneDigits) === 10 && str_starts_with($waPhoneDigits, '0')) {
    $waPhoneDigits = '255' . substr($waPhoneDigits, 1);
}
$canWhatsApp = $waPhoneDigits !== '';
$deliveryNoteUrl = sales_document_advertise_delivery_note_url($docType, $docId, $token, $pdoDb, false);

$formNonce = sales_document_advertise_form_nonce($docType, $docId);

$flashKey = 'sad_inquiry_flash_' . $docType . '_' . $docId;
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
if ($companyWishScope === '' && !empty($_SESSION['company_slug'])) {
    $companyWishScope = strtolower(trim((string) $_SESSION['company_slug']));
}
if ($companyWishScope === '') {
    $companyWishScope = strtolower((string) (preg_replace('/[^a-z0-9]+/i', '-', $companyName) ?? 'company'));
    $companyWishScope = trim($companyWishScope, '-');
}
if ($companyWishScope === '') {
    $companyWishScope = 'company';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $postedNonce = trim((string) ($_POST['fb_nonce'] ?? ''));
    $abuseBlocked = sales_document_advertise_honeypot_tripped($_POST)
        || !sales_document_advertise_form_nonce_valid($docType, $docId, $postedNonce);

    $flash = [
        'ok' => false,
        'error' => '',
        'whatsapp_url' => '',
        'product' => null,
    ];

    if ($abuseBlocked) {
        $flash['error'] = 'Could not save your inquiry. Please refresh and try again.';
    } else {
        $result = sales_document_advertise_save_inquiry(
            $pdoDb,
            $docType,
            $docId,
            $token,
            (int) ($_POST['product_id'] ?? 0),
            (string) ($_POST['product_name'] ?? ''),
            (string) ($_POST['product_code'] ?? ''),
            (int) ($_POST['qty'] ?? 1),
            (string) ($_POST['inquiry_message'] ?? ''),
            $companyPhone
        );
        if (!empty($result['ok'])) {
            $flash['ok'] = true;
            $flash['whatsapp_url'] = (string) ($result['whatsapp_url'] ?? '');
            $flash['product'] = [
                'id' => (int) ($_POST['product_id'] ?? 0),
                'name' => trim((string) ($_POST['product_name'] ?? '')),
                'code' => trim((string) ($_POST['product_code'] ?? '')),
                'image' => '',
                'qty' => max(1, (int) ($_POST['qty'] ?? 1)),
            ];
        } else {
            $flash['error'] = (string) ($result['error'] ?? 'Could not save your inquiry.');
            $flash['product'] = [
                'id' => (int) ($_POST['product_id'] ?? 0),
                'name' => trim((string) ($_POST['product_name'] ?? '')),
                'code' => trim((string) ($_POST['product_code'] ?? '')),
                'image' => '',
                'qty' => max(1, (int) ($_POST['qty'] ?? 1)),
            ];
        }
    }

    $_SESSION[$flashKey] = $flash;

    $redirectQuery = [
        'doc' => $docType,
        'id' => $docId,
        't' => $token,
        'module' => 'sales',
    ];
    if (!empty($_GET['company_slug'])) {
        $redirectQuery['company_slug'] = (string) $_GET['company_slug'];
    }
    if ((int) ($_GET['layout'] ?? 0) === 2) {
        $redirectQuery['layout'] = 2;
    }
    $redirectUrl = strtok((string) ($_SERVER['REQUEST_URI'] ?? ''), '?');
    if ($redirectUrl === '' || $redirectUrl === false) {
        $redirectUrl = 'document_advertise.php';
    }
    header('Location: ' . $redirectUrl . '?' . http_build_query($redirectQuery), true, 303);
    exit;
}

if (!empty($_SESSION[$flashKey]) && is_array($_SESSION[$flashKey])) {
    $flash = $_SESSION[$flashKey];
    unset($_SESSION[$flashKey]);
    $inquiryOk = !empty($flash['ok']);
    $inquiryError = trim((string) ($flash['error'] ?? ''));
    $inquiryWhatsapp = (string) ($flash['whatsapp_url'] ?? '');
    if (is_array($flash['product'] ?? null)) {
        $inquiryProduct = $flash['product'];
    }
}

/**
 * Prefer PPE / electrical-safety products for Ultimate spatial advertise.
 *
 * @param list<array<string,mixed>> $slides
 * @return list<array<string,mixed>>
 */
function sales_ad_filter_ppe_products(array $slides): array
{
    $needles = [
        'ppe', 'glove', 'gloves', 'helmet', 'mat', 'insulat', 'rubber',
        'detector', 'arc flash', 'safety', 'visor', 'goggle', 'boot',
        'harness', 'earmuff', 'respirator', 'coverall', 'apron', 'shield',
        'kv ', 'kv-', '11kv', '33kv', '63kv', 'electrical',
    ];
    $matched = [];
    foreach ($slides as $row) {
        $hay = strtolower(trim(
            (string) ($row['name'] ?? '') . ' ' .
            (string) ($row['category_name'] ?? '') . ' ' .
            (string) ($row['description'] ?? '') . ' ' .
            (string) ($row['product_code'] ?? '')
        ));
        foreach ($needles as $n) {
            if ($n !== '' && str_contains($hay, $n)) {
                $matched[] = $row;
                break;
            }
        }
    }
    return $matched !== [] ? $matched : $slides;
}

/**
 * @param list<array<string,mixed>> $similar
 * @param list<array<string,mixed>> $items
 * @return list<array<string,mixed>>
 */
function sales_ad_slider_products(array $similar, array $items, int $max = 8): array
{
    $max = max(1, min(24, $max));
    $slides = [];
    $seen = [];
    $push = static function (array $row) use (&$slides, &$seen, $max): void {
        if (count($slides) >= $max) {
            return;
        }
        $id = (int) ($row['id'] ?? 0);
        $name = trim((string) ($row['name'] ?? ''));
        $imageUrl = trim((string) ($row['image_url'] ?? ''));
        // Public advertise cards must show a real product photo.
        if ($name === '' || $imageUrl === '') {
            return;
        }
        $key = $id > 0 ? 'id:' . $id : 'name:' . mb_strtolower($name);
        if (isset($seen[$key])) {
            return;
        }
        $seen[$key] = true;
        if (function_exists('sales_document_advertise_clean_label')) {
            $name = sales_document_advertise_clean_label($name);
        }
        $slides[] = [
            'id' => $id,
            'name' => $name,
            'category_name' => (string) ($row['category_name'] ?? ''),
            'brand' => (string) ($row['brand'] ?? ''),
            'description' => trim((string) ($row['description'] ?? '')),
            'image_url' => $imageUrl,
            'product_code' => (string) ($row['product_code'] ?? ''),
        ];
    };

    foreach ($similar as $row) {
        $push($row);
    }

    foreach ($items as $item) {
        $pid = (int) ($item['product_id'] ?? 0);
        $name = trim((string) ($item['product_name'] ?? $item['name'] ?? ''));
        if ($name === '') {
            $name = trim((string) ($item['description'] ?? ''));
        }
        if (function_exists('sales_document_advertise_clean_label')) {
            $name = sales_document_advertise_clean_label($name);
        }
        $img = '';
        if ($pid > 0 && function_exists('sales_document_advertise_product_image_url')) {
            $img = sales_document_advertise_product_image_url(
                $pid,
                (string) ($item['main_image'] ?? ''),
                (string) ($item['image'] ?? ''),
                'large'
            );
        } elseif ($pid > 0 && function_exists('stock_product_list_image_url')) {
            $file = function_exists('sales_document_advertise_pick_image_file')
                ? sales_document_advertise_pick_image_file(
                    (string) ($item['main_image'] ?? ''),
                    (string) ($item['image'] ?? '')
                )
                : trim((string) ($item['main_image'] ?? $item['image'] ?? ''));
            if ($file !== '') {
                $img = (string) stock_product_list_image_url($pid, $file, 'large');
            }
        } elseif ($pid > 0 && function_exists('sales_product_image_url')) {
            $file = function_exists('sales_document_advertise_pick_image_file')
                ? sales_document_advertise_pick_image_file((string) ($item['main_image'] ?? ''), null)
                : trim((string) ($item['main_image'] ?? ''));
            if ($file !== '') {
                $img = (string) sales_product_image_url($pid, $file, 'large');
            }
        }
        $push([
            'id' => $pid,
            'name' => $name,
            'category_name' => (string) ($item['category_name'] ?? ''),
            'brand' => (string) ($item['brand'] ?? ''),
            'description' => trim((string) ($item['product_description'] ?? $item['description'] ?? '')),
            'image_url' => $img,
            'product_code' => (string) ($item['product_code'] ?? $item['code'] ?? ''),
        ]);
    }

    return $slides;
}

$h = static function ($value): string {
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
};

$productSlideMax = $advertiseLayout === 2 ? 12 : 8;
$products = sales_ad_slider_products(
    is_array($similar) ? $similar : [],
    is_array($docItems) ? $docItems : [],
    $productSlideMax
);
if ($advertiseLayout === 2 || $companySlugHint === 'ultimate') {
    $products = sales_ad_filter_ppe_products($products);
}
// Drop placeholder / missing photos and top up from catalogue products that have images.
$seedExcludeIds = [];
foreach (array_merge(is_array($similar) ? $similar : [], is_array($docItems) ? $docItems : [], $products) as $seedRow) {
    if (!is_array($seedRow)) {
        continue;
    }
    $sid = (int) ($seedRow['id'] ?? $seedRow['product_id'] ?? 0);
    if ($sid > 0) {
        $seedExcludeIds[] = $sid;
    }
}
if (function_exists('sales_document_advertise_ensure_imaged_products')) {
    $products = sales_document_advertise_ensure_imaged_products(
        $pdoDb,
        is_array($products) ? $products : [],
        $productSlideMax,
        $seedExcludeIds
    );
}
if (is_array($inquiryProduct) && ($inquiryProduct['image'] ?? '') === '' && !empty($inquiryProduct['id'])) {
    foreach ($products as $sp) {
        if ((int) ($sp['id'] ?? 0) === (int) $inquiryProduct['id']) {
            $inquiryProduct['image'] = (string) ($sp['image_url'] ?? '');
            break;
        }
    }
}

if ($advertiseLayout === 2) {
    $layout2Path = __DIR__ . '/layouts/product-advertise/layout-2.php';
    if (is_file($layout2Path)) {
        $layout2Products = $products;
        $layout2Brand = [
            'name' => $companyName,
            'logoUrl' => $logoUrl,
            'phone' => $companyPhone,
        ];
        $layout2Meta = [
            'doc_label' => $docLabel,
            'doc_number' => $docNumber,
        ];
        header('Content-Type: text/html; charset=utf-8');
        require $layout2Path;
        exit;
    }
}

$pageTitle = $docNumber !== '' ? ($docLabel . ' ' . $docNumber) : $docLabel;
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="robots" content="noindex,nofollow">
    <title><?= $h($companyName) ?> � Products</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Open+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <style>
        :root {
            --msm-red: #e31e24;
            --msm-yellow: #F5B942;
            --msm-ink: #222;
            --msm-line: #e9e9e9;
            --msm-muted: #8a8a8a;
            --ok: #1b7a4b;
            --ok-bg: #eef9f2;
            --err: #b42318;
            --err-bg: #fef3f2;
        }
        * { box-sizing: border-box; }
        html, body { margin: 0; padding: 0; }
        body {
            font-family: "Open Sans", system-ui, -apple-system, "Segoe UI", sans-serif;
            color: var(--msm-ink);
            background: #fff;
            line-height: 1.45;
            min-height: 100vh;
        }
        a { color: inherit; }
        .topbar {
            background: #fafafa;
            border-bottom: 1px solid #ececec;
            color: #4b5563;
            font-size: 12.5px;
        }
        .topbar-inner {
            max-width: 1180px;
            margin: 0 auto;
            padding: 0.45rem 1rem;
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 0.75rem;
        }
        .topbar a { color: #4b5563; text-decoration: none; font-weight: 600; }
        .topbar a:hover { color: var(--msm-red); }
        .topbar-ref {
            color: #4b5563;
            font-weight: 600;
            text-align: right;
            white-space: nowrap;
        }
        .topbar-actions {
            display: inline-flex;
            align-items: center;
            justify-content: flex-end;
            gap: 0.55rem;
            flex: 0 0 auto;
        }
        .header-actions {
            display: inline-flex;
            flex-direction: column;
            align-items: flex-end;
            gap: 0.35rem;
            flex: 0 0 auto;
        }
        .header-actions .topbar-actions {
            gap: 0.45rem;
        }
        .dn-menu {
            position: relative;
            flex: 0 0 auto;
        }
        .dn-menu-panel {
            position: absolute;
            top: calc(100% + 0.35rem);
            right: 0;
            min-width: 210px;
            background: #fff;
            border: 1px solid #e5e7eb;
            border-radius: 12px;
            box-shadow: 0 14px 34px rgba(15, 23, 42, 0.14);
            padding: 0.35rem;
            z-index: 40;
            display: none;
        }
        .dn-menu.is-open .dn-menu-panel { display: block; }
        .notify-menu {
            position: relative;
            flex: 0 0 auto;
        }
        .notify-menu-panel {
            position: absolute;
            top: calc(100% + 0.35rem);
            right: 0;
            width: min(300px, calc(100vw - 1.5rem));
            background: #fff;
            border: 1px solid #e5e7eb;
            border-radius: 12px;
            box-shadow: 0 14px 34px rgba(15, 23, 42, 0.14);
            padding: 0.45rem;
            z-index: 45;
            display: none;
        }
        .notify-menu.is-open .notify-menu-panel { display: block; }
        .notify-menu-head {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 0.5rem;
            padding: 0.35rem 0.45rem 0.55rem;
            border-bottom: 1px solid #f0f0f0;
            margin-bottom: 0.35rem;
        }
        .notify-menu-head strong {
            font-size: 0.84rem;
            font-weight: 800;
            color: #111;
        }
        .notify-list {
            display: flex;
            flex-direction: column;
            gap: 0.25rem;
            max-height: 240px;
            overflow: auto;
        }
        .notify-item {
            appearance: none;
            border: 0;
            background: transparent;
            width: 100%;
            text-align: left;
            padding: 0.65rem 0.55rem;
            border-radius: 8px;
            cursor: pointer;
            font: inherit;
        }
        .notify-item:hover { background: #f5f5f5; }
        .notify-item strong {
            display: block;
            font-size: 0.82rem;
            font-weight: 750;
            color: #111;
            line-height: 1.3;
        }
        .notify-item span {
            display: block;
            margin-top: 0.18rem;
            font-size: 0.75rem;
            color: #666;
            line-height: 1.35;
        }
        .notify-empty {
            padding: 1rem 0.55rem;
            text-align: center;
            color: #888;
            font-size: 0.8rem;
            font-weight: 600;
        }
        .wish-trigger {
            position: relative;
            flex: 0 0 auto;
        }
        .wish-sidebar {
            position: fixed;
            inset: 0;
            z-index: 120;
            display: flex;
            justify-content: flex-end;
            pointer-events: none;
            visibility: hidden;
        }
        .wish-sidebar.is-open {
            pointer-events: auto;
            visibility: visible;
        }
        .wish-sidebar-backdrop {
            position: absolute;
            inset: 0;
            background: rgba(15, 23, 42, 0.38);
            opacity: 0;
            transition: opacity 0.22s ease;
        }
        .wish-sidebar.is-open .wish-sidebar-backdrop { opacity: 1; }
        .wish-sidebar-panel {
            position: relative;
            width: min(380px, 100%);
            height: 100%;
            background: #fff;
            box-shadow: -12px 0 40px rgba(15, 23, 42, 0.18);
            display: flex;
            flex-direction: column;
            transform: translateX(100%);
            transition: transform 0.24s ease;
            z-index: 1;
        }
        .wish-sidebar.is-open .wish-sidebar-panel { transform: translateX(0); }
        .wish-sidebar-head {
            display: flex;
            align-items: flex-start;
            justify-content: space-between;
            gap: 0.75rem;
            padding: 1rem 1rem 0.85rem;
            border-bottom: 1px solid #eee;
            flex: 0 0 auto;
        }
        .wish-sidebar-head-copy { min-width: 0; }
        .wish-sidebar-head h3 {
            margin: 0;
            font-size: 1.05rem;
            font-weight: 800;
            color: #111;
            letter-spacing: -0.01em;
        }
        .wish-sidebar-head p {
            margin: 0.2rem 0 0;
            font-size: 0.78rem;
            font-weight: 600;
            color: #888;
        }
        .wish-list {
            display: flex;
            flex-direction: column;
            gap: 0.35rem;
            padding: 0.75rem 0.75rem calc(1rem + env(safe-area-inset-bottom, 0px));
            overflow: auto;
            flex: 1 1 auto;
            min-height: 0;
        }
        .wish-item {
            display: flex;
            align-items: center;
            gap: 0.7rem;
            width: 100%;
            border: 1px solid #eee;
            background: #fff;
            text-align: left;
            padding: 0.65rem 0.55rem;
            border-radius: 10px;
            cursor: pointer;
            font: inherit;
            color: #111;
        }
        .wish-item:hover { background: #f7f7f7; border-color: #e5e5e5; }
        .wish-item-img {
            width: 3.1rem;
            height: 3.1rem;
            border-radius: 8px;
            overflow: hidden;
            background: #f7f7f7;
            flex: 0 0 auto;
            display: flex;
            align-items: center;
            justify-content: center;
        }
        .wish-item-img img {
            width: 100%;
            height: 100%;
            object-fit: contain;
            display: block;
        }
        .wish-item-copy {
            min-width: 0;
            flex: 1 1 auto;
        }
        .wish-item-copy strong {
            display: -webkit-box;
            -webkit-line-clamp: 2;
            -webkit-box-orient: vertical;
            overflow: hidden;
            font-size: 0.82rem;
            font-weight: 700;
            line-height: 1.3;
            color: #111;
            white-space: normal;
        }
        .wish-item-copy span {
            display: block;
            margin-top: 0.18rem;
            font-size: 0.72rem;
            color: #777;
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
        }
        .wish-item-remove {
            appearance: none;
            border: 0;
            background: transparent;
            color: #999;
            width: 1.75rem;
            height: 1.75rem;
            padding: 0;
            border-radius: 999px;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            cursor: pointer;
            flex: 0 0 auto;
        }
        .wish-item-remove:hover { color: var(--msm-red); background: #f0f0f0; }
        .wish-item-remove svg {
            width: 0.9rem;
            height: 0.9rem;
            display: block;
        }
        .topbar-wish-count {
            position: absolute;
            top: 0.08rem;
            right: 0.02rem;
            min-width: 0.95rem;
            height: 0.95rem;
            padding: 0 0.2rem;
            border-radius: 999px;
            background: var(--msm-red);
            color: #fff;
            font-size: 0.58rem;
            font-weight: 800;
            line-height: 0.95rem;
            text-align: center;
            box-shadow: 0 0 0 1.5px #fafafa;
            display: none;
        }
        .topbar-icon.has-wish .topbar-wish-count { display: block; }
        .dn-menu-item {
            display: flex;
            align-items: center;
            gap: 0.55rem;
            width: 100%;
            border: 0;
            background: transparent;
            color: #111;
            text-decoration: none;
            font: inherit;
            font-size: 0.84rem;
            font-weight: 650;
            text-align: left;
            padding: 0.65rem 0.7rem;
            border-radius: 8px;
            cursor: pointer;
            white-space: nowrap;
        }
        .dn-menu-item:hover { background: #f5f5f5; }
        .dn-menu-item svg {
            width: 0.95rem;
            height: 0.95rem;
            flex: 0 0 auto;
            color: #555;
        }
        .dn-dl-overlay {
            position: fixed;
            inset: 0;
            z-index: 130;
            display: none;
            align-items: center;
            justify-content: center;
            background: rgba(15, 23, 42, 0.42);
            backdrop-filter: blur(4px);
            padding: 1rem;
        }
        .dn-dl-overlay.is-on { display: flex; }
        .dn-dl-card {
            width: min(340px, 100%);
            background: #fff;
            border-radius: 16px;
            box-shadow: 0 18px 48px rgba(15, 23, 42, 0.22);
            padding: 1.2rem 1.1rem;
            text-align: center;
        }
        .dn-dl-spinner {
            width: 2.6rem;
            height: 2.6rem;
            margin: 0 auto 0.85rem;
            border-radius: 999px;
            border: 3px solid #e5e7eb;
            border-top-color: #163f8a;
            animation: dn-dl-spin 0.75s linear infinite;
        }
        .dn-dl-card.is-done .dn-dl-spinner {
            animation: none;
            border-color: #bbf7d0;
            border-top-color: #16a34a;
            position: relative;
        }
        .dn-dl-card.is-done .dn-dl-spinner::after {
            content: "";
            position: absolute;
            inset: 0.55rem;
            border-right: 2.4px solid #16a34a;
            border-bottom: 2.4px solid #16a34a;
            transform: rotate(45deg);
        }
        .dn-dl-card strong {
            display: block;
            font-size: 0.95rem;
            font-weight: 800;
            color: #111;
            margin-bottom: 0.25rem;
        }
        .dn-dl-card span {
            display: block;
            color: #666;
            font-size: 0.82rem;
            line-height: 1.4;
        }
        .dn-dl-stage {
            position: fixed;
            left: -10000px;
            top: 0;
            width: 210mm;
            background: #fff;
            z-index: -1;
            pointer-events: none;
        }
        @keyframes dn-dl-spin {
            to { transform: rotate(360deg); }
        }
        .topbar-icon {
            appearance: none;
            border: 0;
            background: transparent;
            color: #4b5563;
            width: 2.35rem;
            height: 2.35rem;
            padding: 0;
            border-radius: 999px;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            position: relative;
            cursor: pointer;
            text-decoration: none;
            flex: 0 0 auto;
        }
        .topbar-icon:hover { color: var(--msm-red); background: #f0f0f0; }
        .topbar-icon svg {
            width: 1.35rem;
            height: 1.35rem;
            display: block;
        }
        .topbar-notify-dot {
            position: absolute;
            top: 0.22rem;
            right: 0.22rem;
            width: 0.48rem;
            height: 0.48rem;
            border-radius: 999px;
            background: var(--msm-red);
            box-shadow: 0 0 0 1.5px #fafafa;
            display: none;
        }
        .topbar-icon.has-note .topbar-notify-dot { display: block; }
        .header {
            border-bottom: 1px solid var(--msm-line);
            background: #fff;
        }
        .header-inner {
            max-width: 1180px;
            margin: 0 auto;
            padding: 0.85rem 1rem;
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 1rem;
        }
        .brand {
            display: flex;
            align-items: center;
            gap: 0.75rem;
            min-width: 0;
            text-decoration: none;
            color: var(--msm-ink);
        }
        .brand img {
            height: 44px;
            width: auto;
            max-width: 160px;
            object-fit: contain;
            display: block;
        }
        .brand-fallback {
            font-size: 1.05rem;
            font-weight: 800;
            letter-spacing: -0.02em;
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
        }
        .doc-ref {
            color: var(--msm-muted);
            font-size: 12.5px;
            font-weight: 600;
            text-align: right;
        }
        .wrap {
            max-width: 1180px;
            margin: 0 auto;
            padding: 1.1rem 1rem 2.5rem;
        }
        .intro {
            margin: 0.35rem 0 1.35rem;
        }
        .intro h1 {
            margin: 0 0 0.35rem;
            font-size: clamp(1.35rem, 3vw, 1.75rem);
            font-weight: 700;
            color: var(--msm-ink);
        }
        .intro p {
            margin: 0;
            color: var(--msm-muted);
            font-size: 0.95rem;
            max-width: 38rem;
        }
        .section { margin-top: 8px; }
        .section-head {
            display: flex;
            align-items: flex-end;
            justify-content: space-between;
            gap: 12px;
            border-bottom: 1px solid var(--msm-line);
            margin-bottom: 0;
        }
        .section-head h2 {
            position: relative;
            font-size: 18px;
            font-weight: 600;
            color: var(--msm-ink);
            margin: 0;
            padding-bottom: 10px;
        }
        .section-head h2::after {
            content: "";
            position: absolute;
            left: 0;
            bottom: -1px;
            width: 56px;
            height: 2px;
            background: var(--msm-red);
        }
        .section-head span {
            color: var(--msm-muted);
            font-size: 13px;
            padding-bottom: 10px;
        }
        .grid {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            border-left: 1px solid var(--msm-line);
            background: #fff;
        }
        @media (min-width: 576px) { .grid { grid-template-columns: repeat(3, minmax(0, 1fr)); } }
        @media (min-width: 992px) { .grid { grid-template-columns: repeat(4, minmax(0, 1fr)); } }
        .card {
            position: relative;
            display: flex;
            flex-direction: column;
            padding: 14px 12px 14px;
            border-right: 1px solid var(--msm-line);
            border-bottom: 1px solid var(--msm-line);
            background: #fff;
            transition: box-shadow .2s;
            min-width: 0;
            cursor: pointer;
        }
        .card:hover { box-shadow: 0 6px 22px rgba(0, 0, 0, .09); z-index: 1; }
        .card:focus-visible {
            outline: 2px solid #163f8a;
            outline-offset: -2px;
        }
        .card-img {
            position: relative;
            display: block;
            aspect-ratio: 1 / 1;
            overflow: hidden;
            background: #fff;
        }
        .card-img img {
            width: 100%;
            height: 100%;
            object-fit: contain;
            transition: transform .3s;
        }
        .card:hover .card-img img { transform: scale(1.05); }
        .card-wish {
            appearance: none;
            border: 0;
            position: absolute;
            top: 0.25rem;
            right: 0.25rem;
            z-index: 2;
            width: 2.5rem;
            height: 2.5rem;
            padding: 0;
            background: transparent;
            color: #111;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            cursor: pointer;
            box-shadow: none;
        }
        .card-wish svg {
            width: 2rem;
            height: 2rem;
            display: block;
        }
        .card-wish:hover { color: #000; }
        .card-wish.is-on {
            color: var(--msm-red);
            background: transparent;
        }
        .card-wish.is-on svg path {
            fill: currentColor;
            stroke: currentColor;
        }
        .card-fallback {
            width: 100%;
            height: 100%;
            display: flex;
            align-items: center;
            justify-content: center;
            color: #b0b0b0;
            font-size: 12px;
            font-weight: 600;
            text-align: center;
            padding: 8px;
            background: #fafafa;
        }
        .card-rule {
            display: block;
            width: 30px;
            height: 1px;
            background: #cfcfcf;
            margin: 12px 0 10px;
        }
        .card-name {
            font-size: 13px;
            font-weight: 400;
            line-height: 1.45;
            height: 38px;
            overflow: hidden;
            display: -webkit-box;
            -webkit-line-clamp: 2;
            -webkit-box-orient: vertical;
            color: var(--msm-ink);
            margin: 0;
        }
        .card-quote {
            margin-top: 10px;
            appearance: none;
            border: 0;
            background: transparent;
            padding: 0;
            cursor: pointer;
            font: inherit;
            font-size: 12.5px;
            font-weight: 700;
            color: var(--msm-ink);
            text-align: left;
            display: inline-flex;
            align-items: center;
            gap: 0.35rem;
        }
        .card-quote svg {
            width: 0.95rem;
            height: 0.95rem;
            flex: 0 0 auto;
            color: #25d366;
        }
        .card-quote:hover { color: var(--msm-red); }
        .details-media {
            width: 100%;
            aspect-ratio: 16 / 10;
            max-height: 220px;
            display: flex;
            align-items: center;
            justify-content: center;
            background: #fafafa;
            border: 1px solid var(--msm-line);
            border-radius: 12px;
            overflow: hidden;
            margin-bottom: 0.85rem;
        }
        .details-media[hidden] { display: none !important; }
        .details-media img {
            width: 100%;
            height: 100%;
            object-fit: contain;
            display: block;
            background: #fff;
        }
        .details-name {
            margin: 0 0 0.35rem;
            font-size: 1.02rem;
            font-weight: 800;
            color: #111;
            line-height: 1.35;
        }
        .details-meta {
            display: flex;
            flex-wrap: wrap;
            gap: 0.4rem;
            margin: 0 0 0.85rem;
        }
        .details-chip {
            display: inline-flex;
            align-items: center;
            padding: 0.22rem 0.55rem;
            border-radius: 999px;
            background: #f3f4f6;
            color: #444;
            font-size: 0.72rem;
            font-weight: 700;
        }
        .sheet-panel--sharp {
            border-radius: 0 !important;
            box-shadow: 0 10px 28px rgba(15, 23, 42, 0.18);
        }
        .details-spec {
            margin: 0 0 0.75rem;
            color: #555;
            font-size: 0.86rem;
            font-weight: 650;
        }
        .details-spec:empty { display: none; }
        .details-desc {
            margin: 0;
            color: #555;
            font-size: 0.86rem;
            line-height: 1.5;
            white-space: pre-wrap;
        }
        .details-desc.is-empty {
            color: #999;
            font-style: italic;
        }
        .empty {
            border: 1px solid var(--msm-line);
            border-top: 0;
            padding: 2.5rem 1rem;
            text-align: center;
            color: var(--msm-muted);
            background: #fff;
        }
        .footer {
            margin-top: 1.75rem;
            padding-top: 1rem;
            border-top: 1px solid var(--msm-line);
            text-align: center;
            color: var(--msm-muted);
            font-size: 13px;
        }
        .footer a {
            color: var(--msm-ink);
            font-weight: 700;
            text-decoration: none;
        }
        .footer a:hover { color: var(--msm-red); }
        .powered {
            margin-top: 0.45rem;
            font-size: 12px;
            color: #a0a0a0;
        }
        .sheet {
            --rq-blue: #163f8a;
            --rq-blue-soft: #eef3fc;
            --rq-blue-line: #d7e2f5;
            --rq-ink: #111111;
            --rq-muted: #444444;
            --rq-wa: #22c55e;
            position: fixed;
            inset: 0;
            z-index: 80;
            display: none;
            align-items: flex-end;
            justify-content: center;
            background: rgba(15, 23, 42, 0.48);
            padding: 0;
        }
        .sheet.is-open { display: flex; }
        .sheet-panel {
            width: min(440px, 100%);
            max-height: min(94vh, 760px);
            display: flex;
            flex-direction: column;
            background: #fff;
            border-radius: 22px 22px 0 0;
            box-shadow: 0 -12px 48px rgba(15, 23, 42, 0.22);
            overflow: hidden;
        }
        .sheet-head {
            display: flex;
            align-items: flex-start;
            justify-content: space-between;
            gap: 0.85rem;
            padding: 1.15rem 1.15rem 0.35rem;
            flex: 0 0 auto;
        }
        .sheet-head-main {
            display: flex;
            align-items: flex-start;
            gap: 0.75rem;
            min-width: 0;
        }
        .sheet-head-icon {
            width: 2.55rem;
            height: 2.55rem;
            border-radius: 14px;
            background: var(--rq-blue);
            color: #fff;
            display: flex;
            align-items: center;
            justify-content: center;
            flex: 0 0 auto;
            box-shadow: 0 8px 18px rgba(22, 63, 138, 0.28);
        }
        .sheet-head-icon svg { width: 1.15rem; height: 1.15rem; display: block; }
        .sheet-head-copy { min-width: 0; padding-top: 0.05rem; }
        .sheet-head h3 {
            margin: 0;
            font-size: 1.12rem;
            font-weight: 800;
            letter-spacing: -0.02em;
            color: var(--rq-ink);
        }
        .sheet-head p {
            margin: 0.2rem 0 0;
            color: var(--rq-muted);
            font-size: 0.84rem;
            line-height: 1.35;
        }
        .close-x {
            appearance: none;
            border: 0;
            background: #f1f3f7;
            width: 2rem;
            height: 2rem;
            border-radius: 999px;
            font-size: 1.2rem;
            font-weight: 700;
            line-height: 1;
            cursor: pointer;
            color: #64748b;
            display: flex;
            align-items: center;
            justify-content: center;
            flex: 0 0 auto;
            margin-top: 0.15rem;
        }
        .close-x:hover { background: #e6eaf1; color: #0f172a; }
        .sheet-body {
            flex: 1 1 auto;
            overflow: auto;
            padding: 0.85rem 1.15rem 0.25rem;
            -webkit-overflow-scrolling: touch;
        }
        .flash {
            border-radius: 12px;
            padding: 0.7rem 0.85rem;
            margin: 0 0 0.85rem;
            font-size: 0.88rem;
            font-weight: 600;
        }
        .flash-err { background: var(--err-bg); color: var(--err); }
        .toast {
            position: fixed;
            top: 1rem;
            right: 1rem;
            left: auto;
            transform: translateX(112%);
            z-index: 120;
            width: min(360px, calc(100% - 2rem));
            display: flex;
            align-items: flex-start;
            gap: 0.75rem;
            padding: 0.9rem 0.95rem;
            border-radius: 16px;
            background:
                linear-gradient(180deg, #ffffff 0%, #f7fbf8 100%);
            color: #14532d;
            border: 1px solid #cceed8;
            box-shadow:
                0 18px 40px rgba(15, 23, 42, 0.14),
                0 2px 0 rgba(255, 255, 255, 0.8) inset;
            opacity: 0;
            pointer-events: none;
            transition: transform 0.3s ease, opacity 0.3s ease;
            overflow: hidden;
        }
        .toast::before {
            content: "";
            position: absolute;
            left: 0;
            top: 0;
            bottom: 0;
            width: 4px;
            background: linear-gradient(180deg, #22c55e, #16a34a);
        }
        .toast.is-on {
            transform: translateX(0);
            opacity: 1;
            pointer-events: auto;
        }
        .toast-icon {
            width: 2.15rem;
            height: 2.15rem;
            border-radius: 999px;
            background: linear-gradient(145deg, #22c55e, #16a34a);
            color: #fff;
            display: flex;
            align-items: center;
            justify-content: center;
            flex: 0 0 auto;
            box-shadow: 0 8px 16px rgba(34, 197, 94, 0.28);
        }
        .toast-icon svg {
            width: 0.95rem;
            height: 0.95rem;
            display: block;
        }
        .toast-copy {
            min-width: 0;
            flex: 1 1 auto;
            padding-top: 0.05rem;
        }
        .toast-copy em {
            display: inline-block;
            margin: 0 0 0.28rem;
            padding: 0.12rem 0.45rem;
            border-radius: 999px;
            background: #ecfdf3;
            color: #15803d;
            font-style: normal;
            font-size: 0.68rem;
            font-weight: 800;
            letter-spacing: 0.04em;
            text-transform: uppercase;
        }
        .toast-copy strong {
            display: block;
            font-size: 0.9rem;
            font-weight: 800;
            line-height: 1.3;
            color: #14532d;
        }
        .toast-copy span {
            display: block;
            margin-top: 0.18rem;
            font-size: 0.8rem;
            line-height: 1.4;
            color: #4b7a5b;
            font-weight: 500;
        }
        .toast-close {
            appearance: none;
            border: 0;
            background: #eef7f1;
            color: #3f6b4d;
            width: 1.55rem;
            height: 1.55rem;
            border-radius: 999px;
            font-size: 1rem;
            line-height: 1;
            cursor: pointer;
            display: flex;
            align-items: center;
            justify-content: center;
            flex: 0 0 auto;
            margin-top: 0.1rem;
        }
        .toast-close:hover { background: #e2f2e7; color: #14532d; }
        .picked {
            display: flex;
            flex-direction: row;
            align-items: center;
            gap: 0.9rem;
            padding: 0;
            border: 0;
            border-radius: 0;
            background: transparent;
            margin-bottom: 1.05rem;
        }
        .picked-media {
            width: 108px;
            height: 78px;
            flex: 0 0 108px;
            display: flex;
            align-items: center;
            justify-content: center;
            background: #fff;
            border: 1px solid #dbe5f6;
            border-radius: 12px;
            overflow: hidden;
        }
        .picked-media[hidden] { display: none !important; }
        .picked img {
            width: 100%;
            height: 100%;
            object-fit: contain;
            object-position: center;
            display: block;
            background: #fff;
        }
        .picked-copy {
            flex: 1 1 auto;
            min-width: 0;
            display: flex;
            flex-direction: column;
            align-items: flex-start;
            gap: 0.28rem;
        }
        .picked strong {
            display: block;
            font-size: 0.9rem;
            font-weight: 800;
            line-height: 1.3;
            color: var(--rq-ink);
            text-transform: uppercase;
            letter-spacing: 0.01em;
        }
        .picked-spec {
            display: none;
            color: var(--rq-muted);
            font-size: 0.8rem;
            font-weight: 600;
            line-height: 1.3;
        }
        .picked-spec.is-on { display: block; }
        .picked-badge {
            display: inline-flex;
            align-items: center;
            gap: 0.28rem;
            margin-top: 0.15rem;
            padding: 0.22rem 0.55rem;
            border-radius: 999px;
            background: #16a34a;
            color: #fff;
            font-size: 0.68rem;
            font-weight: 700;
            line-height: 1;
        }
        .picked-badge svg { width: 0.72rem; height: 0.72rem; display: block; }
        .field { margin-bottom: 0.95rem; }
        .field label {
            display: block;
            margin-bottom: 0.45rem;
            font-size: 0.84rem;
            font-weight: 800;
            color: var(--rq-ink);
        }
        .field-textarea {
            position: relative;
        }
        .field-textarea svg {
            position: absolute;
            left: 0.85rem;
            top: 0.85rem;
            width: 0.95rem;
            height: 0.95rem;
            color: #94a3b8;
            pointer-events: none;
        }
        .field textarea {
            width: 100%;
            border: 1.5px solid #dbe3f0;
            border-radius: 14px;
            padding: 0.85rem 0.9rem 0.85rem 2.2rem;
            font: inherit;
            background: #fff;
            color: #0f172a;
            resize: vertical;
            min-height: 88px;
            max-height: 150px;
        }
        .field textarea::placeholder { color: #94a3b8; }
        .field textarea:focus {
            outline: none;
            border-color: #93b4ef;
            box-shadow: 0 0 0 3px rgba(22, 63, 138, 0.1);
        }
        .qty {
            display: inline-grid;
            grid-template-columns: 30px 42px 30px;
            gap: 0;
            align-items: center;
            border: 1px solid #c9daf8;
            border-radius: 999px;
            overflow: hidden;
            background: #fff;
            width: fit-content;
        }
        .qty button {
            appearance: none;
            border: 0;
            background: transparent;
            height: 30px;
            font-size: 0.95rem;
            cursor: pointer;
            color: var(--rq-ink);
            font-weight: 700;
        }
        .qty button:hover { background: #f5f8ff; }
        .qty input {
            width: 100%;
            height: 30px;
            border: 0;
            border-left: 1px solid #d7e2f5;
            border-right: 1px solid #d7e2f5;
            text-align: center;
            font: inherit;
            font-size: 0.82rem;
            font-weight: 800;
            color: var(--rq-ink);
            background: #fff;
            padding: 0;
            -moz-appearance: textfield;
        }
        .qty input::-webkit-outer-spin-button,
        .qty input::-webkit-inner-spin-button {
            -webkit-appearance: none;
            margin: 0;
        }
        .qty input:focus { outline: none; }
        .sheet-actions {
            flex: 0 0 auto;
            display: flex;
            flex-direction: column;
            gap: 0.45rem;
            padding: 0.7rem 1.15rem 0.25rem;
            background: #fff;
        }
        .wa {
            display: none;
            align-items: center;
            justify-content: space-between;
            gap: 0.5rem;
            text-decoration: none;
            border: 0;
            border-radius: 10px;
            background: var(--rq-wa);
            color: #fff;
            padding: 0.62rem 0.8rem;
            font: inherit;
            font-weight: 700;
            font-size: 0.82rem;
            box-shadow: 0 6px 14px rgba(34, 197, 94, 0.22);
        }
        .wa.is-on { display: flex; }
        .wa:hover { filter: brightness(0.97); }
        .wa-left {
            display: inline-flex;
            align-items: center;
            gap: 0.4rem;
            min-width: 0;
        }
        .wa svg { width: 0.95rem; height: 0.95rem; display: block; flex: 0 0 auto; }
        .wa-chevron {
            width: 0.85rem;
            height: 0.85rem;
            opacity: 0.9;
            flex: 0 0 auto;
        }
        .sheet-or {
            display: flex;
            align-items: center;
            gap: 0.65rem;
            margin: 0;
            color: #94a3b8;
            font-size: 0.7rem;
            font-weight: 600;
        }
        .sheet-or::before,
        .sheet-or::after {
            content: "";
            flex: 1 1 auto;
            height: 1px;
            background: #e5e7eb;
        }
        .btn-secondary {
            appearance: none;
            border: 1.5px solid #cfcfcf;
            border-radius: 10px;
            width: 100%;
            padding: 0.58rem 0.8rem;
            background: #fff;
            color: var(--rq-ink);
            font: inherit;
            font-weight: 700;
            font-size: 0.82rem;
            cursor: pointer;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 0.4rem;
        }
        .btn-secondary svg {
            width: 0.85rem;
            height: 0.85rem;
            display: block;
            flex: 0 0 auto;
            color: var(--rq-ink);
        }
        .btn-secondary:hover { background: #f7f7f7; }
        .sheet-note {
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 0.4rem;
            margin: 0;
            padding: 0.15rem 1.15rem calc(1rem + env(safe-area-inset-bottom, 0px));
            color: var(--rq-muted);
            font-size: 0.78rem;
            font-weight: 600;
            text-align: center;
        }
        .sheet-note svg {
            width: 0.9rem;
            height: 0.9rem;
            color: var(--rq-ink);
            flex: 0 0 auto;
        }
        .hp {
            position: absolute !important;
            left: -10000px !important;
            width: 1px !important;
            height: 1px !important;
            overflow: hidden !important;
            opacity: 0 !important;
        }
        @media (min-width: 768px) {
            .sheet {
                align-items: center;
                padding: 1.25rem;
            }
            .sheet-panel {
                border-radius: 22px;
                box-shadow: 0 24px 60px rgba(15, 23, 42, 0.28);
            }
        }
    </style>
</head>
<body>
    <div class="topbar">
        <div class="topbar-inner">
            <span>Browse products &amp; request a quote</span>
            <div class="topbar-ref"><?= $h($pageTitle) ?></div>
        </div>
    </div>

    <header class="header">
        <div class="header-inner">
            <div class="brand">
                <?php if ($logoUrl !== ''): ?>
                    <img src="<?= $h($logoUrl) ?>" alt="<?= $h($companyName) ?>">
                <?php else: ?>
                    <span class="brand-fallback"><?= $h($companyName) ?></span>
                <?php endif; ?>
            </div>
            <div class="header-actions">
                <div class="topbar-actions">
                    <?php if ($deliveryNoteUrl !== ''): ?>
                        <div class="dn-menu" id="dn-menu">
                            <button type="button" class="topbar-icon" id="topbar-delivery-note" aria-label="Delivery note" title="Delivery note" aria-haspopup="menu" aria-expanded="false">
                                <svg viewBox="0 0 24 24" fill="none" aria-hidden="true">
                                    <path d="M8 3.75h5.2L18 8.4v11.85a1.5 1.5 0 0 1-1.5 1.5h-8.5A1.5 1.5 0 0 1 6.5 20.25V5.25A1.5 1.5 0 0 1 8 3.75z" stroke="currentColor" stroke-width="1.7" stroke-linejoin="round"/>
                                    <path d="M13.1 3.9V8.3H17.4" stroke="currentColor" stroke-width="1.7" stroke-linejoin="round"/>
                                    <path d="M9.2 12.1h5.8M9.2 15.2h5.8M9.2 18.2h3.4" stroke="currentColor" stroke-width="1.7" stroke-linecap="round"/>
                                </svg>
                            </button>
                            <div class="dn-menu-panel" role="menu" aria-label="Delivery note actions">
                                <a class="dn-menu-item" role="menuitem" href="<?= $h($deliveryNoteUrl) ?>" target="_blank" rel="noopener">
                                    <svg viewBox="0 0 24 24" fill="none" aria-hidden="true"><path d="M3.5 12s2.8-5.5 8.5-5.5S20.5 12 20.5 12 17.7 17.5 12 17.5 3.5 12 3.5 12z" stroke="currentColor" stroke-width="1.8"/><circle cx="12" cy="12" r="2.4" stroke="currentColor" stroke-width="1.8"/></svg>
                                    View delivery note
                                </a>
                                <a class="dn-menu-item" id="dn-download-link" role="menuitem" href="<?= $h($deliveryNoteUrl . (strpos($deliveryNoteUrl, '?') !== false ? '&' : '?') . 'format=json') ?>">
                                    <svg viewBox="0 0 24 24" fill="none" aria-hidden="true"><path d="M12 4v10m0 0l-3.5-3.5M12 14l3.5-3.5M5 18.5h14" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/></svg>
                                    Download delivery note
                                </a>
                            </div>
                        </div>
                        <div class="dn-dl-overlay" id="dn-dl-overlay" hidden aria-live="polite">
                            <div class="dn-dl-card" id="dn-dl-card">
                                <div class="dn-dl-spinner" aria-hidden="true"></div>
                                <strong id="dn-dl-title">Starting download</strong>
                                <span id="dn-dl-text">Preparing your delivery note PDF...</span>
                            </div>
                        </div>
                        <div class="dn-dl-stage" id="dn-dl-stage" aria-hidden="true"></div>
                    <?php endif; ?>
                    <div class="wish-trigger">
                        <button type="button" class="topbar-icon" id="topbar-wish" aria-label="Wishlist" title="Wishlist" aria-haspopup="dialog" aria-expanded="false" aria-controls="wish-sidebar">
                            <svg viewBox="0 0 24 24" fill="none" aria-hidden="true">
                                <path d="M12 20.2s-6.8-4.2-9.1-8.1C1.2 9.2 2.2 5.8 5.4 5.1c1.9-.4 3.7.4 4.8 1.8 1.1-1.4 2.9-2.2 4.8-1.8 3.2.7 4.2 4.1 2.5 7C18.8 16 12 20.2 12 20.2z" stroke="currentColor" stroke-width="1.4" stroke-linejoin="round"/>
                            </svg>
                            <span class="topbar-wish-count" id="topbar-wish-count" aria-hidden="true">0</span>
                        </button>
                    </div>
                    <div class="notify-menu" id="notify-menu">
                        <button type="button" class="topbar-icon<?= $inquiryOk ? ' has-note' : '' ?>" id="topbar-notify" aria-label="Notifications" title="Notifications" aria-haspopup="menu" aria-expanded="false">
                            <svg viewBox="0 0 24 24" fill="none" aria-hidden="true">
                                <path d="M12 3.5a5 5 0 0 0-5 5v2.2c0 .7-.2 1.4-.6 2L5.2 14.5c-.4.5-.1 1.3.6 1.3h12.4c.7 0 1-.8.6-1.3L17.6 12.7c-.4-.6-.6-1.3-.6-2V8.5a5 5 0 0 0-5-5z" stroke="currentColor" stroke-width="1.7" stroke-linejoin="round"/>
                                <path d="M10 18.2a2.1 2.1 0 0 0 4 0" stroke="currentColor" stroke-width="1.7" stroke-linecap="round"/>
                            </svg>
                            <span class="topbar-notify-dot" aria-hidden="true"></span>
                        </button>
                        <div class="notify-menu-panel" role="menu" aria-label="Notifications">
                            <div class="notify-menu-head">
                                <strong>Notifications</strong>
                            </div>
                            <div class="notify-list" id="notify-list">
                                <div class="notify-empty" id="notify-empty">No notifications yet.</div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </header>

    <main class="wrap">
        <section class="section" aria-labelledby="products-heading">
            <div class="section-head">
                <h2 id="products-heading">Suggested products</h2>
                <span><?= count($products) ?> item<?= count($products) === 1 ? '' : 's' ?></span>
            </div>

            <?php if ($products === []): ?>
                <div class="empty">No products are available for this document yet.</div>
            <?php else: ?>
                <div class="grid">
                    <?php foreach ($products as $product):
                        $img = (string) ($product['image_url'] ?? '');
                        $name = (string) ($product['name'] ?? '');
                        $code = (string) ($product['product_code'] ?? '');
                        $brand = trim((string) ($product['brand'] ?? ''));
                        $category = trim((string) ($product['category_name'] ?? ''));
                        $description = trim((string) ($product['description'] ?? ''));
                        if (function_exists('sales_document_advertise_clean_label') && $description !== '') {
                            $description = sales_document_advertise_clean_label($description);
                        }
                        ?>
                        <article
                            class="card js-product"
                            tabindex="0"
                            role="button"
                            data-product-id="<?= (int) ($product['id'] ?? 0) ?>"
                            data-product-name="<?= $h($name) ?>"
                            data-product-code="<?= $h($code) ?>"
                            data-product-image="<?= $h($img) ?>"
                            data-product-brand="<?= $h($brand) ?>"
                            data-product-category="<?= $h($category) ?>"
                            data-product-description="<?= $h($description) ?>"
                        >
                            <div class="card-img">
                                <button type="button" class="card-wish js-wish" aria-label="Add to wishlist" title="Wishlist" aria-pressed="false">
                                    <svg viewBox="0 0 24 24" fill="none" aria-hidden="true"><path d="M12 20.2s-6.8-4.2-9.1-8.1C1.2 9.2 2.2 5.8 5.4 5.1c1.9-.4 3.7.4 4.8 1.8 1.1-1.4 2.9-2.2 4.8-1.8 3.2.7 4.2 4.1 2.5 7C18.8 16 12 20.2 12 20.2z" stroke="currentColor" stroke-width="1.2" stroke-linejoin="round"/></svg>
                                </button>
                                <?php if ($img !== ''): ?>
                                    <img src="<?= $h($img) ?>" alt="<?= $h($name) ?>">
                                <?php else: ?>
                                    <div class="card-fallback"><?= $h(mb_substr($name, 0, 28)) ?></div>
                                <?php endif; ?>
                            </div>
                            <span class="card-rule" aria-hidden="true"></span>
                            <h3 class="card-name"><?= $h($name) ?></h3>
                            <button type="button" class="card-quote js-request">
                                <svg viewBox="0 0 24 24" aria-hidden="true"><path fill="currentColor" d="M12.04 2c-5.46 0-9.91 4.43-9.91 9.9 0 1.75.46 3.45 1.32 4.95L2 22l5.3-1.39c1.45.79 3.08 1.21 4.74 1.21 5.46 0 9.9-4.44 9.9-9.9S17.5 2 12.04 2zm5.76 14.04c-.24.68-1.4 1.25-1.93 1.33-.5.07-1.13.1-1.82-.11-.42-.13-.96-.28-1.65-.55-2.9-1.26-4.79-4.19-4.93-4.39-.14-.2-1.15-1.53-1.15-2.92s.73-2.07.99-2.35c.26-.28.56-.35.75-.35h.54c.17 0 .4-.06.62.47.24.57.8 1.97.87 2.11.07.14.12.3.02.49-.1.19-.14.3-.28.47-.14.16-.3.36-.42.49-.14.14-.28.29-.12.56.16.28.71 1.17 1.52 1.9 1.05.94 1.93 1.23 2.21 1.37.28.14.44.12.6-.07.16-.19.7-.81.88-1.09.19-.28.37-.23.62-.14.26.1 1.63.77 1.91.91.28.14.47.21.54.33.07.11.07.66-.17 1.34z"/></svg>
                                Get quote
                            </button>
                        </article>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </section>

        <footer class="footer">
            <?php if ($companyWebsiteLabel !== ''): ?>
                <div>
                    Visit our website
                    <?php if ($companyWebsiteHref !== ''): ?>
                        <a href="<?= $h($companyWebsiteHref) ?>" target="_blank" rel="noopener noreferrer"><?= $h($companyWebsiteLabel) ?></a>
                    <?php else: ?>
                        <strong><?= $h($companyWebsiteLabel) ?></strong>
                    <?php endif; ?>
                </div>
            <?php endif; ?>
            <div class="powered">Powered by Ultitech ERP</div>
        </footer>
    </main>

    <div class="toast<?= $inquiryOk ? ' is-on' : '' ?>" id="success-toast" role="status" aria-live="polite"<?= $inquiryOk ? '' : ' hidden' ?>>
        <div class="toast-icon" aria-hidden="true">
            <svg viewBox="0 0 24 24" fill="none"><path d="M20 6L9 17l-5-5" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"/></svg>
        </div>
        <div class="toast-copy">
            <em id="success-toast-label">Success</em>
            <strong id="success-toast-title">Thanks - your quote request was sent.</strong>
            <span id="success-toast-text">We will get back to you soon.</span>
        </div>
        <button type="button" class="toast-close" id="success-toast-close" aria-label="Dismiss">&times;</button>
    </div>

    <div class="wish-sidebar" id="wish-sidebar" aria-hidden="true">
        <div class="wish-sidebar-backdrop" id="wish-sidebar-backdrop" tabindex="-1"></div>
        <aside class="wish-sidebar-panel" role="dialog" aria-modal="true" aria-labelledby="wish-heading">
            <div class="wish-sidebar-head">
                <div class="wish-sidebar-head-copy">
                    <h3 id="wish-heading">Wishlist</h3>
                    <p id="wish-menu-count">0 items</p>
                </div>
                <button type="button" class="close-x" id="wish-close" aria-label="Close wishlist">&times;</button>
            </div>
            <div class="wish-list" id="wish-list">
                <div class="notify-empty" id="wish-empty">No saved products yet.</div>
            </div>
        </aside>
    </div>

    <div class="sheet" id="details-sheet" aria-hidden="true">
        <div class="sheet-panel sheet-panel--sharp" role="dialog" aria-modal="true" aria-labelledby="details-heading">
            <div class="sheet-head">
                <div class="sheet-head-main">
                    <div class="sheet-head-icon" aria-hidden="true">
                        <svg viewBox="0 0 24 24" fill="none"><path d="M8 3.75h5.2L18 8.4v11.85a1.5 1.5 0 0 1-1.5 1.5h-8.5A1.5 1.5 0 0 1 6.5 20.25V5.25A1.5 1.5 0 0 1 8 3.75z" stroke="currentColor" stroke-width="1.7" stroke-linejoin="round"/><path d="M13.1 3.9V8.3H17.4" stroke="currentColor" stroke-width="1.7" stroke-linejoin="round"/></svg>
                    </div>
                    <div class="sheet-head-copy">
                        <h3 id="details-heading">Product details</h3>
                        <p>Quick overview before you request a quote.</p>
                    </div>
                </div>
                <button type="button" class="close-x" id="details-close" aria-label="Close">&times;</button>
            </div>
            <div class="sheet-body">
                <div class="details-media" id="details-media" hidden>
                    <img id="details-image" src="" alt="">
                </div>
                <h4 class="details-name" id="details-name">Product</h4>
                <p class="details-spec" id="details-spec"></p>
                <div class="details-meta" id="details-meta"></div>
                <p class="details-desc is-empty" id="details-desc">No extra product details available.</p>
            </div>
            <div class="sheet-actions">
                <button type="button" class="btn-secondary" id="details-quote">
                    <svg viewBox="0 0 24 24" aria-hidden="true"><path fill="currentColor" d="M12.04 2c-5.46 0-9.91 4.43-9.91 9.9 0 1.75.46 3.45 1.32 4.95L2 22l5.3-1.39c1.45.79 3.08 1.21 4.74 1.21 5.46 0 9.9-4.44 9.9-9.9S17.5 2 12.04 2zm5.76 14.04c-.24.68-1.4 1.25-1.93 1.33-.5.07-1.13.1-1.82-.11-.42-.13-.96-.28-1.65-.55-2.9-1.26-4.79-4.19-4.93-4.39-.14-.2-1.15-1.53-1.15-2.92s.73-2.07.99-2.35c.26-.28.56-.35.75-.35h.54c.17 0 .4-.06.62.47.24.57.8 1.97.87 2.11.07.14.12.3.02.49-.1.19-.14.3-.28.47-.14.16-.3.36-.42.49-.14.14-.28.29-.12.56.16.28.71 1.17 1.52 1.9 1.05.94 1.93 1.23 2.21 1.37.28.14.44.12.6-.07.16-.19.7-.81.88-1.09.19-.28.37-.23.62-.14.26.1 1.63.77 1.91.91.28.14.47.21.54.33.07.11.07.66-.17 1.34z"/></svg>
                    Get quote
                </button>
            </div>
        </div>
    </div>

    <div class="sheet" id="inquiry-sheet" aria-hidden="true">
        <div class="sheet-panel" role="dialog" aria-modal="true" aria-labelledby="inquiry-heading">
            <div class="sheet-head">
                <div class="sheet-head-main">
                    <div class="sheet-head-icon" aria-hidden="true">
                        <svg viewBox="0 0 24 24" fill="none"><path d="M7 8.5h10M7 12h7" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"/><path d="M5.5 4.5h13A2.5 2.5 0 0 1 21 7v7.2a2.5 2.5 0 0 1-2.5 2.5H11l-3.8 3.2c-.55.46-1.4.07-1.4-.65V16.7A2.5 2.5 0 0 1 5.5 14.2V7A2.5 2.5 0 0 1 8 4.5z" stroke="currentColor" stroke-width="1.8" stroke-linejoin="round"/></svg>
                    </div>
                    <div class="sheet-head-copy">
                        <h3 id="inquiry-heading">Request a quote</h3>
                        <p>Send your inquiry directly to the seller.</p>
                    </div>
                </div>
                <button type="button" class="close-x" id="inquiry-close" aria-label="Close">&times;</button>
            </div>

            <form method="post" action="#products" id="inquiry-form" autocomplete="off" style="display:flex;flex-direction:column;min-height:0;flex:1 1 auto;">
                <div class="sheet-body">
                    <?php if ($inquiryError !== ''): ?>
                        <p class="flash flash-err"><?= $h($inquiryError) ?></p>
                    <?php endif; ?>

                    <div class="picked">
                        <div class="picked-media" hidden>
                            <img id="inquiry-thumb" src="" alt="" hidden>
                        </div>
                        <div class="picked-copy">
                            <strong id="inquiry-title">Product</strong>
                            <span class="picked-spec" id="inquiry-spec"></span>
                            <span class="picked-badge">
                                <svg viewBox="0 0 24 24" fill="none" aria-hidden="true"><path d="M20 6L9 17l-5-5" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"/></svg>
                                Selected product
                            </span>
                        </div>
                    </div>

                    <input type="hidden" name="fb_nonce" value="<?= $h($formNonce) ?>">
                    <input type="hidden" name="product_id" id="inquiry-product-id" value="">
                    <input type="hidden" name="product_name" id="inquiry-product-name" value="">
                    <input type="hidden" name="product_code" id="inquiry-product-code" value="">
                    <div class="hp" aria-hidden="true">
                        <label for="sad_hp">Leave blank</label>
                        <input type="text" name="sad_hp" id="sad_hp" value="" tabindex="-1" autocomplete="new-password">
                    </div>
                    <div class="field">
                        <label for="inquiry-qty">Quantity</label>
                        <div class="qty">
                            <button type="button" id="inquiry-qty-minus" aria-label="Decrease">&minus;</button>
                            <input type="number" name="qty" id="inquiry-qty" min="1" max="9999" value="1" required>
                            <button type="button" id="inquiry-qty-plus" aria-label="Increase">+</button>
                        </div>
                    </div>
                    <div class="field">
                        <label for="inquiry-message">Additional message (Optional)</label>
                        <div class="field-textarea">
                            <svg viewBox="0 0 24 24" fill="none" aria-hidden="true"><path d="M8 10h8M8 14h5" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"/><path d="M5.5 4.5h13A2.5 2.5 0 0 1 21 7v7.2a2.5 2.5 0 0 1-2.5 2.5H11l-3.8 3.2c-.55.46-1.4.07-1.4-.65V16.7A2.5 2.5 0 0 1 5.5 14.2V7A2.5 2.5 0 0 1 8 4.5z" stroke="currentColor" stroke-width="1.8" stroke-linejoin="round"/></svg>
                            <textarea name="inquiry_message" id="inquiry-message" rows="3" maxlength="1000" placeholder="Tell the seller your requirements, delivery location or other details..."></textarea>
                        </div>
                    </div>
                </div>

                <div class="sheet-actions">
                    <?php if ($canWhatsApp): ?>
                        <a class="wa is-on" id="inquiry-wa" href="<?= $h($inquiryWhatsapp !== '' ? $inquiryWhatsapp : '#') ?>" target="_blank" rel="noopener">
                            <span class="wa-left">
                                <svg viewBox="0 0 24 24" aria-hidden="true"><path fill="currentColor" d="M12.04 2c-5.46 0-9.91 4.43-9.91 9.9 0 1.75.46 3.45 1.32 4.95L2 22l5.3-1.39c1.45.79 3.08 1.21 4.74 1.21 5.46 0 9.9-4.44 9.9-9.9S17.5 2 12.04 2zm5.76 14.04c-.24.68-1.4 1.25-1.93 1.33-.5.07-1.13.1-1.82-.11-.42-.13-.96-.28-1.65-.55-2.9-1.26-4.79-4.19-4.93-4.39-.14-.2-1.15-1.53-1.15-2.92s.73-2.07.99-2.35c.26-.28.56-.35.75-.35h.54c.17 0 .4-.06.62.47.24.57.8 1.97.87 2.11.07.14.12.3.02.49-.1.19-.14.3-.28.47-.14.16-.3.36-.42.49-.14.14-.28.29-.12.56.16.28.71 1.17 1.52 1.9 1.05.94 1.93 1.23 2.21 1.37.28.14.44.12.6-.07.16-.19.7-.81.88-1.09.19-.28.37-.23.62-.14.26.1 1.63.77 1.91.91.28.14.47.21.54.33.07.11.07.66-.17 1.34z"/></svg>
                                Request quote on WhatsApp
                            </span>
                            <svg class="wa-chevron" viewBox="0 0 24 24" fill="none" aria-hidden="true"><path d="M9 5l7 7-7 7" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"/></svg>
                        </a>
                        <p class="sheet-or">or</p>
                    <?php endif; ?>
                    <button class="btn-secondary" type="submit">
                        <svg viewBox="0 0 24 24" fill="none" aria-hidden="true"><path d="M4 11.5l15-7-7 15-2.2-5.8L4 11.5z" stroke="currentColor" stroke-width="1.8" stroke-linejoin="round"/></svg>
                        Submit quote request
                    </button>
                </div>
                <p class="sheet-note">
                    <svg viewBox="0 0 24 24" fill="none" aria-hidden="true"><path d="M12 3l7 3v5c0 4.5-3 7.7-7 9-4-1.3-7-4.5-7-9V6l7-3z" stroke="currentColor" stroke-width="1.8" stroke-linejoin="round"/><path d="M9.2 12.1l1.9 1.9 3.8-3.9" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/></svg>
                    Your request will be sent to the seller.
                </p>
            </form>
        </div>
    </div>

<script src="https://cdnjs.cloudflare.com/ajax/libs/html2pdf.js/0.10.1/html2pdf.bundle.min.js"></script>
<script>
(function () {
    var sheet = document.getElementById('inquiry-sheet');
    var closeBtn = document.getElementById('inquiry-close');
    var title = document.getElementById('inquiry-title');
    var spec = document.getElementById('inquiry-spec');
    var thumb = document.getElementById('inquiry-thumb');
    var media = thumb ? thumb.closest('.picked-media') : null;
    var idInput = document.getElementById('inquiry-product-id');
    var nameInput = document.getElementById('inquiry-product-name');
    var codeInput = document.getElementById('inquiry-product-code');
    var qty = document.getElementById('inquiry-qty');
    var message = document.getElementById('inquiry-message');
    var wa = document.getElementById('inquiry-wa');
    var waDigits = <?= json_encode($waPhoneDigits, JSON_UNESCAPED_UNICODE) ?>;
    var docKind = <?= json_encode($docType === 'invoice' ? 'invoice' : 'quotation', JSON_UNESCAPED_UNICODE) ?>;
    var docLabel = <?= json_encode($docNumber !== '' ? $docNumber : '', JSON_UNESCAPED_UNICODE) ?>;
    var customerLabel = <?= json_encode($customerName, JSON_UNESCAPED_UNICODE) ?>;
    var inquiryWaUrl = <?= json_encode($inquiryWhatsapp, JSON_UNESCAPED_UNICODE) ?>;

    function setThumb(src, alt) {
        if (!thumb) return;
        if (src) {
            thumb.hidden = false;
            thumb.src = src;
            thumb.alt = alt || '';
            if (media) media.hidden = false;
        } else {
            thumb.hidden = true;
            thumb.removeAttribute('src');
            thumb.alt = '';
            if (media) media.hidden = true;
        }
    }

    function setProductLabel(fullName) {
        var raw = String(fullName || 'Product').trim() || 'Product';
        var match = raw.match(/^(.*?)(?:\s*[\(\[]\s*(.*?)\s*[\)\]]\s*)?$/);
        var main = (match && match[1] ? match[1] : raw).trim() || raw;
        var detail = match && match[2] ? String(match[2]).trim() : '';
        if (detail) {
            detail = detail.replace(/\s*-\s*/g, ' - ');
        }
        if (title) title.textContent = main;
        if (spec) {
            spec.textContent = detail;
            if (detail) spec.classList.add('is-on');
            else spec.classList.remove('is-on');
        }
        return raw;
    }

    function buildWhatsAppUrl(productName, qtyValue, note) {
        if (!waDigits) return '';
        var text = "Hi, I'd like a price for *" + productName + "* from the " + docKind + " product page"
            + (docLabel ? " (" + docLabel + ")" : "")
            + ".\nCustomer: " + customerLabel
            + "\nQty: " + qtyValue;
        if (note) text += "\nNote: " + note;
        text += "\nPlease send the price / quote.";
        return 'https://wa.me/' + waDigits + '?text=' + encodeURIComponent(text);
    }

    function syncWhatsApp() {
        if (!wa || !waDigits) return;
        var productName = (nameInput && nameInput.value) || (title && title.textContent) || 'Product';
        var qtyValue = (qty && qty.value) || '1';
        var note = (message && message.value) || '';
        var url = inquiryWaUrl || buildWhatsAppUrl(productName, qtyValue, note);
        if (url) {
            wa.href = url;
            wa.classList.add('is-on');
        }
    }

    var detailsSheet = document.getElementById('details-sheet');
    var detailsClose = document.getElementById('details-close');
    var detailsMedia = document.getElementById('details-media');
    var detailsImage = document.getElementById('details-image');
    var detailsName = document.getElementById('details-name');
    var detailsSpec = document.getElementById('details-spec');
    var detailsMeta = document.getElementById('details-meta');
    var detailsDesc = document.getElementById('details-desc');
    var detailsQuote = document.getElementById('details-quote');
    var activeDetailsCard = null;

    function splitProductName(fullName) {
        var raw = String(fullName || 'Product').trim() || 'Product';
        var match = raw.match(/^(.*?)(?:\s*[\(\[]\s*(.*?)\s*[\)\]]\s*)?$/);
        var main = (match && match[1] ? match[1] : raw).trim() || raw;
        var detail = match && match[2] ? String(match[2]).trim() : '';
        if (detail) detail = detail.replace(/\s*-\s*/g, ' - ');
        return { raw: raw, main: main, detail: detail };
    }

    function closeDetails() {
        if (!detailsSheet) return;
        detailsSheet.classList.remove('is-open');
        detailsSheet.setAttribute('aria-hidden', 'true');
    }

    function openDetails(card) {
        if (!detailsSheet || !card) return;
        activeDetailsCard = card;
        closeWishMenu();
        closeInquiry();
        var name = card.getAttribute('data-product-name') || 'Product';
        var img = card.getAttribute('data-product-image') || '';
        var brand = card.getAttribute('data-product-brand') || '';
        var category = card.getAttribute('data-product-category') || '';
        var description = card.getAttribute('data-product-description') || '';
        var code = card.getAttribute('data-product-code') || '';
        var parts = splitProductName(name);

        if (detailsName) detailsName.textContent = parts.main;
        if (detailsSpec) detailsSpec.textContent = parts.detail || '';

        if (detailsMedia && detailsImage) {
            if (img) {
                detailsMedia.hidden = false;
                detailsImage.src = img;
                detailsImage.alt = parts.main;
            } else {
                detailsMedia.hidden = true;
                detailsImage.removeAttribute('src');
                detailsImage.alt = '';
            }
        }

        if (detailsMeta) {
            detailsMeta.innerHTML = '';
            [brand, category, code].forEach(function (value) {
                var text = String(value || '').trim();
                if (!text) return;
                var chip = document.createElement('span');
                chip.className = 'details-chip';
                chip.textContent = text;
                detailsMeta.appendChild(chip);
            });
        }

        if (detailsDesc) {
            if (description) {
                detailsDesc.textContent = description;
                detailsDesc.classList.remove('is-empty');
            } else {
                detailsDesc.textContent = 'Ask us for specs, sizing, or availability when you request a quote.';
                detailsDesc.classList.add('is-empty');
            }
        }

        detailsSheet.classList.add('is-open');
        detailsSheet.setAttribute('aria-hidden', 'false');
    }

    function openInquiry(card) {
        if (!sheet || !card) return;
        closeWishMenu();
        closeDetails();
        var name = card.getAttribute('data-product-name') || 'Product';
        var code = card.getAttribute('data-product-code') || '';
        var img = card.getAttribute('data-product-image') || '';
        var id = card.getAttribute('data-product-id') || '0';
        var fullName = setProductLabel(name);
        idInput.value = id;
        nameInput.value = fullName;
        codeInput.value = code;
        if (message) message.value = '';
        setThumb(img, fullName);
        qty.value = '1';
        inquiryWaUrl = '';
        syncWhatsApp();
        sheet.classList.add('is-open');
        sheet.setAttribute('aria-hidden', 'false');
    }

    function closeInquiry() {
        if (!sheet) return;
        sheet.classList.remove('is-open');
        sheet.setAttribute('aria-hidden', 'true');
    }

    var companyWishScope = <?= json_encode((string) $companyWishScope, JSON_UNESCAPED_UNICODE) ?>;
    var wishVisitorKey = 'sad_visitor_id';
    var wishSidebar = document.getElementById('wish-sidebar');
    var wishBtnTop = document.getElementById('topbar-wish');
    var wishClose = document.getElementById('wish-close');
    var wishBackdrop = document.getElementById('wish-sidebar-backdrop');
    var wishListEl = document.getElementById('wish-list');
    var wishCountEl = document.getElementById('wish-menu-count');
    var wishBadge = document.getElementById('topbar-wish-count');

    function makeVisitorId() {
        try {
            if (window.crypto && typeof window.crypto.randomUUID === 'function') {
                return window.crypto.randomUUID().replace(/-/g, '');
            }
        } catch (err) {}
        return 'v' + String(Date.now()) + Math.random().toString(36).slice(2, 12);
    }
    function getVisitorId() {
        try {
            var existing = window.localStorage.getItem(wishVisitorKey);
            if (existing && /^[a-zA-Z0-9_-]{8,80}$/.test(existing)) return existing;
            var created = makeVisitorId();
            window.localStorage.setItem(wishVisitorKey, created);
            return created;
        } catch (err) {
            return makeVisitorId();
        }
    }
    var wishKey = 'sad_wishlist_' + companyWishScope + '_' + getVisitorId();

    function normalizeWishItem(raw) {
        if (!raw) return null;
        if (typeof raw === 'string') {
            return {
                key: raw,
                id: raw.indexOf('name:') === 0 ? '0' : raw,
                name: 'Product',
                code: '',
                image: '',
                brand: '',
                category: '',
                description: ''
            };
        }
        if (typeof raw !== 'object') return null;
        var key = String(raw.key || raw.id || '').trim();
        if (!key) return null;
        return {
            key: key,
            id: String(raw.id || (key.indexOf('name:') === 0 ? '0' : key)),
            name: String(raw.name || 'Product'),
            code: String(raw.code || ''),
            image: String(raw.image || ''),
            brand: String(raw.brand || ''),
            category: String(raw.category || ''),
            description: String(raw.description || '')
        };
    }
    function readWishlist() {
        try {
            var raw = window.localStorage.getItem(wishKey);
            var parsed = raw ? JSON.parse(raw) : [];
            if (!Array.isArray(parsed)) return [];
            var out = [];
            var seen = {};
            parsed.forEach(function (entry) {
                var item = normalizeWishItem(entry);
                if (!item || seen[item.key]) return;
                seen[item.key] = true;
                out.push(item);
            });
            return out;
        } catch (err) {
            return [];
        }
    }
    function writeWishlist(items) {
        try {
            var capped = (items || []).slice(0, 80);
            window.localStorage.setItem(wishKey, JSON.stringify(capped));
        } catch (err) {}
    }
    function wishlistKeys() {
        return readWishlist().map(function (item) { return item.key; });
    }
    function wishlistHas(key) {
        return wishlistKeys().indexOf(String(key)) !== -1;
    }
    function productPayloadFromCard(card) {
        var key = String(card.getAttribute('data-wish-key') || '');
        if (!key) {
            key = String(card.getAttribute('data-product-id') || '0');
            if (key === '0') {
                key = 'name:' + String(card.getAttribute('data-product-name') || '').toLowerCase();
            }
        }
        return {
            key: key,
            id: String(card.getAttribute('data-product-id') || '0'),
            name: String(card.getAttribute('data-product-name') || 'Product'),
            code: String(card.getAttribute('data-product-code') || ''),
            image: String(card.getAttribute('data-product-image') || ''),
            brand: String(card.getAttribute('data-product-brand') || ''),
            category: String(card.getAttribute('data-product-category') || ''),
            description: String(card.getAttribute('data-product-description') || '')
        };
    }
    function virtualCardFromWishItem(item) {
        var el = document.createElement('article');
        el.className = 'card js-product';
        el.setAttribute('data-wish-key', item.key || '');
        el.setAttribute('data-product-id', item.id || '0');
        el.setAttribute('data-product-name', item.name || 'Product');
        el.setAttribute('data-product-code', item.code || '');
        el.setAttribute('data-product-image', item.image || '');
        el.setAttribute('data-product-brand', item.brand || '');
        el.setAttribute('data-product-category', item.category || '');
        el.setAttribute('data-product-description', item.description || '');
        return el;
    }
    function syncWishButton(btn, on) {
        if (!btn) return;
        btn.classList.toggle('is-on', !!on);
        btn.setAttribute('aria-pressed', on ? 'true' : 'false');
        btn.setAttribute('aria-label', on ? 'Remove from wishlist' : 'Add to wishlist');
        btn.title = on ? 'Wishlisted' : 'Wishlist';
    }
    function syncAllWishButtons() {
        var keys = wishlistKeys();
        document.querySelectorAll('.js-product').forEach(function (card) {
            var key = String(card.getAttribute('data-wish-key') || '');
            syncWishButton(card.querySelector('.js-wish'), keys.indexOf(key) !== -1);
        });
    }
    function closeWishMenu() {
        if (!wishSidebar) return;
        wishSidebar.classList.remove('is-open');
        wishSidebar.setAttribute('aria-hidden', 'true');
        if (wishBtnTop) wishBtnTop.setAttribute('aria-expanded', 'false');
        document.body.style.overflow = '';
    }
    function openWishMenu() {
        if (!wishSidebar) return;
        if (typeof closeNotifyMenu === 'function') closeNotifyMenu();
        if (typeof closeDnMenu === 'function') closeDnMenu();
        if (typeof closeDetails === 'function') closeDetails();
        if (typeof closeInquiry === 'function') closeInquiry();
        renderWishlistPanel();
        wishSidebar.classList.add('is-open');
        wishSidebar.setAttribute('aria-hidden', 'false');
        if (wishBtnTop) wishBtnTop.setAttribute('aria-expanded', 'true');
        document.body.style.overflow = 'hidden';
    }
    function findWishCard(key) {
        return document.querySelector('.js-product[data-wish-key="' + String(key).replace(/\\/g, '\\\\').replace(/"/g, '\\"') + '"]');
    }
    function removeFromWishlist(key) {
        var list = readWishlist().filter(function (item) { return item.key !== key; });
        writeWishlist(list);
        syncAllWishButtons();
        renderWishlistPanel();
    }
    function renderWishlistPanel() {
        var list = readWishlist();
        var count = list.length;
        if (wishCountEl) wishCountEl.textContent = count + (count === 1 ? ' item' : ' items');
        if (wishBadge) {
            wishBadge.textContent = count > 99 ? '99+' : String(count);
        }
        if (wishBtnTop) {
            wishBtnTop.classList.toggle('has-wish', count > 0);
            wishBtnTop.setAttribute('aria-label', count > 0 ? ('Wishlist (' + count + ')') : 'Wishlist');
        }
        if (!wishListEl) return;
        wishListEl.innerHTML = '';
        if (!count) {
            var empty = document.createElement('div');
            empty.className = 'notify-empty';
            empty.id = 'wish-empty';
            empty.textContent = 'No saved products yet.';
            wishListEl.appendChild(empty);
            return;
        }
        list.forEach(function (item) {
            var row = document.createElement('div');
            row.className = 'wish-item';
            row.setAttribute('role', 'menuitem');
            row.tabIndex = 0;

            var thumb = document.createElement('div');
            thumb.className = 'wish-item-img';
            if (item.image) {
                var image = document.createElement('img');
                image.src = item.image;
                image.alt = '';
                thumb.appendChild(image);
            }
            row.appendChild(thumb);

            var copy = document.createElement('div');
            copy.className = 'wish-item-copy';
            var title = document.createElement('strong');
            title.textContent = item.name || 'Product';
            copy.appendChild(title);
            if (item.code) {
                var meta = document.createElement('span');
                meta.textContent = item.code;
                copy.appendChild(meta);
            }
            row.appendChild(copy);

            var remove = document.createElement('button');
            remove.type = 'button';
            remove.className = 'wish-item-remove';
            remove.setAttribute('aria-label', 'Remove from wishlist');
            remove.title = 'Remove';
            remove.innerHTML = '<svg viewBox="0 0 24 24" fill="none" aria-hidden="true"><path d="M6.5 6.5l11 11M17.5 6.5l-11 11" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"/></svg>';
            remove.addEventListener('click', function (e) {
                e.preventDefault();
                e.stopPropagation();
                removeFromWishlist(item.key);
            });
            row.appendChild(remove);

            function openWishItem() {
                closeWishMenu();
                var card = findWishCard(item.key) || virtualCardFromWishItem(item);
                openDetails(card);
            }
            row.addEventListener('click', openWishItem);
            row.addEventListener('keydown', function (e) {
                if (e.key === 'Enter' || e.key === ' ') {
                    e.preventDefault();
                    openWishItem();
                }
            });
            wishListEl.appendChild(row);
        });
    }

    document.querySelectorAll('.js-product').forEach(function (card) {
        var wishBtn = card.querySelector('.js-wish');
        var productKey = String(card.getAttribute('data-product-id') || '0');
        if (productKey === '0') {
            productKey = 'name:' + String(card.getAttribute('data-product-name') || '').toLowerCase();
        }
        card.setAttribute('data-wish-key', productKey);
        if (wishBtn) syncWishButton(wishBtn, wishlistHas(productKey));

        card.addEventListener('click', function (e) {
            if (e.target.closest('.js-request') || e.target.closest('.js-wish')) return;
            openDetails(card);
        });
        card.addEventListener('keydown', function (e) {
            if (e.key !== 'Enter' && e.key !== ' ') return;
            if (e.target.closest('.js-request') || e.target.closest('.js-wish')) return;
            e.preventDefault();
            openDetails(card);
        });
    });
    document.querySelectorAll('.js-wish').forEach(function (btn) {
        btn.addEventListener('click', function (e) {
            e.preventDefault();
            e.stopPropagation();
            var card = btn.closest('.card');
            if (!card) return;
            var payload = productPayloadFromCard(card);
            if (!payload.key) return;
            var list = readWishlist();
            var idx = -1;
            for (var i = 0; i < list.length; i++) {
                if (list[i].key === payload.key) { idx = i; break; }
            }
            var on = false;
            if (idx === -1) {
                list.unshift(payload);
                on = true;
            } else {
                list.splice(idx, 1);
            }
            writeWishlist(list);
            syncWishButton(btn, on);
            renderWishlistPanel();
            if (on && typeof showToast === 'function') {
                showToast({
                    label: 'Wishlist',
                    title: 'Added to wishlist.',
                    text: payload.name || 'Product saved for later.'
                });
            }
        });
    });
    renderWishlistPanel();
    if (wishBtnTop && wishSidebar) {
        wishBtnTop.addEventListener('click', function (e) {
            e.preventDefault();
            e.stopPropagation();
            var open = !wishSidebar.classList.contains('is-open');
            if (open) openWishMenu();
            else closeWishMenu();
        });
    }
    if (wishClose) wishClose.addEventListener('click', closeWishMenu);
    if (wishBackdrop) wishBackdrop.addEventListener('click', closeWishMenu);
    document.querySelectorAll('.js-request').forEach(function (btn) {
        btn.addEventListener('click', function (e) {
            e.stopPropagation();
            openInquiry(btn.closest('.card'));
        });
    });
    if (detailsClose) detailsClose.addEventListener('click', closeDetails);
    if (detailsSheet) {
        detailsSheet.addEventListener('click', function (e) {
            if (e.target === detailsSheet) closeDetails();
        });
    }
    if (detailsQuote) {
        detailsQuote.addEventListener('click', function () {
            if (activeDetailsCard) openInquiry(activeDetailsCard);
        });
    }
    if (closeBtn) closeBtn.addEventListener('click', closeInquiry);
    if (sheet) {
        sheet.addEventListener('click', function (e) {
            if (e.target === sheet) closeInquiry();
        });
    }
    var minus = document.getElementById('inquiry-qty-minus');
    var plus = document.getElementById('inquiry-qty-plus');
    if (minus) minus.addEventListener('click', function () {
        qty.value = String(Math.max(1, (parseInt(qty.value, 10) || 1) - 1));
        syncWhatsApp();
    });
    if (plus) plus.addEventListener('click', function () {
        qty.value = String(Math.min(9999, (parseInt(qty.value, 10) || 1) + 1));
        syncWhatsApp();
    });
    if (qty) qty.addEventListener('input', syncWhatsApp);
    if (message) message.addEventListener('input', syncWhatsApp);

    var toast = document.getElementById('success-toast');
    var toastClose = document.getElementById('success-toast-close');
    var toastLabel = document.getElementById('success-toast-label');
    var toastTitle = document.getElementById('success-toast-title');
    var toastText = document.getElementById('success-toast-text');
    var notifyBtn = document.getElementById('topbar-notify');
    var notifyMenu = document.getElementById('notify-menu');
    var notifyList = document.getElementById('notify-list');
    var notifyEmpty = document.getElementById('notify-empty');
    var toastTimer = null;
    var hasNotify = <?= $inquiryOk ? 'true' : 'false' ?>;
    var notifications = [];
    var lastToast = {
        label: 'Success',
        title: 'Thanks - your quote request was sent.',
        text: 'We will get back to you soon.'
    };

    function hideToast() {
        if (!toast) return;
        toast.classList.remove('is-on');
        window.setTimeout(function () {
            toast.hidden = true;
        }, 280);
        if (toastTimer) {
            window.clearTimeout(toastTimer);
            toastTimer = null;
        }
    }

    function renderNotifications() {
        if (!notifyList) return;
        notifyList.innerHTML = '';
        if (!notifications.length) {
            var empty = document.createElement('div');
            empty.className = 'notify-empty';
            empty.id = 'notify-empty';
            empty.textContent = 'No notifications yet.';
            notifyList.appendChild(empty);
            notifyEmpty = empty;
            if (notifyBtn) notifyBtn.classList.remove('has-note');
            hasNotify = false;
            return;
        }
        notifications.forEach(function (item, index) {
            var btn = document.createElement('button');
            btn.type = 'button';
            btn.className = 'notify-item';
            btn.setAttribute('role', 'menuitem');
            btn.innerHTML = '<strong></strong><span></span>';
            btn.querySelector('strong').textContent = item.title || 'Notification';
            btn.querySelector('span').textContent = item.text || '';
            btn.addEventListener('click', function () {
                closeNotifyMenu();
                showToast({
                    label: item.label || 'Success',
                    title: item.title || 'Notification',
                    text: item.text || '',
                    silent: true
                });
            });
            notifyList.appendChild(btn);
        });
        hasNotify = true;
        if (notifyBtn) notifyBtn.classList.add('has-note');
    }

    function pushNotification(item) {
        notifications.unshift({
            label: item.label || 'Success',
            title: item.title || 'Notification',
            text: item.text || ''
        });
        if (notifications.length > 8) notifications = notifications.slice(0, 8);
        renderNotifications();
    }

    function showToast(opts) {
        if (!toast) return;
        opts = opts || {};
        lastToast = {
            label: opts.label || lastToast.label || 'Success',
            title: opts.title || lastToast.title || 'Success',
            text: opts.text || lastToast.text || ''
        };
        if (!opts.silent) {
            pushNotification(lastToast);
        }
        if (toastLabel) toastLabel.textContent = lastToast.label;
        if (toastTitle) toastTitle.textContent = lastToast.title;
        if (toastText) toastText.textContent = lastToast.text;
        toast.hidden = false;
        window.requestAnimationFrame(function () {
            toast.classList.add('is-on');
        });
        if (toastTimer) window.clearTimeout(toastTimer);
        toastTimer = window.setTimeout(hideToast, 4500);
        hasNotify = true;
        if (notifyBtn) notifyBtn.classList.add('has-note');
    }

    function closeNotifyMenu() {
        if (!notifyMenu || !notifyBtn) return;
        notifyMenu.classList.remove('is-open');
        notifyBtn.setAttribute('aria-expanded', 'false');
    }

    function openNotifyMenu() {
        if (!notifyMenu || !notifyBtn) return;
        closeDnMenu();
        closeWishMenu();
        notifyMenu.classList.add('is-open');
        notifyBtn.setAttribute('aria-expanded', 'true');
    }

    if (toastClose) toastClose.addEventListener('click', hideToast);
    if (notifyBtn && notifyMenu) {
        notifyBtn.addEventListener('click', function (e) {
            e.preventDefault();
            e.stopPropagation();
            var open = !notifyMenu.classList.contains('is-open');
            if (open) openNotifyMenu();
            else closeNotifyMenu();
        });
    }

    var dnMenu = document.getElementById('dn-menu');
    var dnToggle = document.getElementById('topbar-delivery-note');
    function closeDnMenu() {
        if (!dnMenu || !dnToggle) return;
        dnMenu.classList.remove('is-open');
        dnToggle.setAttribute('aria-expanded', 'false');
    }
    if (dnToggle && dnMenu) {
        dnToggle.addEventListener('click', function (e) {
            e.preventDefault();
            e.stopPropagation();
            closeNotifyMenu();
            closeWishMenu();
            var open = !dnMenu.classList.contains('is-open');
            if (open) dnMenu.classList.add('is-open');
            else dnMenu.classList.remove('is-open');
            dnToggle.setAttribute('aria-expanded', open ? 'true' : 'false');
        });
    }

    document.addEventListener('click', function (e) {
        if (dnMenu && !dnMenu.contains(e.target)) closeDnMenu();
        if (notifyMenu && !notifyMenu.contains(e.target)) closeNotifyMenu();
    });
    document.addEventListener('keydown', function (e) {
        if (e.key === 'Escape') {
            closeDnMenu();
            closeNotifyMenu();
            closeWishMenu();
        }
    });

    renderNotifications();

    var dnDownloadLink = document.getElementById('dn-download-link');
    var dnDlOverlay = document.getElementById('dn-dl-overlay');
    var dnDlCard = document.getElementById('dn-dl-card');
    var dnDlTitle = document.getElementById('dn-dl-title');
    var dnDlText = document.getElementById('dn-dl-text');
    var dnDlStage = document.getElementById('dn-dl-stage');
    var dnDownloadBusy = false;

    function setDnDownloadState(mode, message) {
        if (!dnDlOverlay) return;
        dnDlOverlay.hidden = false;
        dnDlOverlay.classList.add('is-on');
        if (dnDlCard) dnDlCard.classList.toggle('is-done', mode === 'done');
        if (dnDlTitle) {
            if (mode === 'prep') dnDlTitle.textContent = 'Preparing download';
            else if (mode === 'save') dnDlTitle.textContent = 'Downloading';
            else if (mode === 'done') dnDlTitle.textContent = 'Download started';
            else if (mode === 'error') dnDlTitle.textContent = 'Download failed';
        }
        if (dnDlText) {
            dnDlText.textContent = message || (
                mode === 'prep' ? 'Preparing your delivery note PDF...'
                : mode === 'save' ? 'Saving the PDF to your device...'
                : mode === 'done' ? 'Check your downloads folder for the file.'
                : 'Please try again in a moment.'
            );
        }
    }

    function hideDnDownloadSoon() {
        window.setTimeout(function () {
            if (!dnDlOverlay) return;
            dnDlOverlay.classList.remove('is-on');
            dnDlOverlay.hidden = true;
            if (dnDlCard) dnDlCard.classList.remove('is-done');
            if (dnDlStage) dnDlStage.innerHTML = '';
            dnDownloadBusy = false;
        }, 1200);
    }

    function loadDnHtml2Pdf() {
        if (typeof html2pdf !== 'undefined') return Promise.resolve();
        return new Promise(function (resolve, reject) {
            var existing = document.querySelector('script[data-dn-html2pdf="1"]');
            if (existing) {
                existing.addEventListener('load', function () { resolve(); }, { once: true });
                existing.addEventListener('error', reject, { once: true });
                return;
            }
            var s = document.createElement('script');
            s.src = 'https://cdnjs.cloudflare.com/ajax/libs/html2pdf.js/0.10.1/html2pdf.bundle.min.js';
            s.async = true;
            s.setAttribute('data-dn-html2pdf', '1');
            s.onload = function () { resolve(); };
            s.onerror = reject;
            document.head.appendChild(s);
        });
    }

    function waitDnImages(root) {
        var images = Array.prototype.slice.call((root && root.querySelectorAll) ? root.querySelectorAll('img') : []);
        return Promise.all(images.map(function (img) {
            if (img.complete) return Promise.resolve();
            return new Promise(function (resolve) {
                img.addEventListener('load', resolve, { once: true });
                img.addEventListener('error', resolve, { once: true });
            });
        })).then(function () {
            return new Promise(function (resolve) {
                window.requestAnimationFrame(function () { window.setTimeout(resolve, 120); });
            });
        });
    }

    if (dnDownloadLink) {
        dnDownloadLink.addEventListener('click', function (e) {
            e.preventDefault();
            if (dnDownloadBusy) return;
            closeDnMenu();
            dnDownloadBusy = true;
            setDnDownloadState('prep');

            var jsonUrl = dnDownloadLink.getAttribute('href') || '';
            loadDnHtml2Pdf()
                .then(function () {
                    return fetch(jsonUrl, {
                        headers: { 'Accept': 'application/json' },
                        credentials: 'same-origin'
                    });
                })
                .then(function (res) {
                    if (!res.ok) throw new Error('Could not load delivery note');
                    return res.json();
                })
                .then(function (payload) {
                    if (!payload || !payload.ok || !payload.document_html) {
                        throw new Error('Delivery note payload missing');
                    }
                    if (!dnDlStage) throw new Error('Download stage missing');
                    dnDlStage.innerHTML = String(payload.font_stylesheets || '') + String(payload.document_html || '');
                    var element = dnDlStage.querySelector('.page-container') || dnDlStage.firstElementChild;
                    if (!element) throw new Error('Delivery note layout missing');
                    setDnDownloadState('save');
                    return waitDnImages(dnDlStage).then(function () {
                        var filename = String(payload.note_number || 'delivery-note').replace(/[^\w.\-]+/g, '_') + '.pdf';
                        return html2pdf().set({
                            margin: 0,
                            filename: filename,
                            image: { type: 'jpeg', quality: 0.98 },
                            html2canvas: { scale: 2, useCORS: true },
                            jsPDF: { unit: 'mm', format: 'a4', orientation: 'portrait' }
                        }).from(element).save();
                    });
                })
                .then(function () {
                    if (dnDlOverlay) {
                        dnDlOverlay.classList.remove('is-on');
                        dnDlOverlay.hidden = true;
                    }
                    if (dnDlCard) dnDlCard.classList.remove('is-done');
                    if (dnDlStage) dnDlStage.innerHTML = '';
                    dnDownloadBusy = false;
                    showToast({
                        label: 'Success',
                        title: 'Delivery note downloaded.',
                        text: 'Check your downloads folder for the PDF.'
                    });
                })
                .catch(function () {
                    setDnDownloadState('error');
                    hideDnDownloadSoon();
                });
        });
    }

    <?php if ($inquiryOk): ?>
    showToast({
        label: 'Success',
        title: 'Thanks - your quote request was sent.',
        text: 'We will get back to you soon.'
    });
    <?php if (is_array($inquiryProduct)): ?>
    (function () {
        var savedName = <?= json_encode((string) ($inquiryProduct['name'] ?? 'Product'), JSON_UNESCAPED_UNICODE) ?>;
        nameInput.value = setProductLabel(savedName);
        idInput.value = <?= json_encode((string) ((int) ($inquiryProduct['id'] ?? 0))) ?>;
        codeInput.value = <?= json_encode((string) ($inquiryProduct['code'] ?? ''), JSON_UNESCAPED_UNICODE) ?>;
        qty.value = <?= json_encode((string) max(1, (int) ($inquiryProduct['qty'] ?? 1))) ?>;
        setThumb(
            <?= json_encode((string) ($inquiryProduct['image'] ?? ''), JSON_UNESCAPED_UNICODE) ?>,
            savedName
        );
        syncWhatsApp();
    })();
    <?php endif; ?>
    <?php elseif ($inquiryError !== ''): ?>
    sheet.classList.add('is-open');
    sheet.setAttribute('aria-hidden', 'false');
    <?php endif; ?>
    syncWhatsApp();
})();
</script>
</body>
</html>
