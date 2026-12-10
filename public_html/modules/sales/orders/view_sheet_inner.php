<?php
/** @var array $order */
/** @var array $company_settings */
/** @var array $items */
/** @var string $currency */
$displayOrderNumber = (string) (($displayOrderNumber ?? '') !== '' ? $displayOrderNumber : ($order['order_number'] ?? ''));
$displayOrderNumber = preg_replace('/-OLD-\d+$/i', '', $displayOrderNumber) ?: $displayOrderNumber;
$orderStatusKey = strtolower(trim((string) ($order['status'] ?? '')));
$hasLinkedInvoice = !empty($hasLinkedInvoice);
$sheetTitleLabel = function_exists('sales_order_document_title_label')
    ? sales_order_document_title_label($orderStatusKey, $hasLinkedInvoice)
    : (($orderStatusKey === 'draft' || $orderStatusKey === 'quotation') ? 'Quotation' : 'Sales Order');
if ($sheetTitleLabel === 'Quotation') {
    $sheetDateLabel = 'Quote Date';
    $sheetDueLabel = 'Valid until';
} elseif ($sheetTitleLabel === 'Invoice') {
    $sheetDateLabel = 'Invoice Date';
    $sheetDueLabel = 'Due Date';
} else {
    $sheetDateLabel = 'Order Date';
    $sheetDueLabel = 'Valid until';
}
$taxCalculationMode = trim((string) getCompanySetting('tax_calculation_mode', 'exclusive'));
if (!in_array($taxCalculationMode, ['exclusive', 'inclusive'], true)) {
    $taxCalculationMode = 'exclusive';
}
$docFontStack = function_exists('sales_document_font_family_css')
    ? sales_document_font_family_css($company_settings ?? [])
    : "'Arima', Arial, 'Helvetica Neue', Helvetica, sans-serif";
