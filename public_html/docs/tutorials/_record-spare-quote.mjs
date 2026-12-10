/**
 * Records a real local-browser walkthrough with simple Google-style tips.
 * Run: node docs/tutorials/_record-spare-quote.mjs
 */
import { chromium } from 'playwright';
import path from 'path';
import fs from 'fs';
import { fileURLToPath } from 'url';

const __dirname = path.dirname(fileURLToPath(import.meta.url));
const outDir = path.join(__dirname, 'recordings');
fs.mkdirSync(outDir, { recursive: true });

const BASE = 'http://localhost/public_html/roadmaster';
const EMAIL = process.env.RM_RECORD_EMAIL || 'adminRoadmaster@ultitech.io';
const PASS = process.env.RM_RECORD_PASS || 'LocalRecord123!';

const sleep = (ms) => new Promise((r) => setTimeout(r, ms));

async function ensureGuide(page) {
  await page.addStyleTag({
    content: `
      #g-tip-banner {
        position: fixed; top: 12px; left: 50%; transform: translateX(-50%);
        z-index: 2147483647; pointer-events: none;
        background: #fff; color: #202124; border: 1px solid #dadce0;
        border-radius: 24px; padding: 8px 16px;
        font: 500 13px/1.4 Arial, Helvetica, sans-serif;
        box-shadow: 0 1px 2px rgba(60,64,67,.3), 0 1px 3px 1px rgba(60,64,67,.15);
        max-width: 90vw; white-space: nowrap; overflow: hidden; text-overflow: ellipsis;
      }
      .g-tip-ring {
        position: fixed; z-index: 2147483646; pointer-events: none;
        border: 2px solid #1a73e8; border-radius: 8px;
        box-shadow: 0 0 0 4px rgba(26,115,232,.18);
      }
      .g-tip-card {
        position: fixed; z-index: 2147483647; pointer-events: none;
        background: #fff; color: #202124; border: 1px solid #dadce0;
        border-radius: 8px; padding: 12px 14px 12px 14px;
        width: min(280px, 70vw);
        font: 400 13px/1.45 Arial, Helvetica, sans-serif;
        box-shadow: 0 1px 2px rgba(60,64,67,.3), 0 2px 6px 2px rgba(60,64,67,.15);
      }
      .g-tip-card .g-tip-step {
        display: inline-block; background: #e8f0fe; color: #1967d2;
        border-radius: 999px; padding: 2px 8px; font-weight: 600; font-size: 11px;
        margin-bottom: 6px;
      }
      .g-tip-card .g-tip-title {
        font-weight: 600; font-size: 14px; margin: 0 0 4px; color: #202124;
      }
      .g-tip-card .g-tip-body {
        margin: 0; color: #5f6368; font-size: 12px;
      }
      .g-tip-card::before {
        content: ''; position: absolute; width: 10px; height: 10px;
        background: #fff; border-left: 1px solid #dadce0; border-top: 1px solid #dadce0;
        transform: rotate(45deg);
      }
      .g-tip-card[data-place="above"]::before { left: 18px; bottom: -6px; border: 0; border-right: 1px solid #dadce0; border-bottom: 1px solid #dadce0; }
      .g-tip-card[data-place="below"]::before { left: 18px; top: -6px; }
      .g-tip-card[data-place="left"]::before { right: -5px; top: 16px; border: 0; border-right: 1px solid #dadce0; border-top: 1px solid #dadce0; }
      .g-tip-card[data-place="right"]::before { left: -5px; top: 16px; border: 0; border-left: 1px solid #dadce0; border-bottom: 1px solid #dadce0; }
    `,
  }).catch(() => null);

  await page.evaluate(() => {
    if (!document.getElementById('g-tip-banner')) {
      const banner = document.createElement('div');
      banner.id = 'g-tip-banner';
      banner.textContent = 'Tutorial';
      document.documentElement.appendChild(banner);
    }
  });
}

async function clearTip(page) {
  await page.evaluate(() => {
    document.querySelectorAll('.g-tip-ring, .g-tip-card').forEach((n) => n.remove());
  }).catch(() => null);
}

async function setBanner(page, text) {
  await ensureGuide(page);
  await page.evaluate((t) => {
    const b = document.getElementById('g-tip-banner');
    if (b) b.textContent = t;
  }, text);
}

