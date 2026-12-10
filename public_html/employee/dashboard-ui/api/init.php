<?php
/**
 * JSON API for the employee Dashboard React app.
 * Mirrors the user-scoped stats/currency/recent/top-payee queries that the
 * legacy employee/dashboard.php page rendered server-side.
 */
require_once __DIR__ . '/../../../includes/functions.php';
requireLogin();
// Release the session lock so parallel desk/notifications requests do not block or race.
if (session_status() === PHP_SESSION_ACTIVE) {
    session_write_close();
}

header('Content-Type: application/json; charset=utf-8');

if (function_exists('voucher_bootstrap_operational_pdo')) {
    voucher_bootstrap_operational_pdo();
}
if (function_exists('ensurePaymentVouchersCoreSchema')) ensurePaymentVouchersCoreSchema();
if (function_exists('ensurePaymentVoucherIsDraftColumn')) ensurePaymentVoucherIsDraftColumn();
if (function_exists('ensureSwiftDocumentColumn')) ensureSwiftDocumentColumn();
if (function_exists('ensurePostedColumnsOnPaymentVouchers')) ensurePostedColumnsOnPaymentVouchers();
if (function_exists('ensureRestrictedColumn')) ensureRestrictedColumn();
if (function_exists('ensureVoucherReferenceColumn')) ensureVoucherReferenceColumn();

