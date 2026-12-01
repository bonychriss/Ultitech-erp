<?php
require_once '../includes/functions.php';
requireAdmin();
if (function_exists('voucher_bootstrap_operational_pdo')) {
    voucher_bootstrap_operational_pdo();
}
if (function_exists('payeesOperationalPdo')) {
    $bestPayeesPdo = payeesOperationalPdo($pdo instanceof PDO ? $pdo : null);
    if ($bestPayeesPdo instanceof PDO) {
        $pdo = $bestPayeesPdo;
        $GLOBALS['pdo'] = $bestPayeesPdo;
    }
}

$success = '';
$error = '';

// Handle Create/Edit/Delete
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['action'])) {
        try {
            if ($_POST['action'] === 'create' || $_POST['action'] === 'edit') {
                $name = trim($_POST['name']);
                $type = trim($_POST['type']);
                $tin = trim($_POST['tin']);
                $contact = trim($_POST['contact_details']);

                if (empty($name))
                    throw new Exception("Payee Name is required");

                if ($_POST['action'] === 'create') {
                    $created = createOrReactivatePayee($pdo, $name, $type, $tin, $contact);
                    $success = !empty($created['reactivated'])
                        ? 'Payee restored and updated successfully.'
                        : 'Payee added successfully.';

                    // Auto-link to Stocks Suppliers if type is Supplier
                    if ($type === 'Supplier') {
                        // Check if exists in stocks_suppliers
                        $chk = $pdo->prepare("SELECT id FROM stocks_suppliers WHERE name = ?");
                        $chk->execute([$name]);
                        if (!$chk->fetchColumn()) {
                            $pdo->prepare("INSERT INTO stocks_suppliers (name, contact_details) VALUES (?, ?)")
                                ->execute([$name, $contact]);
                        }
                    }

                } else {
                    $id = (int) $_POST['id'];
                    $stmt = $pdo->prepare("UPDATE payees SET name=?, type=?, tin=?, contact_details=? WHERE id=?");
                    $stmt->execute([$name, $type, $tin, $contact, $id]);
                    $success = "Payee updated successfully.";

                    // Auto-update Stocks Supplier if exists and type is Supplier
                    if ($type === 'Supplier') {
                         /* 
                           We can't easily link ID-to-ID unless we stored payee_id in stocks_suppliers.
                           For now, we'll try to update by NAME or insert if missing, 
                           but updating name in payees might break the link if we rely on name.
                           Let's basically ensure it exists.
                        */
                        $chk = $pdo->prepare("SELECT id FROM stocks_suppliers WHERE name = ?");
                        $chk->execute([$name]);
                        $sId = $chk->fetchColumn();
                        if ($sId) {
                            $pdo->prepare("UPDATE stocks_suppliers SET contact_details=? WHERE id=?")->execute([$contact, $sId]);
                        } else {
                            $pdo->prepare("INSERT INTO stocks_suppliers (name, contact_details) VALUES (?, ?)")->execute([$name, $contact]);
                        }
                    }
                }
            } elseif ($_POST['action'] === 'delete') {
                $id = (int) $_POST['id'];
                // Soft delete or hard delete? Let's do toggle active for now to preserve history, 
                // but user asked for delete. Let's do soft delete 'is_active=0' effectively removing from lists.
                $stmt = $pdo->prepare("UPDATE payees SET is_active = 0 WHERE id = ?");
                $stmt->execute([$id]);
                $success = "Payee removed successfully.";
            }
        } catch (Exception $e) {
            $error = $e->getMessage();
            if (strpos($error, 'Duplicate entry') !== false) {
                $error = "A payee with this name already exists.";
            }
        }
    }
}

// Fetch Payees
$payees = function_exists('fetchActivePayees') ? fetchActivePayees($pdo) : [];
if ($payees === []) {
    $stmt = $pdo->query('SELECT * FROM payees WHERE COALESCE(is_active, 1) = 1 ORDER BY name ASC');
    $payees = $stmt->fetchAll();
}

