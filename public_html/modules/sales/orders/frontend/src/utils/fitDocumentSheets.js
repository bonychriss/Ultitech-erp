const SHEET_SELECTOR = [
  '.sheet-container',
  '.spare-sheet',
  '.truck-sheet',
  '.truck-sheet-second',
  '.doc-terms-sheet',
  '.page-container',
  '.ov-catalog-sheet',
].join(', ');

const FIT_ATTR = 'data-ov-fit-scale';

function resetSheet(sheet) {
  sheet.style.zoom = '';
  sheet.style.transform = '';
  sheet.style.transformOrigin = '';
  sheet.style.width = '';
  sheet.style.maxWidth = '';
  sheet.style.minWidth = '';
  sheet.style.marginBottom = '';
  sheet.removeAttribute(FIT_ATTR);
}

export function resetDocumentSheetFit(root) {
  if (!root) return;
  root.querySelectorAll(SHEET_SELECTOR).forEach(resetSheet);
}

/**
 * Keep A4 document layout intact on narrow screens by scaling the full 210mm sheet
 * down to fit the container width. Uses normal inline styles so @media print overrides cleanly.
 */
export function fitDocumentSheets(root) {
  if (!root || typeof window === 'undefined') return;

  if (document.documentElement.classList.contains('ov-pdf-desktop-capture')) {
    resetDocumentSheetFit(root);
    return;
  }

  const style = window.getComputedStyle(root);
  const padX = (parseFloat(style.paddingLeft) || 0) + (parseFloat(style.paddingRight) || 0);
  const avail = Math.max(140, root.clientWidth - padX);
  const supportsZoom =
    typeof window.CSS !== 'undefined' && typeof window.CSS.supports === 'function'
      ? window.CSS.supports('zoom', '0.5')
      : typeof root.style.zoom === 'string';

  root.querySelectorAll(SHEET_SELECTOR).forEach((sheet) => {
    resetSheet(sheet);

    // Measure at full A4 paper width so columns/tables never reflow or clip.
    sheet.style.width = '210mm';
    sheet.style.maxWidth = 'none';
    sheet.style.minWidth = '210mm';

    const naturalW = Math.max(sheet.scrollWidth || 0, sheet.offsetWidth || 0, 1);
    let scale = avail / naturalW;
    if (!Number.isFinite(scale) || scale <= 0) scale = 1;

    if (scale >= 0.995) {
      resetSheet(sheet);
      return;
    }

    // Leave a small safety margin so subpixel rounding never clips the right edge.
    scale = Math.max(0.2, (avail - 3) / naturalW);
    sheet.setAttribute(FIT_ATTR, scale.toFixed(4));

    if (supportsZoom) {
      sheet.style.zoom = String(scale);
      return;
    }

    const naturalH = Math.max(sheet.scrollHeight || 0, sheet.offsetHeight || 0, 1);
    sheet.style.transformOrigin = 'top left';
    sheet.style.transform = `scale(${scale})`;
    sheet.style.marginBottom = `${Math.round(naturalH * scale - naturalH)}px`;
  });
}

export function bindDocumentSheetFit(root) {
  if (!root || typeof window === 'undefined') {
    return () => {};
  }

  let frame = 0;
  const run = () => {
    if (frame) window.cancelAnimationFrame(frame);
    frame = window.requestAnimationFrame(() => {
      frame = 0;
      fitDocumentSheets(root);
    });
  };

  run();

  const ro = typeof ResizeObserver !== 'undefined' ? new ResizeObserver(run) : null;
  ro?.observe(root);

  const onResize = () => run();
  const onBeforePrint = () => resetDocumentSheetFit(root);
  const onAfterPrint = () => run();
  window.addEventListener('resize', onResize);
  window.addEventListener('orientationchange', onResize);
  window.addEventListener('beforeprint', onBeforePrint);
  window.addEventListener('afterprint', onAfterPrint);

  const imgs = root.querySelectorAll('img');
  const onImg = () => run();
  imgs.forEach((img) => {
    if (img.complete) return;
    img.addEventListener('load', onImg, { once: true });
    img.addEventListener('error', onImg, { once: true });
  });

  return () => {
    if (frame) window.cancelAnimationFrame(frame);
    ro?.disconnect();
    window.removeEventListener('resize', onResize);
    window.removeEventListener('orientationchange', onResize);
    window.removeEventListener('beforeprint', onBeforePrint);
    window.removeEventListener('afterprint', onAfterPrint);
    imgs.forEach((img) => {
      img.removeEventListener('load', onImg);
      img.removeEventListener('error', onImg);
    });
    resetDocumentSheetFit(root);
  };
}