async function tip(page, locator, { step, title, body = '', place = 'below', holdMs = 2200 } = {}) {
  await ensureGuide(page);
  await locator.scrollIntoViewIfNeeded().catch(() => {});
  await sleep(200);
  const box = await locator.boundingBox();
  if (!box) return;

  await page.evaluate(({ box, step, title, body, place }) => {
    document.querySelectorAll('.g-tip-ring, .g-tip-card').forEach((n) => n.remove());

    const pad = 6;
    const ring = document.createElement('div');
    ring.className = 'g-tip-ring';
    ring.style.left = `${Math.max(0, box.x - pad)}px`;
    ring.style.top = `${Math.max(0, box.y - pad)}px`;
    ring.style.width = `${box.width + pad * 2}px`;
    ring.style.height = `${box.height + pad * 2}px`;
    document.documentElement.appendChild(ring);

    const card = document.createElement('div');
    card.className = 'g-tip-card';
    card.dataset.place = place;
    card.innerHTML = `${step ? `<div class="g-tip-step">${step}</div>` : ''}<div class="g-tip-title"></div><p class="g-tip-body"></p>`;
    card.querySelector('.g-tip-title').textContent = title || '';
    card.querySelector('.g-tip-body').textContent = body || '';
    document.documentElement.appendChild(card);

    const tw = card.offsetWidth || 260;
    const th = card.offsetHeight || 70;
    let left = box.x;
    let top = box.y;
    if (place === 'above') {
      left = Math.min(window.innerWidth - tw - 12, Math.max(12, box.x));
      top = Math.max(56, box.y - th - 14);
    } else if (place === 'below') {
      left = Math.min(window.innerWidth - tw - 12, Math.max(12, box.x));
      top = Math.min(window.innerHeight - th - 12, box.y + box.height + 14);
    } else if (place === 'left') {
      left = Math.max(12, box.x - tw - 14);
      top = Math.max(56, box.y + box.height / 2 - th / 2);
    } else {
      left = Math.min(window.innerWidth - tw - 12, box.x + box.width + 14);
      top = Math.max(56, box.y + box.height / 2 - th / 2);
    }
    card.style.left = `${left}px`;
    card.style.top = `${top}px`;
  }, { box, step, title, body, place });

  await sleep(holdMs);
}

async function tipClick(page, locator, opts = {}) {
  const afterMs = opts.afterMs ?? 900;
  await tip(page, locator, opts);
  await clearTip(page);
  await locator.click({ timeout: 15000 });
  await sleep(afterMs);
}

async function tipFill(page, locator, value, opts = {}) {
  await tip(page, locator, opts);
  await clearTip(page);
  await locator.click({ timeout: 10000 });
  await locator.fill('');
  await locator.fill(String(value));
  await sleep(opts.afterMs ?? 700);
}

