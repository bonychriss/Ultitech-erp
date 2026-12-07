function pdfJsPdfCtor() {
  if (window.jspdf && window.jspdf.jsPDF) return window.jspdf.jsPDF;
  return window.jsPDF;
}

function ensureFontStylesheets(markup) {
  if (!markup || typeof markup !== 'string') return [];
  const template = document.createElement('template');
  template.innerHTML = markup.trim();
  const links = [];
  template.content.querySelectorAll('link[rel="stylesheet"]').forEach((node) => {
    const href = node.getAttribute('href');
    if (!href) return;
    const existing = document.querySelector(`link[data-dn-offscreen-font="${href}"]`);
    if (existing) return;
    const link = document.createElement('link');
    link.rel = 'stylesheet';
    link.href = href;
    link.dataset.dnOffscreenFont = href;
    document.head.appendChild(link);
    links.push(link);
  });
  return links;
}

async function waitForFontsAndImages(root) {
  if (document.fonts && document.fonts.ready) {
    try {
      await document.fonts.ready;
    } catch (_) {
      /* ignore */
    }
  }

  const imgs = [...root.querySelectorAll('img')];
  await Promise.all(imgs.map((img) => {
    if (img.complete) return Promise.resolve();
    return new Promise((resolve) => {
      img.addEventListener('load', resolve, { once: true });
      img.addEventListener('error', resolve, { once: true });
      window.setTimeout(resolve, 5000);
    });
  }));
}

