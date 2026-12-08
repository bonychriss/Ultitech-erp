<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Delivery Note <?= htmlspecialchars((string) $note['note_number']) ?></title>
    <?php echo function_exists('sales_document_font_stylesheet_links') ? sales_document_font_stylesheet_links($salesSettings) : ''; ?>
    <script src="https://cdnjs.cloudflare.com/ajax/libs/html2pdf.js/0.10.1/html2pdf.bundle.min.js"></script>
    <style>
        body {
            font-family: <?= $docFontStack ?>;
            color: #1f2937;
            background: #f3f4f6;
            margin: 0;
            padding: 40px;
            font-size: 13px;
            line-height: 1.5;
            -webkit-print-color-adjust: exact;
        }
        .no-print-toolbar {
            max-width: 210mm;
            margin: 0 auto 20px auto;
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 10px;
        }
        .no-print-toolbar-actions {
            display: flex;
            justify-content: flex-end;
            gap: 10px;
            margin-left: auto;
        }
        .btn-action {
            padding: 8px 20px;
            border-radius: 6px;
            text-decoration: none;
            font-weight: 600;
            font-size: 14px;
            display: inline-flex;
            align-items: center;
            gap: 8px;
            border: none;
            cursor: pointer;
        }
        .btn-primary { background: #1e3a8a; color: white; }
        .btn-primary.is-busy {
            opacity: 0.75;
            pointer-events: none;
        }
        .btn-secondary {
            background: #fff;
            color: #111827;
            border: 1px solid #d1d5db;
        }
        .btn-secondary:hover { background: #f9fafb; }
        .dn-download-overlay {
            position: fixed;
            inset: 0;
            z-index: 9999;
            display: none;
            align-items: center;
            justify-content: center;
            background: rgba(15, 23, 42, 0.42);
            backdrop-filter: blur(4px);
            padding: 1.25rem;
        }
        .dn-download-overlay.is-on { display: flex; }
        .dn-download-card {
            width: min(360px, 100%);
            background: #fff;
            border-radius: 18px;
            box-shadow: 0 24px 60px rgba(15, 23, 42, 0.28);
            padding: 1.35rem 1.25rem 1.2rem;
            text-align: center;
        }
        .dn-download-spinner {
            width: 3rem;
            height: 3rem;
            margin: 0 auto 0.95rem;
            border-radius: 999px;
            border: 3px solid #e5e7eb;
            border-top-color: #1e3a8a;
            animation: dn-spin 0.8s linear infinite;
        }
        .dn-download-card.is-done .dn-download-spinner {
            border-color: #bbf7d0;
            border-top-color: #16a34a;
            animation: none;
            position: relative;
        }
        .dn-download-card.is-done .dn-download-spinner::after {
            content: "";
            position: absolute;
            inset: 0.7rem;
            border-right: 2.5px solid #16a34a;
            border-bottom: 2.5px solid #16a34a;
            transform: rotate(45deg);
            border-radius: 1px;
        }
        .dn-download-card strong {
            display: block;
            font-size: 1rem;
            font-weight: 800;
            color: #111827;
            margin-bottom: 0.3rem;
        }
        .dn-download-card span {
            display: block;
            color: #6b7280;
            font-size: 0.86rem;
            line-height: 1.4;
        }
        .dn-download-bar {
            margin-top: 1rem;
            height: 6px;
            border-radius: 999px;
            background: #eef2ff;
            overflow: hidden;
        }
        .dn-download-bar > i {
            display: block;
            height: 100%;
            width: 18%;
            border-radius: inherit;
            background: linear-gradient(90deg, #1e3a8a, #3b82f6);
            animation: dn-bar 1.1s ease-in-out infinite;
        }
        .dn-download-card.is-done .dn-download-bar > i {
            width: 100%;
            animation: none;
            background: #16a34a;
        }
        @keyframes dn-spin {
            to { transform: rotate(360deg); }
        }
        @keyframes dn-bar {
            0% { transform: translateX(-120%); }
            100% { transform: translateX(520%); }
        }
        @media print {
            body { background: white; padding: 0; margin: 0; }
            .no-print-toolbar,
            .dn-download-overlay { display: none !important; }
        }
    </style>
</head>
<body>
    <?php
    $backUrl = isset($backUrl) ? trim((string) $backUrl) : '';
    $showToolbar = $signed || $backUrl !== '';
    $autoDownload = $signed && isset($_GET['download']);
    ?>
    <?php if ($showToolbar): ?>
    <div class="no-print-toolbar">
        <?php if ($backUrl !== ''): ?>
            <a href="<?= htmlspecialchars($backUrl, ENT_QUOTES, 'UTF-8') ?>" class="btn-action btn-secondary">&larr; Back</a>
        <?php endif; ?>
        <div class="no-print-toolbar-actions">
            <?php if ($signed): ?>
                <button type="button" id="dn-download-btn" class="btn-action btn-primary" onclick="downloadPDF()">Download</button>
            <?php endif; ?>
        </div>
    </div>
    <?php endif; ?>

    <div class="dn-download-overlay<?= $autoDownload ? ' is-on' : '' ?>" id="dn-download-overlay" aria-live="polite" aria-busy="<?= $autoDownload ? 'true' : 'false' ?>">
        <div class="dn-download-card" id="dn-download-card">
            <div class="dn-download-spinner" aria-hidden="true"></div>
            <strong id="dn-download-title">Preparing download</strong>
            <span id="dn-download-text">Building your delivery note PDF…</span>
            <div class="dn-download-bar" aria-hidden="true"><i></i></div>
        </div>
    </div>

    <?= $documentHtml ?>

    <script>
        (function () {
            var overlay = document.getElementById('dn-download-overlay');
            var card = document.getElementById('dn-download-card');
            var title = document.getElementById('dn-download-title');
            var text = document.getElementById('dn-download-text');
            var btn = document.getElementById('dn-download-btn');
            var filename = <?= json_encode((string) ($note['note_number'] ?? 'delivery-note') . '.pdf', JSON_UNESCAPED_UNICODE) ?>;
            var busy = false;

            function setState(mode) {
                if (!overlay || !card || !title || !text) return;
                overlay.classList.add('is-on');
                overlay.setAttribute('aria-busy', mode === 'done' ? 'false' : 'true');
                card.classList.toggle('is-done', mode === 'done');
                if (mode === 'prep') {
                    title.textContent = 'Preparing download';
                    text.textContent = 'Building your delivery note PDF…';
                } else if (mode === 'save') {
                    title.textContent = 'Downloading';
                    text.textContent = 'Your delivery note is being saved…';
                } else if (mode === 'done') {
                    title.textContent = 'Download started';
                    text.textContent = 'Check your downloads folder for the PDF.';
                } else if (mode === 'error') {
                    title.textContent = 'Download failed';
                    text.textContent = 'Please try again in a moment.';
                    card.classList.remove('is-done');
                }
            }

            function hideOverlaySoon() {
                window.setTimeout(function () {
                    if (!overlay) return;
                    overlay.classList.remove('is-on');
                    overlay.setAttribute('aria-busy', 'false');
                    if (card) card.classList.remove('is-done');
                    if (btn) btn.classList.remove('is-busy');
                    busy = false;
                }, 1400);
            }

            function waitForAssets() {
                var images = Array.prototype.slice.call(document.images || []);
                var pending = images.map(function (img) {
                    if (img.complete) return Promise.resolve();
                    return new Promise(function (resolve) {
                        img.addEventListener('load', resolve, { once: true });
                        img.addEventListener('error', resolve, { once: true });
                    });
                });
                return Promise.all(pending).then(function () {
                    return new Promise(function (resolve) {
                        window.requestAnimationFrame(function () {
                            window.setTimeout(resolve, 180);
                        });
                    });
                });
            }

            window.downloadPDF = function downloadPDF() {
                if (busy) return;
                if (typeof html2pdf === 'undefined') {
                    setState('error');
                    hideOverlaySoon();
                    return;
                }
                var element = document.querySelector('#delivery-note-content .page-container');
                if (!element) {
                    setState('error');
                    hideOverlaySoon();
                    return;
                }

                busy = true;
                if (btn) btn.classList.add('is-busy');
                setState('prep');

                waitForAssets().then(function () {
                    setState('save');
                    return html2pdf().set({
                        margin: 0,
                        filename: filename,
                        image: { type: 'jpeg', quality: 0.98 },
                        html2canvas: { scale: 2, useCORS: true },
                        jsPDF: { unit: 'mm', format: 'a4', orientation: 'portrait' }
                    }).from(element).save();
                }).then(function () {
                    setState('done');
                    hideOverlaySoon();
                }).catch(function () {
                    setState('error');
                    hideOverlaySoon();
                });
            };

            window.addEventListener('DOMContentLoaded', function () {
                var urlParams = new URLSearchParams(window.location.search);
                if (urlParams.has('download') && <?= $signed ? 'true' : 'false' ?>) {
                    window.downloadPDF();
                }
            });
        })();
    </script>
</body>
</html>
