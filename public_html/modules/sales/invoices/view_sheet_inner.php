<?php
/** @var array $invoice */
/** @var array $company_settings */
/** @var array $items */
$docFontStack = function_exists('sales_document_font_family_css')
    ? sales_document_font_family_css($company_settings ?? [])
    : "'Arima', Arial, 'Helvetica Neue', Helvetica, sans-serif";

$sheetH = static function ($value): string {
    return htmlspecialchars((string) ($value ?? ''), ENT_QUOTES, 'UTF-8');
};
?>
<div class="sheet-container" style="font-family: <?= $docFontStack ?>;">
    <?php if (($invoice['status'] ?? '') === 'paid'): ?>
    <div class="invoice-paid-watermark" aria-hidden="true"><span>PAID</span></div>
    <?php endif; ?>

    <div class="sheet" style="display: flex; flex-direction: column; min-height: 297mm; position: relative; padding-bottom: 120px; box-sizing: border-box;">
        <div class="quot-sheet-header" style="display: flex; justify-content: space-between; align-items: flex-start; gap: 12px; margin-bottom: 24px; min-width: 0;">
            <h1 class="sheet-title" style="margin: 0; font-size: 20pt; color: #1E272E; flex: 1 1 auto; min-width: 0; padding-right: 8px;">Invoice # <?php echo $sheetH($invoice['invoice_number'] ?? ''); ?></h1>
            <div class="quot-company-block" style="flex: 0 1 48%; max-width: 48%; min-width: 0; margin-left: auto; text-align: right; overflow-wrap: anywhere; word-break: break-word;">
                <?php
                    if (!isset($brandingLogoUrl) || $brandingLogoUrl === '') {
                        $brandingLogoUrl = function_exists('getCompanyLogoUrl') ? getCompanyLogoUrl() : '';
                    }
                ?>
                <?php if (!empty($brandingLogoUrl)): ?>
                <img src="<?php echo $sheetH($brandingLogoUrl); ?>" alt="Company Logo" style="display: block; margin-left: auto; max-height: 80px; max-width: 100%; height: auto; margin-bottom: 10px;">
                <?php endif; ?>
                <h5 class="mb-1 fw-bold" style="margin: 0; font-size: 11pt; color: #111; font-weight: bold; text-transform: uppercase;"><?php echo $sheetH($company_settings['company_name'] ?? ''); ?></h5>
                <p class="text-muted mb-0" style="margin: 0; font-size: 9.5pt; color: #000; white-space: pre-line;">
                    <?php echo $sheetH($company_settings['company_address'] ?? ''); ?>
                </p>
                <?php if (!empty($company_settings['company_phone'])): ?>
                    <p class="text-muted mb-0" style="margin: 0; font-size: 9.5pt; color: #000;">Phone: <?php echo $sheetH($company_settings['company_phone']); ?></p>
                <?php endif; ?>
                <?php if (!empty($company_settings['company_email'])): ?>
                    <p class="text-muted mb-0" style="margin: 0; font-size: 9.5pt; color: #000;">Email: <?php echo $sheetH($company_settings['company_email']); ?></p>
                <?php endif; ?>
                <?php if (!empty($company_settings['company_tin'])): ?>
                    <p class="text-muted mb-0" style="margin: 0; font-size: 9.5pt; color: #000;">TIN: <?php echo $sheetH($company_settings['company_tin']); ?></p>
                <?php endif; ?>
                <?php if (!empty($company_settings['company_vrn'])): ?>
                    <p class="text-muted mb-0" style="margin: 0; font-size: 9.5pt; color: #000;">VRN: <?php echo $sheetH($company_settings['company_vrn']); ?></p>
                <?php endif; ?>
            </div>
        </div>


        <div style="display: flex; flex-direction: column; flex: 1;">
            <div class="form-grid">
                <div class="left-col" style="width: 100%;">
                    <div class="form-value" style="font-size: 1rem; line-height: 1.4; color: #000;">
                        <strong style="font-size: 1.25rem; color: #000; font-weight: bold;"><?php echo $sheetH($invoice['company_name'] ?? $invoice['contact_person'] ?? '-'); ?></strong><br>
                        <?php
                            $receiverAddress = trim((string) ($invoice['address'] ?? ''));
                            if ($receiverAddress === '') {
                                $receiverAddress = trim((string) ($invoice['company_address'] ?? ''));
                            }
                        ?>
                        <?php if ($receiverAddress !== ''): ?>
                            <span><?php echo nl2br($sheetH($receiverAddress)); ?></span><br>
                        <?php endif; ?>
                        <?php if (!empty($invoice['email'])): ?>
                            <span><?php echo $sheetH($invoice['email']); ?></span><br>
                        <?php endif; ?>
                        <?php if (!empty($invoice['phone'])): ?>
                            <span><?php echo $sheetH($invoice['phone']); ?></span><br>
                        <?php endif; ?>
                        <?php
                        $custTaxId = $invoice['customer_tax_id'] ?? '';
                        $custTin = $invoice['tin'] ?? '';
                        $custVrn = $invoice['vrn'] ?? '';
                        if (empty($custTin) && empty($custVrn) && !empty($custTaxId)) {
                            if (strpos((string) $custTaxId, '/') !== false) {
                                $parts = explode('/', (string) $custTaxId);
                                $custTin = trim($parts[0]);
                                $custVrn = trim($parts[1] ?? '');
                            } else {
                                $custTin = $custTaxId;
                            }
                        }
                        ?>
                        <?php if (!empty($custTin)): ?>
                            <span>TIN: <?php echo $sheetH($custTin); ?></span><br>
                        <?php endif; ?>
                        <?php if (!empty($custVrn)): ?>
                            <span>VRN: <?php echo $sheetH($custVrn); ?></span><br>
                        <?php endif; ?>
                    </div>
                </div>
            </div>

            <table style="width: 100%; border: 1px solid #000; border-collapse: collapse; margin: 10px 0;">
                <tr>
                    <td style="width: 33.33%; padding: 8px; border-right: 1px solid #ccc; vertical-align: top;">
                        <div style="font-weight: bold; font-size: 8.5pt; text-transform: uppercase; color: #000; margin-bottom: 4px;">Invoice Date</div>
                        <div style="font-size: 11pt; color: #111;"><?php echo !empty($invoice['invoice_date']) ? date('d/m/Y', strtotime((string) $invoice['invoice_date'])) : '-'; ?></div>
                    </td>
                    <td style="width: 33.33%; padding: 8px; border-right: 1px solid #ccc; vertical-align: top;">
                        <div style="font-weight: bold; font-size: 8.5pt; text-transform: uppercase; color: #000; margin-bottom: 4px;">Due Date</div>
                        <div style="font-size: 11pt; color: #111;"><?php echo !empty($invoice['due_date']) ? date('d/m/Y', strtotime((string) $invoice['due_date'])) : '-'; ?></div>
                    </td>
                    <td style="width: 33.33%; padding: 8px; vertical-align: top;">
                        <div style="font-weight: bold; font-size: 8.5pt; text-transform: uppercase; color: #000; margin-bottom: 4px;">Salesperson</div>
                        <div style="font-size: 11pt; color: #111;"><?php echo $sheetH($invoice['salesperson'] ?? '-'); ?></div>
                    </td>
                </tr>
            </table>


            <div class="notebook">
                <?php
                $sheetImageKind = (!empty($isTruckOrder) || (($invoice['order_type'] ?? '') === 'truck')) ? 'truck' : 'spare';
                $sheetShowImageCol = !function_exists('sales_document_show_image_column')
                    || sales_document_show_image_column(is_array($company_settings ?? null) ? $company_settings : [], $sheetImageKind);
                ?>
                <table class="o-table" style="width: 100%; border-collapse: collapse; table-layout: fixed;">
                    <colgroup>
                        <?php if ($sheetShowImageCol): ?><col style="width: 58px;"><?php endif; ?>
                        <col style="width: 18%;">
                        <col>
                        <col style="width: 52px;">
                        <col style="width: 96px;">
                        <col style="width: 104px;">
                    </colgroup>
                    <thead style="display: table-header-group;">
                        <tr style="background-color: #ffd700;">
                            <?php if ($sheetShowImageCol): ?>
                            <th style="padding: 6px 4px; text-align: left; border-bottom: 2px solid #000; font-weight: normal; background-color: #ffd700; -webkit-print-color-adjust: exact; print-color-adjust: exact;">PHOTO</th>
                            <?php endif; ?>
                            <th style="padding: 6px 4px; text-align: left; border-bottom: 2px solid #000; font-weight: normal; background-color: #ffd700; -webkit-print-color-adjust: exact; print-color-adjust: exact;">PRODUCT</th>
                            <th style="padding: 6px 4px; text-align: left; border-bottom: 2px solid #000; font-weight: normal; background-color: #ffd700; -webkit-print-color-adjust: exact; print-color-adjust: exact;">DESCRIPTION</th>
                            <th style="padding: 6px 4px; text-align: center; border-bottom: 2px solid #000; font-weight: normal; background-color: #ffd700; -webkit-print-color-adjust: exact; print-color-adjust: exact;">QTY</th>
                            <th class="num" style="padding: 6px 4px; text-align: right; white-space: nowrap; border-bottom: 2px solid #000; font-weight: normal; background-color: #ffd700; -webkit-print-color-adjust: exact; print-color-adjust: exact;">UNIT PRICE</th>
                            <th class="num" style="padding: 6px 4px; text-align: right; white-space: nowrap; border-bottom: 2px solid #000; font-weight: normal; background-color: #ffd700; -webkit-print-color-adjust: exact; print-color-adjust: exact;">SUBTOTAL</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($items as $item): ?>
                            <tr style="page-break-inside: avoid; break-inside: avoid;">
                                <?php if ($sheetShowImageCol): ?>
                                <td style="text-align: center; padding: 6px 4px; border-bottom: 1px solid #eee; vertical-align: middle;">

                                    <?php
                                        $pid = (int) ($item['product_id'] ?? 0);
                                        $img = $item['main_image'] ?? '';
                                        if ($pid > 0):
                                            $imgUrl = function_exists('sales_order_item_image_url')
                                                ? sales_order_item_image_url($item, 'medium')
                                                : app_url('/stock/product_image.php?product_id=' . $pid . '&size=medium&file=' . rawurlencode((string) $img));
                                    ?>
                                        <img src="<?php echo $sheetH($imgUrl); ?>"
                                             alt="Product"
                                             style="max-width: 60px; max-height: 60px; border-radius: 4px;"
                                             onerror="this.style.display='none'; this.nextElementSibling.style.display='flex';">
                                        <div style="display: none; width: 60px; height: 60px; background: #eee; border-radius: 4px; align-items: center; justify-content: center; font-size: 10px; color: #aaa;">No Image</div>
                                    <?php else: ?>
                                        <div style="width: 60px; height: 60px; background: #eee; border-radius: 4px; display: flex; align-items: center; justify-content: center; font-size: 10px; color: #aaa;">No Image</div>
                                    <?php endif; ?>
                                </td>
                                <?php endif; ?>
                                <td style="padding: 6px 4px; border-bottom: 1px solid #eee; vertical-align: middle;">
                                    <div style="font-weight: normal; color: #111;"><?php echo $sheetH($item['product_name'] ?? ''); ?></div>
                                </td>
                                <td style="padding: 6px 4px; border-bottom: 1px solid #eee; vertical-align: middle; font-size: 0.85rem; color: #555;">
                                    <?php
                                        $desc = function_exists('sales_order_item_display_description')
                                            ? sales_order_item_display_description($item)
                                            : trim((string) ($item['description'] ?? ($item['notes'] ?? '')));
                                        echo nl2br($sheetH($desc));
                                    ?>
                                </td>
                                <td class="num" style="text-align: center; padding: 6px 4px; border-bottom: 1px solid #eee; vertical-align: middle; white-space: nowrap;">
                                    <?php echo number_format((float) ($item['quantity'] ?? 0), 2); ?>
                                </td>
                                <td class="num" style="text-align: right; padding: 6px 4px; border-bottom: 1px solid #eee; vertical-align: middle; white-space: nowrap;">
                                    <?php echo number_format((float) ($item['unit_price'] ?? 0), 2); ?>
                                </td>
                                <td class="num" style="text-align: right; padding: 6px 4px; border-bottom: 1px solid #eee; vertical-align: middle; white-space: nowrap;">
                                    <?php echo number_format((float) ($item['line_total'] ?? ((float) ($item['quantity'] ?? 0) * (float) ($item['unit_price'] ?? 0))), 2); ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>

            </div>

            <div style="display: flex; justify-content: flex-end; margin-top: 20px; max-width: 100%;">
                <table class="o-totals-table" style="width: auto; min-width: 300px; max-width: 100%;">
                    <tr class="o-totals-muted">
                        <td>Untaxed Amount:</td>
                        <td style="white-space: nowrap; text-align: right;"><?php echo $sheetH($invoice['currency'] ?? 'TZS') . ' ' . number_format((float) ($invoice['subtotal'] ?? 0), 2); ?></td>
                    </tr>
                    <?php if (isset($invoice['discount_amount']) && (float) $invoice['discount_amount'] > 0): ?>
                    <tr class="o-totals-muted">
                        <td>Discount:</td>
                        <td>-<?php echo $sheetH($invoice['currency'] ?? 'TZS') . ' ' . number_format((float) $invoice['discount_amount'], 2); ?></td>
                    </tr>
                    <?php endif; ?>
                    <tr class="o-totals-muted">
                        <td>Taxes:</td>
                        <td style="white-space: nowrap; text-align: right;"><?php echo $sheetH($invoice['currency'] ?? 'TZS') . ' ' . number_format((float) ($invoice['tax_amount'] ?? 0), 2); ?></td>
                    </tr>
                    <?php if (isset($invoice['shipping_charges']) && (float) $invoice['shipping_charges'] > 0): ?>
                    <tr class="o-totals-muted">
                        <td>Shipping:</td>
                        <td><?php echo $sheetH($invoice['currency'] ?? 'TZS') . ' ' . number_format((float) $invoice['shipping_charges'], 2); ?></td>
                    </tr>
                    <?php endif; ?>
                    <tr class="o-totals-grand">
                        <td>Total:</td>
                        <td style="white-space: nowrap; text-align: right;"><?php echo $sheetH($invoice['currency'] ?? 'TZS') . ' ' . number_format((float) ($invoice['total_amount'] ?? 0), 2); ?></td>
                    </tr>
                    <tr class="o-totals-due">
                        <td>Amount Due:</td>
                        <td style="white-space: nowrap; text-align: right;"><?php
                            $balanceDue = $invoice['balance_due'] ?? $invoice['total_amount'] ?? 0;
                            echo $sheetH($invoice['currency'] ?? 'TZS') . ' ' . number_format((float) $balanceDue, 2);
                        ?></td>
                    </tr>
                </table>
            </div>
            <?php
            $sheetPaymentHtml = function_exists('sales_document_payment_details_html')
                ? trim((string) sales_document_payment_details_html($company_settings, false))
                : '';
            if ($sheetPaymentHtml === '') {
                $sheetPaymentDetails = function_exists('sales_document_payment_details')
                    ? sales_document_payment_details($company_settings, false)
                    : trim((string) ($company_settings['bank_details'] ?? $company_settings['spare_payment_details'] ?? ''));
                $sheetPaymentHtml = $sheetPaymentDetails !== ''
                    ? nl2br($sheetH($sheetPaymentDetails))
                    : '';
            }
            ?>
            <?php if ($sheetPaymentHtml !== ''): ?>
                <div class="quot-bank-details" style="margin-top: 18px;">
                    <div style="font-weight: 700; margin-bottom: 6px; color: #111827;">Payment details</div>
                    <div style="color: #4b5563; line-height: 1.5;">
                        <style>
                            .sales-pay-account-head{display:flex;align-items:center;gap:8px;margin-bottom:2px}
                            .sales-pay-account-logo{width:28px;height:28px;object-fit:contain;border-radius:4px;flex-shrink:0}
                            .sales-pay-account-label{font-weight:700;color:#111}
                            .sales-pay-accounts{display:flex;flex-direction:column;gap:10px}
                        </style>
                        <?php echo $sheetPaymentHtml; ?>
                    </div>
                </div>
            <?php endif; ?>
            <?php include __DIR__ . '/../includes/document-footer-message.php'; ?>
        </div>
    </div>
</div>
<?php
$salesDocTermsNumber = (string) ($invoice['invoice_number'] ?? $invoice['order_number'] ?? '');
$salesDocTermsTypeLabel = 'Invoice';
$salesDocTermsSignatureUrl = (string) ($signatureUrl ?? '');
include __DIR__ . '/../includes/document-settings-second-page.php';
?>
