<?php
require_once __DIR__ . '/../../../includes/config.php';
require_once __DIR__ . '/../../../includes/functions.php';
require_once __DIR__ . '/../functions.php';
require_once __DIR__ . '/includes/orders-view-lib.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$id = isset($_GET['id']) ? (int) $_GET['id'] : 0;
$embedMode = isset($_GET['embed']) && (string) $_GET['embed'] === '1';
$docOnly = isset($_GET['doc_only']) && (string) $_GET['doc_only'] === '1';
$autoBrowserPrint = isset($_GET['autoprint']) && (string) $_GET['autoprint'] === '1';
// View in browser by default. Force-save only with autodownload=1 (or download=pdf/force).
$downloadParam = isset($_GET['download']) ? strtolower(trim((string) $_GET['download'])) : '';
$auto_print = !$embedMode && !$autoBrowserPrint && (
    isset($_GET['autodownload'])
    || in_array($downloadParam, ['pdf', 'force'], true)
);

if ($id <= 0) {
    http_response_code(400);
    die('Invalid sales order id.');
}

$salesDb = sales_pdo();

$loaded = salesOrderViewLoadOrder($salesDb, $id);
if ($loaded === null) {
    http_response_code(404);
    if (isset($_GET['debug']) && $_GET['debug'] === '1') {
        $dbName = '';
        try {
            $dbName = (string) $salesDb->query('SELECT DATABASE()')->fetchColumn();
        } catch (Throwable $e) {
            $dbName = '';
        }
        die('Order not found (id=' . $id . ', sales DB=' . htmlspecialchars($dbName) . ').');
    }
    die('Order not found.');
}

$order = $loaded['order'];
$displayOrderNumber = $loaded['display_order_number'];
$signatureUrl = $loaded['signature_url'];
$items = salesOrderViewLoadItems($salesDb, $id);
$company_settings = salesOrderViewLoadCompanySettings($salesDb);
$isTruckOrder = salesOrderViewDetectTruckOrder($order, $items);
if ($isTruckOrder) {
    $order['order_type'] = 'truck';
}

$linkedInvoice = function_exists('salesOrderViewFindLinkedInvoice')
    ? salesOrderViewFindLinkedInvoice($salesDb, $id)
    : null;
$linkedInvoiceId = (int) ($linkedInvoice['id'] ?? 0);
$linkedInvoiceNumber = trim((string) ($linkedInvoice['invoice_number'] ?? ''));
$documentDisplayNumber = ($linkedInvoiceId > 0 && $linkedInvoiceNumber !== '')
    ? $linkedInvoiceNumber
    : $displayOrderNumber;

$orderStatusKey = strtolower(trim((string) ($order['status'] ?? '')));
$hasLinkedInvoice = $linkedInvoiceId > 0;
if (function_exists('sales_order_document_title_label')) {
    $doc_title = sales_order_document_title_label($orderStatusKey, $hasLinkedInvoice);
} else {
    $doc_title = in_array($orderStatusKey, ['draft', 'quotation', 'sent'], true) ? 'Quotation' : 'Sales Order';
}
$is_quote = ($doc_title === 'Quotation');
$filename_prefix = $is_quote ? 'Quotation_' : ($doc_title === 'Invoice' ? 'Invoice_' : 'Order_');

$linkedInvoiceStatus = strtolower(trim((string) ($linkedInvoice['status'] ?? '')));
$linkedBalanceDue = (float) ($linkedInvoice['balance_due'] ?? 0);
$documentIsPaid = $orderStatusKey === 'paid'
    || $linkedInvoiceStatus === 'paid'
    || ($hasLinkedInvoice && $linkedBalanceDue <= 0.009);

$documentHtml = salesOrderViewRenderDocumentHtml(
    $order,
    $items,
    $company_settings,
    $documentDisplayNumber,
    $isTruckOrder,
    $signatureUrl,
    $hasLinkedInvoice,
    $documentIsPaid
);

