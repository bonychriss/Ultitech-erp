function pdfJsPdfCtor() {
  if (window.jspdf && window.jspdf.jsPDF) return window.jspdf.jsPDF;
  return window.jsPDF;
}

export function formatPdfError(err) {
  if (!err) return 'Failed to generate PDF.';
  if (typeof err === 'string') return err;

  const name = String(err.name || '');
  const msg = String(err.message || err.reason || err.details || '');

  if (name === 'SecurityError' || /tainted|toDataURL|cross-origin|cross origin/i.test(msg)) {
    return 'Browser blocked PDF export because of document images. Refresh the page and try again.';
  }
  if (/PDF library not loaded/i.test(msg)) return msg;
  if (/Nothing to capture/i.test(msg)) return msg;
  if (msg) return msg;

  return 'Failed to generate PDF.';
}

function captureElements() {
  const wrap = document.getElementById('delivery-note-content');
  if (!wrap) return [];

  const pages = [...wrap.querySelectorAll('.page-container')].filter(
    (page) => page.offsetWidth > 0 && page.offsetHeight > 0,
  );
  if (pages.length) return pages;

  if (wrap.offsetWidth > 0 && wrap.offsetHeight > 0) {
    return [wrap];
  }

  return [];
}

async function waitForAssets() {
  if (document.fonts && document.fonts.ready) {
    try {
      await document.fonts.ready;
    } catch (_) {
      /* ignore */
    }
  }

  const imgs = document.querySelectorAll('#delivery-note-content img');
  await Promise.all([...imgs].map((img) => {
    if (img.complete) return Promise.resolve();
    return new Promise((resolve) => {
      img.addEventListener('load', resolve, { once: true });
      img.addEventListener('error', resolve, { once: true });
      window.setTimeout(resolve, 8000);
    });
  }));
}

/** Rewrite remote imgs to same-origin blob URLs when possible (avoids CORS/taint). */
async function materializeImagesForCapture(root) {
  if (!root) return;
  const imgs = [...root.querySelectorAll('img')];
  await Promise.all(imgs.map(async (img) => {
    const src = img.getAttribute('src') || '';
    if (!src || src.startsWith('data:') || src.startsWith('blob:')) return;
    try {
      const abs = new URL(src, window.location.href);
      if (abs.origin === window.location.origin) return;
      const res = await fetch(abs.href, { mode: 'cors', credentials: 'omit' });
      if (!res.ok) return;
      const blob = await res.blob();
      img.src = URL.createObjectURL(blob);
      await new Promise((resolve) => {
        if (img.complete) {
          resolve();
          return;
        }
        img.addEventListener('load', resolve, { once: true });
        img.addEventListener('error', resolve, { once: true });
        window.setTimeout(resolve, 5000);
      });
    } catch (_) {
      /* keep original src */
    }
  }));
}

async function elementToCanvas(el, options = {}) {
  if (!el) throw new Error('Nothing to capture for PDF.');

  el.scrollIntoView({ block: 'nearest', inline: 'nearest' });
  await new Promise((resolve) => {
    requestAnimationFrame(() => { requestAnimationFrame(resolve); });
  });

  if (typeof window.html2canvas !== 'function') {
    throw new Error('PDF library not loaded.');
  }

  await waitForAssets();
  if (!options.stripImages) {
    await materializeImagesForCapture(el);
  }

  const html2canvasOpts = {
    scale: options.scale || 2,
    logging: false,
    backgroundColor: '#ffffff',
    scrollX: 0,
    scrollY: -window.scrollY,
    windowWidth: el.scrollWidth,
    windowHeight: el.scrollHeight,
    allowTaint: false,
    useCORS: true,
    imageTimeout: 15000,
    onclone: (clonedDoc) => {
      clonedDoc.querySelectorAll('.page-container').forEach((node) => {
        node.style.minHeight = 'auto';
        node.style.height = 'auto';
        node.style.marginTop = '0';
        node.style.boxShadow = 'none';
      });
      // Never strip product/QR images — only drop broken ones that would taint the canvas.
      if (options.dropBrokenImages) {
        clonedDoc.querySelectorAll('img').forEach((img) => {
          const src = img.getAttribute('src') || '';
          if (!src || img.naturalWidth === 0) img.remove();
        });
      }
    },
  };

  return window.html2canvas(el, html2canvasOpts);
}

