<?php

declare(strict_types=1);

/**
 * Public product advertisement page for invoice / quotation QR codes.
 * Customers browse related products and request a price (mirrors delivery-note ads).
 */

function sales_document_advertise_ensure_feedback_helpers(): void
{
    if (function_exists('deliveries_feedback_similar_products')) {
        return;
    }
    $lib = dirname(__DIR__, 3) . '/deliveries/deliveries-ui/includes/delivery-feedback-lib.php';
    if (is_file($lib)) {
        require_once $lib;
    }
}

function sales_document_advertise_ensure_schema(PDO $pdo): void
{
    try {
        $pdo->exec(
            "CREATE TABLE IF NOT EXISTS sales_document_ads (
                id INT NOT NULL AUTO_INCREMENT,
                doc_type VARCHAR(20) NOT NULL,
                doc_id INT NOT NULL,
                public_token VARCHAR(64) NOT NULL,
                token_expires_at DATETIME NULL,
                product_inquiries_json LONGTEXT NULL,
                created_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                PRIMARY KEY (id),
                UNIQUE KEY uq_sales_doc_ads_doc (doc_type, doc_id),
                UNIQUE KEY uq_sales_doc_ads_token (public_token)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
        );
    } catch (Throwable $e) {
        // best-effort
    }
}

/**
 * True when a stored product image filename is a real photo (not a placeholder stub).
 */
function sales_document_advertise_image_file_usable(?string $file): bool
{
    $file = trim((string) $file);
    if ($file === '') {
        return false;
    }
    $base = strtolower(basename(str_replace('\\', '/', $file)));
    if ($base === '' || $base === '.' || $base === '..') {
        return false;
    }
    static $placeholders = [
        'placeholder.jpg',
        'placeholder.jpeg',
        'placeholder.png',
        'placeholder.webp',
        'placeholder.gif',
        'default.jpg',
        'default.png',
        'no-image.png',
        'no_image.png',
        'noimage.png',
        'nophoto.jpg',
        'none.jpg',
    ];
    return !in_array($base, $placeholders, true);
}

/**
 * Prefer main_image, then image ? only if the file looks real.
 */
function sales_document_advertise_pick_image_file(?string $mainImage, ?string $image = null): string
{
    foreach ([$mainImage, $image] as $candidate) {
        $file = trim((string) $candidate);
        if (sales_document_advertise_image_file_usable($file)) {
            return $file;
        }
    }
    return '';
}

/**
 * Build a public product image URL, or '' when no usable photo exists.
 */
function sales_document_advertise_product_image_url(int $productId, ?string $mainImage, ?string $image = null, string $size = 'large'): string
{
    $productId = max(0, $productId);
    $file = sales_document_advertise_pick_image_file($mainImage, $image);
    if ($productId <= 0 || $file === '') {
        return '';
    }
    if (function_exists('sales_load_stock_image_helpers')) {
        sales_load_stock_image_helpers();
    }
    if (function_exists('stock_product_list_image_url')) {
        return (string) stock_product_list_image_url($productId, $file, $size);
    }
    if (function_exists('sales_product_image_url')) {
        return (string) sales_product_image_url($productId, $file, $size);
    }
    if (function_exists('app_url')) {
        return (string) app_url(
            'stock/product_image.php?' . http_build_query([
                'product_id' => $productId,
                'size' => $size,
                'file' => basename($file),
            ])
        );
    }
    return '';
}

/**
 * Active catalogue products that have real photos (for advertise backfill).
 *
 * @param list<int> $excludeIds
 * @return list<array<string,mixed>>
 */