$showCatalogue = !$docOnly && (
    !empty($company_settings['include_catalogue'])
    || (int) ($company_settings['include_product_catalogue'] ?? 0) === 1
);
$catalogHtml = ($showCatalogue && !empty($items))
    ? salesOrderViewRenderCatalogHtml($order, $items, $company_settings, $displayOrderNumber)
    : '';

$fontLinks = function_exists('sales_document_font_stylesheet_links')
    ? sales_document_font_stylesheet_links($company_settings)
    : '';
$fontFamily = function_exists('sales_document_font_family_css')
    ? sales_document_font_family_css($company_settings)
    : "'Arima', Arial, sans-serif";
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <title><?php echo htmlspecialchars($doc_title . ' ' . $displayOrderNumber); ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <?php echo $fontLinks; ?>
    <style>
        html, body {
            background: #525659;
            margin: 0;
            padding: 0;
            font-family: <?php echo $fontFamily; ?>;
            font-size: 8.75pt;
        }
        #pdf-content {
            max-width: 210mm;
            margin: 0 auto;
            width: 210mm;
            box-sizing: border-box;
        }
        /* Outer page only — nested .sheet must stay 100% or content overflows and clips. */
        .sheet-container,
        .doc-sheet,
        .spare-sheet {
            width: 210mm;
            max-width: 210mm;
            min-width: 210mm;
            min-height: 270mm;
            padding: 10mm 15mm;
            margin: 10mm auto;
            background: white;
            box-shadow: 0 0 0.5cm rgba(0,0,0,0.1);
            position: relative;
            page-break-after: always;
            box-sizing: border-box;
            overflow: visible;
        }
        .sheet-container > .sheet,
        .doc-sheet > .sheet {
            width: 100% !important;
            max-width: 100% !important;
            min-width: 0 !important;
            min-height: 0 !important;
            margin: 0 !important;
            padding: 0 !important;
            box-shadow: none !important;
            background: transparent !important;
            box-sizing: border-box !important;
        }
        .sheet-container:last-child,
        .doc-sheet:last-child,
        .spare-sheet:last-child {
            page-break-after: auto;
        }
        body.pdf-mode { background: white; }
        body.pdf-mode #pdf-content {
            width: 210mm !important;
            max-width: 210mm !important;
            margin: 0 !important;
            overflow: visible !important;
        }
        body.pdf-mode .sheet-container,
        body.pdf-mode .doc-sheet,
        body.pdf-mode .spare-sheet,
        body.pdf-mode .truck-sheet,
        body.pdf-mode .truck-sheet-second {
            box-shadow: none !important;
            margin: 0 !important;
            border: none !important;
            width: 210mm !important;
            max-width: 210mm !important;
            min-width: 210mm !important;
            min-height: auto !important;
            /* Match @media print padding so right edge is not clipped in capture. */
            padding: 5mm 8mm !important;
            box-sizing: border-box !important;
            overflow: visible !important;
        }
        /* html2canvas ignores low CSS opacity on logo watermarks and draws them solid —
           hide them in PDF mode so the file matches the print preview. */
        body.pdf-mode .spare-watermark,
        body.pdf-mode .truck-watermark {
            display: none !important;
        }
        body.pdf-mode .no-print,
        body.pdf-mode #downloadBtn { display: none; }
        tr { page-break-inside: avoid; }
        .o-table {
            width: 100%;
            table-layout: fixed;
            border-collapse: collapse;
            margin-bottom: 10px;
        }
        .o-table th {
            border-bottom: 2px solid #000 !important;
            text-transform: uppercase;
            font-weight: 400;
            padding: 8px 5px;
            vertical-align: middle;
            white-space: nowrap;
            background-color: #ffd700 !important;
            background: #ffd700 !important;
            color: #000 !important;
            -webkit-print-color-adjust: exact !important;
            print-color-adjust: exact !important;
            color-adjust: exact !important;
        }
        .o-table td {
            padding: 8px 5px;
            border-bottom: 1px solid #eee !important;
            vertical-align: middle;
            word-break: normal;
            overflow-wrap: break-word;
        }
        .o-table .num,
        .o-table th.num {
            text-align: right;
            white-space: nowrap;
            overflow: visible;
        }
        .ov-quote-items .ov-quote-item-image img {
            width: 56px !important;
            height: 56px !important;
            max-width: 56px !important;
            object-fit: cover;
            display: block;
            margin: 0 auto;
        }
        .ov-quote-items .ov-quote-item-name {
            font-weight: 400;
            overflow-wrap: break-word;
        }
        .ov-quote-items .ov-quote-item-description {
            overflow-wrap: break-word;
        }
        .o-totals-table,
        .totals-table {
            width: auto !important;
            min-width: 300px;
            max-width: 100%;
        }
        .o-totals-table td:last-child,
        .totals-table td:last-child {
            white-space: nowrap;
            overflow: visible;
            text-align: right;
        }
        .spare-table th,
        .truck-table th {
            /* Keep company layout theme colors (do not force gold). */
            -webkit-print-color-adjust: exact !important;
            print-color-adjust: exact !important;
            color-adjust: exact !important;
        }
        .quot-sheet-header {
            gap: 12px;
            min-width: 0;
        }
        .quot-sheet-header .sheet-title {
            flex: 1 1 auto;
            min-width: 0;
            padding-right: 8px;
        }
        .quot-company-block {
            flex: 0 1 48%;
            max-width: 48%;
            min-width: 0;
            overflow-wrap: anywhere;
            word-break: break-word;
        }
        .quot-company-block img {
            max-width: 100%;
            height: auto;
        }
        .invoice-paid-watermark {
            position: absolute;
            top: 50%;
            left: 50%;
            transform: translate(-50%, -50%) rotate(-32deg);
            z-index: 6;
            pointer-events: none;
            user-select: none;
        }
        .invoice-paid-watermark span {
            display: inline-block;
            font-size: 5.5rem;
            font-weight: 800;
            letter-spacing: 0.12em;
            line-height: 1;
            color: rgba(21, 128, 61, 0.2);
            text-transform: uppercase;
            -webkit-print-color-adjust: exact !important;
            print-color-adjust: exact !important;
            color-adjust: exact !important;
        }
        /* Embed / mobile preview: keep true A4 width, then scale the page to the device. */
        body.embed-mode {
            overflow-x: hidden;
            overflow-y: auto;
            padding: 12px 8px 24px;
            box-sizing: border-box;
        }
        body.embed-mode #pdf-content {
            width: 210mm;
            max-width: 210mm;
            margin: 0 auto;
            transform-origin: top center;
        }
        body.embed-mode .sheet-container,
        body.embed-mode .doc-sheet,
        body.embed-mode .spare-sheet {
            width: 210mm !important;
            max-width: 210mm !important;
            min-width: 210mm !important;
            margin: 0 auto 12px !important;
            padding: 8mm 12mm !important;
        }
        @page {
            size: A4;
            /* Keep printer safe margin; sheet padding below adds even side breathing room. */
            margin: 6mm;
        }
        @media print {
            html, body,
            html body.embed-mode {
                background: white !important;
                width: auto !important;
                margin: 0 !important;
                padding: 0 !important;
                overflow: visible !important;
            }
            /* Beat body.embed-mode 210mm rules so Chrome does not scale-to-fit and leave side gaps. */
            #pdf-content,
            body.embed-mode #pdf-content {
                width: 100% !important;
                max-width: 100% !important;
                min-width: 0 !important;
                margin: 0 !important;
                zoom: 1 !important;
                transform: none !important;
            }
            .sheet-container,
            .doc-sheet,
            .spare-sheet,
            .truck-sheet,
            .truck-sheet-second,
            body.embed-mode .sheet-container,
            body.embed-mode .doc-sheet,
            body.embed-mode .spare-sheet,
            body.embed-mode .truck-sheet,
            body.embed-mode .truck-sheet-second {
                width: 100% !important;
                max-width: 100% !important;
                min-width: 0 !important;
                margin: 0 !important;
                box-shadow: none !important;
                /* Symmetric inset so the right columns (price/subtotal/logo) are not clipped. */
                padding: 5mm 8mm !important;
                zoom: 1 !important;
                transform: none !important;
                box-sizing: border-box !important;
                overflow: visible !important;
            }
            .no-print { display: none !important; }
            .o-table {
                width: 100% !important;
                table-layout: fixed !important;
            }
            .o-table th,
            .spare-table th,
            .truck-table th {
                border-bottom: 2px solid #000 !important;
                -webkit-print-color-adjust: exact !important;
                print-color-adjust: exact !important;
                color-adjust: exact !important;
            }
            .o-table th {
                background-color: #ffd700 !important;
                background: #ffd700 !important;
                color: #000 !important;
                white-space: normal !important;
                overflow-wrap: anywhere !important;
            }
            .o-table td {
                border-bottom: 1px solid #eee !important;
                overflow-wrap: break-word !important;
            }
            .o-table .num,
            .o-table th.num {
                white-space: nowrap !important;
            }
            .ov-quote-items .ov-quote-item-image img {
                width: 48px !important;
                height: 48px !important;
                max-width: 48px !important;
            }
            .quot-company-block {
                max-width: 42% !important;
            }
        }
    </style>
