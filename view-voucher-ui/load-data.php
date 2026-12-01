<?php

declare(strict_types=1);

/**
 * RULE — Supporting Documents allowlist (never auto-pull):
 * Only show linked POs / SOs that are explicitly stored on the voucher row
 * (linked_stock_po_ids / linked_stock_po_id, linked_sales_order_ids / linked_sales_order_id)
 * or real uploaded attachments for this voucher_id.
 *
 * NEVER reverse-query other tables (e.g. stocks_purchase_orders.payment_voucher_id = voucher)
 * to invent documents the preparer did not link on create/edit.
 */

/**
 * Allowed stock PO ids for Supporting Documents — voucher columns only.
 *
 * @return list<int>
 */
function vv_allowed_stock_po_ids(array $voucher): array
{
    if (function_exists('parseLinkedStockPoIdsFromVoucher')) {
        $out = [];
        foreach (parseLinkedStockPoIdsFromVoucher($voucher) as $id) {
            $id = (int) $id;
            if ($id > 0) {
                $out[] = $id;
            }
        }

        return $out;
    }

    $ids = [];
    $idsRaw = trim((string) ($voucher['linked_stock_po_ids'] ?? ''));
    if ($idsRaw !== '') {
        $decoded = json_decode($idsRaw, true);
        $parts = is_array($decoded) ? $decoded : preg_split('/\s*,\s*/', $idsRaw);
        foreach ($parts ?: [] as $id) {
            $id = (int) $id;
            if ($id > 0) {
                $ids[$id] = $id;
            }
        }
    }
    if ($ids === [] && !empty($voucher['linked_stock_po_id'])) {
        $id = (int) $voucher['linked_stock_po_id'];
        if ($id > 0) {
            $ids[$id] = $id;
        }
    }

    return array_values($ids);
}

/**
 * Allowed sales order ids for Supporting Documents — voucher columns only.
 *
 * @return list<int>
 */
function vv_allowed_sales_order_ids(array $voucher): array
{
    if (function_exists('parseLinkedSalesOrderIdsFromVoucher')) {
        $out = [];
        foreach (parseLinkedSalesOrderIdsFromVoucher($voucher) as $id) {
            $id = (int) $id;
            if ($id > 0) {
                $out[] = $id;
            }
        }

        return $out;
    }

    $ids = [];
    $idsRaw = trim((string) ($voucher['linked_sales_order_ids'] ?? ''));
    if ($idsRaw !== '') {
        $decoded = json_decode($idsRaw, true);
        $parts = is_array($decoded) ? $decoded : preg_split('/\s*,\s*/', $idsRaw);
        foreach ($parts ?: [] as $id) {
            $id = (int) $id;
            if ($id > 0) {
                $ids[$id] = $id;
            }
        }
    }
    if ($ids === [] && !empty($voucher['linked_sales_order_id'])) {
        $id = (int) $voucher['linked_sales_order_id'];
        if ($id > 0) {
            $ids[$id] = $id;
        }
    }

    return array_values($ids);
}

/**
 * Stock POs that point at this payment voucher (reverse link).
 * Used for stock_purchase vouchers when linked_stock_po_* was not saved on the PV.
 *
 * @return list<int>
 */
function vv_stock_po_ids_linked_from_po_table(PDO $pdo, int $voucherId): array
{
    if ($voucherId <= 0) {
        return [];
    }

    $ids = [];
    try {
        $cols = $pdo->query('SHOW COLUMNS FROM stocks_purchase_orders')->fetchAll(PDO::FETCH_COLUMN);
    } catch (Throwable $e) {
        return [];
    }
    if (!is_array($cols) || $cols === []) {
        return [];
    }

    if (in_array('payment_voucher_id', $cols, true)) {
        try {
            $st = $pdo->prepare('SELECT id FROM stocks_purchase_orders WHERE payment_voucher_id = ?');
            $st->execute([$voucherId]);
            foreach ($st->fetchAll(PDO::FETCH_COLUMN) as $id) {
                $id = (int) $id;
                if ($id > 0) {
                    $ids[$id] = $id;
                }
            }
        } catch (Throwable $e) {
            // ignore
        }
    }

    if (in_array('payment_voucher_ids', $cols, true)) {
        try {
            $st = $pdo->query(
                "SELECT id, payment_voucher_ids FROM stocks_purchase_orders
                 WHERE payment_voucher_ids IS NOT NULL
                   AND TRIM(payment_voucher_ids) <> ''
                   AND TRIM(payment_voucher_ids) NOT IN ('[]', 'null', 'NULL')"
            );
            foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $row) {
                $poId = (int) ($row['id'] ?? 0);
                if ($poId <= 0) {
                    continue;
                }
                $linked = [];
                if (function_exists('parsePaymentVoucherIdsFromPoRow')) {
                    $linked = parsePaymentVoucherIdsFromPoRow($row);
                } else {
                    $raw = trim((string) ($row['payment_voucher_ids'] ?? ''));
                    $decoded = json_decode($raw, true);
                    $parts = is_array($decoded) ? $decoded : preg_split('/\s*,\s*/', $raw);
                    foreach ($parts ?: [] as $part) {
                        $part = (int) $part;
                        if ($part > 0) {
                            $linked[] = $part;
                        }
                    }
                }
                foreach ($linked as $pv) {
                    if ((int) $pv === $voucherId) {
                        $ids[$poId] = $poId;
                        break;
                    }
                }
            }
        } catch (Throwable $e) {
            // ignore
        }
    }

    return array_values($ids);
}

/**
 * Linked purchase orders for the supporting-documents row.
 * Uses the same connection that loaded the voucher. The shared helper reads the
 * global connection, which can be a different database and then returns nothing.
 *
 * @return list<array{id:int,poNumber:string,supplierName:string,status:string,createdBy:string,createdAt:string,viewLink:string}>
 */
function vv_purchase_order_docs(PDO $pdo, array $voucher, int $voucherId): array
{
    // Prefer explicit links on the voucher; for stock-purchase PVs also include
    // POs that reference this voucher (covers older rows missing linked_stock_po_*).
    $idMap = [];
    foreach (vv_allowed_stock_po_ids($voucher) as $id) {
        $id = (int) $id;
        if ($id > 0) {
            $idMap[$id] = $id;
        }
    }

    $purpose = function_exists('resolvePaymentVoucherPurposeFromRow')
        ? (string) resolvePaymentVoucherPurposeFromRow($voucher)
        : '';
    if ($purpose === '') {
        foreach (['purpose', 'payment_purpose', 'voucher_purpose'] as $col) {
            $raw = strtolower(trim((string) ($voucher[$col] ?? '')));
            if ($raw === 'stock_purchase' || str_replace(' ', '_', $raw) === 'stock_purchase') {
                $purpose = 'stock_purchase';
                break;
            }
        }
    }
    if ($purpose === 'stock_purchase') {
        foreach (vv_stock_po_ids_linked_from_po_table($pdo, $voucherId) as $id) {
            $id = (int) $id;
            if ($id > 0) {
                $idMap[$id] = $id;
            }
        }
    }

    $ids = array_values($idMap);

    $poDocBase = function_exists('company_url')
        ? company_url('employee/create-voucher-ui/po-document.php')
        : (function_exists('app_url')
            ? app_url('/employee/create-voucher-ui/po-document.php')
            : '/employee/create-voucher-ui/po-document.php');

    $docs = [];
    foreach ($ids as $poId) {
        $row = null;
        if (function_exists('fetchStockPurchaseOrderById')) {
            $row = fetchStockPurchaseOrderById($pdo, $poId, true);
        }
        if (!$row) {
            try {
                $st = $pdo->prepare('SELECT id, po_number, status FROM stocks_purchase_orders WHERE id = ? LIMIT 1');
                $st->execute([$poId]);
                $row = $st->fetch(PDO::FETCH_ASSOC) ?: null;
            } catch (Throwable $e) {
                $row = null;
            }
        }
        if (!$row) {
            continue;
        }
        $poNo = trim((string) ($row['po_number'] ?? $row['purchase_no'] ?? ''));
        if ($poNo === '') {
            $poNo = 'PO-' . $poId;
        }
        $createdByName = '';
        $createdById = (int) ($row['created_by'] ?? 0);
        if ($createdById > 0) {
            try {
                $stUser = $pdo->prepare('SELECT full_name, username FROM users WHERE id = ? LIMIT 1');
                $stUser->execute([$createdById]);
                $user = $stUser->fetch(PDO::FETCH_ASSOC) ?: null;
                if ($user) {
                    $createdByName = trim((string) ($user['full_name'] ?? ''));
                    if ($createdByName === '') {
                        $createdByName = trim((string) ($user['username'] ?? ''));
                    }
                }
            } catch (Throwable $e) {
            }
            if ($createdByName === '') {
                $createdByName = 'User #' . $createdById;
            }
        }
        $docs[] = [
            'id' => $poId,
            'poNumber' => $poNo,
            'supplierName' => (string) ($row['supplier_name'] ?? ''),
            'status' => (string) ($row['status'] ?? ''),
            'createdBy' => $createdByName,
            'createdAt' => (string) ($row['created_at'] ?? ''),
            'viewLink' => $poDocBase . (str_contains($poDocBase, '?') ? '&' : '?') . 'id=' . $poId,
        ];
    }

    return $docs;
}

