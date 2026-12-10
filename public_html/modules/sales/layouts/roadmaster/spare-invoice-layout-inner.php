<?php
// spare-invoice-layout-inner.php
// High-fidelity redesign for Roadmaster Spares Limited
// Matches the provided reference image layout
// Expected variables: $invoice, $items, $company_settings, $currency, $is_print, $logoUrl, $signatureUrl
// $document_footer_closing: if false, hide shared closing line (e.g. non-last PDF page). Default true.

if (!isset($document_footer_closing)) {
    $document_footer_closing = true;
}

$layout = (int) ($company_settings['spare_part_layout'] ?? 1);
$headerBg = ($layout == 2 || $layout == 1) ? '#ffd700' : '#003366'; // Gold for Layout 1 & 2, Dark Blue for Layout 3
$headerColor = ($layout == 3) ? '#fff' : '#000'; // White text for Layout 3, Black for others

// Border definitions: Layout 1 is borderless (white/faint), others are boxed
$tableBorder = ($layout == 1) ? 'none' : '2px solid #000';
$thBorder = ($layout == 1) ? 'none' : '2px solid #000';
$tdBorder = ($layout == 1) ? 'none' : '1px solid #000';
$tdVerticalBorder = ($layout == 1) ? 'none' : '2px solid #000';
// Visible line between each product row (layout 2/3 had none before; layout 1 was too faint on white/PDF).
$rowSeparator = ($layout == 1) ? '1px solid #9e9e9e' : '1px solid #000';

// Layout 1 header bar: light stone grey, black text, top/bottom rules only (no vertical dividers).
if ($layout === 1) {
    $headerBg = '#E8E4DC';
    $headerColor = '#000000';
    $thBorder = '1.5px solid #000';
}

if ($layout === 4) {
    $headerBg = '#e8eef2';
    $headerColor = '#0f172a';
    $tableBorder = '1px solid #94a3b8';
    $thBorder = '1px solid #64748b';
    $tdBorder = '1px solid #cbd5e1';
    $tdVerticalBorder = '1px solid #94a3b8';
    $rowSeparator = '1px solid #cbd5e1';
}

$isRoadmaster = isRoadmaster();
$brandNavy = '#0D2A4A';
$brandYellow = '#000000';

$salesDocumentBrand = $salesDocumentBrand ?? null;
$docBrand = function_exists('sales_document_brand_profile')
    ? sales_document_brand_profile($company_settings, $salesDocumentBrand)
    : [
        'brand' => 'roadmaster',
        'main' => 'ROADMASTER',
        'sub' => 'SPARES LIMITED',
        'tagline' => 'YOUR TRUCK SPARES PARTNER',
        'navy' => $brandNavy,
        'accent' => $brandYellow,
        'grayscale_watermark' => true,
    ];
$isRoadmasterBrand = ($docBrand['brand'] ?? '') === 'roadmaster';
$docBrandNavy = (string) ($docBrand['navy'] ?? $brandNavy);
$docBrandAccent = (string) ($docBrand['accent'] ?? $brandYellow);

if (!$isRoadmasterBrand && (int) $layout === 3) {
    $headerBg = '#008784';
    $headerColor = '#fff';
}
if (!$isRoadmasterBrand && (int) $layout === 4) {
    $headerBg = '#eef6f6';
    $headerColor = '#0f172a';
}
// Roadmaster selected layouts: never Ultimate gold.
// Layout 1 keeps the light stone header bar; layout 2+ remap gold → brand navy.
if (
    $isRoadmasterBrand
    && (int) $layout !== 1
    && (
        (function_exists('sales_document_is_yellow_header_bg') && sales_document_is_yellow_header_bg($headerBg))
        || in_array(strtolower(ltrim($headerBg, '#')), ['ffd700', 'ffd000', 'ebda24', 'ffcc00', 'gold'], true)
    )
) {
    $headerBg = $docBrandNavy !== '' ? $docBrandNavy : $brandNavy;
    $headerColor = '#fff';
}

$spareDualMoney = null;
$spareDualCurrencies = [];
if (isset($invoiceDualCurrencyCtx) && is_array($invoiceDualCurrencyCtx) && is_callable($invoiceDualCurrencyCtx['render'] ?? null)) {
    $spareDualMoney = $invoiceDualCurrencyCtx['render'];
    $spareDualCurrencies = $invoiceDualCurrencyCtx['display_currencies'];
}