$page_title = 'Payees';
$employeeHeaderTitle = 'Payees';
$hideHeaderCompanyBranding = true;
$employeeHeaderExtraClass = 'employee-header--exp-desk';
$hideErpBreadcrumbs = true;
$payeesHomeUrl = function_exists('company_url')
    ? company_url('select-module')
    : (function_exists('app_url') ? app_url('/select-module.php') : '../select-module.php');
$payeesVoucherUrl = function_exists('company_url')
    ? company_url('admin/dashboard.php') . '?module=voucher'
    : 'dashboard.php?module=voucher';
$employeeHeaderSubtitle = '<nav class="vv-breadcrumb exp-desk-breadcrumb" aria-label="Breadcrumb">'
    . '<a class="vv-breadcrumb-link erp-nav-back-ignore" href="' . htmlspecialchars($payeesHomeUrl, ENT_QUOTES, 'UTF-8') . '">Home</a>'
    . '<span class="vv-breadcrumb-sep">/</span>'
    . '<a class="vv-breadcrumb-link vv-breadcrumb-link--active erp-nav-back-ignore" href="'
    . htmlspecialchars($payeesVoucherUrl, ENT_QUOTES, 'UTF-8') . '">Payment Voucher</a>'
    . '<span class="vv-breadcrumb-sep">/</span>'
    . '<span class="vv-breadcrumb-current">Payees</span>'
    . '</nav>';