async function elementToCanvas(el, options = {}) {
  if (typeof window.html2canvas !== 'function') {
    throw new Error('PDF library not loaded.');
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
  const isWhite = (idx) => data[idx] > 250 && data[idx + 1] > 250 && data[idx + 2] > 250;

  outer: for (; bottom >= 0; bottom -= 1) {
    for (let x = 0; x < width; x += 1) {
      const i = (bottom * width + x) * 4;
      if (!isWhite(i)) break outer;
    }
  }

  const trimmedHeight = Math.min(height, bottom + 24);
  if (trimmedHeight >= height - 2) return canvas;

  const out = document.createElement('canvas');
  out.width = width;
  out.height = Math.max(1, trimmedHeight);
  out.getContext('2d').drawImage(canvas, 0, 0);
  return out;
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
    '.header-top, .doc-title-section, .meta-strip, .legal-caveat, .signatures, .signature-section, .signature-block',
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
  const pageWmm = doc.internal.pageSize.getWidth();
  const pageHmm = doc.internal.pageSize.getHeight();
  const marginMm = 0;
  const innerWmm = pageWmm - (marginMm * 2);
  const innerHmm = pageHmm - (marginMm * 2);

  const pxPerMm = trimmedCanvas.width / innerWmm;
  const pageHeightPx = Math.max(1, Math.floor(innerHmm * pxPerMm));
  const usableBands = (Array.isArray(bands) ? bands : [])
    .filter((b) => b && b.bottom > b.top && b.bottom > 0 && b.top < trimmedCanvas.height)
    .map((b) => ({
      top: Math.max(0, b.top),
      bottom: Math.min(trimmedCanvas.height, b.bottom),
    }))
    .sort((a, b) => a.top - b.top || a.bottom - b.bottom);
  const totalSlices = Math.max(1, Math.ceil(trimmedCanvas.height / pageHeightPx));

  let sourceY = 0;
  let pageNum = 0;

  while (sourceY < trimmedCanvas.height) {
    const hardEnd = Math.min(sourceY + pageHeightPx, trimmedCanvas.height);
    const sliceEnd = pickSliceEnd(sourceY, hardEnd, usableBands);
    const currentSliceHeight = Math.max(1, sliceEnd - sourceY);
    const tempCanvas = document.createElement('canvas');
    tempCanvas.width = trimmedCanvas.width;
    tempCanvas.height = currentSliceHeight;
    const ctx = tempCanvas.getContext('2d');
    ctx.fillStyle = '#ffffff';
    ctx.fillRect(0, 0, tempCanvas.width, tempCanvas.height);
    ctx.drawImage(
      trimmedCanvas,
      0,
      sourceY,
      trimmedCanvas.width,
      currentSliceHeight,
      0,
      0,
      trimmedCanvas.width,
      currentSliceHeight,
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

/**
 * Open a print window for server-rendered delivery-note HTML.
 *
 * @param {{ html: string, displayNumber?: string, fontStylesheets?: string }} payload
 */
export function printDeliveryNoteFromHtml(payload) {
  const html = String(payload?.html || '').trim();
  if (!html) throw new Error('Delivery note document is empty.');

  const title = `Delivery Note ${payload?.displayNumber || ''}`.trim();
  const fonts = String(payload?.fontStylesheets || '');
  const win = window.open('', 'dn-print', 'width=980,height=720');
  if (!win) {
    throw new Error('Pop-up blocked. Allow pop-ups for this site to print the delivery note.');
  }

  win.document.open();
  win.document.write(`<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="utf-8" />
  <title>${title.replace(/[<>&"]/g, '')}</title>
  ${fonts}
  <style>
    html, body { margin: 0; padding: 0; background: #fff; }
    @media print {
      html, body { background: #fff !important; }
      .no-print { display: none !important; }
    }
  </style>
</head>
<body>${html}</body>
</html>`);
  win.document.close();

  const triggerPrint = async () => {
    try {
      await waitForFontsAndImages(win.document.body || win.document);
      await new Promise((resolve) => window.setTimeout(resolve, 80));
      win.focus();
      win.print();
    } catch (err) {
      console.error('Delivery note print failed:', err);
    }
  };

  if (win.document.readyState === 'complete') {
    void triggerPrint();
  } else {
    win.addEventListener('load', () => {
      void triggerPrint();
    });
  }

  return win;
}

/**
 * Mount server-rendered delivery-note HTML off-screen and save a PDF.
 *
 * @param {{ html: string, displayNumber?: string, fontStylesheets?: string }} payload
 * @param {(percent: number, message?: string) => void} [onProgress]
 */
export async function downloadDeliveryNotePdfFromHtml(payload, onProgress) {
  const report = (percent, message) => {
    if (typeof onProgress === 'function') {
      onProgress(Math.max(0, Math.min(100, percent)), message);
    }
  };

  const html = String(payload?.html || '').trim();
  if (!html) throw new Error('Delivery note document is empty.');

  const JsPDF = pdfJsPdfCtor();
  if (!JsPDF) throw new Error('PDF library not loaded.');

  report(4, 'Preparing delivery note...');
  ensureFontStylesheets(payload?.fontStylesheets || '');

  const wrapper = document.createElement('div');
  wrapper.setAttribute('aria-hidden', 'true');
  wrapper.style.cssText = 'position:fixed;left:-10000px;top:0;width:210mm;background:#fff;z-index:-1;';
  wrapper.innerHTML = html;
  document.body.appendChild(wrapper);

  try {
    const captureRoot = wrapper.querySelector('.page-container')
      || wrapper.querySelector('#delivery-note-content')
      || wrapper;

    report(12, 'Loading images and fonts...');
    await waitForFontsAndImages(wrapper);
    await new Promise((resolve) => {
      window.requestAnimationFrame(() => { window.requestAnimationFrame(resolve); });
    });

    report(28, 'Capturing delivery note...');
    const canvas = await elementToCanvasWithFallback(captureRoot);
    const breakYs = collectAvoidBands(captureRoot, canvas);

    report(62, 'Building PDF...');
    const doc = new JsPDF({ orientation: 'p', unit: 'mm', format: 'a4' });
    appendRasterCanvasToPdf(doc, canvas, 0.93, (ratio) => {
      report(62 + (28 * ratio), 'Assembling pages...');
    }, breakYs);

    const filename = `DeliveryNote_${payload?.displayNumber || 'document'}.pdf`;
    report(95, 'Saving to your downloads folder...');
    await new Promise((resolve) => {
      window.requestAnimationFrame(() => { window.requestAnimationFrame(resolve); });
    });
    doc.save(filename);
    report(100, 'Download complete');
    return filename;
  } finally {
    wrapper.remove();
  }
}