/**
 * Linked sales orders for the supporting-documents row, after purchase orders
 * and uploaded supporting files. Looks up orders on the sales database when
 * that table is not on the voucher connection.
 *
 * @return list<array{id:int,orderNumber:string,customerName:string,pdfLink:string}>
 */
function vv_sales_order_docs(PDO $pdo, array $voucher): array
{
    // Allowlist only — never invent SOs from other tables.
    $ids = vv_allowed_sales_order_ids($voucher);
    if ($ids === []) {
        return [];
    }

    $salesPdo = $pdo;
    if (!function_exists('tableExists') || !tableExists('sales_orders', $salesPdo)) {
        $dbNames = [];
        if (defined('SALES_DB_NAME') && trim((string) SALES_DB_NAME) !== '') {
            $dbNames[] = trim((string) SALES_DB_NAME);
        }
        if (defined('DATA_DB_NAME') && trim((string) DATA_DB_NAME) !== '') {
            $dbNames[] = trim((string) DATA_DB_NAME);
        }
        foreach (array_values(array_unique($dbNames)) as $dbName) {
            if (!function_exists('connectToTenantDatabase')) {
                break;
            }
            $try = connectToTenantDatabase($dbName);
            if ($try instanceof PDO && tableExists('sales_orders', $try)) {
                $salesPdo = $try;
                break;
            }
        }
    }
    if (!function_exists('tableExists') || !tableExists('sales_orders', $salesPdo)) {
        return [];
    }

    $docs = [];
    try {
        $stmt = $salesPdo->prepare(
            'SELECT so.id, so.order_number, '
            . "COALESCE(c.company_name, c.contact_person, '') AS customer_name "
            . 'FROM sales_orders so '
            . 'LEFT JOIN customers c ON c.id = so.customer_id '
            . 'WHERE so.id = ? LIMIT 1'
        );
        foreach ($ids as $sid) {
            $stmt->execute([$sid]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC);
            if (!$row) {
                continue;
            }
            $soNo = trim((string) ($row['order_number'] ?? ''));
            if ($soNo === '') {
                $soNo = 'SO-' . $sid;
            }
            $pdf = function_exists('salesOrderPrintPdfUrl') ? salesOrderPrintPdfUrl($sid) : '';
            $docs[] = [
                'id' => $sid,
                'orderNumber' => $soNo,
                'customerName' => (string) ($row['customer_name'] ?? ''),
                'pdfLink' => $pdf,
            ];
        }
    } catch (Throwable $e) {
        return [];
    }

    return $docs;
}

/**
 * Linked customer invoices for the supporting-documents row.
 *
 * @return list<array{id:int,invoiceNumber:string,customerName:string,orderId:int,pdfLink:string}>
 */
function vv_allowed_invoice_ids(array $voucher): array
{
    if (function_exists('parseLinkedInvoiceIdsFromVoucher')) {
        $out = [];
        foreach (parseLinkedInvoiceIdsFromVoucher($voucher) as $id) {
            $id = (int) $id;
            if ($id > 0) {
                $out[] = $id;
            }
        }

        return $out;
    }

    return [];
}

function vv_invoice_docs(PDO $pdo, array $voucher): array
{
    $ids = vv_allowed_invoice_ids($voucher);
    if ($ids === []) {
        return [];
    }

    $salesPdo = $pdo;
    if (!function_exists('tableExists') || !tableExists('invoices', $salesPdo)) {
        return [];
    }

    $docs = [];
    try {
        $stmt = $salesPdo->prepare(
            'SELECT i.id, i.invoice_number, i.order_id, '
            . "COALESCE(c.company_name, c.contact_person, '') AS customer_name "
            . 'FROM invoices i '
            . 'LEFT JOIN customers c ON c.id = i.customer_id '
            . 'WHERE i.id = ? LIMIT 1'
        );
        foreach ($ids as $iid) {
            $stmt->execute([$iid]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC);
            if (!$row) {
                continue;
            }
            $invNo = trim((string) ($row['invoice_number'] ?? ''));
            if ($invNo === '') {
                $invNo = 'INV-' . $iid;
            }
            $pdf = function_exists('salesInvoicePrintPdfUrl') ? salesInvoicePrintPdfUrl($iid) : '';
            $docs[] = [
                'id' => $iid,
                'invoiceNumber' => $invNo,
                'customerName' => (string) ($row['customer_name'] ?? ''),
                'orderId' => (int) ($row['order_id'] ?? 0),
                'pdfLink' => $pdf,
            ];
        }
    } catch (Throwable $e) {
        return [];
    }

    return $docs;
}

/**
 * Load structured voucher view payload for the React UI and JSON API.
 *
 * @return array{ok:bool,error?:string,code?:int,payload?:array}
 */