async function elementToCanvasWithFallback(el) {
  try {
    return await elementToCanvas(el);
  } catch (firstErr) {
    try {
      return await elementToCanvas(el, { dropBrokenImages: true, scale: 2 });
    } catch (secondErr) {
      throw secondErr || firstErr;
    }
  }
}

function trimCanvasBottomWhitespace(canvas) {
  const ctx = canvas.getContext('2d');
  if (!ctx) return canvas;

  const { width, height } = canvas;
  if (width <= 0 || height <= 0) return canvas;

  const data = ctx.getImageData(0, 0, width, height).data;
  let bottom = height - 1;
  const step = Math.max(1, Math.floor(width / 120));

  outer: for (; bottom >= 0; bottom -= 1) {
    for (let x = 0; x < width; x += step) {
      const i = (bottom * width + x) * 4;
      if (data[i] < 248 || data[i + 1] < 248 || data[i + 2] < 248) {
        break outer;
      }
    }
  }

  const trimmedHeight = bottom + 1;
  if (trimmedHeight <= 0 || trimmedHeight >= height - 8) {
    return canvas;
  }

  const trimmed = document.createElement('canvas');
  trimmed.width = width;
  trimmed.height = trimmedHeight;
  trimmed.getContext('2d').drawImage(canvas, 0, 0, width, trimmedHeight, 0, 0, width, trimmedHeight);
  return trimmed;
}

function collectAvoidBands(rootEl, canvas) {
  if (!rootEl || !canvas || !canvas.width || !canvas.height) return [];
  const rootRect = rootEl.getBoundingClientRect();
  const cssH = Math.max(1, rootEl.scrollHeight, rootEl.offsetHeight, rootRect.height);
  const scaleY = canvas.height / cssH;
  const bands = [];

  const pushEl = (el) => {
    if (!el) return;
    const r = el.getBoundingClientRect();
    const top = Math.round((r.top - rootRect.top) * scaleY);
    const bottom = Math.round((r.bottom - rootRect.top) * scaleY);
    if (bottom - top < 2) return;
    if (bottom <= 1 || top >= canvas.height - 1) return;
    bands.push({
      top: Math.max(0, top),
      bottom: Math.min(canvas.height, bottom),
    });
  };

  rootEl.querySelectorAll('.items-table tr').forEach(pushEl);
  rootEl.querySelectorAll(
    '.header-top, .doc-title-section, .meta-strip, .legal-caveat, .dn-closing, .dn-qr-block, .signatures, .signature-section, .signature-block, .sig-box',
  ).forEach(pushEl);

  return bands.sort((a, b) => a.top - b.top || a.bottom - b.bottom);
}

function pickSliceEnd(sourceY, maxEnd, bands) {
  if (!Array.isArray(bands) || !bands.length) return maxEnd;

  let cutBand = null;
  for (let i = 0; i < bands.length; i += 1) {
    const band = bands[i];
    if (band.bottom <= sourceY + 1) continue;
    if (band.top >= maxEnd) break;
    if (band.top < maxEnd && band.bottom > maxEnd) {
      cutBand = band;
      break;
    }
  }
  if (!cutBand) return maxEnd;

  let bestBottom = 0;
  for (let i = 0; i < bands.length; i += 1) {
    const bottom = bands[i].bottom;
    if (bottom > sourceY + 2 && bottom <= cutBand.top + 0.5 && bottom <= maxEnd) {
      bestBottom = Math.max(bestBottom, bottom);
    }
  }
  if (bestBottom > sourceY) return bestBottom;
  if (cutBand.top - sourceY > 8) return Math.max(sourceY + 1, cutBand.top);
  return maxEnd;
}