// Sales orders are passed as $invoice from modules/sales/orders/view.php — align keys with invoice rows.
if (!isset($invoice['invoice_number']) && isset($invoice['order_number'])) {
    $invoice['invoice_number'] = $invoice['order_number'];
}
if (!isset($invoice['invoice_date']) || $invoice['invoice_date'] === '' || $invoice['invoice_date'] === null) {
    $rawDate = $invoice['quote_date'] ?? $invoice['order_date'] ?? $invoice['created_at'] ?? null;
    $invoice['invoice_date'] = ($rawDate !== null && (string) $rawDate !== '') ? $rawDate : date('Y-m-d');
}
if (!array_key_exists('tax_amount', $invoice) || $invoice['tax_amount'] === null || $invoice['tax_amount'] === '') {
    $invoice['tax_amount'] = 0.0;
}
if (!isset($currency) || $currency === '') {
    $currency = $invoice['currency'] ?? ($company_settings['default_currency'] ?? 'TZS');
}
if (!isset($logoUrl) || $logoUrl === '') {
    $brandingLogo = function_exists('getCompanySetting') ? trim((string)getCompanySetting('company_logo', '')) : '';
    if ($brandingLogo !== '') {
        $logoUrl = app_url('/' . ltrim($brandingLogo, '/'));
    } else {
        $logoFile = $company_settings['company_logo'] ?? 'Untitled.jpg';
        $logoUrl = function_exists('app_url') ? app_url('/assets/images/' . ltrim((string) $logoFile, '/')) : ('/assets/images/' . ltrim((string) $logoFile, '/'));
    }
}
if (!isset($signatureUrl) || $signatureUrl === '') {
    $signatureUrl = function_exists('sales_resolve_document_signature_url')
        ? sales_resolve_document_signature_url($invoice, function_exists('sales_pdo') ? sales_pdo() : null)
        : '';
}

$invoiceDateTs = strtotime((string) $invoice['invoice_date']);
if ($invoiceDateTs === false) {
    $invoiceDateTs = time();
}

if (!empty($invoice['due_date'])) {
    $invoiceDueDate = $invoice['due_date'];
} elseif (!empty($invoice['valid_until'])) {
    $invoiceDueDate = $invoice['valid_until'];
} else {
    $rawDue = $invoice['quote_date'] ?? $invoice['order_date'] ?? $invoice['created_at'] ?? null;
    $invoiceDueDate = ($rawDue !== null && $rawDue !== '') ? date('Y-m-d', strtotime($rawDue . ' + 30 days')) : null;
}
$invoiceDueDateTs = strtotime((string) $invoiceDueDate);
if ($invoiceDueDateTs === false) {
    $invoiceDueDateTs = $invoiceDateTs;
}

/** Product thumbnail for line items: base64 if present, else products upload path (same as order catalogue). */
$roadmasterSpareItemImgSrc = static function (array $item): string {
    if (!empty($item['it_img_base64'])) {
        return (string) $item['it_img_base64'];
    }
    $pid = (int) ($item['product_id'] ?? 0);
    $img = $item['main_image'] ?? $item['image'] ?? '';
    if ($pid <= 0) {
        return '';
    }
    if (function_exists('sales_order_item_image_url')) {
        return sales_order_item_image_url($item, 'thumbnail');
    }
    if (function_exists('sales_product_image_url')) {
        return sales_product_image_url($pid, (string) $img, 'thumbnail');
    }
    $path = '/stock/product_image.php?product_id=' . $pid . '&size=thumbnail&file=' . rawurlencode(basename((string) $img));
    return function_exists('app_url') ? app_url($path) : $path;
};

$docFontStack = function_exists('sales_document_font_family_css')
    ? sales_document_font_family_css($company_settings ?? [])
    : "'Montserrat', sans-serif";
$docFontImport = function_exists('sales_document_font_import_css')
    ? sales_document_font_import_css($company_settings ?? [])
    : "@import url('https://fonts.googleapis.com/css2?family=Montserrat:wght@400;600;700;800&family=Roboto:wght@400;700&display=swap');";