async function main() {
  const browser = await chromium.launch({
    headless: false,
    slowMo: 160,
    args: ['--start-maximized'],
  });

  const context = await browser.newContext({
    viewport: { width: 1440, height: 900 },
    recordVideo: {
      dir: outDir,
      size: { width: 1440, height: 900 },
    },
  });

  const page = await context.newPage();
  page.on('framenavigated', async () => {
    try { await ensureGuide(page); } catch { /* ignore */ }
  });

  let videoPath = null;

  try {
    // Login
    await page.goto(`${BASE}/login`, { waitUntil: 'networkidle', timeout: 60000 });
    await sleep(700);
    await setBanner(page, 'Create a spare parts quotation');

    const acceptCookies = page.locator('[data-erp-cc="accept"], button:has-text("Accept All Cookies")').first();
    if (await acceptCookies.count()) {
      await tipClick(page, acceptCookies, {
        step: '1',
        title: 'Accept cookies',
        body: 'Click Accept All Cookies to continue.',
        place: 'above',
        holdMs: 1600,
      });
    }

    const user = page.locator('input[name="user"], input[placeholder*="Email or username" i]').first();
    const password = page.locator('input[name="password"], input[type="password"]').first();
    const loginBtn = page.locator('button[name="signin"], button[type="submit"], button:has-text("Log in")').first();
    await user.waitFor({ state: 'visible', timeout: 30000 });

    await tipFill(page, user, EMAIL, {
      step: '1',
      title: 'Enter your email',
      body: 'Type your Roadmaster login email or username.',
      place: 'below',
      holdMs: 1700,
    });
    await tipFill(page, password, PASS, {
      step: '1',
      title: 'Enter your password',
      body: 'Type your password here.',
      place: 'below',
      holdMs: 1500,
    });
    await tip(page, loginBtn, {
      step: '1',
      title: 'Log in',
      body: 'Click Log in.',
      place: 'above',
      holdMs: 1600,
    });
    await clearTip(page);
    await Promise.all([
      page.waitForURL(/select-module|sales|dashboard|employee/i, { timeout: 45000 }).catch(() => null),
      loginBtn.click(),
    ]);
    await sleep(1400);

    if (/select-module/i.test(page.url())) {
      await setBanner(page, 'Open Sales');
      const salesLink = page.locator('a.sm-card[href*="/sales"], a[href*="/roadmaster/sales"]').first();
      await salesLink.waitFor({ state: 'visible', timeout: 20000 });
      await tip(page, salesLink, {
        step: '2',
        title: 'Open Sales',
        body: 'Choose the Sales module.',
        place: 'below',
        holdMs: 2200,
      });
      await clearTip(page);
      await Promise.all([
        page.waitForURL(/\/sales/i, { timeout: 45000 }).catch(() => null),
        salesLink.click({ timeout: 15000 }),
      ]);
      await sleep(1500);
    }

    await setBanner(page, 'Sales Orders');
    await page.goto(`${BASE}/sales/orders?module=sales`, { waitUntil: 'domcontentloaded', timeout: 90000 });
    await sleep(2200);
    await ensureGuide(page);

    const createBtn = page.locator('button:has-text("Create quotation"), a:has-text("Create quotation")').first();
    await createBtn.waitFor({ state: 'visible', timeout: 30000 });
    await tipClick(page, createBtn, {
      step: '3',
      title: 'Create quotation',
      body: 'Click Create quotation to start.',
      place: 'left',
      holdMs: 2400,
      afterMs: 1300,
    });

    await setBanner(page, 'Choose spare parts quote');
    const spare = page.locator('[data-qt-pick="spare"], button:has-text("Spare parts quote"), .qt-type-picker__option--spare').first();
    await spare.waitFor({ state: 'visible', timeout: 20000 });
    await tipClick(page, spare, {
      step: '4',
      title: 'Spare parts quote',
      body: 'Choose Spare parts quote (not Truck).',
      place: 'below',
      holdMs: 2600,
      afterMs: 2300,
    });

    await page.waitForURL(/quote-create|create/i, { timeout: 30000 }).catch(() => null);
    await page.locator('text=/Quotation details|Create Spare|Client/i').first().waitFor({ timeout: 45000 });
    await sleep(1000);
    await ensureGuide(page);
    await setBanner(page, 'Fill quotation details');

    // Client
    const clientSelect = page.locator('select').filter({ has: page.locator('option:has-text("Select client"), option:text-is("Select client")') }).first()
      .or(page.locator('label:has-text("Client")').locator('xpath=..').locator('select').first())
      .or(page.locator('select.exp-create-select').first());
    await clientSelect.waitFor({ state: 'visible', timeout: 30000 });
    await tip(page, clientSelect, {
      step: '5',
      title: 'Select client',
      body: 'Open the list and pick a customer.',
      place: 'below',
      holdMs: 2200,
    });
    await clearTip(page);
    const options = await clientSelect.locator('option').all();
    let picked = false;
    for (const opt of options) {
      const val = await opt.getAttribute('value');
      if (val && val !== '') {
        await clientSelect.selectOption(val);
        picked = true;
        break;
      }
    }
    if (!picked) await clientSelect.selectOption({ index: 1 });
    await sleep(1000);

    // Item name / product search
    await setBanner(page, 'Add item details');
    const productInput = page.locator('input.inv-line-product-name, input[placeholder*="Search product" i]').first();
    await productInput.waitFor({ state: 'visible', timeout: 20000 });
    await tip(page, productInput, {
      step: '6',
      title: 'Item name',
      body: 'Search and select a spare part.',
      place: 'below',
      holdMs: 2200,
    });
    await clearTip(page);
    await productInput.click();
    await productInput.fill('FILTER');
    await sleep(1200);

    // Select first product option + Add selected
    const firstOption = page.locator('.inv-product-option').first();
    if (await firstOption.count()) {
      await tip(page, firstOption, {
        step: '6',
        title: 'Pick the item',
        body: 'Click the matching product.',
        place: 'right',
        holdMs: 2000,
      });
      await clearTip(page);
      await firstOption.click();
      await sleep(700);

      const addSelected = page.locator('button.inv-product-dropdown-add, button:has-text("Add selected")').first();
      if (await addSelected.count() && await addSelected.isEnabled()) {
        await tipClick(page, addSelected, {
          step: '6',
          title: 'Add selected',
          body: 'Add the selected item to the quote.',
          place: 'above',
          holdMs: 1800,
          afterMs: 1200,
        });
      }
    } else {
      // Manual spare line fallback
      await productInput.fill('OIL FILTER');
      await sleep(500);
    }

    // Part number
    const partInput = page.locator('input.inv-line-part-input, input[placeholder*="Part" i]').first();
    if (await partInput.count()) {
      const partVal = (await partInput.inputValue()) || 'PN-DEMO-001';
      await tip(page, partInput, {
        step: '7',
        title: 'Part number',
        body: 'Confirm or enter the part number.',
        place: 'below',
        holdMs: 2000,
      });
      await clearTip(page);
      if (!(await partInput.inputValue()).trim()) {
        await partInput.fill(partVal);
      }
      await sleep(600);
    }

    // Quantity
    const qtyInput = page.locator('input.inv-line-qty-input').first();
    if (await qtyInput.count()) {
      await tipFill(page, qtyInput, '2', {
        step: '8',
        title: 'Quantity',
        body: 'Enter how many units.',
        place: 'below',
        holdMs: 1900,
      });
    }

    // Amount / unit price
    const priceInput = page.locator('.inv-line-col-price input').first();
    if (await priceInput.count()) {
      const current = (await priceInput.inputValue()).trim();
      await tip(page, priceInput, {
        step: '9',
        title: 'Amount',
        body: 'Confirm the unit price / amount.',
        place: 'below',
        holdMs: 2000,
      });
      await clearTip(page);
      if (!current || current === '0' || current === '0.00') {
        await priceInput.fill('25000');
      }
      await sleep(800);
    }

    // Create quotation
    await setBanner(page, 'Save the quotation');
    const submit = page.locator('button[type="submit"]:has-text("Create Quotation"), button:has-text("Create Quotation")').first();
    await submit.waitFor({ state: 'visible', timeout: 20000 });
    await submit.scrollIntoViewIfNeeded();
    await tip(page, submit, {
      step: '10',
      title: 'Create Quotation',
      body: 'Click to save. You will be taken to the quote.',
      place: 'above',
      holdMs: 2600,
    });
    await clearTip(page);

    const beforeUrl = page.url();
    await submit.click();
    try {
      await page.waitForURL((url) => {
        const u = String(url);
        if (u === beforeUrl) return false;
        // Real quote view, or desk list after create (not the create form itself)
        if (/\/sales\/order\/\d+/i.test(u)) return true;
        if (/desk=order-view|order-view/i.test(u) && !/quote-create/i.test(u)) return true;
        if (/\/sales\/orders\/?(\?|$)/i.test(u)) return true;
        return false;
      }, { timeout: 90000 });
    } catch {
      // continue; we may already be somewhere useful
    }
    await sleep(2800);
    await ensureGuide(page);

    // If landed on list, open the newest quote; if already on view, stay
    let onView = /\/sales\/order\/\d+/i.test(page.url());
    if (!onView) {
      await setBanner(page, 'Open the created quote');
      const openQuote = page.locator('a[href*="/sales/order/"]').first();
      await openQuote.waitFor({ state: 'visible', timeout: 20000 });
      await tip(page, openQuote, {
        step: '11',
        title: 'Open the quote',
        body: 'Open the quotation you just created.',
        place: 'below',
        holdMs: 2400,
      });
      await clearTip(page);
      await Promise.all([
        page.waitForURL(/\/sales\/order\/\d+/i, { timeout: 60000 }),
        openQuote.click(),
      ]);
      await sleep(2500);
      onView = /\/sales\/order\/\d+/i.test(page.url());
    }

    await ensureGuide(page);
    await setBanner(page, 'Quote opened');
    // Prefer the document sheet / main content, not the whole body
    const sheet = page.locator('.ov-page-root, .order-document, .ov-sheet, main, .page-content').first();
    if (await sheet.count()) {
      await tip(page, sheet, {
        step: 'Done',
        title: 'Quotation opened',
        body: 'This is the spare quote you created. You can print or share it.',
        place: 'below',
        holdMs: 3500,
      });
    } else {
      await setBanner(page, 'Done - quotation opened');
      await sleep(3000);
    }
    await clearTip(page);
    await sleep(1500);
  } finally {
    videoPath = await page.video()?.path();
    await context.close();
    await browser.close();
  }

  if (!videoPath || !fs.existsSync(videoPath)) {
    throw new Error('Playwright did not produce a video file');
  }

  const finalWebm = path.join(__dirname, 'how-to-create-spare-quote-local.webm');
  fs.copyFileSync(videoPath, finalWebm);
  console.log(JSON.stringify({ ok: true, webm: finalWebm, raw: videoPath, finalUrl: 'see video' }, null, 2));
}

main().catch((err) => {
  console.error(err);
  process.exit(1);
});
