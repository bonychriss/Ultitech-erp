<?php
/**
 * Closing footer for invoices, quotations, and delivery notes.
 * Source of truth: Sales Settings → Document footer (document_footer_message).
 * Weblink (company_website) is used only when Document footer is empty.
 * Also renders the optional document QR (Sales Settings → QR-code).
 */
if (!isset($company_settings) || !is_array($company_settings)) {
    return;
}

$__dfmMessage = trim((string) ($company_settings['document_footer_message'] ?? ''));
$__dfmWebsite = trim((string) (
    $company_settings['company_website']
    ?? $company_settings['website']
    ?? ''
));

/**
 * @return array{href:string,label:string}|null
 */
$__dfmParseSite = static function (string $raw): ?array {
    $raw = trim($raw);
    if ($raw === '' || !preg_match('/(?:https?:\/\/)?(?:www\.)?([a-z0-9](?:[a-z0-9-]*[a-z0-9])?(?:\.[a-z0-9](?:[a-z0-9-]*[a-z0-9])?)+)(?:\/\S*)?/i', $raw, $m)) {
        return null;
    }
    $matched = $m[0];
    $href = $matched;
    if (!preg_match('#^https?://#i', $href)) {
        $href = 'https://' . ltrim($href, '/');
    }
    $label = rtrim((string) preg_replace('#^https?://#i', '', $href), '/');

    return ['href' => $href, 'label' => $label];
};

$__dfmLink = null;
$__dfmPlain = '';

if ($__dfmMessage !== '') {
    $site = $__dfmParseSite($__dfmMessage);
    $isVisitLine = (bool) preg_match('/visit\s+our\s+website/i', $__dfmMessage);
    $isMostlyUrl = $site !== null && strlen(preg_replace('/\s+/', '', $__dfmMessage) ?? '') <= strlen($site['label']) + 12;

    if ($site !== null && ($isVisitLine || $isMostlyUrl)) {
        $__dfmLink = $site;
    } else {
        $__dfmPlain = $__dfmMessage;
    }
} elseif ($__dfmWebsite !== '') {
    $__dfmLink = $__dfmParseSite($__dfmWebsite);
}

if ($__dfmLink !== null || $__dfmPlain !== ''):
?>
<div class="document-footer-closing avoid-break" style="margin-top: auto; padding-top: 14px; text-align: center; clear: both;">
    <?php if ($__dfmLink !== null): ?>
        <div style="font-size: 13px; line-height: 1.5; font-weight: 700; letter-spacing: 0.02em; color: #15803d;">
            Visit our website at
            <a href="<?= htmlspecialchars($__dfmLink['href'], ENT_QUOTES, 'UTF-8') ?>"
               target="_blank"
               rel="noreferrer"
               style="color: #15803d; text-decoration: none; font-weight: 700;">
                <?= htmlspecialchars($__dfmLink['label'], ENT_QUOTES, 'UTF-8') ?>
            </a>
        </div>
    <?php else: ?>
        <div style="font-size: 13px; line-height: 1.5; font-weight: 700; letter-spacing: 0.02em; color: #15803d;">
            <?= nl2br(htmlspecialchars($__dfmPlain, ENT_QUOTES, 'UTF-8')) ?>
        </div>
    <?php endif; ?>
</div>
<?php
endif;

// Delivery notes already render their own feedback QR; skip the invoice/quote document QR there.
$__dfmSkipDocumentQr = !empty($GLOBALS['__sales_document_skip_qr'])
    || (isset($docType) && strtolower(trim((string) $docType)) === 'delivery_note');
$__dfmQrPartial = __DIR__ . '/document-qr.php';
if (!$__dfmSkipDocumentQr && is_file($__dfmQrPartial)) {
    include $__dfmQrPartial;
}