function sales_document_advertise_catalog_with_images(PDO $pdo, array $excludeIds = [], int $limit = 8): array
{
    $limit = max(1, min(24, $limit));
    $excludeIds = array_values(array_unique(array_filter(array_map('intval', $excludeIds), static fn($id) => $id > 0)));

    if (function_exists('sales_load_stock_image_helpers')) {
        sales_load_stock_image_helpers();
    }

    $cols = [];
    try {
        $cols = $pdo->query('SHOW COLUMNS FROM products')->fetchAll(PDO::FETCH_COLUMN) ?: [];
    } catch (Throwable $e) {
        $cols = [];
    }
    $has = static function (string $col) use ($cols): bool {
        return in_array($col, $cols, true);
    };

    $placeholderList = "'placeholder.jpg','placeholder.jpeg','placeholder.png','placeholder.webp','default.jpg','no-image.png','no_image.png'";
    $imageConds = [];
    if ($has('main_image')) {
        $imageConds[] = "(p.main_image IS NOT NULL AND TRIM(p.main_image) <> '' AND LOWER(TRIM(p.main_image)) NOT IN ({$placeholderList}))";
    }
    if ($has('image')) {
        $imageConds[] = "(p.image IS NOT NULL AND TRIM(p.image) <> '' AND LOWER(TRIM(p.image)) NOT IN ({$placeholderList}))";
    }
    if ($imageConds === []) {
        return [];
    }

    $where = ['(' . implode(' OR ', $imageConds) . ')'];
    if ($has('status')) {
        $where[] = "(p.status IS NULL OR p.status = '' OR LOWER(p.status) IN ('active','enabled','1'))";
    }
    if ($has('catalogue_visibility')) {
        $where[] = "(p.catalogue_visibility IS NULL OR p.catalogue_visibility = '' OR p.catalogue_visibility = 'visible')";
    }

    $params = [];
    if ($excludeIds !== []) {
        $where[] = 'p.id NOT IN (' . implode(',', array_fill(0, count($excludeIds), '?')) . ')';
        $params = $excludeIds;
    }

    $select = [
        'p.id',
        'p.name',
        $has('product_code') ? 'p.product_code' : "'' AS product_code",
        $has('description') ? 'p.description' : "'' AS description",
        $has('main_image') ? 'p.main_image' : 'NULL AS main_image',
        $has('image') ? 'p.image' : 'NULL AS image',
        $has('brand') ? 'p.brand' : "'' AS brand",
    ];
    $orderBy = $has('is_featured') ? 'p.is_featured DESC, p.id DESC' : 'p.id DESC';
    $fetchLimit = max($limit * 4, 24);
    $joinCat = $has('category_id') ? 'LEFT JOIN categories c ON c.id = p.category_id' : '';
    $select[] = $has('category_id') ? 'c.name AS category_name' : "'' AS category_name";

    $sql = 'SELECT ' . implode(', ', $select) . '
         FROM products p
         ' . $joinCat . '
         WHERE ' . implode(' AND ', $where) . '
         ORDER BY ' . $orderBy . '
         LIMIT ' . $fetchLimit;

    $rows = [];
    try {
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    } catch (Throwable $e) {
        $rows = [];
    }

    $out = [];
    foreach ($rows as $row) {
        if (count($out) >= $limit) {
            break;
        }
        $pid = (int) ($row['id'] ?? 0);
        $name = trim((string) ($row['name'] ?? ''));
        if ($pid <= 0 || $name === '') {
            continue;
        }
        $imageUrl = sales_document_advertise_product_image_url(
            $pid,
            (string) ($row['main_image'] ?? ''),
            (string) ($row['image'] ?? ''),
            'large'
        );
        if ($imageUrl === '') {
            continue;
        }
        if (function_exists('sales_document_advertise_clean_label')) {
            $name = sales_document_advertise_clean_label($name);
        }
        $description = trim((string) ($row['description'] ?? ''));
        if (mb_strlen($description) > 800) {
            $description = rtrim(mb_substr($description, 0, 800)) . '?';
        }
        $out[] = [
            'id' => $pid,
            'name' => $name,
            'product_code' => (string) ($row['product_code'] ?? ''),
            'brand' => trim((string) ($row['brand'] ?? '')),
            'description' => $description,
            'category_name' => (string) ($row['category_name'] ?? ''),
            'image_url' => $imageUrl,
        ];
    }

    return $out;
}

/**
 * Keep only slides with photos; top up from catalogue when the list is short.
 *
 * @param list<array<string,mixed>> $slides
 * @param list<int> $excludeIds
 * @return list<array<string,mixed>>
 */
function sales_document_advertise_ensure_imaged_products(PDO $pdo, array $slides, int $max = 8, array $excludeIds = []): array
{
    $max = max(1, min(24, $max));
    $kept = [];
    $seen = [];
    foreach ($slides as $row) {
        if (!is_array($row) || count($kept) >= $max) {
            continue;
        }
        $imageUrl = trim((string) ($row['image_url'] ?? ''));
        if ($imageUrl === '') {
            continue;
        }
        $id = (int) ($row['id'] ?? 0);
        $name = trim((string) ($row['name'] ?? ''));
        if ($name === '') {
            continue;
        }
        $key = $id > 0 ? 'id:' . $id : 'name:' . mb_strtolower($name);
        if (isset($seen[$key])) {
            continue;
        }
        $seen[$key] = true;
        $kept[] = $row;
        if ($id > 0) {
            $excludeIds[] = $id;
        }
    }

    if (count($kept) >= $max) {
        return array_slice($kept, 0, $max);
    }

    $need = $max - count($kept);
    $fill = sales_document_advertise_catalog_with_images($pdo, $excludeIds, $need);
    foreach ($fill as $row) {
        if (count($kept) >= $max) {
            break;
        }
        $id = (int) ($row['id'] ?? 0);
        $name = trim((string) ($row['name'] ?? ''));
        $key = $id > 0 ? 'id:' . $id : 'name:' . mb_strtolower($name);
        if (isset($seen[$key])) {
            continue;
        }
        $seen[$key] = true;
        $kept[] = $row;
    }

    return $kept;
}

/**
 * Clean product labels for public display when imports replaced dashes/? with '?'.
 */
function sales_document_advertise_clean_label(string $label): string
{
    $label = trim($label);
    if ($label === '') {
        return '';
    }

    // Imports often stored en-dash / x as '?': 6MM?32MM, 1M ? 2M ? 2.5MM, 11KV?33KV
    $label = preg_replace('/(?<=[\dA-Za-z])\s*\?\s*(?=[\dA-Za-z])/', '-', $label) ?? $label;
    // Broken UTF-8 replacement character
    $label = str_replace("\xEF\xBF\xBD", '-', $label);
    $label = preg_replace('/\s{2,}/', ' ', $label) ?? $label;

    return trim($label);
}

function sales_document_advertise_normalize_doc_type(string $docType): string
{
    $docType = strtolower(trim($docType));
    if (in_array($docType, ['quote', 'quotation', 'order', 'sales_order'], true)) {
        return 'quotation';
    }
    if ($docType === 'invoice') {
        return 'invoice';
    }

    return '';
}

function sales_document_advertise_token_ttl_days(): int
{
    return 180;
}