function appendRasterCanvasToPdf(doc, canvas, jpegQuality, onSliceProgress, bands = []) {
  const trimmedCanvas = trimCanvasBottomWhitespace(canvas);
  if (!trimmedCanvas.width || !trimmedCanvas.height) {
    throw new Error('Document rendered empty. Refresh the page and try again.');
  }

  const marginMm = 8;
  const pageHmm = doc.internal.pageSize.getHeight();
  const pageWmm = doc.internal.pageSize.getWidth();
  const innerWmm = pageWmm - 2 * marginMm;
  const innerHmm = pageHmm - 2 * marginMm;

  const sliceHeightInPixels = (trimmedCanvas.width * innerHmm) / innerWmm;
  const totalHeightInPixels = trimmedCanvas.height;
  const usableBands = (Array.isArray(bands) ? bands : [])
    .filter((b) => b && b.bottom > b.top && b.bottom > 0 && b.top < totalHeightInPixels)
    .map((b) => ({
      top: Math.max(0, b.top),
      bottom: Math.min(totalHeightInPixels, b.bottom),
    }))
    .sort((a, b) => a.top - b.top || a.bottom - b.bottom);
  const totalSlices = Math.max(1, Math.ceil(totalHeightInPixels / sliceHeightInPixels));

  let sourceY = 0;
  let pageNum = 0;

  while (sourceY < totalHeightInPixels) {
    const hardEnd = Math.min(sourceY + sliceHeightInPixels, totalHeightInPixels);
    const sliceEnd = pickSliceEnd(sourceY, hardEnd, usableBands);
    const currentSliceHeight = Math.max(1, sliceEnd - sourceY);
    const tempCanvas = document.createElement('canvas');
    tempCanvas.width = trimmedCanvas.width;
    tempCanvas.height = currentSliceHeight;

    const tempCtx = tempCanvas.getContext('2d');
    tempCtx.fillStyle = '#ffffff';
    tempCtx.fillRect(0, 0, tempCanvas.width, tempCanvas.height);
    tempCtx.drawImage(
      trimmedCanvas,
      0, sourceY, trimmedCanvas.width, currentSliceHeight,
      0, 0, trimmedCanvas.width, currentSliceHeight,
    );

    sourceY += currentSliceHeight;

    if (pageNum > 0) {
      doc.addPage();
    }

    const sliceDataUrl = tempCanvas.toDataURL('image/jpeg', jpegQuality);
    const destHeightMm = (currentSliceHeight * innerWmm) / trimmedCanvas.width;
    doc.addImage(sliceDataUrl, 'JPEG', marginMm, marginMm, innerWmm, destHeightMm);

    pageNum += 1;
    if (typeof onSliceProgress === 'function') {
      onSliceProgress(Math.min(1, pageNum / totalSlices));
    }
  }
}

export async function downloadDeliveryNotePdf(displayNumber, onProgress) {
  const report = (percent, message) => {
    if (typeof onProgress === 'function') {
      onProgress(Math.max(0, Math.min(100, percent)), message);
    }
  };

  const JsPDF = pdfJsPdfCtor();
  if (!JsPDF) throw new Error('PDF library not loaded.');

  report(3, 'Preparing document...');
  await waitForAssets();
  report(8, 'Document assets loaded');

  const doc = new JsPDF({ orientation: 'p', unit: 'mm', format: 'a4' });
  const elements = captureElements();
  if (!elements.length) {
    throw new Error('Nothing to capture for PDF.');
  }

  report(10, 'Capturing delivery note...');
  const pageCount = elements.length;
  for (let i = 0; i < pageCount; i += 1) {
    const captureRoot = elements[i];
    const canvas = await elementToCanvasWithFallback(captureRoot);
    const breakYs = collectAvoidBands(captureRoot, canvas);
    const base = 10 + ((80 / pageCount) * i);
    const span = 80 / pageCount;
    if (i > 0) doc.addPage();
    appendRasterCanvasToPdf(doc, canvas, 0.93, (ratio) => {
      report(base + (span * 0.75 * ratio), `Assembling page ${i + 1}...`);
    }, breakYs);
    report(base + span, `Page ${i + 1} of ${pageCount} ready`);
  }

  report(94, 'Finalizing PDF file...');
  const filename = `DeliveryNote_${displayNumber || 'document'}.pdf`;
  report(96, 'Saving to your downloads folder...');
  await new Promise((resolve) => {
    window.requestAnimationFrame(() => {
      window.requestAnimationFrame(resolve);
    });
  });
  doc.save(filename);
  report(100, 'Download complete');
  return filename;
}
