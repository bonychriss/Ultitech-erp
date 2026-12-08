<?php
/**
 * Optional QR printed on invoices and quotations (Sales Settings ? QR-code).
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
    ? sales_document_qr_image_src($__dqTarget, 112)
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
<div class="document-qr-block avoid-break" style="margin-top: 12px; padding-top: 4px; text-align: right; clear: both;">
    <div style="display: inline-block; text-align: center; max-width: 110px;">
        <img
            src="<?= htmlspecialchars($__dqSrc, ENT_QUOTES, 'UTF-8') ?>"
            alt="QR code"
            width="96"
            height="96"
            style="width: 96px; height: 96px; display: block; margin: 0 0 0 auto; image-rendering: pixelated;"
        >
        <?php if ($__dqCaption !== ''): ?>
            <div style="margin-top: 6px; font-size: 10px; line-height: 1.35; font-weight: 600; letter-spacing: 0.02em; color: #334155;">
                <?= htmlspecialchars($__dqCaption, ENT_QUOTES, 'UTF-8') ?>
            </div>
        <?php endif; ?>
    </div>
</div>