$employeeHeaderRightHtml = '<button type="button" id="payeesAddBtn" class="btn btn-primary payees-header-add">'
    . '<span aria-hidden="true">+</span> Add New Payee</button>';
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Payees - ERP</title>
    <script>
        (function () {
            var t = localStorage.getItem('theme') || 'light';
            document.documentElement.setAttribute('data-theme', t);
        })();
    </script>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="../assets/css/style.css?v=<?= time() ?>">
    <style>
        .action-btn {
            background: #fff;
            border: 1px solid #e2e8f0;
            border-radius: 999px;
            cursor: pointer;
            padding: 0;
            width: 2rem;
            height: 2rem;
            color: #475569;
            display: inline-flex;
            align-items: center;
            justify-content: center;
        }
        .action-btn:hover {
            color: #0f172a;
            background: #f8fafc;
        }
        .action-btn.edit:hover {
            color: #2563eb;
            border-color: #bfdbfe;
        }
        .action-btn.delete:hover {
            color: #dc2626;
            border-color: #fecaca;
        }

        .payee-modal {
            display: none;
            position: fixed;
            inset: 0;
            z-index: 5000;
            width: 100%;
            height: 100%;
            background-color: rgba(0, 0, 0, 0.5);
            align-items: flex-start;
            justify-content: center;
            padding: 8vh 16px 16px;
            box-sizing: border-box;
        }
        .payee-modal.is-open,
        .payee-modal.is-open[hidden] {
            display: flex !important;
        }
        .payee-modal-content {
            background-color: #fff;
            padding: 20px;
            border-radius: 8px;
            width: 450px;
            max-width: 100%;
            box-shadow: 0 4px 6px -1px rgba(0, 0, 0, 0.1), 0 2px 4px -1px rgba(0, 0, 0, 0.06);
            position: relative;
        }
        html[data-theme="dark"] .payee-modal-content {
            background: #1f2c33;
            color: #e9edef;
        }

        .close {
            float: right;
            font-size: 24px;
            font-weight: bold;
            cursor: pointer;
            color: #9ca3af;
        }

        .close:hover {
            color: #111827;
        }

        body.page-manage-payees.dashboard {
            background: #f8fafc !important;
            font-family: var(--erp-font-family, Inter, ui-sans-serif, system-ui, sans-serif);
            color: #0f172a;
        }
        body.page-manage-payees .admin-header.employee-header--exp-desk {
            background: #f8fafc !important;
            border: none !important;
            box-shadow: none !important;
            padding: 0 1.25rem !important;
            margin-bottom: 0 !important;
            height: auto !important;
            min-height: 0 !important;
        }
        body.page-manage-payees .admin-header.employee-header--exp-desk::after {
            display: none !important;
        }
        body.page-manage-payees .admin-header.employee-header--exp-desk .header-content {
            display: flex !important;
            flex-wrap: nowrap !important;
            align-items: center !important;
            padding: 0.75rem 0 0.5rem !important;
            min-height: 0;
            background: transparent !important;
            gap: 0.5rem 1rem;
        }
        body.page-manage-payees .admin-header.employee-header--exp-desk .employee-header-page-heading {
            margin-left: 0 !important;
            min-width: 0;
            flex: 1 1 auto;
            gap: 4px !important;
        }
        body.page-manage-payees .admin-header.employee-header--exp-desk .employee-header-page-title {
            font-size: clamp(1.125rem, 2vw, 1.5rem) !important;
            font-weight: 700 !important;
            color: #0f172a !important;
            letter-spacing: -0.02em !important;
            line-height: 1.2 !important;
            white-space: nowrap;
        }
        body.page-manage-payees .admin-header.employee-header--exp-desk .employee-header-page-subtitle {
            font-size: 0.82rem !important;
            color: inherit !important;
            display: flex !important;
            align-items: center !important;
            gap: 0.35rem !important;
            line-height: 1.3 !important;
            margin: 0 !important;
        }
        body.page-manage-payees .vv-breadcrumb,
        body.page-manage-payees .exp-desk-breadcrumb {
            display: inline-flex;
            flex-wrap: wrap;
            align-items: center;
            gap: 0.35rem;
            margin: 0;
            font-size: 0.82rem;
            line-height: 1.3;
        }
        body.page-manage-payees .vv-breadcrumb-link {
            color: #2563eb !important;
            font-weight: 600;
            text-decoration: none !important;
        }
        body.page-manage-payees .vv-breadcrumb-link:hover {
            color: #1d4ed8 !important;
            text-decoration: underline !important;
        }
        body.page-manage-payees .vv-breadcrumb-sep {
            color: #94a3b8;
        }
        body.page-manage-payees .vv-breadcrumb-current {
            color: #64748b;
            font-weight: 600;
        }
        body.page-manage-payees .admin-header.employee-header--exp-desk .header-right.header-actions-tray {
            display: flex !important;
            align-items: center !important;
            justify-content: flex-end !important;
            margin-left: auto !important;
            flex: 0 0 auto !important;
            gap: 0.55rem !important;
        }
        body.page-manage-payees .payees-header-add {
            font-size: 13px;
            font-weight: 600;
            padding: 6px 14px;
            white-space: nowrap;
        }
        body.page-manage-payees .main-content {
            padding: 0.35rem 1.25rem 1.25rem !important;
            background: transparent !important;
        }
        body.page-manage-payees .payees-desk-results {
            width: 100%;
            max-width: 100%;
        }
        body.page-manage-payees .exp-desk-table-wrap {
            overflow: auto;
            border: 1px solid #e2e8f0;
            border-radius: 14px;
            background: #fff;
            width: 100%;
        }
        body.page-manage-payees .exp-desk-table {
            width: 100%;
            min-width: 720px;
            border-collapse: separate;
            border-spacing: 0;
            font-size: 0.78rem;
        }
        body.page-manage-payees .exp-desk-table th {
            text-align: left;
            padding: 0.55rem 0.75rem;
            background: #f8fafc;
            color: #0f172a;
            font-size: 0.75rem;
            font-weight: 600;
            border-bottom: 1px solid #e2e8f0;
            white-space: nowrap;
            vertical-align: middle;
            position: sticky;
            top: 0;
            z-index: 2;
            box-shadow: inset 0 -1px 0 #e2e8f0;
        }
        body.page-manage-payees .exp-desk-table td {
            padding: 0.55rem 0.75rem;
            border-bottom: 1px solid #f1f5f9;
            vertical-align: middle;
            color: #334155;
        }
        body.page-manage-payees .exp-desk-table tbody tr {
            cursor: pointer;
        }
        body.page-manage-payees .exp-desk-table tbody tr:hover td {
            background: #f8fafc;
        }
        body.page-manage-payees .exp-desk-table th.col-actions,
        body.page-manage-payees .exp-desk-table td.col-actions {
            text-align: right;
            white-space: nowrap;
            width: 6.5rem;
        }
        body.page-manage-payees .exp-desk-party {
            display: inline-flex;
            align-items: center;
            gap: 0.55rem;
            min-width: 0;
            max-width: 22rem;
        }
        body.page-manage-payees .exp-desk-party-av {
            flex: 0 0 auto;
            width: 1.85rem;
            height: 1.85rem;
            border-radius: 999px;
            border: 1px solid transparent;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            font-size: 0.65rem;
            font-weight: 700;
            letter-spacing: 0.02em;
        }
        body.page-manage-payees .exp-desk-party-av--tone-0 { background: #ffedd5; color: #9a3412; border-color: #fed7aa; }
        body.page-manage-payees .exp-desk-party-av--tone-1 { background: #dbeafe; color: #1d4ed8; border-color: #bfdbfe; }
        body.page-manage-payees .exp-desk-party-av--tone-2 { background: #dcfce7; color: #15803d; border-color: #bbf7d0; }
        body.page-manage-payees .exp-desk-party-av--tone-3 { background: #ede9fe; color: #6d28d9; border-color: #ddd6fe; }
        body.page-manage-payees .exp-desk-party-av--tone-4 { background: #fce7f3; color: #be185d; border-color: #fbcfe8; }
        body.page-manage-payees .exp-desk-party-av--tone-5 { background: #cffafe; color: #0e7490; border-color: #a5f3fc; }
        body.page-manage-payees .exp-desk-party-av--tone-6 { background: #fef3c7; color: #b45309; border-color: #fde68a; }
        body.page-manage-payees .exp-desk-party-av--tone-7 { background: #e0e7ff; color: #4338ca; border-color: #c7d2fe; }
        body.page-manage-payees .exp-desk-party-av--tone-8 { background: #f3e8ff; color: #7e22ce; border-color: #e9d5ff; }
        body.page-manage-payees .exp-desk-party-av--tone-9 { background: #f1f5f9; color: #475569; border-color: #e2e8f0; }
        body.page-manage-payees .exp-desk-party-name {
            font-size: 0.78rem;
            font-weight: 600;
            color: #0f172a;
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
            max-width: 16rem;
        }
        body.page-manage-payees .exp-desk-type {
            display: inline-flex;
            align-items: center;
            font-size: 0.72rem;
            font-weight: 600;
            color: #334155;
        }
        body.page-manage-payees .exp-desk-muted {
            color: #64748b;
            font-size: 0.78rem;
        }
        body.page-manage-payees .payees-row-actions {
            display: inline-flex;
            align-items: center;
            justify-content: flex-end;
            gap: 0.35rem;
        }
        body.page-manage-payees .exp-desk-empty {
            padding: 1.5rem 1rem;
            text-align: center;
            color: #64748b;
        }
        html[data-theme="dark"] body.page-manage-payees.dashboard {
            background: #0b141a !important;
            color: #e9edef;
        }
        html[data-theme="dark"] body.page-manage-payees .admin-header.employee-header--exp-desk {
            background: #0b141a !important;
        }
        html[data-theme="dark"] body.page-manage-payees .admin-header.employee-header--exp-desk .employee-header-page-title,
        html[data-theme="dark"] body.page-manage-payees .employee-header-menu-btn {
            color: #e9edef !important;
        }
        html[data-theme="dark"] body.page-manage-payees .vv-breadcrumb,
        html[data-theme="dark"] body.page-manage-payees .exp-desk-breadcrumb,
        html[data-theme="dark"] body.page-manage-payees .vv-breadcrumb-link,
        html[data-theme="dark"] body.page-manage-payees .vv-breadcrumb-sep,
        html[data-theme="dark"] body.page-manage-payees .vv-breadcrumb-current {
            color: #00a884 !important;
        }
        html[data-theme="dark"] body.page-manage-payees .vv-breadcrumb-link:hover {
            color: #06cf9c !important;
        }
        html[data-theme="dark"] body.page-manage-payees .exp-desk-table-wrap,
        html[data-theme="dark"] body.page-manage-payees .exp-desk-table,
        html[data-theme="dark"] body.page-manage-payees .exp-desk-table thead,
        html[data-theme="dark"] body.page-manage-payees .exp-desk-table tbody,
        html[data-theme="dark"] body.page-manage-payees .exp-desk-table tr {
            background: #111b21 !important;
            border-color: #2a3942 !important;
            color: #e9edef !important;
        }
        html[data-theme="dark"] body.page-manage-payees .exp-desk-table th {
            background: #111b21 !important;
            color: #8696a0 !important;
            border-bottom-color: #2a3942 !important;
            box-shadow: inset 0 -1px 0 #2a3942 !important;
        }
        html[data-theme="dark"] body.page-manage-payees .exp-desk-table td {
            background: #111b21 !important;
            border-bottom-color: #2a3942 !important;
            color: #e9edef !important;
        }
        html[data-theme="dark"] body.page-manage-payees .exp-desk-table tbody tr:hover td {
            background: #202c33 !important;
        }
        html[data-theme="dark"] body.page-manage-payees .exp-desk-party-name {
            color: #e9edef !important;
        }
        html[data-theme="dark"] body.page-manage-payees .exp-desk-type,
        html[data-theme="dark"] body.page-manage-payees .exp-desk-muted {
            color: #8696a0 !important;
        }
        html[data-theme="dark"] body.page-manage-payees .action-btn {
            background: #111b21;
            border-color: #2a3942;
            color: #8696a0;
        }
        html[data-theme="dark"] body.page-manage-payees .action-btn:hover {
            background: #202c33;
            color: #e9edef;
        }
    </style>
</head>

<body class="dashboard page-manage-payees page-exp-desk">
    <?php require_once '../includes/header_admin.php'; ?>

    <main class="main-content">

        <?php if ($success): ?>
            <div class="alert alert-success" style="padding: 8px 12px; font-size: 13px;"><?= htmlspecialchars($success) ?>
            </div>
        <?php endif; ?>
        <?php if ($error): ?>
            <div class="alert alert-danger" style="padding: 8px 12px; font-size: 13px;"><?= htmlspecialchars($error) ?>
            </div>
        <?php endif; ?>

        <div class="payees-desk-results">
            <div class="exp-desk-table-wrap">
                <table class="exp-desk-table exp-desk-table--ledger">
                    <colgroup>
                        <col class="col-payee" style="width:28%">
                        <col class="col-type" style="width:16%">
                        <col class="col-tin" style="width:16%">
                        <col class="col-contact" style="width:28%">
                        <col class="col-actions" style="width:12%">
                    </colgroup>
                    <thead>
                        <tr>
                            <th class="col-payee">Name</th>
                            <th class="col-type">Type</th>
                            <th class="col-tin">TIN</th>
                            <th class="col-contact">Contact</th>
                            <th class="col-actions">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (!$payees): ?>
                            <tr>
                                <td colspan="5">
                                    <div class="exp-desk-empty">No payees found.</div>
                                </td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($payees as $p): ?>
                                <?php
                                $payeeName = trim((string) ($p['name'] ?? ''));
                                $payeeParts = preg_split('/\s+/', $payeeName) ?: [];
                                $payeeInitials = strtoupper(substr((string) ($payeeParts[0] ?? ''), 0, 1)
                                    . substr((string) ($payeeParts[1] ?? ''), 0, 1));
                                if ($payeeInitials === '') {
                                    $payeeInitials = '?';
                                }
                                $payeeTone = abs(crc32($payeeName)) % 10;
                                $payeeJson = htmlspecialchars(json_encode($p), ENT_QUOTES, 'UTF-8');
                                ?>
                                <tr class="exp-desk-row-clickable" onclick="editPayee(<?= $payeeJson ?>)">
                                    <td class="col-payee">
                                        <div class="exp-desk-party">
                                            <span class="exp-desk-party-av exp-desk-party-av--tone-<?= (int) $payeeTone ?>" aria-hidden="true"><?= htmlspecialchars($payeeInitials) ?></span>
                                            <span class="exp-desk-party-name" title="<?= htmlspecialchars($payeeName) ?>"><?= htmlspecialchars($payeeName) ?></span>
                                        </div>
                                    </td>
                                    <td class="col-type">
                                        <span class="exp-desk-type"><?= htmlspecialchars((string) ($p['type'] ?? '')) ?></span>
                                    </td>
                                    <td class="col-tin">
                                        <span class="exp-desk-muted"><?= htmlspecialchars((string) (($p['tin'] ?? '') !== '' ? $p['tin'] : '—')) ?></span>
                                    </td>
                                    <td class="col-contact">
                                        <span class="exp-desk-muted" title="<?= htmlspecialchars((string) ($p['contact_details'] ?? '')) ?>"><?= htmlspecialchars((string) (($p['contact_details'] ?? '') !== '' ? $p['contact_details'] : '—')) ?></span>
                                    </td>
                                    <td class="col-actions" onclick="event.stopPropagation()">
                                        <div class="payees-row-actions">
                                            <button type="button" class="action-btn edit" onclick="editPayee(<?= $payeeJson ?>)" title="Edit">
                                                <svg xmlns="http://www.w3.org/2000/svg" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                                    <path d="M11 4H4a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2v-7"></path>
                                                    <path d="M18.5 2.5a2.121 2.121 0 0 1 3 3L12 15l-4 1 1-4 9.5-9.5z"></path>
                                                </svg>
                                            </button>
                                            <form method="POST" style="display:inline;" onsubmit="return confirm('Are you sure you want to remove this payee?');">
                                                <input type="hidden" name="action" value="delete">
                                                <input type="hidden" name="id" value="<?= (int) $p['id'] ?>">
                                                <button type="submit" class="action-btn delete" title="Delete">
                                                    <svg xmlns="http://www.w3.org/2000/svg" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                                        <polyline points="3 6 5 6 21 6"></polyline>
                                                        <path d="M19 6v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6m3 0V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2"></path>
                                                        <line x1="10" y1="11" x2="10" y2="17"></line>
                                                        <line x1="14" y1="11" x2="14" y2="17"></line>
                                                    </svg>
                                                </button>
                                            </form>
                                        </div>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </main>

    <!-- Modal -->
    <div id="payeeModal" class="payee-modal" hidden>
        <div class="payee-modal-content">
            <span class="close" onclick="closeModal()">&times;</span>
            <h2 id="modalTitle" style="font-size:18px; margin-bottom:16px;">Add Payee</h2>
            <form method="POST">
                <input type="hidden" name="action" id="formAction" value="create">
                <input type="hidden" name="id" id="payeeId">

                <div class="form-group" style="margin-bottom:12px;">
                    <label style="font-size:13px; font-weight:500; margin-bottom:4px; display:block;">Name *</label>
                    <input type="text" name="name" id="payeeName" required class="form-control"
                        style="width:100%; padding:8px; font-size:13px; border:1px solid #d1d5db; border-radius:4px;">
                </div>

                <div class="form-group" style="margin-bottom:12px;">
                    <label style="font-size:13px; font-weight:500; margin-bottom:4px; display:block;">Type</label>
                    <select name="type" id="payeeType" class="form-control"
                        style="width:100%; padding:8px; font-size:13px; border:1px solid #d1d5db; border-radius:4px;">
                        <option value="Supplier">Supplier</option>
                        <option value="Staff">Staff</option>
                        <option value="Service Provider">Service Provider</option>
                        <option value="Government">Government</option>
                        <option value="Other">Other</option>
                    </select>
                </div>

                <div class="form-group" style="margin-bottom:12px;">
                    <label style="font-size:13px; font-weight:500; margin-bottom:4px; display:block;">TIN
                        (Optional)</label>
                    <input type="text" name="tin" id="payeeTin" class="form-control"
                        style="width:100%; padding:8px; font-size:13px; border:1px solid #d1d5db; border-radius:4px;">
                </div>

                <div class="form-group" style="margin-bottom:16px;">
                    <label style="font-size:13px; font-weight:500; margin-bottom:4px; display:block;">Contact
                        Details</label>
                    <textarea name="contact_details" id="payeeContact" class="form-control" rows="2"
                        style="width:100%; padding:8px; font-size:13px; border:1px solid #d1d5db; border-radius:4px;"></textarea>
                </div>

                <div class="form-actions"
                    style="margin-top: 20px; text-align: right; display:flex; justify-content:flex-end; gap:8px;">
                    <button type="button" onclick="closeModal()" class="btn"
                        style="background:#fff; border:1px solid #d1d5db; color:#374151; padding:6px 12px; border-radius:4px; font-size:13px; cursor:pointer;">Cancel</button>
                    <button type="submit" class="btn btn-primary"
                        style="background:#E4002B; color:#fff; border:none; padding:6px 16px; border-radius:4px; font-size:13px; cursor:pointer;">Save</button>
                </div>
            </form>
        </div>
    </div>

    <script>
        (function () {
            var modal = document.getElementById('payeeModal');
            if (modal && modal.parentNode !== document.body) {
                document.body.appendChild(modal);
            }

            function fillCreateForm() {
                document.getElementById('modalTitle').innerText = 'Add Payee';
                document.getElementById('formAction').value = 'create';
                document.getElementById('payeeId').value = '';
                document.getElementById('payeeName').value = '';
                document.getElementById('payeeType').value = 'Supplier';
                document.getElementById('payeeTin').value = '';
                document.getElementById('payeeContact').value = '';
            }

            window.openModal = function openModal() {
                fillCreateForm();
                if (!modal) return;
                modal.hidden = false;
                modal.classList.add('is-open');
            };

            window.editPayee = function editPayee(payee) {
                document.getElementById('modalTitle').innerText = 'Edit Payee';
                document.getElementById('formAction').value = 'edit';
                document.getElementById('payeeId').value = payee.id;
                document.getElementById('payeeName').value = payee.name;
                document.getElementById('payeeType').value = payee.type;
                document.getElementById('payeeTin').value = payee.tin || '';
                document.getElementById('payeeContact').value = payee.contact_details || '';
                if (!modal) return;
                modal.hidden = false;
                modal.classList.add('is-open');
            };

            window.closeModal = function closeModal() {
                if (!modal) return;
                modal.classList.remove('is-open');
                modal.hidden = true;
            };

            var addBtn = document.getElementById('payeesAddBtn');
            if (addBtn) {
                addBtn.addEventListener('click', function (event) {
                    event.preventDefault();
                    event.stopPropagation();
                    window.openModal();
                });
            }

            if (modal) {
                modal.addEventListener('click', function (event) {
                    if (event.target === modal) {
                        window.closeModal();
                    }
                });
            }
        })();
    </script>
</body>

</html>