try {
    $userId = (int) ($_SESSION['user_id'] ?? 0);
    $ownOnly = isset($_GET['mine']) && (string) $_GET['mine'] === '1';
    $canSeeRestricted = function_exists('canViewRestrictedPaymentVouchers')
        && canViewRestrictedPaymentVouchers();

    $companySql = '';
    $companyParams = [];
    if (function_exists('companyScopeSql')) {
        list($scopeFrag, $companyParams) = companyScopeSql('payment_vouchers', '');
        if ($scopeFrag !== '') {
            $companySql = $scopeFrag;
        }
    } else {
        $companySql = getCompanySql();
        $companyParams = getCompanyParam();
    }

    $ownerSql = '';
    $ownerParams = [];
    if ($ownOnly && $userId > 0) {
        $ownerSql = ' AND created_by = ?';
        $ownerParams = [$userId];
    }
    $restrictedSql = $canSeeRestricted ? '' : ' AND IFNULL(is_restricted, 0) = 0';
    $privateDraftSql = '';
    $privateDraftParams = [];
    if (function_exists('paymentVoucherHideOthersPrivateDraftsSql')) {
        $privateDraftSql = paymentVoucherHideOthersPrivateDraftsSql('', $privateDraftParams, $userId);
    }

    // Headline stats (company scope; optionally only vouchers created by current user).
    $stmt = $pdo->prepare("SELECT
            COUNT(*) AS total,
            SUM(total_amount) AS total_value,
            SUM(CASE WHEN status='confirming' AND IFNULL(is_paid,0) = 0 AND IFNULL(is_posted,0) = 0 THEN 1 ELSE 0 END) AS confirming,
            SUM(CASE WHEN status='pending' AND IFNULL(is_paid,0) = 0 AND IFNULL(is_posted,0) = 0 THEN 1 ELSE 0 END) AS pending,
            SUM(CASE WHEN status='approved' AND IFNULL(is_paid,0) = 0 AND IFNULL(is_posted,0) = 0 THEN 1 ELSE 0 END) AS approved,
            SUM(CASE WHEN status='rejected' THEN 1 ELSE 0 END) AS rejected,
            SUM(CASE WHEN IFNULL(is_paid,0) = 1 AND IFNULL(is_posted,0) = 0 THEN 1 ELSE 0 END) AS paid,
            SUM(CASE WHEN IFNULL(is_posted,0) = 1 THEN 1 ELSE 0 END) AS posted
        FROM payment_vouchers WHERE 1=1" . $companySql . $ownerSql . $restrictedSql . $privateDraftSql);
    $stmt->execute(array_merge($companyParams, $ownerParams, $privateDraftParams));
    $statsRow = $stmt->fetch(PDO::FETCH_ASSOC) ?: [];

    $stats = [
        'total' => (int) ($statsRow['total'] ?? 0),
        'total_value' => (float) ($statsRow['total_value'] ?? 0),
        'confirming' => (int) ($statsRow['confirming'] ?? 0),
        'pending' => (int) ($statsRow['pending'] ?? 0),
        'approved' => (int) ($statsRow['approved'] ?? 0),
        'rejected' => (int) ($statsRow['rejected'] ?? 0),
        'paid' => (int) ($statsRow['paid'] ?? 0),
        'posted' => (int) ($statsRow['posted'] ?? 0),
    ];

    // Breakdown by currency.
    $stmt = $pdo->prepare("SELECT currency, SUM(total_amount) AS val FROM payment_vouchers WHERE 1=1" . $companySql . $ownerSql . $restrictedSql . $privateDraftSql . " GROUP BY currency");
    $stmt->execute(array_merge($companyParams, $ownerParams, $privateDraftParams));
    $currencyTotals = [];
    foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
        $cur = (string) ($row['currency'] ?? '');
        if ($cur === '') {
            $cur = 'TZS';
        }
        $currencyTotals[$cur] = (float) ($row['val'] ?? 0);
    }

    // Voucher rows (company scope; optionally only vouchers created by current user).
    $hasAttachmentsTable = function_exists('tableExists') ? tableExists('voucher_attachments', $pdo) : true;
    $attachmentCountSql = $hasAttachmentsTable
        ? '(SELECT COUNT(*) FROM voucher_attachments va WHERE va.voucher_id = pv.id) AS attachment_count'
        : '0 AS attachment_count';
    $purposeSelectSql = '';
    foreach (['purpose', 'payment_purpose', 'voucher_purpose'] as $purposeColumn) {
        if (function_exists('columnExists') && columnExists('payment_vouchers', $purposeColumn, $pdo)) {
            $purposeSelectSql .= ", pv.`{$purposeColumn}`";
        }
    }

    $listScopeSql = '';
    $listScopeParams = [];
    if (function_exists('companyScopeSql')) {
        list($listScopeFrag, $listScopeParams) = companyScopeSql('payment_vouchers', 'pv');
        $listScopeSql = $listScopeFrag;
    } else {
        $listScopeSql = getCompanySql('pv');
        $listScopeParams = getCompanyParam();
    }

    $listOwnerSql = '';
    $listOwnerParams = [];
    if ($ownOnly && $userId > 0) {
        $listOwnerSql = ' AND pv.created_by = ?';
        $listOwnerParams = [$userId];
    }
    $listRestrictedSql = $canSeeRestricted ? '' : ' AND IFNULL(pv.is_restricted, 0) = 0';
    $listPrivateDraftSql = '';
    $listPrivateDraftParams = [];
    if (function_exists('paymentVoucherHideOthersPrivateDraftsSql')) {
        $listPrivateDraftSql = paymentVoucherHideOthersPrivateDraftsSql('pv', $listPrivateDraftParams, $userId);
    }

    $sql = "SELECT pv.id, pv.voucher_no, pv.payee_name, pv.total_amount, pv.status,
                pv.date_created, pv.currency, pv.created_at, pv.prepared_by, pv.description,
                pv.created_by,
                pv.applicant, pv.department_manager, pv.checked_by,
                IFNULL(pv.is_paid,0) AS is_paid,
                IFNULL(pv.is_posted,0) AS is_posted,
                IFNULL(pv.is_restricted,0) AS is_restricted,
                IFNULL(pv.is_reference,0) AS is_reference,
                IFNULL(pv.is_draft,0) AS is_draft,
                (SELECT COUNT(*) FROM voucher_items vi WHERE vi.voucher_id = pv.id) AS item_count,
                $attachmentCountSql
                $purposeSelectSql,
                u.full_name AS creator_name, u.department
            FROM payment_vouchers pv
            LEFT JOIN users u ON pv.created_by = u.id
            WHERE 1=1" . $listScopeSql . $listOwnerSql . $listRestrictedSql . $listPrivateDraftSql . " "
        . (function_exists('buildPaymentVoucherListOrderBySql')
            ? buildPaymentVoucherListOrderBySql('newest', 'pv')
            : 'ORDER BY pv.id DESC');
    $stmt = $pdo->prepare($sql);
    $stmt->execute(array_merge($listScopeParams, $listOwnerParams, $listPrivateDraftParams));
    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

    $classificationsByVoucher = [];
    $voucherIds = array_values(array_filter(array_map(
        static fn($row) => (int) ($row['id'] ?? 0),
        $rows
    )));
    if ($voucherIds !== [] && function_exists('tableExists') && tableExists('voucher_items', $pdo)) {
        $itemColumns = [];
        foreach (['payment_type', 'budget_type'] as $column) {
            $itemColumns[] = function_exists('columnExists') && columnExists('voucher_items', $column, $pdo)
                ? "vi.`{$column}`"
                : "'' AS `{$column}`";
        }
        foreach (array_chunk($voucherIds, 500) as $voucherIdChunk) {
            $placeholders = implode(',', array_fill(0, count($voucherIdChunk), '?'));
            $itemStmt = $pdo->prepare(
                'SELECT vi.voucher_id, ' . implode(', ', $itemColumns)
                . " FROM voucher_items vi WHERE vi.voucher_id IN ({$placeholders})"
            );
            $itemStmt->execute($voucherIdChunk);
            foreach ($itemStmt->fetchAll(PDO::FETCH_ASSOC) as $item) {
                $voucherId = (int) ($item['voucher_id'] ?? 0);
                if ($voucherId <= 0) {
                    continue;
                }
                $classificationsByVoucher[$voucherId] ??= ['payment_types' => [], 'budget_types' => []];
                foreach (['payment_type' => 'payment_types', 'budget_type' => 'budget_types'] as $column => $key) {
                    $value = trim((string) ($item[$column] ?? ''));
                    if ($value !== '' && !in_array($value, $classificationsByVoucher[$voucherId][$key], true)) {
                        $classificationsByVoucher[$voucherId][$key][] = $value;
                    }
                }
            }
        }
    }

    $myId = $userId;
    $isAdminUser = function_exists('isAdmin') ? isAdmin() : false;
    $canFinance = function_exists('isFinance') ? isFinance() : false;
    $statusApproved = defined('STATUS_APPROVED') ? STATUS_APPROVED : 'approved';
    $statusPending = defined('STATUS_PENDING') ? STATUS_PENDING : 'pending';
    $statusDraft = defined('STATUS_DRAFT') ? STATUS_DRAFT : 'draft';
    $statusConfirming = defined('STATUS_CONFIRMING') ? STATUS_CONFIRMING : 'confirming';
    $limitedEditEnabled = function_exists('isApprovedVoucherClassificationEditEnabled')
        ? isApprovedVoucherClassificationEditEnabled() : false;

    $viewer = [
        'user_id' => $myId,
        'full_name' => (string) ($_SESSION['full_name'] ?? ''),
    ];
    $approvalFlagsById = [];
    if (function_exists('loadPaymentVoucherApprovalRoleFlagsBatch')) {
        $confirmingIds = [];
        foreach ($rows as $rv) {
            $st = strtolower((string) ($rv['status'] ?? ''));
            if ($st === $statusConfirming || $st === 'confirming') {
                $confirmingIds[] = (int) ($rv['id'] ?? 0);
            }
        }
        $approvalFlagsById = loadPaymentVoucherApprovalRoleFlagsBatch($pdo, $confirmingIds);
    }

    $recent = [];
    $sn = 1;
    foreach ($rows as $v) {
        $vid = (int) $v['id'];
        $isPaidFlag = (int) ($v['is_paid'] ?? 0) === 1;
        $isPostedFlag = (int) ($v['is_posted'] ?? 0) === 1;
        $isRestricted = (int) ($v['is_restricted'] ?? 0) === 1;
        $isCreator = ((int) ($v['created_by'] ?? 0) === $myId);
        if ($isRestricted && !$canSeeRestricted) {
            continue;
        }
        $statusLower = strtolower((string) ($v['status'] ?? ''));

        $canView = !$isRestricted || $canSeeRestricted;

        $looksDraft = ((int) ($v['is_draft'] ?? 0) === 1)
            || $statusLower === $statusDraft
            || $statusLower === 'draft'
            || (
                !$isPaidFlag && !$isPostedFlag
                && in_array($statusLower, [$statusPending, $statusConfirming], true)
                && (
                    empty($v['payee_name']) || $v['payee_name'] === '(Draft)'
                    || (float) $v['total_amount'] <= 0 || (int) ($v['item_count'] ?? 0) === 0
                )
            );

        $roleFlags = $approvalFlagsById[$vid] ?? null;
        $resolved = function_exists('resolvePaymentVoucherDisplayStatus')
            ? resolvePaymentVoucherDisplayStatus($pdo, $v, $viewer, $roleFlags, [
                'item_count' => (int) ($v['item_count'] ?? 0),
                'looks_draft' => $looksDraft,
            ])
            : null;

        if (is_array($resolved)) {
            $derivedStatus = (string) ($resolved['derived_status'] ?? $v['status']);
            $displayStatus = (string) ($resolved['label'] ?? ucfirst((string) $derivedStatus));
            $displayStatusKey = (string) ($resolved['key'] ?? $derivedStatus);
        } else {
            $derivedStatus = $looksDraft ? $statusDraft : $v['status'];
            if ($isPostedFlag) {
                $displayStatus = 'Posted';
            } elseif ($isPaidFlag) {
                $displayStatus = 'Paid';
            } else {
                $displayStatus = ucfirst((string) $derivedStatus);
            }
            $displayStatusKey = strtolower((string) $derivedStatus);
        }

        // Inline edit/delete permissions mirroring the my-vouchers desk.
        if ($isAdminUser) {
            $canEditFull = true;
        } elseif ($isRestricted) {
            $canEditFull = $canSeeRestricted;
        } elseif ($isPostedFlag) {
            $canEditFull = false;
        } elseif ($canFinance) {
            $canEditFull = true;
        } else {
            $canEditFull = $isCreator && in_array($statusLower, ['pending', 'confirming'], true);
        }
        $canLimitedEdit = false;
        if ($limitedEditEnabled && $statusLower === 'approved') {
            $canLimitedEdit = $isRestricted ? $canSeeRestricted : ($myId > 0);
        }
        $canEdit = $canEditFull || $canLimitedEdit;
        $canDelete = $statusLower !== $statusApproved && ($isAdminUser || $isCreator);

        $prep = trim((string) ($v['prepared_by'] ?? ''));
        if ($prep === '' && !empty($v['creator_name'])) {
            $prep = (string) $v['creator_name'];
        }

        $recent[] = [
            'sn' => $sn++,
            'id' => $vid,
            'voucher_no' => (string) ($v['voucher_no'] ?? ''),
            'payee_name' => $canView ? (string) ($v['payee_name'] ?? '') : '',
            'prepared_by' => $canView ? ($prep !== '' ? $prep : '-') : '',
            'department' => $canView ? (string) ($v['department'] ?? '') : '',
            'description' => $canView ? (string) ($v['description'] ?? '') : '',
            'status' => (string) ($v['status'] ?? ''),
            'display_status' => $displayStatus,
            'display_status_key' => $displayStatusKey,
            'derived_status' => (string) $derivedStatus,
            'is_paid' => $isPaidFlag,
            'is_posted' => $isPostedFlag,
            'is_restricted' => $isRestricted,
            'is_reference' => (int) ($v['is_reference'] ?? 0) === 1,
            'attachment_count' => (int) ($v['attachment_count'] ?? 0),
            'total_amount' => (float) ($v['total_amount'] ?? 0),
            'currency' => (string) ($v['currency'] ?? ''),
            'date_created' => (string) ($v['date_created'] ?? ''),
            'created_at' => (string) ($v['created_at'] ?? ''),
            'can_view' => $canView,
            'can_edit' => $canView && $canEdit,
            'can_delete' => $canView && $canDelete,
            'purpose' => $canView && function_exists('resolvePaymentVoucherPurposeFromRow')
                ? resolvePaymentVoucherPurposeFromRow($v)
                : '',
            'payment_types' => $canView ? ($classificationsByVoucher[$vid]['payment_types'] ?? []) : [],
            'budget_types' => $canView ? ($classificationsByVoucher[$vid]['budget_types'] ?? []) : [],
        ];
    }

    // Top payees (same scope as the list).
    $tpSql = "SELECT payee_name, SUM(total_amount) AS total FROM payment_vouchers WHERE 1=1" . $companySql . $ownerSql . $restrictedSql
        . " AND (status='approved' OR is_paid=1) GROUP BY payee_name ORDER BY total DESC LIMIT 5";
    $stmt = $pdo->prepare($tpSql);
    $stmt->execute(array_merge($companyParams, $ownerParams));
    $topPayees = [];
    foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $tp) {
        $topPayees[] = [
            'payee_name' => (string) ($tp['payee_name'] ?? ''),
            'total' => (float) ($tp['total'] ?? 0),
        ];
    }

    $approvalRate = $stats['total'] > 0 ? (int) round(($stats['approved'] / $stats['total']) * 100) : 0;

    $fullName = (string) ($_SESSION['full_name'] ?? '');
    $firstName = $fullName !== '' ? explode(' ', trim($fullName))[0] : '';

    echo json_encode([
        'user_first_name' => $firstName,
        'stats' => $stats,
        'currency_totals' => $currencyTotals,
        'recent' => $recent,
        'top_payees' => $topPayees,
        'approval_rate' => $approvalRate,
        'payables_url' => app_url('/view-voucher-ui/api/voucher/send-to-payables.php'),
        'csrf_token' => csrf_token(),
    ], JSON_UNESCAPED_SLASHES);
} catch (Throwable $e) {
    error_log('employee/dashboard-ui/api/init.php failed: ' . $e->getMessage());
    http_response_code(500);
    $host = strtolower((string) ($_SERVER['HTTP_HOST'] ?? ''));
    $showDetail = in_array($host, ['localhost', '127.0.0.1'], true) || substr($host, -6) === '.local';
    echo json_encode([
        'error' => 'Unable to load the dashboard right now.' . ($showDetail ? ' (' . $e->getMessage() . ')' : ''),
    ], JSON_UNESCAPED_SLASHES);
}