function sales_document_advertise_ensure_token(PDO $pdo, string $docType, int $docId, bool $rotate = false): string
{
    $docType = sales_document_advertise_normalize_doc_type($docType);
    if ($docType === '' || $docId <= 0) {
        return '';
    }
    sales_document_advertise_ensure_schema($pdo);

    try {
        $stmt = $pdo->prepare(
            'SELECT public_token, token_expires_at
             FROM sales_document_ads
             WHERE doc_type = ? AND doc_id = ?
             LIMIT 1'
        );
        $stmt->execute([$docType, $docId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC) ?: null;

        $existing = trim((string) ($row['public_token'] ?? ''));
        $expiresAt = trim((string) ($row['token_expires_at'] ?? ''));
        $stillValid = $existing !== ''
            && strlen($existing) >= 32
            && ($expiresAt === '' || strtotime($expiresAt) === false || strtotime($expiresAt) > time());

        if (!$rotate && $stillValid) {
            return $existing;
        }

        $token = bin2hex(random_bytes(24));
        $expires = date('Y-m-d H:i:s', time() + (sales_document_advertise_token_ttl_days() * 86400));

        if ($row) {
            $upd = $pdo->prepare(
                'UPDATE sales_document_ads
                 SET public_token = ?, token_expires_at = ?, updated_at = CURRENT_TIMESTAMP
                 WHERE doc_type = ? AND doc_id = ?'
            );
            $upd->execute([$token, $expires, $docType, $docId]);
        } else {
            $ins = $pdo->prepare(
                'INSERT INTO sales_document_ads (doc_type, doc_id, public_token, token_expires_at, product_inquiries_json)
                 VALUES (?, ?, ?, ?, NULL)'
            );
            $ins->execute([$docType, $docId, $token, $expires]);
        }

        return $token;
    } catch (Throwable $e) {
        return '';
    }
}

function sales_document_advertise_token_valid(PDO $pdo, string $docType, int $docId, string $token): bool
{
    $docType = sales_document_advertise_normalize_doc_type($docType);
    $token = trim($token);
    if ($docType === '' || $docId <= 0 || $token === '' || !preg_match('/^[a-f0-9]{32,64}$/i', $token)) {
        return false;
    }
    sales_document_advertise_ensure_schema($pdo);

    try {
        $stmt = $pdo->prepare(
            'SELECT public_token, token_expires_at
             FROM sales_document_ads
             WHERE doc_type = ? AND doc_id = ?
             LIMIT 1'
        );
        $stmt->execute([$docType, $docId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$row) {
            return false;
        }
        $stored = trim((string) ($row['public_token'] ?? ''));
        if ($stored === '' || !hash_equals($stored, $token)) {
            return false;
        }
        $expiresAt = trim((string) ($row['token_expires_at'] ?? ''));
        if ($expiresAt !== '') {
            $expTs = strtotime($expiresAt);
            if ($expTs !== false && $expTs < time()) {
                return false;
            }
        }

        return true;
    } catch (Throwable $e) {
        return false;
    }
}

function sales_document_advertise_form_nonce(string $docType, int $docId): string
{
    $secret = 'sales-doc-ad|' . (defined('APP_KEY') ? (string) APP_KEY : 'ultitech');
    $slot = (string) (int) floor(time() / 3600);
    return hash_hmac('sha256', $docType . '|' . $docId . '|' . $slot, $secret);
}

function sales_document_advertise_form_nonce_valid(string $docType, int $docId, string $nonce): bool
{
    $nonce = trim($nonce);
    if ($nonce === '') {
        return false;
    }
    $secret = 'sales-doc-ad|' . (defined('APP_KEY') ? (string) APP_KEY : 'ultitech');
    for ($i = 0; $i <= 2; $i++) {
        $slot = (string) (int) floor(time() / 3600) - $i;
        $expected = hash_hmac('sha256', $docType . '|' . $docId . '|' . $slot, $secret);
        if (hash_equals($expected, $nonce)) {
            return true;
        }
    }

    return false;
}

function sales_document_advertise_honeypot_tripped(array $post): bool
{
    return trim((string) ($post['sad_hp'] ?? '')) !== '';
}

/**
 * @return array{name:string,phone:string,website:string,logoUrl:string,currency:string}
 */
function sales_document_advertise_brand(): array
{
    $name = function_exists('getCompanySetting') ? trim((string) getCompanySetting('company_name', '')) : '';
    $phone = function_exists('getCompanySetting') ? trim((string) getCompanySetting('company_phone', '')) : '';
    $website = function_exists('getCompanySetting') ? trim((string) getCompanySetting('company_website', '')) : '';
    $currency = function_exists('getCompanySetting') ? trim((string) getCompanySetting('default_currency', 'TZS')) : 'TZS';
    $logoUrl = '';
    if (function_exists('getCompanyLogoUrl')) {
        $logoUrl = trim((string) getCompanyLogoUrl());
    }

    return [
        'name' => $name !== '' ? $name : 'Our company',
        'phone' => $phone,
        'website' => $website,
        'logoUrl' => $logoUrl,
        'currency' => $currency !== '' ? $currency : 'TZS',
    ];
}

/**
 * @return list<array<string,mixed>>
 */
function sales_document_advertise_load_items(PDO $pdo, string $docType, int $docId): array
{
    $docType = sales_document_advertise_normalize_doc_type($docType);
    if ($docType === '' || $docId <= 0) {
        return [];
    }

    $orderId = 0;
    $docNumber = '';
    $customerName = '';

    $resolveCustomerName = static function (PDO $db, $customerId): string {
        $customerId = (int) $customerId;
        if ($customerId <= 0) {
            return '';
        }
        try {
            $cStmt = $db->prepare(
                'SELECT company_name, contact_person, name
                 FROM customers
                 WHERE id = ?
                 LIMIT 1'
            );
            $cStmt->execute([$customerId]);
            $cRow = $cStmt->fetch(PDO::FETCH_ASSOC) ?: null;
            if (!is_array($cRow)) {
                return '';
            }
            foreach (['company_name', 'contact_person', 'name'] as $key) {
                $val = trim((string) ($cRow[$key] ?? ''));
                if ($val !== '') {
                    return $val;
                }
            }
        } catch (Throwable $e) {
            try {
                $cStmt = $db->prepare('SELECT * FROM customers WHERE id = ? LIMIT 1');
                $cStmt->execute([$customerId]);
                $cRow = $cStmt->fetch(PDO::FETCH_ASSOC) ?: null;
                if (is_array($cRow)) {
                    foreach (['company_name', 'contact_person', 'customer_name', 'name'] as $key) {
                        $val = trim((string) ($cRow[$key] ?? ''));
                        if ($val !== '') {
                            return $val;
                        }
                    }
                }
            } catch (Throwable $e2) {
                return '';
            }
        }

        return '';
    };

    try {
        if ($docType === 'invoice') {
            $stmt = $pdo->prepare('SELECT id, invoice_number, order_id, customer_id FROM invoices WHERE id = ? LIMIT 1');
            $stmt->execute([$docId]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
            if (!$row) {
                return [];
            }
            $orderId = (int) ($row['order_id'] ?? 0);
            $docNumber = trim((string) ($row['invoice_number'] ?? ''));
            $customerName = $resolveCustomerName($pdo, $row['customer_id'] ?? 0);

            // Prefer invoice_items when present.
            try {
                $chk = $pdo->query("SHOW TABLES LIKE 'invoice_items'");
                if ($chk && $chk->fetchColumn()) {
                    $itemStmt = $pdo->prepare(
                        'SELECT ii.*, p.name AS product_name, p.product_code, p.description AS product_description,
                                p.main_image, p.image, p.brand, p.category_id
                         FROM invoice_items ii
                         LEFT JOIN products p ON p.id = ii.product_id
                         WHERE ii.invoice_id = ?'
                    );
                    $itemStmt->execute([$docId]);
                    $items = $itemStmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
                    if ($items !== []) {
                        return [
                            '_meta' => [
                                'doc_number' => $docNumber,
                                'customer_name' => $customerName,
                                'order_id' => $orderId,
                            ],
                            'items' => $items,
                        ];
                    }
                }
            } catch (Throwable $e) {
                // fall through to order items
            }
        } else {
            $stmt = $pdo->prepare('SELECT id, order_number, customer_id FROM sales_orders WHERE id = ? LIMIT 1');
            $stmt->execute([$docId]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
            if (!$row) {
                return [];
            }
            $orderId = (int) ($row['id'] ?? 0);
            $docNumber = trim((string) ($row['order_number'] ?? ''));
            $customerName = $resolveCustomerName($pdo, $row['customer_id'] ?? 0);
        }

        if ($orderId <= 0) {
            return [
                '_meta' => [
                    'doc_number' => $docNumber,
                    'customer_name' => $customerName,
                    'order_id' => 0,
                ],
                'items' => [],
            ];
        }

        $hasMainImage = true;
        $hasImageCol = true;
        try {
            $pCols = $pdo->query('SHOW COLUMNS FROM products')->fetchAll(PDO::FETCH_COLUMN) ?: [];
            $hasMainImage = in_array('main_image', $pCols, true);
            $hasImageCol = in_array('image', $pCols, true);
        } catch (Throwable $e) {
            $hasMainImage = true;
            $hasImageCol = true;
        }

        $imageSelectParts = [];
        $imageSelectParts[] = $hasMainImage ? 'p.main_image' : 'NULL AS main_image';
        if ($hasImageCol) {
            $imageSelectParts[] = 'p.image';
        } elseif ($hasMainImage) {
            $imageSelectParts[] = 'NULL AS image';
        }
        $imageSelect = implode(', ', $imageSelectParts);

        $itemStmt = $pdo->prepare(
            "SELECT soi.*, p.name AS product_name, p.product_code, p.description AS product_description,
                    {$imageSelect}, p.brand
             FROM sales_order_items soi
             LEFT JOIN products p ON p.id = soi.product_id
             WHERE soi.order_id = ?"
        );
        $itemStmt->execute([$orderId]);
        $items = $itemStmt->fetchAll(PDO::FETCH_ASSOC) ?: [];

        return [
            '_meta' => [
                'doc_number' => $docNumber,
                'customer_name' => $customerName,
                'order_id' => $orderId,
            ],
            'items' => $items,
        ];
    } catch (Throwable $e) {
        return [];
    }
}

/**
 * @return array{ok:bool,error?:string,doc?:array<string,mixed>,items?:list<array<string,mixed>>,similar?:list<array<string,mixed>>,brand?:array<string,mixed>}
 */
function sales_document_advertise_load(PDO $pdo, string $docType, int $docId, string $token): array
{
    $docType = sales_document_advertise_normalize_doc_type($docType);
    if ($docType === '' || $docId <= 0 || !sales_document_advertise_token_valid($pdo, $docType, $docId, $token)) {
        return ['ok' => false, 'error' => 'This advertisement link is invalid or has expired.'];
    }

    $packed = sales_document_advertise_load_items($pdo, $docType, $docId);
    if ($packed === [] || !isset($packed['items'])) {
        // Distinguish missing doc vs empty items
        if ($docType === 'invoice') {
            $chk = $pdo->prepare('SELECT id FROM invoices WHERE id = ? LIMIT 1');
        } else {
            $chk = $pdo->prepare('SELECT id FROM sales_orders WHERE id = ? LIMIT 1');
        }
        $chk->execute([$docId]);
        if (!$chk->fetchColumn()) {
            return ['ok' => false, 'error' => 'Document not found.'];
        }
        $packed = [
            '_meta' => ['doc_number' => '', 'customer_name' => '', 'order_id' => 0],
            'items' => [],
        ];
    }

    $items = is_array($packed['items'] ?? null) ? $packed['items'] : [];
    $meta = is_array($packed['_meta'] ?? null) ? $packed['_meta'] : [];

    $productIds = [];
    foreach ($items as $item) {
        $pid = (int) ($item['product_id'] ?? 0);
        if ($pid > 0) {
            $productIds[] = $pid;
        }
    }
    $productIds = array_values(array_unique($productIds));

    sales_document_advertise_ensure_feedback_helpers();
    $similar = [];
    if (function_exists('deliveries_feedback_similar_products')) {
        $similar = deliveries_feedback_similar_products($pdo, $productIds, 6);
    }

    return [
        'ok' => true,
        'doc' => [
            'doc_type' => $docType,
            'doc_id' => $docId,
            'doc_number' => (string) ($meta['doc_number'] ?? ''),
            'customer_name' => (string) ($meta['customer_name'] ?? ''),
        ],
        'items' => $items,
        'similar' => is_array($similar) ? $similar : [],
        'brand' => sales_document_advertise_brand(),
    ];
}

/**
 * @return array{ok:bool,error?:string,inquiry?:array<string,mixed>,whatsapp_url?:string}
 */
function sales_document_advertise_save_inquiry(
    PDO $pdo,
    string $docType,
    int $docId,
    string $token,
    int $productId,
    string $productName,
    string $productCode,
    int $qty,
    string $message,
    string $companyPhone = ''
): array {
    $docType = sales_document_advertise_normalize_doc_type($docType);
    if (!sales_document_advertise_token_valid($pdo, $docType, $docId, $token)) {
        return ['ok' => false, 'error' => 'This advertisement link is invalid or has expired.'];
    }

    sales_document_advertise_ensure_feedback_helpers();

    $ip = function_exists('deliveries_feedback_client_ip')
        ? (string) deliveries_feedback_client_ip()
        : (string) ($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0');

    if (function_exists('deliveries_feedback_rate_allow')) {
        if (!deliveries_feedback_rate_allow('sad-inquiry-ip:' . $ip, 20, 3600)) {
            return ['ok' => false, 'error' => 'Too many requests. Please try again later.'];
        }
        if (!deliveries_feedback_rate_allow('sad-inquiry-doc:' . $docType . ':' . $docId, 30, 86400)) {
            return ['ok' => false, 'error' => 'Too many quote requests for this document.'];
        }
    }

    $sanitize = static function (string $text, int $max) {
        if (function_exists('deliveries_feedback_sanitize_user_text')) {
            return deliveries_feedback_sanitize_user_text($text, $max);
        }
        $text = trim(strip_tags($text));
        return mb_substr($text, 0, $max);
    };

    $productId = max(0, $productId);
    $productName = $sanitize($productName, 180);
    $productCode = $sanitize($productCode, 80);
    $message = $sanitize($message, 1000);
    $qty = max(1, min(9999, $qty));

    if ($productId > 0) {
        try {
            $pStmt = $pdo->prepare('SELECT name, product_code FROM products WHERE id = ? LIMIT 1');
            $pStmt->execute([$productId]);
            $prod = $pStmt->fetch(PDO::FETCH_ASSOC) ?: null;
            if (is_array($prod)) {
                $dbName = trim((string) ($prod['name'] ?? ''));
                $dbCode = trim((string) ($prod['product_code'] ?? ''));
                if ($dbName !== '') {
                    $productName = $dbName;
                }
                if ($dbCode !== '') {
                    $productCode = $dbCode;
                }
            }
        } catch (Throwable $e) {
            // keep client values
        }
    }

    if ($productName === '' && $productId <= 0) {
        return ['ok' => false, 'error' => 'Please choose a product first.'];
    }

    sales_document_advertise_ensure_schema($pdo);

    $inquiry = [
        'at' => date('c'),
        'product_id' => $productId,
        'product_name' => $productName,
        'product_code' => $productCode,
        'qty' => $qty,
        'message' => $message,
        'ip' => $ip,
    ];

    try {
        $stmt = $pdo->prepare(
            'SELECT product_inquiries_json FROM sales_document_ads WHERE doc_type = ? AND doc_id = ? LIMIT 1'
        );
        $stmt->execute([$docType, $docId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$row) {
            return ['ok' => false, 'error' => 'Advertisement session not found.'];
        }

        $list = json_decode((string) ($row['product_inquiries_json'] ?? '[]'), true);
        if (!is_array($list)) {
            $list = [];
        }
        if (count($list) >= 40) {
            return ['ok' => false, 'error' => 'This document has reached the inquiry limit.'];
        }
        $list[] = $inquiry;
        if (count($list) > 40) {
            $list = array_slice($list, -40);
        }

        $upd = $pdo->prepare(
            'UPDATE sales_document_ads SET product_inquiries_json = ?, updated_at = CURRENT_TIMESTAMP WHERE doc_type = ? AND doc_id = ?'
        );
        $upd->execute([json_encode($list, JSON_UNESCAPED_UNICODE), $docType, $docId]);
    } catch (Throwable $e) {
        return ['ok' => false, 'error' => 'Could not save your inquiry. Please try again.'];
    }

    $packed = sales_document_advertise_load_items($pdo, $docType, $docId);
    $meta = is_array($packed['_meta'] ?? null) ? $packed['_meta'] : [];
    $docNumber = trim((string) ($meta['doc_number'] ?? ''));
    $customerName = trim((string) ($meta['customer_name'] ?? 'Customer'));
    if ($customerName === '') {
        $customerName = 'Customer';
    }

    // Mirror into Website ? Quote requests + employee notifications (who / what / when).
    $quoteNumber = '';
    try {
        $qrLib = dirname(__DIR__) . '/quote-requests/includes/quote-requests-lib.php';
        if (is_file($qrLib)) {
            require_once $qrLib;
        }
        if (function_exists('salesQuoteRequestsInsert')) {
            $quoteNumber = 'QR-' . date('Ymd') . '-' . strtoupper(substr(bin2hex(random_bytes(3)), 0, 6));
            $createdAt = (string) ($inquiry['at'] ?? date('c'));
            $notesParts = [];
            if ($docNumber !== '') {
                $notesParts[] = ($docType === 'invoice' ? 'Invoice' : 'Quotation') . ' ' . $docNumber;
            }
            if ($message !== '') {
                $notesParts[] = $message;
            }
            salesQuoteRequestsInsert($pdo, [
                'quote_number' => $quoteNumber,
                'product_id' => $productId > 0 ? $productId : null,
                'product_sku' => $productCode,
                'product_name' => $productName !== '' ? $productName : 'Product',
                'quantity' => $qty,
                'customer_name' => $customerName,
                'customer_email' => '',
                'customer_phone' => '',
                'notes' => implode("\n", $notesParts),
                'payload' => [
                    'source' => 'document_advertise',
                    'doc_type' => $docType,
                    'doc_id' => $docId,
                    'doc_number' => $docNumber,
                    'product_id' => $productId,
                    'product_code' => $productCode,
                    'product_name' => $productName,
                    'quantity' => $qty,
                    'message' => $message,
                    'ip' => $ip,
                ],
                'source' => 'document_advertise',
                'status' => 'new',
                'created_at' => $createdAt,
            ]);
            if (function_exists('salesQuoteRequestsNotifyNew')) {
                salesQuoteRequestsNotifyNew($quoteNumber, $customerName, 1, $pdo, [
                    'product_id' => $productId,
                    'product_name' => $productName !== '' ? $productName : 'Product',
                    'quantity' => $qty,
                    'when' => $createdAt,
                    'source' => 'document_advertise',
                    'title' => 'New QR quote request',
                    'doc_type' => $docType,
                    'doc_id' => $docId,
                ]);
            }
        }
    } catch (Throwable $e) {
        error_log('document advertise quote sync: ' . $e->getMessage());
    }

    $label = $docType === 'invoice' ? 'invoice' : 'quotation';
    $waText = "Hi, I'd like a price for *{$productName}* from the {$label} product page"
        . ($docNumber !== '' ? " ({$docNumber})" : '')
        . ".\nCustomer: {$customerName}\nQty: {$qty}";
    if ($message !== '') {
        $waText .= "\nNote: {$message}";
    }
    $waText .= "\nPlease send the price / quote.";

    $whatsappUrl = '';
    $digits = preg_replace('/\D+/', '', $companyPhone) ?? '';
    if ($digits !== '') {
        if (strlen($digits) === 10 && str_starts_with($digits, '0')) {
            $digits = '255' . substr($digits, 1);
        }
        $whatsappUrl = 'https://wa.me/' . $digits . '?text=' . rawurlencode($waText);
    }

    return [
        'ok' => true,
        'inquiry' => $inquiry,
        'whatsapp_url' => $whatsappUrl,
        'quote_number' => $quoteNumber,
    ];
}

/**
 * Resolve the sales order id for an advertised invoice / quotation.
 */
function sales_document_advertise_resolve_order_id(PDO $pdo, string $docType, int $docId): int
{
    $docType = sales_document_advertise_normalize_doc_type($docType);
    if ($docType === '' || $docId <= 0) {
        return 0;
    }

    try {
        if ($docType === 'quotation') {
            return $docId;
        }
        $stmt = $pdo->prepare('SELECT order_id FROM invoices WHERE id = ? LIMIT 1');
        $stmt->execute([$docId]);
        return max(0, (int) ($stmt->fetchColumn() ?: 0));
    } catch (Throwable $e) {
        return 0;
    }
}

/**
 * Find or create the delivery note linked to this advertised document's sales order.
 *
 * @return array{ok:bool,note_id?:int,error?:string}
 */
function sales_document_advertise_ensure_delivery_note(PDO $pdo, string $docType, int $docId): array
{
    $orderId = sales_document_advertise_resolve_order_id($pdo, $docType, $docId);
    if ($orderId <= 0) {
        return ['ok' => false, 'error' => 'No sales order is linked to this document yet.'];
    }

    try {
        $existing = $pdo->prepare('SELECT id FROM delivery_notes WHERE order_id = ? ORDER BY id DESC LIMIT 1');
        $existing->execute([$orderId]);
        $noteId = (int) ($existing->fetchColumn() ?: 0);
        if ($noteId > 0) {
            return ['ok' => true, 'note_id' => $noteId];
        }
    } catch (Throwable $e) {
        return ['ok' => false, 'error' => 'Could not look up the delivery note.'];
    }

    try {
        $stmtOrder = $pdo->prepare('SELECT * FROM sales_orders WHERE id = ? LIMIT 1');
        $stmtOrder->execute([$orderId]);
        $order = $stmtOrder->fetch(PDO::FETCH_ASSOC);
        if (!$order) {
            return ['ok' => false, 'error' => 'Sales order not found.'];
        }

        $stmtCust = $pdo->prepare('SELECT * FROM customers WHERE id = ? LIMIT 1');
        $stmtCust->execute([(int) ($order['customer_id'] ?? 0)]);
        $customer = $stmtCust->fetch(PDO::FETCH_ASSOC) ?: [];

        $stmtItems = $pdo->prepare(
            'SELECT soi.*, p.product_code, p.name AS product_name, COALESCE(p.main_image, p.image) AS main_image,
                    p.id AS product_id, soi.description AS item_description
             FROM sales_order_items soi
             LEFT JOIN products p ON soi.product_id = p.id
             WHERE soi.order_id = ?'
        );
        $stmtItems->execute([$orderId]);
        $items = $stmtItems->fetchAll(PDO::FETCH_ASSOC) ?: [];

        $deliveryItemsMap = [];
        foreach ($items as $item) {
            $pid = $item['product_id'] ?? '0';
            $rawDesc = !empty($item['item_description']) ? $item['item_description'] : ($item['product_name'] ?? 'Unknown Item');
            $desc = trim((string) preg_replace('/\s+/', ' ', str_replace('&nbsp;', ' ', (string) $rawDesc)));
            $key = $pid . '_' . md5(strtolower($desc));
            if (isset($deliveryItemsMap[$key])) {
                $deliveryItemsMap[$key]['qty'] += (float) ($item['quantity'] ?? 0);
            } else {
                $deliveryItemsMap[$key] = [
                    'sku' => $item['product_code'] ?? '',
                    'description' => $desc,
                    'qty' => (float) ($item['quantity'] ?? 0),
                    'unit' => $item['unit'] ?? 'pckge',
                    'product_id' => $item['product_id'] ?? null,
                    'main_image' => $item['main_image'] ?? '',
                ];
            }
        }

        $noteNumber = 'DN-' . date('y') . str_pad((string) $orderId, 4, '0', STR_PAD_LEFT);
        $customerName = trim((string) ($customer['company_name'] ?? $customer['name'] ?? 'Customer'));
        if ($customerName === '') {
            $customerName = 'Customer';
        }
        $deliveryAddress = trim((string) ($customer['address'] ?? $order['address'] ?? ''));
        $customerPhone = trim((string) ($customer['phone'] ?? $customer['mobile'] ?? ''));
        $createdBy = (int) ($order['created_by'] ?? 0);
        if ($createdBy <= 0) {
            $createdBy = 1;
        }

        $ins = $pdo->prepare(
            'INSERT INTO delivery_notes
             (note_number, customer_name, customer_phone, delivery_address, delivery_date, items_json, created_by, order_id)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?)'
        );
        $ins->execute([
            $noteNumber,
            $customerName,
            $customerPhone,
            $deliveryAddress,
            date('Y-m-d'),
            json_encode(array_values($deliveryItemsMap), JSON_UNESCAPED_UNICODE),
            $createdBy,
            $orderId,
        ]);
        $noteId = (int) $pdo->lastInsertId();
        if ($noteId <= 0) {
            return ['ok' => false, 'error' => 'Could not create the delivery note.'];
        }

        return ['ok' => true, 'note_id' => $noteId];
    } catch (Throwable $e) {
        return ['ok' => false, 'error' => 'Could not prepare the delivery note.'];
    }
}

/**
 * Public delivery-note URL for the advertise page (same token gate).
 */
function sales_document_advertise_delivery_note_url(
    string $docType,
    int $docId,
    string $token,
    ?PDO $pdo = null,
    bool $absoluteForPhone = false
): string {
    $docType = sales_document_advertise_normalize_doc_type($docType);
    $token = trim($token);
    if ($docType === '' || $docId <= 0 || $token === '') {
        return '';
    }

    $db = $pdo;
    if (!($db instanceof PDO) && isset($GLOBALS['pdo']) && $GLOBALS['pdo'] instanceof PDO) {
        $db = $GLOBALS['pdo'];
    }
    if ($db instanceof PDO && function_exists('sales_pdo')) {
        try {
            $salesDb = sales_pdo();
            if ($salesDb instanceof PDO) {
                $db = $salesDb;
            }
        } catch (Throwable $e) {
            // keep $db
        }
    }
    if (!($db instanceof PDO)) {
        return '';
    }

    if (sales_document_advertise_resolve_order_id($db, $docType, $docId) <= 0) {
        return '';
    }

    $query = [
        'doc' => $docType,
        'id' => $docId,
        't' => $token,
        'module' => 'sales',
    ];

    $slug = '';
    if (function_exists('getRequestedCompanySlug')) {
        $slug = strtolower(trim((string) getRequestedCompanySlug()));
    }
    if ($slug === '' && !empty($_GET['company_slug'])) {
        $slug = strtolower(trim((string) $_GET['company_slug']));
    }
    if ($slug === '' && !empty($_SESSION['company_slug'])) {
        $slug = strtolower(trim((string) $_SESSION['company_slug']));
    }
    if ($slug !== '') {
        $query['company_slug'] = $slug;
    }

    $path = 'modules/sales/document_delivery_note.php';
    if ($slug !== '' && function_exists('company_url')) {
        $url = (string) company_url($path, $slug);
        $url .= (strpos($url, '?') !== false ? '&' : '?') . http_build_query($query);
    } elseif (function_exists('app_url')) {
        $url = (string) app_url('/' . $path . '?' . http_build_query($query));
    } else {
        $url = '/' . $path . '?' . http_build_query($query);
    }

    if ($absoluteForPhone && function_exists('deliveries_feedback_absolute_url')) {
        sales_document_advertise_ensure_feedback_helpers();
        $absolute = trim((string) deliveries_feedback_absolute_url($url));
        if ($absolute !== '') {
            return $absolute;
        }
    }

    return $url;
}

/**
 * Build a staff preview URL from the newest invoice (else quotation) so settings can open the ad page.
 */
function sales_document_advertise_preview_url(?PDO $pdo = null): string
{
    $db = $pdo;
    if (!($db instanceof PDO) && isset($GLOBALS['pdo']) && $GLOBALS['pdo'] instanceof PDO) {
        $db = $GLOBALS['pdo'];
    }
    if ($db instanceof PDO && function_exists('sales_pdo')) {
        try {
            $salesDb = sales_pdo();
            if ($salesDb instanceof PDO) {
                $db = $salesDb;
            }
        } catch (Throwable $e) {
            // keep $db
        }
    }
    if (!($db instanceof PDO)) {
        return '';
    }

    try {
        $invId = (int) $db->query('SELECT id FROM invoices ORDER BY id DESC LIMIT 1')->fetchColumn();
        if ($invId > 0) {
            // Same-origin for staff browser preview (do not rewrite localhost ? live host).
            return sales_document_advertise_public_url('invoice', $invId, $db, false);
        }
    } catch (Throwable $e) {
        // try quotations
    }

    try {
        $ordId = (int) $db->query('SELECT id FROM sales_orders ORDER BY id DESC LIMIT 1')->fetchColumn();
        if ($ordId > 0) {
            return sales_document_advertise_public_url('quotation', $ordId, $db, false);
        }
    } catch (Throwable $e) {
        return '';
    }

    return '';
}

/**
 * @param bool $absoluteForPhone When true, force a phone-scannable absolute URL (printed QR).
 */
function sales_document_advertise_public_url(string $docType, int $docId, ?PDO $pdo = null, bool $absoluteForPhone = true): string
{
    $docType = sales_document_advertise_normalize_doc_type($docType);
    if ($docType === '' || $docId <= 0) {
        return '';
    }

    $db = $pdo;
    if (!($db instanceof PDO) && isset($GLOBALS['pdo']) && $GLOBALS['pdo'] instanceof PDO) {
        $db = $GLOBALS['pdo'];
    }
    if ($db instanceof PDO && function_exists('sales_pdo')) {
        try {
            $salesDb = sales_pdo();
            if ($salesDb instanceof PDO) {
                $db = $salesDb;
            }
        } catch (Throwable $e) {
            // keep $db
        }
    }

    $token = ($db instanceof PDO)
        ? sales_document_advertise_ensure_token($db, $docType, $docId)
        : '';
    if ($token === '') {
        return '';
    }

    $query = [
        'doc' => $docType,
        'id' => $docId,
        't' => $token,
        'module' => 'sales',
    ];

    $slug = '';
    if (function_exists('getRequestedCompanySlug')) {
        $slug = strtolower(trim((string) getRequestedCompanySlug()));
    }
    if ($slug === '' && !empty($_SESSION['company_slug'])) {
        $slug = strtolower(trim((string) $_SESSION['company_slug']));
    }
    if ($slug === '' && function_exists('currentCompanyId') && function_exists('getCompanyById')) {
        $cid = (int) (currentCompanyId() ?? 0);
        if ($cid > 0) {
            $co = getCompanyById($cid);
            if (is_array($co)) {
                $slug = strtolower(trim((string) ($co['company_slug'] ?? $co['slug'] ?? '')));
            }
        }
    }
    // Always stamp tenant slug when known ? public page needs it to switch DB.
    if ($slug !== '') {
        $query['company_slug'] = $slug;
    }

    $path = 'modules/sales/document_advertise.php';
    if ($slug !== '' && function_exists('company_url')) {
        $url = (string) company_url($path, $slug);
        $url .= (strpos($url, '?') !== false ? '&' : '?') . http_build_query($query);
    } elseif (function_exists('app_url')) {
        $url = (string) app_url('/' . $path . '?' . http_build_query($query));
    } else {
        $url = '/' . $path . '?' . http_build_query($query);
    }

    if ($absoluteForPhone) {
        if (function_exists('deliveries_feedback_absolute_url')) {
            sales_document_advertise_ensure_feedback_helpers();
            $absolute = trim((string) deliveries_feedback_absolute_url($url));
            if ($absolute !== '') {
                return $absolute;
            }
        }

        if (!preg_match('#^https?://#i', $url)) {
            $host = trim((string) ($_SERVER['HTTP_HOST'] ?? 'localhost'));
            $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off');
            $url = ($https ? 'https' : 'http') . '://' . $host . '/' . ltrim($url, '/');
        }
    }

    return $url;
}