?>
<style>
    <?= $docFontImport ?>

    .spare-sheet {
        background: white;
        padding: 40px;
        width: 210mm;
        min-height: auto;
        margin: 0 auto;
        position: relative;
        font-family: <?= $docFontStack ?>;
        color: #000;
        box-sizing: border-box;
        border-top: none;
        display: flex;
        flex-direction: column;
    }

    @media screen {
        .spare-sheet {
            min-height: 297mm;
        }
    }

    .spare-sheet > .spare-doc-end {
        margin-top: auto !important;
        padding-top: 16px;
        padding-bottom: 4px;
        flex-shrink: 0;
        display: block !important;
        position: relative;
        width: 100%;
        box-sizing: border-box;
        text-align: center;
        min-height: 128px;
    }

    .spare-sheet > .spare-doc-end > .document-footer-closing {
        margin-top: 0 !important;
        padding-top: 0 !important;
        padding-left: 0;
        padding-right: 140px;
        width: 100%;
        text-align: center !important;
    }

    .spare-sheet .document-qr-block {
        display: block !important;
        visibility: visible !important;
        opacity: 1 !important;
        margin: 0 !important;
        padding: 0 !important;
        text-align: center !important;
        position: absolute !important;
        right: 0;
        bottom: 0;
        z-index: 6;
    }

    .spare-sheet .document-qr-image {
        width: 96px !important;
        height: 96px !important;
        max-width: 96px !important;
        max-height: 96px !important;
        min-width: 96px !important;
        min-height: 96px !important;
        display: block !important;
        object-fit: contain !important;
        background: #fff !important;
    }

    @media print {
        .spare-sheet > .spare-doc-end {
            position: absolute;
            left: 10mm;
            right: 10mm;
            bottom: 8mm;
            margin-top: 0 !important;
            padding-top: 0;
        }
    }


    .pdf-mode .spare-sheet,
    body.pdf-mode .spare-sheet {
        width: 210mm !important;
        max-width: 210mm !important;
        min-width: 210mm !important;
        padding: 8mm 12mm !important;
        margin: 0 !important;
        box-sizing: border-box !important;
        min-height: auto !important;
        overflow: visible !important;
    }

    @media print {
        .spare-sheet {
            min-height: auto !important;
            width: 210mm !important;
            max-width: 210mm !important;
            margin: 0 auto !important;
            padding: 8mm 10mm !important;
            font-size: 11pt !important;
        }
        .spare-company-name-main { font-size: 26pt !important; }
        .spare-company-name-sub { font-size: 16pt !important; }
        .spare-doc-title { font-size: 22pt !important; }
        .spare-header-right {
            width: 46% !important;
            min-width: 230px !important;
        }
        .spare-meta-row,
        .spare-meta-label,
        .spare-meta-value {
            white-space: nowrap !important;
            flex-wrap: nowrap !important;
        }
        .spare-meta-label {
            width: auto !important;
        }
        .spare-address-block,
        .spare-meta-row,
        .spare-bill-bar,
        .spare-table th,
        .spare-table td,
        .spare-totals-table td,
        .spare-bottom-info,
        .spare-terms { font-size: 10pt !important; }
        .spare-payment-heading,
        .spare-payment-details { font-size: 11.5pt !important; }
    }

    body.pdf-mode .spare-sheet {
        font-size: 11pt !important;
    }
    body.pdf-mode .spare-table th,
    body.pdf-mode .spare-table td,
    body.pdf-mode .spare-address-block,
    body.pdf-mode .spare-meta-row { font-size: 10pt !important; }
    body.pdf-mode .spare-meta-row,
    body.pdf-mode .spare-meta-label,
    body.pdf-mode .spare-meta-value {
        white-space: nowrap !important;
        flex-wrap: nowrap !important;
    }
    body.pdf-mode .spare-header-right {
        min-width: 0 !important;
        max-width: 46% !important;
    }
    body.pdf-mode .spare-header-left {
        min-width: 0 !important;
        max-width: 54% !important;
    }

    .spare-header {
        display: flex;
        justify-content: space-between;
        margin-bottom: 20px;
    }

    /* Left Side: Logo and Company Info */
    .spare-header-left {
        width: 60%;
    }

    .spare-logo-container {
        display: flex;
        flex-direction: column;
        align-items: flex-start;
        margin-bottom: 10px;
    }

    .spare-logo-img {
        max-height: 55px;
        width: auto;
        max-width: 220px;
        object-fit: contain;
        object-position: left center;
        display: block;
        margin-bottom: 2px;
        opacity: 1 !important;
        filter: none !important;
        -webkit-print-color-adjust: exact;
        print-color-adjust: exact;
    }

    .spare-company-name-main {
        font-size: 32px;
        font-weight: 800;
        color: <?= $docBrandNavy ?>;
        /* Navy Blue */
        line-height: 1;
        margin: 0;
        letter-spacing: -0.5px;
    }


    .spare-company-name-sub {
        font-size: 20px;
        font-weight: 700;
        color: #0d2a4a;
        margin-top: 2px;
        line-height: 1;
    }

    .spare-tagline {
        font-size: 9px;
        font-weight: 700;
        color: #666;
        text-transform: uppercase;
        margin-top: 4px;
        letter-spacing: 0.5px;
    }

    /* Watermark Styles (Layout 3) */
    .spare-watermark {
        position: absolute;
        top: 50%;
        left: 50%;
        transform: translate(-50%, -50%);
        opacity: 0.06;
        width: 400px;
        height: 400px;
        pointer-events: none;
        z-index: 0;
        display: flex;
        align-items: center;
        justify-content: center;
    }

    .spare-watermark img {
        width: 100%;
        height: auto;
        filter: grayscale(100%);
    }

    .spare-watermark.colored img {
        filter: none;
        opacity: 0.12;
    }

    /* html2canvas paints these logos solid; suppress in PDF capture. */
    body.pdf-mode .spare-watermark,
    .pdf-mode .spare-watermark {
        display: none !important;
    }

    /* Layout 1 / 2 header logo */
    .spare-logo-img.large {
        max-height: 88px;
        max-width: 300px;
        margin-bottom: 6px;
        opacity: 1 !important;
        filter: none !important;
    }

    /* Keep header logo above the faint background watermark. */
    .spare-header,
    .spare-logo-container {
        position: relative;
        z-index: 1;
    }

    .spare-address-block {
        font-size: 11px;
        color: #000;
        margin-top: 15px;
        line-height: 1.4;
    }

    /* Right Side: Document Title and Meta */
    .spare-header-right {
        width: 42%;
        min-width: 210px;
        text-align: right;
        flex-shrink: 0;
    }

    .spare-doc-title {
        font-size: 28px;
        font-weight: 800;
        margin-bottom: 20px;
        text-transform: uppercase;
        color: #000;
    }

    .spare-meta-row {
        display: flex;
        flex-wrap: nowrap;
        justify-content: flex-end;
        align-items: baseline;
        gap: 10px;
        font-size: 13px;
        margin-bottom: 5px;
        white-space: nowrap;
    }

    .spare-meta-label {
        font-weight: 400;
        margin-right: 0;
        width: auto;
        flex: 0 0 auto;
        text-align: right;
        white-space: nowrap;
    }

    .spare-meta-value {
        font-weight: 700;
        min-width: 7.5rem;
        flex: 0 0 auto;
        text-align: left;
        white-space: nowrap;
    }

    /* Bill To Bar */
    .spare-bill-bar {
        border: 2px solid <?= $docBrandAccent ?>;
        display: flex;
        padding: 5px 10px;
        font-size: 13px;
        font-weight: 700;
        margin-bottom: 15px;
        align-items: center;
    }


    .spare-bill-to-label {
        margin-right: 10px;
        white-space: nowrap;
    }

    .spare-bill-to-value {
        width: 40%;
        margin-right: 20px;
    }

    .spare-tin-vrn {
        display: flex;
        gap: 30px;
        flex: 1;
    }

    /* Gold Table */
    .spare-table {
        width: 100%;
        border-collapse: collapse;
        border: <?= $tableBorder ?>;
        margin-bottom: 0px;
        display: table !important;
        table-layout: fixed;
    }

    .spare-table thead {
        display: table-header-group !important;
    }

    .spare-table tbody {
        display: table-row-group !important;
    }

    .spare-table tbody tr {
        display: table-row !important;
        page-break-inside: avoid;
        break-inside: avoid;
    }

    .spare-table th {
        background-color: <?= $headerBg ?> !important;
        background: <?= $headerBg ?> !important;
        /* Branded header — keep fill when printing & PDF */
        color: <?= $headerColor ?> !important;
        border: <?= $thBorder ?>;
        padding: 6px 10px;
        font-size: 11px;
        font-weight: 800;
        text-align: center;
        text-transform: uppercase;
        -webkit-print-color-adjust: exact !important;
        print-color-adjust: exact !important;
        color-adjust: exact !important;
    }
    <?php if ((int) $layout === 1): ?>
    .spare-table thead th {
        border-top: 1.5px solid #000 !important;
        border-bottom: 1.5px solid #000 !important;
        border-left: none !important;
        border-right: none !important;
    }
    <?php endif; ?>

    .truck-dual-price {
        line-height: 1.35;
        text-align: right;
    }

    .truck-dual-price-line {
        font-size: 13px;
        font-weight: 400;
        color: #000;
    }

    .truck-dual-price-line + .truck-dual-price-line {
        margin-top: 2px;
    }

    .spare-table th,
    .spare-table td {
        display: table-cell !important;
    }

    .spare-table td {
        border-bottom: <?= $rowSeparator ?>;
        border-right: <?= $tdVerticalBorder ?>;
        border-left: <?= $tdVerticalBorder ?>;
        padding: 6px 10px;
        font-size: 13px;
        height: auto;
        min-height: 1.25em;
        vertical-align: middle;
    }

    .spare-table td.spare-line-img-cell {
        width: 48px;
        padding: 3px 4px !important;
        vertical-align: middle;
    }

    .spare-table .spare-line-img {
        width: 36px;
        height: 36px;
        object-fit: contain;
        background: #fff;
        display: block;
        margin: 0 auto;
        border: 1px solid #e5e5e5;
        box-sizing: border-box;
    }

    .spare-table .spare-line-img-placeholder {
        width: 36px;
        height: 36px;
        margin: 0 auto;
        background: #fff;
        border: 1px solid #ddd;
        box-sizing: border-box;
    }

    /* Keep text rows compact when the image column is present. */
    .spare-table:has(.spare-line-img-cell) td {
        padding-top: 4px;
        padding-bottom: 4px;
    }

    .spare-table tr:last-child td {
        border-bottom: <?= ($layout == 1) ? 'none' : '2px solid #000' ?>;
    }

    .t-img {
        width: 48px;
        text-align: center;
    }

    .t-name {}

    .t-part {
        width: 140px;
    }

    .t-qty {
        width: 60px;
        text-align: center;
    }

    .t-price {
        width: 120px;
        text-align: right;
    }

    .t-total {
        width: 130px;
        text-align: right;
    }

    /* Totals — clean right-aligned Subtotal / Tax / Total (reference style) */
    .spare-footer-area {
        margin-top: 12px;
    }

    .spare-totals-container {
        display: flex;
        justify-content: flex-end;
        align-items: flex-start;
    }

    .spare-totals-table {
        display: table !important;
        width: auto;
        min-width: 220px;
        max-width: 100%;
        border-collapse: collapse;
        border: none !important;
        table-layout: auto;
    }

    .spare-totals-table tr {
        display: table-row !important;
    }

    .spare-totals-table td {
        display: table-cell !important;
        padding: 4px 0 4px 28px;
        font-size: 13px;
        border: none !important;
        vertical-align: middle !important;
        white-space: nowrap;
        line-height: 1.45;
        color: #334155;
        font-weight: 400;
    }

    .spare-totals-table td:first-child {
        padding-left: 0;
        padding-right: 36px;
        text-align: left;
        text-transform: none;
        font-weight: 400;
        color: #475569;
    }

    .spare-totals-table td:last-child {
        text-align: right;
        font-weight: 400;
        width: auto;
        min-width: 110px;
        white-space: nowrap;
        font-variant-numeric: tabular-nums;
        color: #334155;
    }

    .spare-totals-table .truck-dual-price {
        display: block;
        text-align: right;
        white-space: nowrap;
        line-height: 1.35;
    }

    .spare-totals-table .truck-dual-price-line {
        display: block;
        white-space: nowrap;
        line-height: 1.35;
    }

    .spare-totals-table tr.row-amount-due td,
    .spare-totals-table tr.row-amount-due .truck-dual-price-line {
        color: #0f172a;
        padding-top: 10px;
    }

    .spare-totals-table tr.row-total td {
        border-top: 1px solid #0f172a !important;
        padding-top: 8px;
        font-weight: 700 !important;
        color: #0f172a !important;
    }

    .row-total {
        font-weight: 700 !important;
        color: #0f172a;
    }

    .spare-label-col {
        text-align: left;
        text-transform: none;
        font-weight: 400;
        white-space: nowrap;
    }

    /* Bottom Info */
    .spare-bottom-info {
        margin-top: 25px;
        font-size: 11px;
    }

    .spare-payment-heading {
        font-weight: 700;
        margin-bottom: 5px;
        color: #374151;
        font-size: 13px;
    }

    .spare-payment-details {
        font-weight: 400;
        margin-bottom: 15px;
        line-height: 1.65;
        font-size: 13px;
    }

    .sales-pay-accounts {
        display: flex;
        flex-direction: column;
        gap: 10px;
    }

    .sales-pay-account-head {
        display: flex;
        align-items: center;
        gap: 8px;
        margin-bottom: 2px;
    }

    .sales-pay-account-logo {
        width: 28px;
        height: 28px;
        object-fit: contain;
        border-radius: 4px;
        flex-shrink: 0;
    }

    .sales-pay-account-label {
        font-weight: 700;
        color: #111;
    }

    .sales-pay-account-lines {
        line-height: 1.55;
    }

    .spare-terms {
        margin-top: 20px;
        line-height: 1.4;
    }

    .spare-thank-you {
        text-align: center;
        margin-top: 30px;
        font-size: 14px;
    }

    .spare-thank-you strong {
        font-size: 16px;
        display: block;
        margin-bottom: 5px;
    }

    .spare-sig-container {
        text-align: right;
        width: 250px;
    }

    .spare-sig-image-wrapper {
        margin-bottom: 5px;
        min-height: 50px;
    }

    .spare-sig-image-wrapper img {
        max-height: 60px;
        object-fit: contain;
    }

    .spare-return-policy {
        font-size: 10px;
        color: #444;
        margin-top: 5px;
    }

    /* PDF pagination helpers: keep critical blocks together */
    .avoid-break {
        break-inside: avoid;
        page-break-inside: avoid;
    }
    .avoid-break * {
        break-inside: avoid;
        page-break-inside: avoid;
    }

    <?php if ((int) $layout === 2): ?>
    /* Layout 2: line totals in the items table should not be bold */
    .spare-table tbody td:last-child {
        font-weight: 400 !important;
    }
    <?php endif; ?>