?>
<div class="sheet-container" style="font-family: <?= $docFontStack ?>; font-size: 12px;">
    <div class="sheet" style="display: flex; flex-direction: column; font-family: inherit; position: relative; min-height: 297mm; padding-bottom: 120px; box-sizing: border-box;">
        <div class="sheet-header-title quot-sheet-header" style="display: flex; justify-content: space-between; align-items: flex-start; margin-bottom: 12px;">
            <h1 class="sheet-title<?= $sheetTitleLabel === 'Quotation' ? ' sheet-title--quotation' : '' ?>" style="font-size: 1.15rem;">
                <?php if ($sheetTitleLabel !== 'Quotation' && $sheetTitleLabel !== 'Invoice'): ?>
                    <?php echo htmlspecialchars($sheetTitleLabel, ENT_QUOTES, 'UTF-8'); ?> #
                <?php endif; ?>
                <?php echo htmlspecialchars($displayOrderNumber); ?>
            </h1>
            <div class="quot-company-block" style="text-align: right;">
                <?php 
                    $hasCompanyLogo = !empty($company_settings['company_logo_url']) || !empty($company_settings['company_logo']);
                    $logoPath = !empty($company_settings['company_logo_url']) ? $company_settings['company_logo_url'] : '/assets/images/' . ($company_settings['company_logo'] ?: 'Untitled.jpg');
                ?>
                <img src="<?php echo htmlspecialchars((string) $logoPath, ENT_QUOTES, 'UTF-8'); ?>" alt="Company Logo" crossorigin="anonymous" style="max-height: 56px; max-width: 100%; height: auto; margin-bottom: 6px;" onerror="this.style.display='none'">
                <?php if (!$hasCompanyLogo): ?>
                <h5 class="mb-1 fw-bold"><?php echo htmlspecialchars($company_settings['company_name']); ?></h5>
                <?php endif; ?>
                <p class="text-muted mb-0" style="white-space: pre-line; color: #000;"><?php echo htmlspecialchars($company_settings['company_address']); ?><?php if(!empty($company_settings['company_location'])): ?>, <?php echo htmlspecialchars($company_settings['company_location']); ?><?php endif; ?></p>
                <?php if(!empty($company_settings['company_tin'])): ?>
                    <p class="text-muted mb-0" style="color: #000;">TIN: <?php echo htmlspecialchars($company_settings['company_tin']); ?></p>
                <?php endif; ?>
                <?php if(!empty($company_settings['company_vrn'])): ?>
                    <p class="text-muted mb-0" style="color: #000;">VRN: <?php echo htmlspecialchars($company_settings['company_vrn']); ?></p>
                <?php endif; ?>
                <?php if(!empty($company_settings['company_phone'])): ?>
                    <p class="text-muted mb-0" style="color: #000;">Phone: <?php echo htmlspecialchars($company_settings['company_phone']); ?></p>
                <?php endif; ?>
                <?php if(!empty($company_settings['company_email'])): ?>
                    <p class="text-muted mb-0" style="color: #000;">Email: <?php echo htmlspecialchars($company_settings['company_email']); ?></p>
                <?php endif; ?>
            </div>
        </div>

        <div style="display: flex; flex-direction: column; flex: 1;">
            <div class="form-grid">
                <div class="left-col" style="width: 100%;">
                    <div class="form-value" style="font-size: 0.92rem; line-height: 1.35; color: #000;">
                        <strong style="font-size: 1.08rem; color: #000; font-weight: bold;"><?php echo htmlspecialchars((string) ($order['company_name'] ?? $order['contact_person'] ?? '-')); ?></strong><br>
                        <?php
                            $receiverAddress = trim((string) ($order['address'] ?? ''));
                            if ($receiverAddress === '') {
                                $receiverAddress = trim((string) ($order['company_address'] ?? ''));
                            }
                        ?>
                        <?php if ($receiverAddress !== ''): ?>
                            <span><?php echo nl2br(htmlspecialchars($receiverAddress)); ?></span><br>
                        <?php endif; ?>
                        <?php if (!empty($order['email'])): ?>
                            <span><?php echo htmlspecialchars($order['email']); ?></span><br>
                        <?php endif; ?>
                        <?php if (!empty($order['phone'])): ?>
                            <span><?php echo htmlspecialchars($order['phone']); ?></span><br>
                        <?php endif; ?>
                        <?php if (!empty($order['tin'])): ?>
                            <span>TIN: <?php echo htmlspecialchars($order['tin']); ?></span><br>
                        <?php endif; ?>
                        <?php if (!empty($order['vrn'])): ?>
                            <span>VRN: <?php echo htmlspecialchars($order['vrn']); ?></span><br>
                        <?php endif; ?>
                    </div>
                </div>
            </div>

            <div class="date-info-bar" style="margin-top: 10px; margin-bottom: 10px; border: 1px solid #000; display: flex; text-align: left;">
                <div style="flex: 1; padding: 4px 8px; border-right: 1px solid #ccc;">
                    <div style="font-weight: bold; font-size: 0.72rem;"><?php echo htmlspecialchars($sheetDateLabel); ?></div>
                    <div style="font-size: 0.78rem;"><?php echo date('d/m/Y', strtotime($order['quote_date'])); ?></div>
                </div>
                <div style="flex: 1; padding: 4px 8px; border-right: 1px solid #ccc;">
                    <div style="font-weight: bold; font-size: 0.72rem;"><?php echo htmlspecialchars($sheetDueLabel); ?></div>
                    <div style="font-size: 0.78rem;"><?php echo !empty($order['valid_until']) ? date('d/m/Y', strtotime($order['valid_until'])) : '-'; ?></div>
                </div>
                <div style="flex: 1; padding: 4px 8px;">
                    <div style="font-weight: bold; font-size: 0.72rem;">Salesperson</div>
                    <div style="font-size: 0.78rem;"><?php echo htmlspecialchars($order['salesperson'] ?? 'System Admin'); ?></div>
                </div>
            </div>

            <div class="notebook">
                <div class="ov-quote-items-heading" style="display: none;">Items (<?php echo count($items); ?>)</div>
                <table class="o-table ov-quote-items">
                    <thead>
                        <tr>
                            <th style="width: 6%; text-align: center;">S/N</th>
                            <th style="width: 11%; text-align: center;">Image</th>
                            <th style="width: 19%;">Product</th>
                            <th style="width: 25%;">Description</th>
                            <th class="num" style="width: 8%;">Qty</th>
                            <th class="num" style="width: 15.5%;">Unit Price</th>
                            <th class="num" style="width: 15.5%;">Subtotal</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($items as $itemIdx => $item): ?>
                            <tr style="page-break-inside: avoid; break-inside: avoid;">
                                <td class="ov-quote-item-number"><?php echo $itemIdx + 1; ?></td>
                                <td class="ov-quote-item-image">
                                    <?php 
                                        $pid = (int)($item['product_id'] ?? 0);
                                        $img = $item['main_image'] ?? '';
                                        if ($pid > 0):
                                            $imgUrl = function_exists('sales_order_item_image_url')
                                                ? sales_order_item_image_url($item, 'medium')
                                                : (function_exists('sales_product_image_url')
                                                    ? sales_product_image_url($pid, (string) $img, 'medium')
                                                    : app_url('/stock/product_image.php?product_id=' . $pid . '&size=medium&file=' . rawurlencode((string) $img)));
                                    ?>
                                        <img src="<?php echo htmlspecialchars($imgUrl, ENT_QUOTES, 'UTF-8'); ?>"
                                             crossorigin="anonymous"
                                             alt=""
                                             onerror="this.style.display='none'; this.nextElementSibling.style.display='flex';">
                                        <div style="display: none; width: 58px; height: 58px; margin: 0 auto; background: #f3f4f6; border: 1px solid #e5e7eb; border-radius: 6px; align-items: center; justify-content: center; font-size: 10px; color: #9ca3af;">No Image</div>
                                    <?php else: ?>
                                        <div style="width: 58px; height: 58px; margin: 0 auto; background: #f3f4f6; border: 1px solid #e5e7eb; border-radius: 6px; display: flex; align-items: center; justify-content: center; font-size: 10px; color: #9ca3af;">No Image</div>
                                    <?php endif; ?>
                                </td>
                                <td class="ov-quote-item-name"><?php echo htmlspecialchars($item['product_name']); ?></td>
                                <td class="ov-quote-item-description"><?php
                                    $desc = function_exists('sales_order_item_display_description')
                                        ? sales_order_item_display_description(is_array($item) ? $item : [])
                                        : trim((string) ($item['description'] ?? ''));
                                    echo nl2br(htmlspecialchars($desc));
                                ?></td>
                                <td class="num ov-quote-item-quantity"><?php echo number_format($item['quantity'], 2); ?></td>
                                <td class="num ov-quote-item-price"><?php echo number_format($item['unit_price'], 2); ?></td>
                                <td class="num ov-quote-item-subtotal"><?php echo number_format((float) ($item['line_total'] ?? ((float) ($item['quantity'] ?? 0) * (float) ($item['unit_price'] ?? 0))), 2); ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>

            <div style="display: flex; justify-content: flex-end; margin-top: 10px;">
                <table class="o-totals-table ov-quote-totals" style="width: auto; min-width: 300px; max-width: 100%;">
                    <?php
                    $sheetIsUltimate = function_exists('isUltimate') && isUltimate();
                    $sheetCurrency = strtoupper(trim((string) ($currency ?? $order['currency'] ?? 'TZS')));
                    if ($sheetCurrency === '') {
                        $sheetCurrency = 'TZS';
                    }
                    $sheetMoney = static function (float $amount) use ($sheetCurrency): string {
                        return htmlspecialchars($sheetCurrency, ENT_QUOTES, 'UTF-8') . ' ' . number_format($amount, 2);
                    };
                    $sheetSubtotal = array_key_exists('subtotal', $order) && $order['subtotal'] !== null && $order['subtotal'] !== ''
                        ? (float) $order['subtotal']
                        : max(0, (float) ($order['total_amount'] ?? 0) - (float) ($order['tax_amount'] ?? 0));
                    $sheetTax = (float) ($order['tax_amount'] ?? 0);
                    $sheetTotal = (float) ($order['total_amount'] ?? 0);
                    $sheetBalanceDue = array_key_exists('balance_due', $order)
                        ? (float) $order['balance_due']
                        : $sheetTotal;
                    ?>
                    <?php if ($sheetIsUltimate): ?>
                    <tr class="o-totals-muted">
                        <td>Untaxed Amount:</td>
                        <td class="num" style="white-space: nowrap;"><?php echo $sheetMoney($sheetSubtotal); ?></td>
                    </tr>
                    <?php if (isset($order['discount_amount']) && (float) $order['discount_amount'] > 0): ?>
                    <tr class="o-totals-muted">
                        <td>Discount:</td>
                        <td class="num">-<?php echo $sheetMoney((float) $order['discount_amount']); ?></td>
                    </tr>
                    <?php endif; ?>
                    <tr class="o-totals-muted">
                        <td>Taxes:</td>
                        <td class="num" style="white-space: nowrap;"><?php echo $sheetMoney($sheetTax); ?></td>
                    </tr>
                    <?php if (isset($order['shipping_charges']) && (float) $order['shipping_charges'] > 0): ?>
                    <tr class="o-totals-muted">
                        <td>Shipping:</td>
                        <td class="num"><?php echo $sheetMoney((float) $order['shipping_charges']); ?></td>
                    </tr>
                    <?php endif; ?>
                    <tr class="o-totals-grand grand-total" style="border-top: 2px solid #000; font-weight: bold;">
                        <td>Total:</td>
                        <td class="num" style="white-space: nowrap;"><?php echo $sheetMoney($sheetTotal); ?></td>
                    </tr>
                    <tr class="o-totals-due">
                        <td>Amount Due:</td>
                        <td class="num" style="white-space: nowrap;"><?php echo $sheetMoney($sheetBalanceDue); ?></td>
                    </tr>
                    <?php else: ?>
                    <?php if (isset($order['discount_amount']) && (float)$order['discount_amount'] > 0): ?>
                    <tr><td>Discount</td><td class="num">-<?php echo number_format((float) $order['discount_amount'], 2); ?></td></tr>
                    <?php endif; ?>
                    <?php if ($taxCalculationMode === 'exclusive' && (float) ($order['tax_amount'] ?? 0) > 0): ?>
                    <tr><td>Tax</td><td class="num"><?php echo number_format((float) $order['tax_amount'], 2); ?></td></tr>
                    <?php endif; ?>
                    <?php if (isset($order['shipping_charges']) && (float)$order['shipping_charges'] > 0): ?>
                    <tr><td>Shipping</td><td class="num"><?php echo number_format((float) $order['shipping_charges'], 2); ?></td></tr>
                    <?php endif; ?>
                    <tr class="grand-total" style="border-top: 2px solid #000; font-weight: bold;">
                        <td>Total</td><td class="num"><?php echo number_format($order['total_amount'], 2); ?></td>
                    </tr>
                    <?php endif; ?>
                </table>
            </div>
            <?php
            $sheetPaymentDetails = function_exists('sales_document_payment_details')
                ? sales_document_payment_details($company_settings, false)
                : trim((string) ($company_settings['bank_details'] ?? $company_settings['spare_payment_details'] ?? ''));
            ?>
            <?php if ($sheetPaymentDetails !== ''): ?>
                <div class="quot-bank-details" style="margin-top: 10px;">
                    <div style="font-weight: 700; margin-bottom: 4px; color: #111827; font-size: 0.8rem;">Payment details</div>
                    <div style="white-space: pre-wrap; color: #4b5563; line-height: 1.35; font-size: 0.78rem;"><?php echo htmlspecialchars($sheetPaymentDetails); ?></div>
                </div>
            <?php endif; ?>
            <?php include __DIR__ . '/../includes/document-footer-message.php'; ?>
        </div>
    </div>
</div>
<?php
$salesDocTermsNumber = (string) (($displayOrderNumber ?? '') !== ''
    ? $displayOrderNumber
    : ($order['order_number'] ?? ''));
$salesDocTermsTypeLabel = (string) ($sheetTitleLabel ?? 'Document');
$salesDocTermsSignatureUrl = (string) ($signatureUrl ?? '');
include __DIR__ . '/../includes/document-settings-second-page.php';
?>