</head>
<body class="<?php echo $embedMode ? 'embed-mode' : ''; ?>">
    <script src="https://cdnjs.cloudflare.com/ajax/libs/html2canvas/1.4.1/html2canvas.min.js"></script>
    <script src="https://cdnjs.cloudflare.com/ajax/libs/jspdf/2.5.1/jspdf.umd.min.js"></script>
    <script>if (window.jspdf && window.jspdf.jsPDF) { window.jsPDF = window.jspdf.jsPDF; }</script>
    <script src="https://cdnjs.cloudflare.com/ajax/libs/html2pdf.js/0.10.1/html2pdf.bundle.min.js"></script>
    <script src="<?php echo htmlspecialchars(function_exists('app_url') ? app_url('/modules/sales/assets/js/document-pdf-capture.js') : '/modules/sales/assets/js/document-pdf-capture.js', ENT_QUOTES, 'UTF-8'); ?>"></script>
    <script>
        function notifySalesDocPdfStart() {
            var payload = { type: 'sales-doc-pdf-start' };
            try {
                if (window.opener && !window.opener.closed) {
                    window.opener.postMessage(payload, window.location.origin);
                }
            } catch (e) {}
            try {
                if (window.parent && window.parent !== window) {
                    window.parent.postMessage(payload, window.location.origin);
                }
            } catch (e) {}
        }

        function notifySalesDocPdf(ok, error) {
            var payload = { type: 'sales-doc-pdf', ok: !!ok, error: error || '' };
            try {
                if (window.opener && !window.opener.closed) {
                    window.opener.postMessage(payload, window.location.origin);
                }
            } catch (e) {}
            try {
                if (window.parent && window.parent !== window) {
                    window.parent.postMessage(payload, window.location.origin);
                }
            } catch (e) {}
        }

        function pdfJsPdfCtor() {
            if (window.jspdf && window.jspdf.jsPDF) return window.jspdf.jsPDF;
            return window.jsPDF;
        }

        function a4WidthPx() {
            return Math.round((210 * 96) / 25.4);
        }

        function collectPdfSheets(root) {
            var selectors = ['.spare-sheet', '.truck-sheet', '.truck-sheet-second', '.sheet-container', '.doc-sheet'];
            var seen = new Set();
            var out = [];
            selectors.forEach(function (sel) {
                root.querySelectorAll(sel).forEach(function (el) {
                    if (seen.has(el)) return;
                    // Prefer inner branded sheets over outer wrappers when both match.
                    if (el.querySelector('.spare-sheet, .truck-sheet, .truck-sheet-second')) return;
                    seen.add(el);
                    out.push(el);
                });
            });
            if (!out.length && root) out.push(root);
            return out;
        }

        function prepareSheetForPdfCapture(el) {
            el.style.width = '210mm';
            el.style.maxWidth = '210mm';
            el.style.minWidth = '210mm';
            el.style.margin = '0';
            el.style.boxSizing = 'border-box';
            el.style.overflow = 'visible';
            el.style.boxShadow = 'none';
        }

        async function renderSheetCanvas(el) {
            var w = a4WidthPx();
            var opts = {
                scale: 2,
                useCORS: true,
                logging: false,
                backgroundColor: '#ffffff',
                scrollX: 0,
                scrollY: 0,
                windowWidth: w,
                width: w,
                onclone: function (clonedDoc) {
                    if (window.SalesDocumentPdfCapture && typeof window.SalesDocumentPdfCapture.prepareCloneForCapture === 'function') {
                        window.SalesDocumentPdfCapture.prepareCloneForCapture(clonedDoc);
                    }
                    clonedDoc.querySelectorAll('.spare-watermark, .truck-watermark').forEach(function (node) {
                        node.style.display = 'none';
                    });
                    clonedDoc.querySelectorAll('.spare-sheet, .truck-sheet, .truck-sheet-second, .sheet-container, .doc-sheet').forEach(function (node) {
                        node.style.width = '210mm';
                        node.style.maxWidth = '210mm';
                        node.style.minWidth = '210mm';
                        node.style.boxSizing = 'border-box';
                        node.style.margin = '0';
                        node.style.overflow = 'visible';
                        node.style.padding = '8mm 12mm';
                    });
                }
            };
            return window.html2canvas(el, opts);
        }

        function downloadPDFFallbackHtml2Pdf(element, filename, btn) {
            if (typeof html2pdf === 'undefined') {
                notifySalesDocPdf(false, 'PDF library failed to load.');
                return;
            }
            var a4Px = a4WidthPx();
            var opt = {
                margin: [0, 0, 0, 0],
                filename: filename,
                image: { type: 'jpeg', quality: 0.98 },
                html2canvas: {
                    scale: 2,
                    useCORS: true,
                    scrollX: 0,
                    scrollY: 0,
                    windowWidth: a4Px,
                    width: a4Px,
                    backgroundColor: '#ffffff'
                },
                jsPDF: { unit: 'mm', format: 'a4', orientation: 'portrait' },
                pagebreak: { mode: ['css', 'legacy'] }
            };
            html2pdf().set(opt).from(element).save().then(function () {
                document.body.classList.remove('pdf-mode');
                if (btn) btn.style.display = 'block';
                notifySalesDocPdf(true, '');
            }).catch(function (err) {
                document.body.classList.remove('pdf-mode');
                if (btn) btn.style.display = 'block';
                notifySalesDocPdf(false, (err && err.message) ? err.message : 'PDF generation failed.');
            });
        }

        function downloadPDF() {
            notifySalesDocPdfStart();
            document.body.classList.add('pdf-mode');

            var root = document.getElementById('pdf-content');
            if (!root) {
                notifySalesDocPdf(false, 'Document content not found.');
                return;
            }

            var btn = document.getElementById('downloadBtn');
            if (btn) btn.style.display = 'none';

            var filename = <?php echo json_encode($filename_prefix . $displayOrderNumber . '.pdf'); ?>;
            var sheets = collectPdfSheets(root);
            sheets.forEach(prepareSheetForPdfCapture);

            var hasHtml2Canvas = typeof window.html2canvas === 'function';
            var JsPDF = pdfJsPdfCtor();
            if (!hasHtml2Canvas || typeof JsPDF !== 'function') {
                downloadPDFFallbackHtml2Pdf(root, filename, btn);
                return;
            }

            Promise.resolve()
                .then(function () {
                    return new Promise(function (resolve) {
                        requestAnimationFrame(function () { requestAnimationFrame(resolve); });
                    });
                })
                .then(async function () {
                    var doc = new JsPDF({ orientation: 'p', unit: 'mm', format: 'a4' });
                    var capture = window.SalesDocumentPdfCapture;
                    for (var i = 0; i < sheets.length; i += 1) {
                        var canvas = await renderSheetCanvas(sheets[i]);
                        if (capture && typeof capture.appendRasterCanvasToPdf === 'function') {
                            capture.appendRasterCanvasToPdf(doc, canvas, 0.98, {
                                marginMm: 0,
                                startOnNewPage: i > 0,
                                bands: typeof capture.collectAvoidBands === 'function'
                                    ? capture.collectAvoidBands(sheets[i], canvas)
                                    : [],
                            });
                        } else {
                            if (i > 0) doc.addPage();
                            var pageW = doc.internal.pageSize.getWidth();
                            var pageH = doc.internal.pageSize.getHeight();
                            var imgW = pageW;
                            var imgH = (canvas.height * imgW) / canvas.width;
                            if (imgH > pageH) {
                                imgH = pageH;
                                imgW = (canvas.width * imgH) / canvas.height;
                            }
                            doc.addImage(canvas.toDataURL('image/jpeg', 0.98), 'JPEG', 0, 0, imgW, imgH);
                        }
                    }
                    doc.save(filename);
                })
                .then(function () {
                    document.body.classList.remove('pdf-mode');
                    if (btn) btn.style.display = 'block';
                    notifySalesDocPdf(true, '');
                })
                .catch(function (err) {
                    document.body.classList.remove('pdf-mode');
                    if (btn) btn.style.display = 'block';
                    notifySalesDocPdf(false, (err && err.message) ? err.message : 'PDF generation failed.');
                });
        }

        function fitEmbedPreview() {
            var root = document.getElementById('pdf-content');
            if (!root || !document.body.classList.contains('embed-mode')) return;
            if (document.body.classList.contains('pdf-mode')) return;

            root.style.zoom = '';
            root.style.transform = '';
            root.style.width = '210mm';
            root.style.maxWidth = '210mm';
            root.style.marginLeft = 'auto';
            root.style.marginRight = 'auto';

            var pad = 16;
            var avail = Math.max(160, window.innerWidth - pad);
            var natural = Math.max(root.scrollWidth || 0, root.offsetWidth || 0, 1);
            var scale = avail / natural;
            if (!isFinite(scale) || scale <= 0) scale = 1;
            scale = Math.min(1, Math.max(0.25, (avail - 1) / natural));
            if (scale >= 0.995) return;

            if (typeof root.style.zoom === 'string') {
                root.style.zoom = String(scale);
            } else {
                root.style.transformOrigin = 'top center';
                root.style.transform = 'scale(' + scale + ')';
            }
        }

        function resetEmbedPreviewScale() {
            var root = document.getElementById('pdf-content');
            if (!root) return;
            root.style.zoom = '';
            root.style.transform = '';
            root.style.width = '';
            root.style.maxWidth = '';
        }

        document.addEventListener('DOMContentLoaded', function () {
            fitEmbedPreview();
            window.addEventListener('resize', fitEmbedPreview);
            window.addEventListener('orientationchange', fitEmbedPreview);
            window.addEventListener('beforeprint', resetEmbedPreviewScale);
            window.addEventListener('afterprint', fitEmbedPreview);
            <?php if ($auto_print): ?>
            downloadPDF();
            <?php elseif ($autoBrowserPrint): ?>
            window.setTimeout(function () {
                try {
                    resetEmbedPreviewScale();
                    window.focus();
                    window.print();
                } catch (e) {}
            }, 280);
            <?php endif; ?>
        });
    </script>
    
    <?php if (!$auto_print && !$autoBrowserPrint && empty($embedMode)): ?>
    <button id="downloadBtn" class="no-print" type="button" onclick="downloadPDF()" style="
        position: fixed; 
        top: 20px; 
        right: 20px; 
        z-index: 9999; 
        background: #008784; 
        color: #fff;
        border: none; 
        border-radius: 8px;
        padding: 10px 16px;
        font-weight: 600;
        cursor: pointer; 
        box-shadow: 0 2px 5px rgba(0,0,0,0.2);
    ">
        <i class="fas fa-download"></i> Download PDF
    </button>
    <?php endif; ?>

    <div id="pdf-content">
        <?php echo $documentHtml; ?>
        <?php echo $catalogHtml; ?>
    </div>
</body>
</html>
