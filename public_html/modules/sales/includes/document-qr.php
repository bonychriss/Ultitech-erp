<?php
/**
 * Optional QR printed on invoices and quotations (Sales Settings → QR-code).
 * Rounded modules + company logo (bottom-right of QR) + corner frame.
 * The block itself is pinned to the bottom-right of the document page/sheet.
 * Expects $company_settings. Uses $docType / $invoice when present to pick the toggle.
 */
if (!isset($company_settings) || !is_array($company_settings)) {
    return;
}

$__dqInvoice = (isset($invoice) && is_array($invoice)) ? $invoice : null;
$__dqDocType = isset($docType) ? (string) $docType : null;
$__dqKind = function_exists('sales_document_qr_kind')
    ? sales_document_qr_kind($__dqInvoice, $__dqDocType)
    : '';

if ($__dqKind === '' || !function_exists('sales_document_show_qr') || !sales_document_show_qr($company_settings, $__dqKind)) {
    return;
}

$__dqTarget = function_exists('sales_document_qr_target_url')
    ? sales_document_qr_target_url($company_settings, $__dqInvoice, $__dqKind)
    : '';
if ($__dqTarget === '') {
    return;
}

$__dqSrc = function_exists('sales_document_qr_image_src')
    ? sales_document_qr_image_src($__dqTarget, 112, $company_settings)
    : '';
if ($__dqSrc === '') {
    return;
}

$__dqMode = strtolower(trim((string) ($company_settings['document_qr_mode'] ?? 'link')));
$__dqCaption = trim((string) ($company_settings['document_qr_caption'] ?? ''));
if ($__dqCaption === '') {
    $__dqCaption = $__dqMode === 'product_ad'
        ? 'Scan to browse products'
        : 'Scan for more info';
}
?>
<style>
/* Pin QR to the bottom-right corner of the document page. */
.sheet,
.spare-sheet,
.truck-sheet,
.truck-sheet-second,
.lib-sheet,
.sales-doc-page {
    position: relative;
}
.sheet .document-qr-block--page-br,
.spare-sheet .document-qr-block--page-br,
.truck-sheet .document-qr-block--page-br,
.truck-sheet-second .document-qr-block--page-br,
.lib-sheet .document-qr-block--page-br,
.sales-doc-page .document-qr-block--page-br,
.document-qr-block.document-qr-block--page-br {
    display: block !important;
    visibility: visible !important;
    opacity: 1 !important;
    position: absolute !important;
    right: 8px !important;
    bottom: 8px !important;
    left: auto !important;
    top: auto !important;
    margin: 0 !important;
    padding: 0 !important;
    clear: none !important;
    text-align: right !important;
    z-index: 8 !important;
    max-width: 128px;
}
.document-qr-block--page-br .document-qr-image {
    width: 96px !important;
    height: 96px !important;
    max-width: 96px !important;
    max-height: 96px !important;
    min-width: 96px !important;
    min-height: 96px !important;
    display: block !important;
    margin: 0 0 0 auto !important;
    object-fit: contain !important;
    background: #fff !important;
}
.document-qr-block--page-br .document-qr-caption {
    text-align: center;
}
/* Keep centered footer text clear of the QR. */
.sheet .document-footer-closing,
.spare-sheet .document-footer-closing,
.truck-sheet .document-footer-closing,
.truck-sheet-second .document-footer-closing,
.lib-sheet .document-footer-closing,
.sales-doc-page .document-footer-closing {
    padding-right: 140px;
    box-sizing: border-box;
}
</style>
<div class="document-qr-block document-qr-block--page-br avoid-break">
    <div class="document-qr-frame" style="display:inline-block;position:relative;padding:10px;text-align:center;max-width:128px;background:#fff;">
        <span aria-hidden="true" style="position:absolute;top:2px;left:2px;width:14px;height:14px;border-top:2px solid #0f172a;border-left:2px solid #0f172a;border-radius:6px 0 0 0;"></span>
        <span aria-hidden="true" style="position:absolute;top:2px;right:2px;width:14px;height:14px;border-top:2px solid #0f172a;border-right:2px solid #0f172a;border-radius:0 6px 0 0;"></span>
        <span aria-hidden="true" style="position:absolute;bottom:2px;left:2px;width:14px;height:14px;border-bottom:2px solid #0f172a;border-left:2px solid #0f172a;border-radius:0 0 0 6px;"></span>
        <span aria-hidden="true" style="position:absolute;bottom:2px;right:2px;width:14px;height:14px;border-bottom:2px solid #0f172a;border-right:2px solid #0f172a;border-radius:0 0 6px 0;"></span>
        <img
            class="document-qr-image"
            src="<?= htmlspecialchars($__dqSrc, ENT_QUOTES, 'UTF-8') ?>"
            alt="QR code"
            width="96"
            height="96"
            crossorigin="anonymous"
        >
        <?php if ($__dqCaption !== ''): ?>
            <div class="document-qr-caption" style="margin-top:8px;font-size:10px;line-height:1.35;font-weight:600;letter-spacing:0.02em;color:#334155;">
                <?= htmlspecialchars($__dqCaption, ENT_QUOTES, 'UTF-8') ?>
            </div>
        <?php endif; ?>
    </div>
</div>