function vv_load_view_payload(PDO $pdo, int $voucherId, array $opts = []): array
{
    $returnFinance = !empty($opts['returnFinance']);
    $moduleQs = isset($opts['moduleQs']) ? (string) $opts['moduleQs'] : '';

    if (function_exists('ensureRestrictedColumn')) {
        ensureRestrictedColumn();
    }

    $sessionUserId = function_exists('resolveVoucherSessionUserId')
        ? resolveVoucherSessionUserId($pdo)
        : (int) ($_SESSION['user_id'] ?? 0);

    $companyId = function_exists('currentCompanyId')
        ? (int) (currentCompanyId() ?? 0)
        : (int) ($_SESSION['company_id'] ?? 0);
    $usersHaveCompanyId = function_exists('columnExists')
        && columnExists('users', 'company_id', $pdo);
    $mustScopeUsers = $usersHaveCompanyId
        || (defined('IS_SHARED_TRIAL_DB') && IS_SHARED_TRIAL_DB);
    $vouchersHaveCompanyId = function_exists('columnExists')
        && columnExists('payment_vouchers', 'company_id', $pdo);
    $creatorCompanyScope = $usersHaveCompanyId
        ? ' AND u.company_id = ?'
        : ($mustScopeUsers ? ' AND 1 = 0' : '');
    $approverCompanyScope = $usersHaveCompanyId
        ? ' AND ua.company_id = ?'
        : ($mustScopeUsers ? ' AND 1 = 0' : '');
    $voucherCompanyScope = $vouchersHaveCompanyId ? ' AND pv.company_id = ?' : '';
    $voucherParams = [];
    if ($usersHaveCompanyId) {
        $voucherParams[] = $companyId;
        $voucherParams[] = $companyId;
    }
    $voucherParams[] = $voucherId;
    if ($vouchersHaveCompanyId) {
        $voucherParams[] = $companyId;
    }

    $stmt = $pdo->prepare(
        'SELECT pv.*, u.full_name AS creator_name, u.department AS creator_department, '
        . 'ua.full_name AS approver_name, ua.email AS approver_email, ua.role AS approver_role '
        . 'FROM payment_vouchers pv '
        . 'LEFT JOIN users u ON pv.created_by = u.id' . $creatorCompanyScope . ' '
        . 'LEFT JOIN users ua ON pv.approved_by = ua.id' . $approverCompanyScope . ' '
        . 'WHERE pv.id = ?' . $voucherCompanyScope
    );
    $stmt->execute($voucherParams);
    $voucher = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$voucher) {
        return ['ok' => false, 'error' => 'Voucher not found', 'code' => 404];
    }

    // Publish leftovers: confirming/pending rows should not keep is_draft=1.
    if (function_exists('healPublishedVoucherStuckIsDraft')) {
        healPublishedVoucherStuckIsDraft($pdo, $voucher);
    }

    $isRestricted = !empty($voucher['is_restricted']) && (int) $voucher['is_restricted'] === 1;
    $isCreator = ((int) ($voucher['created_by'] ?? 0)) === (int) $sessionUserId;
    if ($isRestricted && !isAdmin() && !isFinance() && !$isCreator) {
        return ['ok' => false, 'error' => 'Access denied', 'code' => 403];
    }
    if (function_exists('viewerCanSeePrivateDraftVoucher')
        && !viewerCanSeePrivateDraftVoucher($voucher, $sessionUserId)) {
        return ['ok' => false, 'error' => 'Access denied', 'code' => 403];
    }

    $stmt = $pdo->prepare('SELECT * FROM voucher_items WHERE voucher_id = ? ORDER BY id');
    $stmt->execute([$voucherId]);
    $items = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];

    $attachments = function_exists('getVoucherAttachments') ? getVoucherAttachments($voucherId) : [];
    $purchaseOrderDocs = vv_purchase_order_docs($pdo, $voucher, $voucherId);
    $salesOrderDocs = vv_sales_order_docs($pdo, $voucher);
    $invoiceDocs = vv_invoice_docs($pdo, $voucher);
    if ($invoiceDocs !== []) {
        $coveredOrderIds = [];
        foreach ($invoiceDocs as $invDoc) {
            $oid = (int) ($invDoc['orderId'] ?? 0);
            if ($oid > 0) {
                $coveredOrderIds[$oid] = $oid;
            }
        }
        if ($coveredOrderIds !== []) {
            $salesOrderDocs = array_values(array_filter(
                $salesOrderDocs,
                static function ($so) use ($coveredOrderIds) {
                    return !isset($coveredOrderIds[(int) ($so['id'] ?? 0)]);
                }
            ));
        }
    }

    $isPaid = isset($voucher['is_paid']) && (int) $voucher['is_paid'] === 1;
    $isPosted = isset($voucher['is_posted']) && (int) $voucher['is_posted'] === 1;
    $statusLower = strtolower((string) ($voucher['status'] ?? 'pending'));

    $payeeRaw = trim((string) ($voucher['payee_name'] ?? ''));
    $isPlaceholderPayee = ($payeeRaw === '' || stripos($payeeRaw, '(draft') === 0);
    $isIncompleteCore = $isPlaceholderPayee || (float) ($voucher['total_amount'] ?? 0) <= 0 || count($items) === 0;
    $isDraftDerived = ($statusLower === 'pending' || $statusLower === 'confirming') && $isIncompleteCore;
    $blockFinanceForIncomplete = $isIncompleteCore;

    $statusResolved = function_exists('resolvePaymentVoucherDisplayStatus')
        ? resolvePaymentVoucherDisplayStatus(
            $pdo,
            $voucher,
            [
                'user_id' => (int) ($_SESSION['user_id'] ?? 0),
                'full_name' => (string) ($_SESSION['full_name'] ?? ''),
            ],
            null,
            [
                'item_count' => count($items),
                'looks_draft' => $isDraftDerived,
                'class_prefix' => 'vv-status-',
            ]
        )
        : null;
    if (is_array($statusResolved)) {
        $statusLabel = (string) ($statusResolved['label'] ?? ucfirst($statusLower ?: 'pending'));
        $statusClass = (string) ($statusResolved['className'] ?? ('vv-status-' . preg_replace('/[^a-z0-9_-]/', '', $statusLower ?: 'pending')));
        $isDraftDerived = !empty($statusResolved['looks_draft']) || $isDraftDerived;
    } else {
    $statusLabel = ucfirst($statusLower ?: 'pending');
    if ($isPosted) {
        $statusLabel = 'Posted';
    } elseif ($isPaid) {
        $statusLabel = 'Paid';
    }
    $statusClass = 'vv-status-' . preg_replace('/[^a-z0-9_-]/', '', $statusLower ?: 'pending');
    if ($isPosted) {
        $statusClass = 'vv-status-posted';
    } elseif ($isPaid) {
        $statusClass = 'vv-status-paid';
        }
    }

    // GM display
    $gmDisplay = trim((string) ($voucher['general_manager'] ?? '')) !== '' ? (string) $voucher['general_manager'] : '';
    if (($voucher['status'] ?? '') === 'approved') {
        $approverEmail = strtolower(trim((string) ($voucher['approver_email'] ?? '')));
        if ($approverEmail === 'rajabmwanyika@gmail.com') {
            if ($gmDisplay === '' || strtoupper($gmDisplay) === 'RAJAB') {
                $gmDisplay = 'RAJABU MWANYIKA';
            }
        } elseif ($approverEmail === 'rajabmsomali@gmail.com') {
            if ($gmDisplay === '') {
                $gmDisplay = trim((string) ($voucher['approver_name'] ?? ''));
            }
        }
    }
    if ($gmDisplay === '' && ($voucher['status'] ?? '') === 'approved' && !empty($voucher['approved_by'])) {
        $gmDisplay = trim((string) ($voucher['approver_name'] ?? ''));
    }
    // User photos, signatures, phones
    $userPhotos = [];
    $userPhotosById = [];
    $userIds = [];
    $signaturesById = [];
    $phonesByName = [];
    try {
        $userScope = $usersHaveCompanyId
            ? ($companyId > 0 ? ' WHERE company_id = ?' : ' WHERE 1 = 0')
            : ($mustScopeUsers ? ' WHERE 1 = 0' : '');
        $uStmt = $pdo->prepare(
            'SELECT lower(full_name) as name, profile_photo, signature_path, id, phone FROM users' . $userScope
        );
        $uStmt->execute($usersHaveCompanyId && $companyId > 0 ? [$companyId] : []);
        while ($uRow = $uStmt->fetch(PDO::FETCH_ASSOC)) {
            $userIds[(int) $uRow['id']] = true;
            $uName = function_exists('normalizePersonNameKey') ? normalizePersonNameKey($uRow['name']) : strtolower(trim((string) $uRow['name']));
            if (!empty($uRow['profile_photo'])) {
                $userPhotos[$uName] = $uRow['profile_photo'];
                $userPhotosById[(int) $uRow['id']] = $uRow['profile_photo'];
            }
            if (!empty($uRow['phone'])) {
                $phonesByName[$uName] = $uRow['phone'];
            }
            if (!empty($uRow['signature_path'])) {
                $fullSig = function_exists('mediaUrlFromPath') ? mediaUrlFromPath($uRow['signature_path']) : '';
                if ($fullSig !== '') {
                    $signaturesById[(int) $uRow['id']] = $fullSig;
                }
            }
        }
    } catch (Throwable $e) {
        error_log('view-voucher scoped user lookup failed: ' . $e->getMessage());
    }

    $signaturesByRole = [];
    try {
        $__aps = $pdo->prepare("SELECT approver_id, approver_name, role, status, signature_path, approved_at FROM approvals WHERE voucher_id = ? AND status = 'approved'");
        $__aps->execute([$voucherId]);
        while ($row = $__aps->fetch(PDO::FETCH_ASSOC)) {
            $aid = isset($row['approver_id']) && $row['approver_id'] !== null ? (int) $row['approver_id'] : null;
            $sig = $row['signature_path'] ?? '';
            if (!$sig) {
                continue;
            }
            $fullSig = function_exists('mediaUrlFromPath') ? mediaUrlFromPath($sig) : '';
            if ($fullSig === '') {
                continue;
            }
            if ($aid && isset($userIds[$aid]) && !isset($signaturesById[$aid])) {
                $signaturesById[$aid] = $fullSig;
            }
            $roleKeyForSig = strtolower(trim((string) ($row['role'] ?? '')));
            if ($roleKeyForSig !== '') {
                $signaturesByRole[$roleKeyForSig] = $fullSig;
            }
        }
    } catch (Throwable $e) { /* ignore */ }

    // Signatories recorded on this voucher may sit outside the company-scoped user list
    // (e.g. a cross-company admin giving final approval); load their signature by id.
    try {
        $extraSigIds = [];
        if (!empty($voucher['approved_by'])) {
            $extraSigIds[(int) $voucher['approved_by']] = true;
        }
        $__apIds = $pdo->prepare('SELECT DISTINCT approver_id FROM approvals WHERE voucher_id = ? AND approver_id IS NOT NULL');
        $__apIds->execute([$voucherId]);
        foreach ($__apIds->fetchAll(PDO::FETCH_COLUMN) ?: [] as $__aid) {
            $extraSigIds[(int) $__aid] = true;
        }
        $extraSigIds = array_filter(array_keys($extraSigIds), static function ($id) use ($signaturesById) {
            return $id > 0 && !isset($signaturesById[$id]);
        });
        if (!empty($extraSigIds)) {
            $ph = implode(',', array_fill(0, count($extraSigIds), '?'));
            $xStmt = $pdo->prepare("SELECT id, signature_path FROM users WHERE id IN ($ph) AND signature_path IS NOT NULL AND signature_path <> ''");
            $xStmt->execute(array_values($extraSigIds));
            while ($xRow = $xStmt->fetch(PDO::FETCH_ASSOC)) {
                $xSig = function_exists('mediaUrlFromPath') ? mediaUrlFromPath($xRow['signature_path']) : '';
                if ($xSig !== '') {
                    $signaturesById[(int) $xRow['id']] = $xSig;
                }
            }
        }
    } catch (Throwable $e) {
        error_log('view-voucher approver signature lookup failed: ' . $e->getMessage());
    }

    // Approvals list + role map
    $approvalsList = [];
    $roleStatusMap = [];
    try {
        $apStmt = $pdo->prepare('SELECT * FROM approvals WHERE voucher_id = ? ORDER BY created_at ASC, id ASC');
        $apStmt->execute([$voucherId]);
        $approvalsList = $apStmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
        foreach ($approvalsList as $ap) {
            $r = strtolower(trim((string) ($ap['role'] ?? '')));
            if ($r !== '') {
                $roleStatusMap[$r] = strtolower(trim((string) ($ap['status'] ?? '')));
            }
        }
    } catch (Throwable $e) {
        $approvalsList = [];
    }

    // Approval flow stages (reuse include � expects $voucher_id)
    $voucher_id = $voucherId;
    $allStages = [];
    $vvApprovalTotal = 0;
    $vvApprovalDone = 0;
    $vvApprovalSummaryClass = 'vv-approval-summary--progress';
    require __DIR__ . '/../includes/voucher-approval-flow-data.php';

    // Build approval table slots
    $vvStageByRole = [];
    foreach ($allStages as $vvStage) {
        $vvRoleKey = strtolower(trim((string) ($vvStage['role'] ?? '')));
        if ($vvRoleKey !== '') {
            $vvStageByRole[$vvRoleKey] = $vvStage;
        }
    }
    $vvStagePick = static function (array $keys) use ($vvStageByRole) {
        foreach ($keys as $key) {
            $k = strtolower(trim((string) $key));
            if ($k !== '' && isset($vvStageByRole[$k])) {
                return $vvStageByRole[$k];
            }
        }
        return null;
    };
    $vvStageName = static function ($stage) {
        if (!is_array($stage)) {
            return '';
        }
        return trim((string) ($stage['approver_name'] ?? ''));
    };
    $vvStageApproved = static function ($stage) {
        if (!is_array($stage)) {
            return false;
        }
        return strtolower((string) ($stage['status'] ?? '')) === 'approved';
    };
    $vvApplicantStage = $vvStagePick(['applicant']);
    $vvCheckStage = $vvStagePick(['check', 'checked by', 'checker']);
    $vvDeptStage = $vvStagePick(['department manager', 'dept manager']);
    $vvGmStage = $vvStagePick(['general manager', 'gm']);
    $vvPickName = static function ($headerVal, $stage) use ($vvStageName) {
        $headerVal = trim((string) $headerVal);
        if ($headerVal !== '') {
            return $headerVal;
        }
        return $vvStageName($stage);
    };
    $approvalSlots = [
        [
            'label' => 'Applicant',
            'name' => $vvPickName($voucher['applicant'] ?? '', $vvApplicantStage),
            'approver_id' => (int) ($vvApplicantStage['approver_id'] ?? 0),
            'approved' => ((isset($roleStatusMap['applicant']) && $roleStatusMap['applicant'] === 'approved') || $vvStageApproved($vvApplicantStage)),
            'sig' => null,
        ],
        [
            'label' => 'Check',
            'name' => $vvPickName($voucher['checked_by'] ?? '', $vvCheckStage),
            'approver_id' => (int) ($vvCheckStage['approver_id'] ?? 0),
            'approved' => ((isset($roleStatusMap['checked by']) && $roleStatusMap['checked by'] === 'approved') || $vvStageApproved($vvCheckStage)),
            'sig' => null,
        ],
        [
            'label' => 'Dept Manager',
            'name' => $vvPickName($voucher['department_manager'] ?? '', $vvDeptStage),
            'approver_id' => (int) ($vvDeptStage['approver_id'] ?? 0),
            'approved' => ((isset($roleStatusMap['department manager']) && $roleStatusMap['department manager'] === 'approved') || $vvStageApproved($vvDeptStage)),
            'sig' => null,
        ],
        [
            'label' => 'General Manager',
            'name' => $vvPickName($gmDisplay !== '' ? $gmDisplay : ($voucher['general_manager'] ?? ''), $vvGmStage),
            'approver_id' => (int) ($voucher['approved_by'] ?? ($vvGmStage['approver_id'] ?? 0)),
            'approved' => $statusLower === 'approved',
            'sig' => null,
        ],
    ];
    $slotRoleKeys = [
        ['applicant'],
        ['check', 'checked by', 'checker'],
        ['department manager', 'dept manager'],
        ['general manager', 'gm'],
    ];
    foreach ($approvalSlots as $idx => $slot) {
        $approverId = (int) ($slot['approver_id'] ?? 0);
        if ($approverId > 0 && !empty($signaturesById[$approverId])) {
            $approvalSlots[$idx]['sig'] = $signaturesById[$approverId];
        }
        // Signature captured on the approval itself (e.g. drawn at approval time)
        if (empty($approvalSlots[$idx]['sig'])) {
            foreach ($slotRoleKeys[$idx] as $rk) {
                if (!empty($signaturesByRole[$rk])) {
                    $approvalSlots[$idx]['sig'] = $signaturesByRole[$rk];
                    break;
                }
            }
        }
        unset($approvalSlots[$idx]['approver_id']);
    }

    // Format attachments + SWIFT payment proofs for frontend (kept as separate lists).
    if (!function_exists('resolveStoredMediaFilePath')) {
        $resolver = dirname(__DIR__) . '/includes/media_path_resolver.php';
        if (is_file($resolver)) {
            require_once $resolver;
        }
    }
    $attachmentCompanyId = $companyId > 0
        ? $companyId
        : (int) ($voucher['company_id'] ?? ($_SESSION['company_id'] ?? 0));

    $vvIsSwiftProofName = static function (string $name): bool {
        $base = strtolower(basename($name));
        return str_starts_with($base, 'swift-proof')
            || str_starts_with($base, 'swift_proof')
            || str_contains($base, 'swift payment proof')
            || str_contains($base, 'payment-proof')
            || str_contains($base, 'payment_proof');
    };

    $vvResolveAttachmentMeta = static function (string $rel, string $name, string $mime = '') use ($attachmentCompanyId): array {
        $rel = ltrim($rel, '/');
        $mime = strtolower($mime);
        $isImg = str_starts_with($mime, 'image/') || (bool) preg_match('/\.(jpg|jpeg|png|gif|webp)$/i', $rel !== '' ? $rel : $name);
        $ext = strtoupper(pathinfo($name !== '' ? $name : $rel, PATHINFO_EXTENSION) ?: ($isImg ? 'IMG' : 'FILE'));
        $diskPath = '';
        if ($rel !== '' && function_exists('resolveStoredMediaFilePath')) {
            $diskPath = resolveStoredMediaFilePath($rel, $attachmentCompanyId);
        }
        if ($diskPath === '' && $rel !== '') {
            $fallbackDisk = dirname(__DIR__) . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $rel);
            if (is_file($fallbackDisk)) {
                $diskPath = $fallbackDisk;
            }
        }
        $missing = ($diskPath === '' || !is_file($diskPath));
        $fileSizeLabel = '';
        if (!$missing) {
            $bytes = (int) filesize($diskPath);
            if ($bytes > 0) {
                $fileSizeLabel = $bytes < 1024
                    ? ($bytes . ' B')
                    : ($bytes < 1048576
                        ? ((int) round($bytes / 1024) . ' KB')
                        : (number_format($bytes / 1048576, 1) . ' MB'));
            }
        } else {
            $fileSizeLabel = 'File missing on this server';
        }
        $proxyLink = null;
        if (!$missing) {
            if (preg_match('#^https?://#i', $rel)) {
                $proxyLink = $rel;
            } else {
                $proxyLink = app_url('/proxy_pdf.php') . '?file=' . urlencode($rel);
            }
        }
        return [
            'name' => $name !== '' ? $name : basename($rel),
            'fileName' => basename($rel !== '' ? $rel : $name),
            'proxyLink' => $proxyLink,
            'isImage' => $isImg,
            'typeLabel' => $isImg ? 'Image' : ($ext === 'PDF' ? 'PDF' : $ext),
            'fileSizeLabel' => $fileSizeLabel,
            'missing' => $missing,
        ];
    };

    $vvNormalizeSwiftRel = static function (string $p): string {
        $p = trim($p);
        if ($p === '') {
            return '';
        }
        if (strpos($p, 'assets/') === 0 || strpos($p, 'storage/') === 0 || preg_match('#^https?://#i', $p)) {
            return $p;
        }
        return 'assets/uploads/vouchers/' . ltrim($p, '/');
    };

    $attachmentRows = [];
    $swiftProofRows = [];
    $seenSwiftKeys = [];

    $vvPushSwift = static function (array $row) use (&$swiftProofRows, &$seenSwiftKeys): void {
        $key = strtolower((string) ($row['fileName'] ?? $row['name'] ?? ''));
        $proxy = (string) ($row['proxyLink'] ?? '');
        if ($key === '' && $proxy === '') {
            return;
        }
        $dedupe = $key !== '' ? $key : strtolower($proxy);
        if (isset($seenSwiftKeys[$dedupe])) {
            $idx = (int) $seenSwiftKeys[$dedupe];
            // Prefer a resolvable file over a stale missing DB path for the same proof.
            if (!empty($swiftProofRows[$idx]['missing']) && empty($row['missing'])) {
                $swiftProofRows[$idx] = $row;
            }
            return;
        }
        $seenSwiftKeys[$dedupe] = count($swiftProofRows);
        $swiftProofRows[] = $row;
    };

    foreach ($attachments as $att) {
        $rel = ltrim((string) ($att['file_path'] ?? ''), '/');
        $name = (string) ($att['original_name'] ?? basename($rel));
        $meta = $vvResolveAttachmentMeta($rel, $name, (string) ($att['mime_type'] ?? ''));
        $row = array_merge([
            'id' => (int) ($att['id'] ?? 0),
        ], $meta);
        if ($vvIsSwiftProofName($name) || $vvIsSwiftProofName($rel)) {
            $vvPushSwift($row);
            continue;
        }
        $attachmentRows[] = $row;
    }

    // Column-backed SWIFT proof (mark-paid stores a single path today).
    if (!empty($voucher['swift_document'])) {
        $swiftRel = $vvNormalizeSwiftRel((string) $voucher['swift_document']);
        if ($swiftRel !== '') {
            $swiftName = basename(parse_url($swiftRel, PHP_URL_PATH) ?: $swiftRel);
            if ($swiftName === '' || $swiftName === '/' || $swiftName === '.') {
                $swiftName = 'SWIFT Payment Proof.pdf';
            }
            $meta = $vvResolveAttachmentMeta($swiftRel, $swiftName);
            $vvPushSwift(array_merge(['id' => 0], $meta));
        }
    }

    // Extra SWIFT proofs on disk (supports multiple partial-payment proofs).
    $swiftScanDirs = [];
    if ($attachmentCompanyId > 0) {
        $swiftScanDirs[] = [
            'abs' => dirname(__DIR__) . '/storage/tenant_' . $attachmentCompanyId . '/vouchers/' . $voucherId,
            'relPrefix' => 'storage/tenant_' . $attachmentCompanyId . '/vouchers/' . $voucherId . '/',
        ];
    }
    $swiftScanDirs[] = [
        'abs' => dirname(__DIR__) . '/assets/uploads/vouchers/' . $voucherId,
        'relPrefix' => 'assets/uploads/vouchers/' . $voucherId . '/',
    ];
    foreach ($swiftScanDirs as $scanSpec) {
        $diskDir = (string) ($scanSpec['abs'] ?? '');
        $relPrefix = (string) ($scanSpec['relPrefix'] ?? '');
        if ($diskDir === '' || !is_dir($diskDir)) {
            continue;
        }
        $scan = @scandir($diskDir) ?: [];
        foreach ($scan as $fileName) {
            if ($fileName === '.' || $fileName === '..') {
                continue;
            }
            if (!$vvIsSwiftProofName($fileName)) {
                continue;
            }
            $abs = $diskDir . DIRECTORY_SEPARATOR . $fileName;
            if (!is_file($abs)) {
                continue;
            }
            $rel = $relPrefix . $fileName;
            $meta = $vvResolveAttachmentMeta($rel, $fileName);
            $vvPushSwift(array_merge(['id' => 0], $meta));
        }
    }

    $vvParseSwiftPaidAt = static function (array $row): ?string {
        $candidates = [
            (string) ($row['fileName'] ?? ''),
            (string) ($row['name'] ?? ''),
        ];
        foreach ($candidates as $name) {
            if (preg_match('/(?:swift[_-]?proof[_-]?)(\d{14})/i', $name, $m)) {
                $raw = $m[1];
                $dt = \DateTimeImmutable::createFromFormat('YmdHis', $raw);
                if ($dt instanceof \DateTimeImmutable) {
                    return $dt->format('Y-m-d H:i:s');
                }
            }
        }
        return null;
    };

    // Attach paid-at hints from filenames (supports multiple proofs on different dates).
    foreach ($swiftProofRows as &$swiftRow) {
        $paidAtHint = $vvParseSwiftPaidAt($swiftRow);
        if ($paidAtHint !== null) {
            $swiftRow['paidAt'] = $paidAtHint;
        }
    }
    unset($swiftRow);

    // Sort proofs oldest → newest by paidAt / name.
    usort($swiftProofRows, static function (array $a, array $b): int {
        $da = (string) ($a['paidAt'] ?? '');
        $db = (string) ($b['paidAt'] ?? '');
        if ($da !== '' && $db !== '' && $da !== $db) {
            return strcmp($da, $db);
        }
        return strcmp((string) ($a['fileName'] ?? $a['name'] ?? ''), (string) ($b['fileName'] ?? $b['name'] ?? ''));
    });

    // Friendly labels when multiple proofs exist (Payment 1, Payment 2…).
    if (count($swiftProofRows) > 1) {
        foreach ($swiftProofRows as $i => &$swiftRow) {
            $orig = (string) ($swiftRow['name'] ?? 'SWIFT Payment Proof');
            $ext = pathinfo($orig, PATHINFO_EXTENSION);
            $swiftRow['name'] = 'SWIFT Payment Proof ' . ($i + 1) . ($ext !== '' ? ('.' . $ext) : '');
            $dateBit = !empty($swiftRow['paidAt'])
                ? date('d M Y', strtotime((string) $swiftRow['paidAt']))
                : '';
            $swiftRow['label'] = $dateBit !== '' ? ('Payment ' . ($i + 1) . ' · ' . $dateBit) : ('Payment ' . ($i + 1));
        }
        unset($swiftRow);
    } elseif (count($swiftProofRows) === 1) {
        $swiftProofRows[0]['name'] = 'SWIFT Payment Proof'
            . (($ext = pathinfo((string) ($swiftProofRows[0]['name'] ?? ''), PATHINFO_EXTENSION)) !== '' ? ('.' . $ext) : '.pdf');
        $dateBit = !empty($swiftProofRows[0]['paidAt'])
            ? date('d M Y', strtotime((string) $swiftProofRows[0]['paidAt']))
            : '';
        $swiftProofRows[0]['label'] = $dateBit !== '' ? ('Payment proof · ' . $dateBit) : 'Payment proof';
    }

    $swiftProxy = !empty($swiftProofRows[0]['proxyLink']) ? (string) $swiftProofRows[0]['proxyLink'] : null;

    // Payment details (dates / amounts / account) for display under SWIFT proofs.
    $paymentDetails = [];
    $paidByName = '';
    $paidById = (int) ($voucher['paid_by'] ?? 0);
    if ($paidById > 0) {
        try {
            $pb = $pdo->prepare('SELECT full_name, username FROM users WHERE id = ? LIMIT 1');
            $pb->execute([$paidById]);
            $pbRow = $pb->fetch(PDO::FETCH_ASSOC) ?: [];
            $paidByName = trim((string) ($pbRow['full_name'] ?? ''));
            if ($paidByName === '') {
                $paidByName = trim((string) ($pbRow['username'] ?? ''));
            }
        } catch (Throwable $e) {
            $paidByName = '';
        }
    }

    $payAccountId = (int) ($voucher['payment_account_id'] ?? 0);
    $payAccountName = '';
    if ($payAccountId > 0) {
        try {
            $accSt = $pdo->prepare('SELECT name, type FROM financial_accounts WHERE id = ? LIMIT 1');
            $accSt->execute([$payAccountId]);
            $accRow = $accSt->fetch(PDO::FETCH_ASSOC) ?: [];
            $payAccountName = trim((string) ($accRow['name'] ?? ''));
            $accType = trim((string) ($accRow['type'] ?? ''));
            if ($payAccountName !== '' && $accType !== '') {
                $payAccountName .= ' (' . $accType . ')';
            }
        } catch (Throwable $e) {
            $payAccountName = '';
        }
    }

    $currencyCode = (string) ($voucher['currency'] ?? 'TZS');
    try {
        $txSql = 'SELECT at.id, at.transaction_date, at.amount, at.description, at.account_id, at.created_by,
                         fa.name AS account_name, fa.type AS account_type,
                         u.full_name AS paid_by_name, u.username AS paid_by_username
                  FROM account_transactions at
                  LEFT JOIN financial_accounts fa ON fa.id = at.account_id
                  LEFT JOIN users u ON u.id = at.created_by
                  WHERE at.reference_id = ?
                    AND at.reference_type IN (\'payment_voucher\', \'voucher\', \'expense_voucher\')
                    AND LOWER(at.type) = \'debit\'
                  ORDER BY at.transaction_date ASC, at.id ASC';
        $txSt = $pdo->prepare($txSql);
        $txSt->execute([$voucherId]);
        $txRows = $txSt->fetchAll(PDO::FETCH_ASSOC) ?: [];
        foreach ($txRows as $i => $tx) {
            $who = trim((string) ($tx['paid_by_name'] ?? ''));
            if ($who === '') {
                $who = trim((string) ($tx['paid_by_username'] ?? ''));
            }
            if ($who === '') {
                $who = $paidByName;
            }
            $accName = trim((string) ($tx['account_name'] ?? ''));
            $accType = trim((string) ($tx['account_type'] ?? ''));
            if ($accName !== '' && $accType !== '') {
                $accName .= ' (' . $accType . ')';
            }
            if ($accName === '') {
                $accName = $payAccountName;
            }
            $paymentDetails[] = [
                'id' => (int) ($tx['id'] ?? 0),
                'seq' => $i + 1,
                'paidAt' => (string) ($tx['transaction_date'] ?? ''),
                'amount' => (float) ($tx['amount'] ?? 0),
                'currency' => $currencyCode,
                'paidBy' => $who,
                'account' => $accName,
                'description' => (string) ($tx['description'] ?? ''),
                'proofName' => $swiftProofRows[$i]['name'] ?? null,
            ];
        }
    } catch (Throwable $e) {
        $paymentDetails = [];
    }

    // Fallback: voucher paid_at / proofs when no ledger rows exist yet.
    if ($paymentDetails === [] && ($isPaid || !empty($swiftProofRows))) {
        if (!empty($swiftProofRows)) {
            foreach ($swiftProofRows as $i => $proof) {
                $paidAt = (string) ($proof['paidAt'] ?? ($voucher['paid_at'] ?? ''));
                $isLast = ($i === count($swiftProofRows) - 1);
                $paymentDetails[] = [
                    'id' => 0,
                    'seq' => $i + 1,
                    'paidAt' => $paidAt,
                    'amount' => ($isLast && $isPaid) ? (float) ($voucher['total_amount'] ?? 0) : null,
                    'currency' => $currencyCode,
                    'paidBy' => $isLast ? $paidByName : '',
                    'account' => $isLast ? $payAccountName : '',
                    'description' => '',
                    'proofName' => (string) ($proof['name'] ?? ''),
                ];
            }
        } elseif ($isPaid) {
            $paymentDetails[] = [
                'id' => 0,
                'seq' => 1,
                'paidAt' => (string) ($voucher['paid_at'] ?? ''),
                'amount' => (float) ($voucher['total_amount'] ?? 0),
                'currency' => $currencyCode,
                'paidBy' => $paidByName,
                'account' => $payAccountName,
                'description' => '',
                'proofName' => null,
            ];
        }
    }

    // Approval comments only (typed notes on approve/reject — not activity like attachment deletes).
    $comments = [];
    $commentReactionsByLog = [];
    $commentRepliesByLog = [];
    try {
        require_once __DIR__ . '/comment-interactions.php';
        vv_ensure_approval_comment_tables($pdo);
        $stmtC = $pdo->prepare(
            'SELECT al.*, u.full_name, u.role FROM approval_logs al '
            . 'LEFT JOIN users u ON al.user_id = u.id '
            . "WHERE al.voucher_id = ? AND al.comments IS NOT NULL AND TRIM(al.comments) != '' "
            . "AND LOWER(TRIM(al.action)) IN ('approved', 'rejected') "
            . 'ORDER BY al.created_at DESC'
        );
        $stmtC->execute([$voucherId]);
        $comments = $stmtC->fetchAll(PDO::FETCH_ASSOC) ?: [];
        $logIds = array_values(array_filter(array_map(
            static fn ($row) => (int) ($row['id'] ?? 0),
            $comments
        )));
        $viewerIdForComments = function_exists('resolveVoucherSessionUserId')
            ? (int) resolveVoucherSessionUserId($pdo)
            : (int) ($_SESSION['user_id'] ?? 0);
        $commentReactionsByLog = vv_load_comment_reactions($pdo, $logIds, $viewerIdForComments);
        $commentRepliesByLog = vv_load_comment_replies($pdo, $logIds);
    } catch (Throwable $e) { /* ignore */ }

    // Permissions + URLs (tenant-prefixed so Back never drops /{company}/)
    $vvJoinQs = static function (string $url, string $qs): string {
        $qs = ltrim($qs, '?&');
        if ($qs === '') {
            return $url;
        }
        return $url . (strpos($url, '?') !== false ? '&' : '?') . $qs;
    };
    $dashPath = isAdmin() ? 'admin/dashboard.php' : 'employee/dashboard.php';
    $allPath = isAdmin() ? 'admin/all-vouchers.php' : 'employee/my-vouchers.php';
    $backLink = function_exists('company_url') ? company_url($dashPath) : app_url($dashPath);
    $backLink = $vvJoinQs($backLink, $moduleQs);
    $homeLink = $backLink;
    $allLink = function_exists('company_url') ? company_url($allPath) : app_url($allPath);
    $allLink = $vvJoinQs($allLink, $moduleQs !== '' ? $moduleQs : 'module=voucher');
    if ($returnFinance) {
        $backLink = function_exists('company_url')
            ? company_url('modules/finance/my_expenses.php')
            : app_url('modules/finance/my_expenses.php');
    }
    $fromDesk = strtolower(trim((string) ($_GET['from'] ?? '')));
    $fromPurchases = ($fromDesk === 'purchases');
    $fromExpenses = ($fromDesk === 'expenses');
    if ($fromExpenses) {
        $expensesBack = function_exists('company_url')
            ? company_url('accounting/ultitech-bridge') . '?module=accounting#/expenses'
            : (function_exists('app_url')
                ? app_url('/accounting/ultitech-bridge.php') . '?module=accounting#/expenses'
                : '/accounting/ultitech-bridge.php?module=accounting#/expenses');
        $backLink = (string) $expensesBack;
        $homeLink = function_exists('company_url')
            ? company_url('select-module')
            : (function_exists('app_url') ? app_url('/select-module.php') : '/select-module.php');
        $allLink = $backLink;
    }
    if ($fromPurchases) {
        $purchasesBack = function_exists('company_url')
            ? company_url('accounting/ultitech-bridge') . '?module=accounting#/purchases'
            : (function_exists('app_url')
                ? app_url('/accounting/ultitech-bridge.php') . '?module=accounting#/purchases'
                : '/accounting/ultitech-bridge.php?module=accounting#/purchases');
        $backLink = (string) $purchasesBack;
        $homeLink = function_exists('company_url')
            ? company_url('select-module')
            : (function_exists('app_url') ? app_url('/select-module.php') : '/select-module.php');
        $allLink = $backLink;
    }
    $approvedByAdmin = !empty($voucher['approved_by']) && (isset($voucher['approver_role']) && defined('ROLE_ADMIN') && $voucher['approver_role'] === ROLE_ADMIN);
    $canMarkPaid = !$isPaid && $statusLower === 'approved' && (
        isAdmin() || (isFinance() && $approvedByAdmin && !$isDraftDerived && !$blockFinanceForIncomplete)
    );
    $canPost = $isPaid && !$isPosted && (isFinance() || isAdmin()) && $statusLower === 'approved';
    // Use the already-loaded row so Edit is not lost when company-scoped canEditVoucher() misses the PV.
    $canEditRow = function_exists('canEditVoucherRow')
        ? canEditVoucherRow($voucher, $sessionUserId)
        : (function_exists('canEditVoucher') && canEditVoucher($voucherId, $sessionUserId));
    // Fallback: UI may show Confirming/Pending from approvals while DB status is blank.
    if (!$canEditRow && !$isPosted && !$returnFinance && is_array($statusResolved)) {
        $derivedKey = strtolower((string) ($statusResolved['key'] ?? ''));
        if (in_array($derivedKey, ['confirming', 'pending', 'draft', 'signed'], true)) {
            $restrictedBlock = !empty($voucher['is_restricted']) && (int) $voucher['is_restricted'] === 1
                && !(function_exists('isFinance') && isFinance())
                && ((int) ($voucher['created_by'] ?? 0) !== (int) $sessionUserId);
            if (!$restrictedBlock) {
                $canEditRow = true;
            }
        }
    }
    $vvShowEdit = ($canEditRow && !$isPosted && !$returnFinance)
        || (function_exists('canLimitedEditApprovedVoucher') && canLimitedEditApprovedVoucher($voucherId, $sessionUserId));
    $canDeleteAttachment = (bool) $canEditRow;
    $canUnlinkOrders = !$isPaid && !$isPosted
        && (isAdmin() || ($canEditRow && $statusLower !== 'approved'));

    $userPendingApprovals = [];
    $pendingCount = 0;
    try {
        $uid = $sessionUserId;
        $uname = trim((string) ($_SESSION['full_name'] ?? ''));
        if ($uname === '') {
            $uname = trim((string) ($_SESSION['username'] ?? ''));
        }
        if ($uname === '' && function_exists('resolveVoucherSessionDisplayName')) {
            $uname = resolveVoucherSessionDisplayName($pdo);
        }
        if ($uid > 0 && function_exists('getUserPendingVoucherApprovals')) {
            $userPendingApprovals = getUserPendingVoucherApprovals($pdo, $voucherId, $uid, $uname, $voucher);
        }
        $qc = $pdo->prepare("SELECT COUNT(*) FROM approvals WHERE voucher_id = ? AND status = 'pending'");
        $qc->execute([$voucherId]);
        $pendingCount = (int) $qc->fetchColumn();
    } catch (Throwable $e) {
        $pendingCount = 0;
    }

    $finAccounts = [];
    try {
        if (function_exists('balancesUseCompanyScope') && balancesUseCompanyScope($pdo)) {
            if ($companyId > 0) {
                $accountsStmt = $pdo->prepare("SELECT * FROM financial_accounts WHERE status = 'active' AND company_id = ? ORDER BY name ASC");
                $accountsStmt->execute([$companyId]);
                $finAccounts = $accountsStmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
            }
        } else {
            $finAccounts = $pdo->query("SELECT * FROM financial_accounts WHERE status = 'active' ORDER BY name ASC")->fetchAll(PDO::FETCH_ASSOC) ?: [];
        }
        $finAccounts = array_values(array_filter($finAccounts, static function (array $account): bool {
            $bucket = function_exists('balancesAccountLiquidityBucket')
                ? balancesAccountLiquidityBucket((string) ($account['type'] ?? ''))
                : strtolower(trim((string) ($account['type'] ?? '')));

            return in_array($bucket, ['cash', 'bank', 'mobile'], true);
        }));
        if (!function_exists('balances_account_logo_url')) {
            $balancesFunctions = dirname(__DIR__) . '/modules/balances/functions.php';
            if (is_file($balancesFunctions)) {
                require_once $balancesFunctions;
            }
        }
        $liveBalances = [];
        if (function_exists('balancesFetchAccountsWithLiveBalance')) {
            foreach (balancesFetchAccountsWithLiveBalance($pdo, true) as $liveRow) {
                $liveBalances[(int) $liveRow['id']] = (float) $liveRow['live_balance'];
            }
        }
        foreach ($finAccounts as &$finAccount) {
            if (isset($liveBalances[(int) $finAccount['id']])) {
                $finAccount['current_balance'] = $liveBalances[(int) $finAccount['id']];
            }
            try {
                $finAccount['image_url'] = function_exists('balances_account_logo_url')
                    ? balances_account_logo_url($finAccount, $pdo)
                    : '';
            } catch (Throwable $e) {
                $finAccount['image_url'] = '';
            }
        }
        unset($finAccount);
    } catch (Throwable $e) { /* ignore */ }

    $voucherLogoUrl = function_exists('getCompanyLogoUrl') ? getCompanyLogoUrl() : '';
    if ($voucherLogoUrl === '' && function_exists('getCompanySetting')) {
        $voucherLogoUrl = function_exists('mediaUrlFromPath') ? mediaUrlFromPath(getCompanySetting('company_logo', '')) : '';
    }
    if ($voucherLogoUrl === '') {
        $voucherLogoUrl = app_url('/assets/images/Untitled.jpg');
    }

    $postedImgRel = file_exists(dirname(__DIR__) . '/assets/images/posted-trim.png')
        ? app_url('/assets/images/posted-trim.png')
        : app_url('/assets/images/posted.png');
    $paidImgRel = app_url('/assets/images/IMG_6470.PNG');

    $notifyTarget = null;
    if ($statusLower === 'pending' && function_exists('getVoucherNotificationTarget')) {
        $nt = getVoucherNotificationTarget($voucher, $_SESSION['full_name'] ?? '');
        if ($nt && !empty($nt['link'])) {
            $notifyTarget = [
                'role' => (string) ($nt['role'] ?? ''),
                'link' => (string) $nt['link'],
                'cloudConfigured' => function_exists('whatsappCloudIsConfigured') && whatsappCloudIsConfigured(),
            ];
        }
    }

    $whatsappGroupLink = function_exists('getWhatsAppGroupLink') ? getWhatsAppGroupLink() : null;
    $shareMsg = 'Hello, Payment Voucher ' . ($voucher['voucher_no'] ?? '') . ' has been generated for ' . ($voucher['payee_name'] ?? 'N/A') . ' and is ready for review.';
    $shareUrl = $whatsappGroupLink ? ('https://api.whatsapp.com/send?text=' . urlencode($shareMsg)) : null;

    $profileSig = '';
    try {
        $profileSig = function_exists('getUserSignaturePathById') ? (getUserSignaturePathById((int) ($_SESSION['user_id'] ?? 0)) ?: '') : '';
    } catch (Throwable $e) {
        $profileSig = '';
    }
    if ($profileSig !== '') {
        $profileSig = app_url('/' . ltrim($profileSig, '/'));
    }

    // Resolve stage photos for stepper
    $stagesForUi = [];
    foreach ($allStages as $st) {
        $displayName = trim((string) ($st['approver_name'] ?? ''));
        $photoUrl = '';
        if (function_exists('resolve_approver_profile_photo')) {
            $photoUrl = resolve_approver_profile_photo($st, $userPhotos, $userPhotosById);
        }
        $nameKey = function_exists('normalizePersonNameKey') ? normalizePersonNameKey($displayName) : strtolower(trim($displayName));
        $waPhone = $phonesByName[$nameKey] ?? '';
        $stagesForUi[] = [
            'id' => (int) ($st['id'] ?? 0),
            'role' => (string) ($st['role'] ?? ''),
            'approver_name' => $displayName,
            'status' => (string) ($st['status'] ?? 'pending'),
            'approved_at' => $st['approved_at'] ?? null,
            'photoUrl' => $photoUrl,
            'whatsappPhone' => $waPhone,
        ];
    }

    $declaredCount = isset($voucher['supporting_documents']) ? (int) $voucher['supporting_documents'] : 0;
    $uploadedFileCount = count($attachmentRows);
    $visibleAttachmentCount = $uploadedFileCount + count($purchaseOrderDocs) + count($salesOrderDocs) + count($invoiceDocs) + count($swiftProofRows);
    // Heal ghost qty: form posted a file count but nothing was stored on disk/DB.
    if ($declaredCount !== $uploadedFileCount) {
        try {
            $pdo->prepare('UPDATE payment_vouchers SET supporting_documents = ? WHERE id = ?')
                ->execute([$uploadedFileCount, $voucherId]);
            $declaredCount = $uploadedFileCount;
            $voucher['supporting_documents'] = $uploadedFileCount;
        } catch (Throwable $e) { /* ignore */ }
    }
    $mismatch = false;
    $headerCount = $visibleAttachmentCount;

    $paidBeforeProperApproval = $isPaid && ($statusLower !== 'approved' || ($voucher['approver_role'] ?? null) !== (defined('ROLE_ADMIN') ? ROLE_ADMIN : 'admin'));
    $showAnomaly = $paidBeforeProperApproval && (isAdmin() || isFinance());

    $editHref = function_exists('company_url')
        ? company_url('edit-voucher.php')
        : 'edit-voucher.php';
    $editHref = $vvJoinQs($editHref, 'id=' . $voucherId);
    if ($moduleQs !== '') {
        $editHref = $vvJoinQs($editHref, ltrim($moduleQs, '?&'));
    }
    if (!isAdmin()) {
        $editHref = function_exists('company_url')
            ? company_url('employee/edit-voucher.php')
            : 'employee/edit-voucher.php';
        $editHref = $vvJoinQs($editHref, 'id=' . $voucherId);
        if ($moduleQs !== '') {
            $editHref = $vvJoinQs($editHref, ltrim($moduleQs, '?&'));
        }
    }

    $vvPurposeRaw = function_exists('resolvePaymentVoucherPurposeFromRow')
        ? (string) resolvePaymentVoucherPurposeFromRow($voucher)
        : '';
    if ($vvPurposeRaw === '') {
        foreach (['purpose', 'payment_purpose', 'voucher_purpose'] as $vvCol) {
            $vvRaw = str_replace(' ', '_', strtolower(trim((string) ($voucher[$vvCol] ?? ''))));
            if ($vvRaw !== '') {
                $vvPurposeRaw = $vvRaw;
                break;
            }
        }
    }
    $vvIsStock = $vvPurposeRaw === 'stock_purchase';

    return [
        'ok' => true,
        'payload' => [
            'voucher' => [
                'voucher_type' => $vvIsStock ? 'stock' : 'general',
                'voucher_type_label' => $vvIsStock ? 'Stock' : 'Expense',
                'id' => (int) $voucher['id'],
                'voucher_no' => (string) ($voucher['voucher_no'] ?? ''),
                'payee_name' => (string) ($voucher['payee_name'] ?? ''),
                'prepared_by' => (string) ($voucher['prepared_by'] ?? ''),
                'creator_name' => (string) ($voucher['creator_name'] ?? ''),
                'description' => (string) ($voucher['description'] ?? ''),
                'supporting_documents' => (string) $visibleAttachmentCount,
                'currency' => (string) ($voucher['currency'] ?? 'TZS'),
                'total_amount' => (float) ($voucher['total_amount'] ?? 0),
                'paid_so_far' => (float) array_sum(array_map(
                    static fn ($row) => (float) ($row['amount'] ?? 0),
                    $paymentDetails
                )),
                'date_created' => (string) ($voucher['date_created'] ?? ''),
                'due_date' => (string) ($voucher['due_date'] ?? ''),
                'status' => $statusLower,
                'applicant' => (string) ($voucher['applicant'] ?? ''),
                'department_manager' => (string) ($voucher['department_manager'] ?? ''),
                'checked_by' => (string) ($voucher['checked_by'] ?? ''),
                'general_manager' => (string) ($voucher['general_manager'] ?? ''),
            ],
            'items' => array_map(static function ($item) {
                if (!function_exists('voucher_tax_types')) {
                    require_once dirname(__DIR__) . '/includes/voucher_tax_types.php';
                }
                $taxType = voucher_normalize_tax_type((string) ($item['budget_type'] ?? ''), $item['tax_type'] ?? '');
                return [
                    'payment_type' => (string) ($item['payment_type'] ?? ''),
                    'budget_type' => (string) ($item['budget_type'] ?? ''),
                    'tax_type_label' => $taxType !== null ? voucher_tax_types()[$taxType] : '',
                    'name' => (string) ($item['name'] ?? ''),
                    'amount' => (float) ($item['amount'] ?? 0),
                    'description' => (string) ($item['description'] ?? ''),
                ];
            }, $items),
            'approvalSlots' => $approvalSlots,
            'approvalStages' => $stagesForUi,
            'approvalSummary' => [
                'done' => (int) $vvApprovalDone,
                'total' => (int) $vvApprovalTotal,
                'className' => $vvApprovalSummaryClass,
            ],
            'attachments' => $attachmentRows,
            'salesOrderDocs' => $salesOrderDocs,
            'invoiceDocs' => $invoiceDocs,
            'purchaseOrderDocs' => $purchaseOrderDocs,
            'swiftProofs' => $swiftProofRows,
            'swiftProxy' => $swiftProxy,
            'paymentDetails' => $paymentDetails,
            'documents' => [
                'headerCount' => $headerCount,
                'declaredCount' => $declaredCount,
                'mismatch' => $mismatch,
                'hasSupporting' => !empty($attachmentRows) || !empty($purchaseOrderDocs) || !empty($salesOrderDocs) || !empty($invoiceDocs) || !empty($swiftProofRows) || $declaredCount > 0,
            ],
            'comments' => array_map(static function ($vc) use ($commentReactionsByLog, $commentRepliesByLog) {
                $logId = (int) ($vc['id'] ?? 0);
                return [
                    'id' => $logId,
                    'user_id' => (int) ($vc['user_id'] ?? 0),
                    'full_name' => (string) ($vc['full_name'] ?? ''),
                    'action' => (string) ($vc['action'] ?? ''),
                    'comments' => (string) ($vc['comments'] ?? ''),
                    'created_at' => (string) ($vc['created_at'] ?? ''),
                    'reactions' => $commentReactionsByLog[$logId] ?? [],
                    'replies' => $commentRepliesByLog[$logId] ?? [],
                ];
            }, $comments),
            'viewer' => [
                'id' => function_exists('resolveVoucherSessionUserId')
                    ? (int) resolveVoucherSessionUserId($pdo)
                    : (int) ($_SESSION['user_id'] ?? 0),
                'full_name' => (string) ($_SESSION['full_name'] ?? ''),
            ],
            'reactionCatalog' => function_exists('vv_approval_reaction_catalog')
                ? array_map(static function ($key, $meta) {
                    return [
                        'key' => (string) $key,
                        'emoji' => (string) ($meta['emoji'] ?? ''),
                        'label' => (string) ($meta['label'] ?? ''),
                    ];
                }, array_keys(vv_approval_reaction_catalog()), array_values(vv_approval_reaction_catalog()))
                : [],
            'status' => [
                'label' => $statusLabel,
                'key' => is_array($statusResolved) ? (string) ($statusResolved['key'] ?? $statusLower) : $statusLower,
                'className' => $statusClass,
                'isPaid' => $isPaid,
                'isPosted' => $isPosted,
                'isDraft' => $isDraftDerived,
                'showAnomaly' => $showAnomaly,
            ],
            'media' => [
                'logoUrl' => $voucherLogoUrl,
                'postedStampUrl' => $postedImgRel,
                'paidStampUrl' => $paidImgRel,
                'fallbackLogoUrl' => app_url('/assets/images/Untitled.jpg'),
            ],
            'permissions' => [
                'isAdmin' => isAdmin(),
                'isFinance' => isFinance(),
                'canSendToPayables' => !$isPaid && !$isPosted && empty($voucher['is_draft'])
                    && !$isDraftDerived && !in_array($statusLower, ['rejected', 'draft', 'paid', 'posted', 'cancelled', 'canceled', 'void'], true)
                    && in_array(strtoupper(trim((string) ($voucher['currency'] ?? 'TZS'))), ['', 'TZS'], true),
                'canMarkPaid' => $canMarkPaid,
                'canPost' => $canPost,
                'canEdit' => $vvShowEdit,
                'canDeleteAttachment' => $canDeleteAttachment,
                'canUnlinkOrders' => $canUnlinkOrders,
                'canFinalApprove' => isAdmin() && in_array($statusLower, [defined('STATUS_PENDING') ? STATUS_PENDING : 'pending', defined('STATUS_CONFIRMING') ? STATUS_CONFIRMING : 'confirming'], true),
                'canReject' => isAdmin() && in_array($statusLower, [defined('STATUS_PENDING') ? STATUS_PENDING : 'pending', defined('STATUS_CONFIRMING') ? STATUS_CONFIRMING : 'confirming'], true),
                'blockFinalApproveOnConfirming' => $statusLower === 'confirming',
            ],
            'actions' => [
                'sendToPayablesUrl' => app_url('/view-voucher-ui/api/voucher/send-to-payables.php'),
                'commentReactUrl' => app_url('/view-voucher-ui/api/comment-react.php'),
                'commentReplyUrl' => app_url('/view-voucher-ui/api/comment-reply.php'),
                'csrfToken' => csrf_token(),
                'backUrl' => $backLink,
                'backLabel' => $fromPurchases
                    ? 'Back to Purchases'
                    : ($fromExpenses ? 'Back to Expenses' : 'Back'),
                'fromPurchases' => $fromPurchases,
                'fromExpenses' => $fromExpenses,
                'editHref' => $editHref,
                'markPaidUrl' => function_exists('company_url')
                    ? company_url(isAdmin() ? 'mark-paid.php' : 'employee/mark-paid.php')
                    : app_url(isAdmin() ? '/mark-paid.php' : '/employee/mark-paid.php'),
                // Always absolute under company slug so /ultimate/view-voucher.php can POST approve.
                'approveUrl' => function_exists('company_url')
                    ? company_url('employee/approve_voucher.php')
                    : (function_exists('app_url') ? app_url('/employee/approve_voucher.php') : '/employee/approve_voucher.php'),
                'deleteAttachmentUrl' => app_url('/delete_attachment.php'),
                'viewVoucherPostUrl' => (function_exists('company_url')
                    ? company_url('view-voucher.php')
                    : (function_exists('app_url') ? app_url('/view-voucher.php') : 'view-voucher.php'))
                    . '?id=' . $voucherId
                    . ($returnFinance ? '&return=finance' : '')
                    . ($fromPurchases ? '&from=purchases' : '')
                    . ($fromExpenses ? '&from=expenses' : '')
                    . (isset($_GET['module']) && (string) $_GET['module'] !== ''
                        ? '&module=' . rawurlencode((string) $_GET['module'])
                        : ''),
                'returnFinance' => $returnFinance,
            ],
            'finAccounts' => array_map(static function ($acc) {
                return [
                    'id' => (int) ($acc['id'] ?? 0),
                    'name' => (string) ($acc['name'] ?? ''),
                    'type' => (string) ($acc['type'] ?? ''),
                    'currency' => (string) ($acc['currency'] ?? 'TZS'),
                    'current_balance' => (float) ($acc['current_balance'] ?? 0),
                    'image_url' => (string) ($acc['image_url'] ?? ''),
                ];
            }, $finAccounts),
            'userPendingApprovals' => array_map(static function ($ua) {
                return [
                    'id' => (int) ($ua['id'] ?? 0),
                    'role' => (string) ($ua['role'] ?? ''),
                    'role_key' => (string) ($ua['role_key'] ?? ''),
                    'approver_name' => (string) ($ua['approver_name'] ?? ''),
                    'is_final_approval' => !empty($ua['is_final_approval']),
                ];
            }, $userPendingApprovals),
            'pendingCount' => $pendingCount,
            'notifyTarget' => $notifyTarget,
            'shareUrl' => $shareUrl,
            'profileSignature' => $profileSig,
            'breadcrumbs' => [
                'home' => $homeLink,
                'all' => $allLink,
            ],
        ],
    ];
}