</style>

<div class="spare-sheet">
    <?php
    // Case-insensitive: Roadmaster numbers use "Inv/2026/…" not "INV…".
    // Order-view also passes status + linked_invoice_id (title must follow pipeline, not SO- prefix alone).
    $spareDocNumber = (string) ($invoice['invoice_number'] ?? $invoice['order_number'] ?? '');
    $spareStatusKey = strtolower(trim((string) ($invoice['status'] ?? '')));
    $spareHasLinkedInvoice = !empty($hasLinkedInvoice)
        || !empty($invoice['linked_invoice_id'])
        || !empty($invoice['invoice_id']);
    if (stripos($spareDocNumber, 'DN') !== false) {
        $docType = 'DELIVERY NOTE';
    } elseif (stripos($spareDocNumber, 'INV') !== false) {
        $docType = 'INVOICE';
    } elseif (
        function_exists('sales_order_document_title_label')
        && (array_key_exists('order_number', $invoice) || $spareHasLinkedInvoice)
    ) {
        // Order/quotation desk only — never use invoice-row status (paid/unpaid) here.
        $docType = strtoupper(sales_order_document_title_label($spareStatusKey, (bool) $spareHasLinkedInvoice));
        if ($docType !== 'QUOTATION' && $docType !== 'SALES ORDER') {
            $docType = 'INVOICE';
        }
    } elseif (preg_match('/\b(QT|QUO|QUOTE|SO)\b/i', $spareDocNumber)) {
        $docType = 'QUOTATION';
    } elseif (array_key_exists('balance_due', $invoice) && !array_key_exists('order_number', $invoice)) {
        // Invoice view rows from `invoices` table.
        $docType = 'INVOICE';
    } else {
        $docType = 'QUOTATION';
    }

    if ($layout == 3 || $layout == 1): ?>
        <div class="spare-watermark <?= ($layout == 1) ? 'colored' : '' ?>">
            <img src="<?= $logoUrl ?>" alt="Watermark">
        </div>
    <?php endif; ?>
    <div class="spare-header">
        <div class="spare-header-left">
            <div class="spare-logo-container">
                <?php
                $spareHeaderLogo = trim((string) ($logoUrl ?? ''));
                $spareShowHeaderLogo = $spareHeaderLogo !== '' && ((int) $layout === 1 || (int) $layout === 2);
                $spareShowHeaderText = ((int) $layout !== 2) && !($spareShowHeaderLogo && (int) $layout === 1);
                ?>
                <?php if ($spareShowHeaderLogo): ?>
                    <img src="<?= htmlspecialchars($spareHeaderLogo, ENT_QUOTES, 'UTF-8') ?>"
                        class="spare-logo-img <?= ((int) $layout === 1 || (int) $layout === 2) ? 'large' : '' ?>"
                        alt="<?= htmlspecialchars((string) ($docBrand['main'] ?? 'Company logo'), ENT_QUOTES, 'UTF-8') ?>">
                <?php endif; ?>
                <?php if ($spareShowHeaderText): ?>
                    <h1 class="spare-company-name-main"><?= htmlspecialchars($docBrand['main']) ?></h1>
                    <?php if (!empty($docBrand['sub'])): ?>
                    <div class="spare-company-name-sub"><?= htmlspecialchars($docBrand['sub']) ?></div>
                    <?php endif; ?>
                    <?php if (!empty($docBrand['tagline'])): ?>
                    <div class="spare-tagline"><?= htmlspecialchars($docBrand['tagline']) ?></div>
                    <?php endif; ?>
                <?php endif; ?>
            </div>
            <div class="spare-address-block">
                <?= nl2br(htmlspecialchars((string) ($company_settings['company_address'] ?? ''))) ?><br>
                Phone: <?= htmlspecialchars((string) ($company_settings['company_phone'] ?? '')) ?><br>
                Email: <?= htmlspecialchars((string) ($company_settings['company_email'] ?? '')) ?>
            </div>
        </div>
        <div class="spare-header-right">
            <div class="spare-doc-title"><?= $docType ?></div>
            <div class="spare-meta-row">
                <span class="spare-meta-label"><?= $docType === 'INVOICE' ? 'Invoice No.:' : ($docType . ' No.:') ?></span>
                <span class="spare-meta-value"><?= htmlspecialchars((string) ($invoice['invoice_number'] ?? '')) ?></span>
            </div>
            <div class="spare-meta-row">
                <span class="spare-meta-label">Invoice Date:</span>
                <span class="spare-meta-value"><?= date('d/m/Y', $invoiceDateTs) ?></span>
            </div>
            <div class="spare-meta-row">
                <span class="spare-meta-label">Due Date:</span>
                <span class="spare-meta-value"><?= $invoiceDueDate ? date('d/m/Y', strtotime($invoiceDueDate)) : '-' ?></span>
            </div>
            <div class="spare-meta-row">
                <span class="spare-meta-label">Salesperson:</span>
                <span class="spare-meta-value"><?= htmlspecialchars($invoice['salesperson'] ?? '') ?></span>
            </div>
        </div>
    </div>

    <div class="spare-bill-bar">
        <span class="spare-bill-to-label">BILL TO:</span>
        <span class="spare-bill-to-value"><?= htmlspecialchars((string) ($invoice['company_name'] ?? '')) ?></span>
        <div class="spare-tin-vrn">
            <span>TIN: <?= htmlspecialchars($invoice['tin'] ?? '') ?></span>
            <span>VRN: <?= htmlspecialchars($invoice['vrn'] ?? '') ?></span>
        </div>
    </div>

    <?php
    $spareShowImageCol = !function_exists('sales_document_show_image_column')
        || sales_document_show_image_column(is_array($company_settings ?? null) ? $company_settings : [], 'spare');
    ?>
    <table class="spare-table">
        <thead>
            <tr>
                <?php
                $thFill = 'background-color:' . $headerBg . ';background:' . $headerBg . ';color:' . $headerColor
                    . ';-webkit-print-color-adjust:exact;print-color-adjust:exact;color-adjust:exact;';
                ?>
                <?php if ($spareShowImageCol): ?>
                <th style="width: 48px; <?= $thFill ?>">IMAGE</th>
                <?php endif; ?>
                <th style="<?= $thFill ?>">PART NAME</th>
                <th style="width: 140px; <?= $thFill ?>">PART NUMBER</th>
                <th style="width: 60px; <?= $thFill ?>">QTY</th>
                <th style="width: 120px; <?= $thFill ?>">UNIT PRICE (INC)<?php if ($spareDualCurrencies !== []): ?><br><span style="font-size:9px;font-weight:600;"><?= htmlspecialchars(implode(' / ', $spareDualCurrencies)) ?></span><?php endif; ?></th>
                <th style="width: 130px; <?= $thFill ?>">TOTAL (INC)<?php if ($spareDualCurrencies !== []): ?><br><span style="font-size:9px;font-weight:600;"><?= htmlspecialchars(implode(' / ', $spareDualCurrencies)) ?></span><?php endif; ?></th>
            </tr>
        </thead>
        <tbody>
            <?php
            $spareUpper = static function (string $value): string {
                return function_exists('mb_strtoupper') ? mb_strtoupper($value, 'UTF-8') : strtoupper($value);
            };
            foreach ($items as $item):
                $lineImgSrc = $spareShowImageCol ? $roadmasterSpareItemImgSrc($item) : '';
                $sparePartName = trim((string) (
                    !empty($item['product_name']) ? $item['product_name']
                        : (!empty($item['description']) ? $item['description']
                            : (!empty($item['notes']) ? $item['notes'] : 'Item'))
                ));
                $sparePartNumber = '';
                if (function_exists('sales_order_item_part_number')) {
                    $sparePartNumber = trim((string) sales_order_item_part_number($item));
                }
                if ($sparePartNumber === '') {
                    $sparePartNumber = trim((string) (
                        !empty($item['oem_number']) ? $item['oem_number']
                            : (!empty($item['model_number']) ? $item['model_number']
                                : (!empty($item['product_code']) ? $item['product_code'] : 'N/A'))
                    ));
                }
                if ($sparePartNumber === '') {
                    $sparePartNumber = 'N/A';
                }
                ?>
                <tr>
                    <?php if ($spareShowImageCol): ?>
                    <td class="spare-line-img-cell" style="text-align: center;">
                        <?php if ($lineImgSrc !== ''): ?>
                            <img class="spare-line-img" src="<?= htmlspecialchars($lineImgSrc, ENT_QUOTES, 'UTF-8') ?>"
                                alt="<?= htmlspecialchars($spareUpper($sparePartName), ENT_QUOTES, 'UTF-8') ?>"
                                onerror="this.style.display='none'; this.nextElementSibling.style.display='block';">
                            <div class="spare-line-img-placeholder" style="display: none;" role="presentation"></div>
                        <?php else: ?>
                            <div class="spare-line-img-placeholder" role="presentation"></div>
                        <?php endif; ?>
                    </td>
                    <?php endif; ?>
                    <td><?= htmlspecialchars($spareUpper($sparePartName)) ?>
                    </td>
                    <td style="text-align: center;">
                        <?= htmlspecialchars($spareUpper($sparePartNumber)) ?></td>
                    <td style="text-align: center;"><?= number_format($item['quantity'], 0) ?></td>
                    <td style="text-align: right;"><?= $spareDualMoney ? ($spareDualMoney)((float) $item['unit_price']) : number_format($item['unit_price'], 2) ?></td>
                    <td style="text-align: right;"><?= $spareDualMoney ? ($spareDualMoney)((float) $item['line_total']) : number_format($item['line_total'], 2) ?></td>
                </tr>
            <?php endforeach; ?>
        </tbody>
    </table>

    <?php
    $spareTaxAmt = (float) ($invoice['tax_amount'] ?? 0);
    $spareGrandAmt = (float) ($invoice['total_amount'] ?? 0);
    $spareSubAmt = array_key_exists('subtotal', $invoice) && $invoice['subtotal'] !== null && $invoice['subtotal'] !== ''
        ? (float) $invoice['subtotal']
        : max(0, $spareGrandAmt - $spareTaxAmt);
    $spareBalanceDue = array_key_exists('balance_due', $invoice)
        ? (float) $invoice['balance_due']
        : $spareGrandAmt;
    // Ultimate keeps the classic 4-line tax summary; Roadmaster stays Total + Amount Due.
    $spareShowClassicTaxTotals = !$isRoadmasterBrand;
    $spareFmtAmt = static function (float $amount) use ($spareDualMoney, $spareShowClassicTaxTotals, $invoice, $currency): string {
        if ($spareDualMoney) {
            return (string) ($spareDualMoney)($amount);
        }
        $formatted = number_format($amount, 2);
        // Ultimate classic totals use a currency prefix (e.g. TZS 360.00).
        if ($spareShowClassicTaxTotals) {
            $code = strtoupper(trim((string) ($invoice['currency'] ?? $currency ?? 'TZS')));
            if ($code === '') {
                $code = 'TZS';
            }
            return htmlspecialchars($code, ENT_QUOTES, 'UTF-8') . ' ' . $formatted;
        }
        return $formatted;
    };
    ?>
    <div class="spare-footer-area avoid-break">
        <div class="spare-totals-container">
            <table class="spare-totals-table">
                <?php if ($spareShowClassicTaxTotals): ?>
                <tr>
                    <td class="spare-label-col">Untaxed Amount:</td>
                    <td><?= $spareFmtAmt($spareSubAmt) ?></td>
                </tr>
                <tr>
                    <td class="spare-label-col">Taxes:</td>
                    <td><?= $spareFmtAmt($spareTaxAmt) ?></td>
                </tr>
                <?php endif; ?>
                <tr class="row-total">
                    <td class="spare-label-col"><?= $spareShowClassicTaxTotals ? 'Total:' : 'Total' ?></td>
                    <td><?= $spareFmtAmt($spareGrandAmt) ?></td>
                </tr>
                <?php if ($spareShowClassicTaxTotals || isset($invoice['balance_due'])): ?>
                <tr class="row-amount-due">
                    <td class="spare-label-col"><?= $spareShowClassicTaxTotals ? 'Amount Due:' : 'Amount Due' ?></td>
                    <td><?= $spareFmtAmt($spareBalanceDue) ?></td>
                </tr>
                <?php endif; ?>
            </table>
        </div>
    </div>

    <div class="spare-bottom-info avoid-break">
        <?php
        $sparePaymentHtml = function_exists('sales_document_payment_details_html')
            ? trim((string) sales_document_payment_details_html($company_settings, false))
            : '';
        if ($sparePaymentHtml === '') {
            $sparePaymentFallback = function_exists('sales_document_payment_details')
                ? sales_document_payment_details($company_settings, false)
                : trim((string) (
                    $company_settings['spare_payment_details']
                    ?? $company_settings['bank_details']
                    ?? ''
                ));
            $sparePaymentHtml = $sparePaymentFallback !== ''
                ? nl2br(htmlspecialchars($sparePaymentFallback))
                : '';
        }
        ?>
        <?php if ($sparePaymentHtml !== ''): ?>
        <div class="spare-payment-heading" style="color: #000;">Payment details</div>
        <div class="spare-payment-details">
            <?= $sparePaymentHtml ?>
        </div>
        <?php endif; ?>

        <?php
        $spareMoveFooterToPage2 = function_exists('sales_document_has_settings_second_page')
            && sales_document_has_settings_second_page($company_settings);
        ?>
        <?php if (!$spareMoveFooterToPage2): ?>
        <?php
        $spareOrderTerms = trim((string) (
            $invoice['terms_conditions']
            ?? $invoice['notes']
            ?? ''
        ));
        $spareTermsText = $spareOrderTerms !== ''
            ? $spareOrderTerms
            : trim((string) ($company_settings['spare_terms'] ?? ''));
        $spareValidityText = trim((string) ($company_settings['spare_validity'] ?? ''));
        ?>
        <?php if ($spareTermsText !== '' || $spareValidityText !== ''): ?>
        <div class="spare-terms">
            <?php if ($spareTermsText !== ''): ?>
            <?= nl2br(htmlspecialchars($spareTermsText)) ?>
            <?php endif; ?>
            <?php if ($spareValidityText !== ''): ?>
            <?php if ($spareTermsText !== ''): ?><br><?php endif; ?>
            <?= htmlspecialchars($spareValidityText) ?>
            <?php endif; ?>
        </div>
        <?php endif; ?>

        <?php
        $spareThanksNote = trim((string) ($company_settings['spare_thanks_note'] ?? ''));
        $spareReturnPolicy = trim((string) ($company_settings['spare_return_policy'] ?? ''));
        if (
            function_exists('sales_document_is_blank_footer_text')
            && sales_document_is_blank_footer_text($spareThanksNote)
        ) {
            $spareThanksNote = '';
        }
        ?>
        <?php if ($spareThanksNote !== '' || $spareReturnPolicy !== ''): ?>
        <div class="spare-thank-you">
            <?php if ($spareThanksNote !== ''): ?>
            <strong style="color: #000;"><?= htmlspecialchars($spareThanksNote) ?></strong>
            <?php endif; ?>
            <?php if ($spareReturnPolicy !== ''): ?>
            <div class="spare-return-policy">
                <?= htmlspecialchars($spareReturnPolicy) ?>
            </div>
            <?php endif; ?>
        </div>
        <?php endif; ?>
        <?php endif; ?>

    </div>

    <div class="spare-doc-end avoid-break">
        <?php
        // Always include so QR can render even when the closing footer line is empty/hidden.
        $__spareKeepFooterClosing = !empty($document_footer_closing);
        if (!$__spareKeepFooterClosing) {
            // Suppress only the text footer; document-footer-message.php still emits QR.
            $company_settings = is_array($company_settings ?? null) ? $company_settings : [];
            $__spareFooterBackup = $company_settings['document_footer_message'] ?? null;
            $__spareWebsiteBackup = $company_settings['company_website'] ?? ($company_settings['website'] ?? null);
            $company_settings['document_footer_message'] = '';
            $company_settings['company_website'] = '';
            $company_settings['website'] = '';
        }
        include __DIR__ . '/../../includes/document-footer-message.php';
        if (!$__spareKeepFooterClosing) {
            if ($__spareFooterBackup !== null) {
                $company_settings['document_footer_message'] = $__spareFooterBackup;
            }
            if ($__spareWebsiteBackup !== null) {
                $company_settings['company_website'] = $__spareWebsiteBackup;
                $company_settings['website'] = $__spareWebsiteBackup;
            }
        }
        ?>
    </div>
</div>
<?php if (!empty($spareMoveFooterToPage2)): ?>
<?php
$salesDocTermsNumber = (string) ($invoice['invoice_number'] ?? $invoice['order_number'] ?? '');
$salesDocTermsTypeLabel = !empty($docType) ? strip_tags((string) $docType) : 'Document';
$salesDocTermsSignatureUrl = (string) ($signatureUrl ?? '');
include __DIR__ . '/../../includes/document-settings-second-page.php';
?>
<?php endif; ?>