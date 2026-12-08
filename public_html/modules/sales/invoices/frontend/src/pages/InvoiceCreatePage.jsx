import { useCallback, useEffect, useLayoutEffect, useMemo, useRef, useState } from 'react';
import { createPortal } from 'react-dom';
import { ChevronDown, ImageOff, Loader2, Trash2, X } from 'lucide-react';
import { fetchCreateInit, fetchExchangeRate, fetchQuoteEditInit, fetchInvoiceEditInit, submitCreateInvoice, submitCreateQuote, submitQuoteEdit, submitInvoiceEdit } from '../api/invoicesDesk';

const FLAG_BASE = 'https://flagcdn.com/w40/';

function measureProductDropdownStyle(anchorEl) {
  if (!anchorEl || typeof window === 'undefined') return null;
  const input = anchorEl.querySelector('input') || anchorEl;
  const rect = input.getBoundingClientRect();
  const width = Math.min(Math.max(rect.width, 220), Math.max(180, window.innerWidth - 24));
  const left = Math.max(12, Math.min(rect.left, window.innerWidth - width - 12));
  const spaceBelow = window.innerHeight - rect.bottom - 12;
  const spaceAbove = rect.top - 12;
  const openAbove = spaceBelow < 150 && spaceAbove > spaceBelow;
  const maxHeight = Math.min(200, Math.max(120, openAbove ? spaceAbove : spaceBelow));

  if (openAbove) {
    return {
      position: 'fixed',
      left: `${left}px`,
      bottom: `${window.innerHeight - rect.top + 4}px`,
      top: 'auto',
      width: `${width}px`,
      maxHeight: `${maxHeight}px`,
      zIndex: 400,
    };
  }

  return {
    position: 'fixed',
    left: `${left}px`,
    top: `${rect.bottom + 4}px`,
    bottom: 'auto',
    width: `${width}px`,
    maxHeight: `${maxHeight}px`,
    zIndex: 400,
  };
}

function measureProductDropdownPopupStyle() {
  if (typeof window === 'undefined') return null;
  const width = Math.min(880, Math.max(360, window.innerWidth - 40));
  const maxHeight = Math.min(640, Math.max(320, window.innerHeight - 56));
  return {
    position: 'fixed',
    left: '50%',
    top: '50%',
    transform: 'translate(-50%, -50%)',
    bottom: 'auto',
    right: 'auto',
    width: `${width}px`,
    maxHeight: `${maxHeight}px`,
    zIndex: 1200,
  };
}

function pad2(n) {
  return String(n).padStart(2, '0');
}

function localDateIso(date = new Date()) {
  return `${date.getFullYear()}-${pad2(date.getMonth() + 1)}-${pad2(date.getDate())}`;
}

function todayIso() {
  return localDateIso(new Date());
}

function addLocalDaysIso(days) {
  const date = new Date();
  date.setDate(date.getDate() + days);
  return localDateIso(date);
}

function dueDateIso(days = 30) {
  return addLocalDaysIso(days);
}

function validUntilIso(days = 7) {
  return addLocalDaysIso(days);
}

const CATALOGUE_ITEMS_KEY = 'sales_catalogue_items';
const CATALOGUE_SELECTION_DRAFT_KEY = 'sales_catalogue_items_draft';
const LEGACY_QUOTE_FORM_DRAFT_KEY = 'sales_quote_form_draft';
const QUOTE_DRAFT_SESSION_KEY = 'sales_quote_draft_session';

function writeCatalogueSelectionDraft(rows) {
  try {
    const items = (Array.isArray(rows) ? rows : [])
      .map((row) => ({
        product_id: Number(row.product_id || row.id || 0),
        quantity: Math.max(1, parseFloat(row.quantity) || 1),
      }))
      .filter((row) => row.product_id > 0);
    localStorage.setItem(CATALOGUE_SELECTION_DRAFT_KEY, JSON.stringify(items));
  } catch {
    // ignore
  }
}

function clearCatalogueSelectionDraft() {
  try {
    localStorage.removeItem(CATALOGUE_SELECTION_DRAFT_KEY);
    localStorage.removeItem(CATALOGUE_ITEMS_KEY);
  } catch {
    // ignore
  }
}

function catalogueUrlWithSelected(baseUrl, items) {
  if (!baseUrl) return baseUrl;
  const ids = (items || [])
    .map((item) => Number(item.product_id) || 0)
    .filter((id) => id > 0);
  if (ids.length === 0) return baseUrl;
  try {
    const url = new URL(baseUrl, window.location.origin);
    url.searchParams.set('selected', [...new Set(ids)].join(','));
    return `${url.pathname}${url.search}${url.hash}`;
  } catch {
    return baseUrl;
  }
}

function mergeCatalogueLines(prev, mapped, emptyLineFn) {
  const next = (prev || []).filter((line) => Number(line.product_id) > 0);
  const indexByPid = new Map(next.map((line, index) => [String(line.product_id), index]));
  mapped.forEach((line) => {
    const key = String(line.product_id);
    if (indexByPid.has(key)) {
      const index = indexByPid.get(key);
      const existing = next[index];
      next[index] = {
        ...existing,
        ...line,
        id: existing.id,
        quantity: line.quantity,
        unit_price: line.unit_price || existing.unit_price,
        line_total: line.line_total,
        searchQuery: line.searchQuery || existing.searchQuery,
        description: line.description || existing.description,
        part_number: line.part_number || existing.part_number || '',
        image: line.image || existing.image,
      };
    } else {
      indexByPid.set(key, next.length);
      next.push(line);
    }
  });
  return next.length ? next : [emptyLineFn()];
}

function formDraftKey(isQuote, orderType = '') {
  // v3: qty starts empty for user input (v2 drafts forced quantity 1).
  const base = isQuote ? 'sales_quote_form_draft_v3' : 'sales_invoice_form_draft_v3';
  const ot = String(orderType || '').toLowerCase();
  if (ot === 'spare' || ot === 'truck') return `${base}_${ot}`;
  return base;
}

function pathForcedOrderType() {
  try {
    const path = String(window.location.pathname || '').toLowerCase();
    if (path.includes('quote-create-spare') || path.includes('invoice-create-spare')) return 'spare';
    if (path.includes('quote-create-truck') || path.includes('invoice-create-truck')) return 'truck';
  } catch {
    // ignore
  }
  return '';
}

function windowForcedOrderType() {
  try {
    const t = String(window.__INVOICES_PREDEFINED_TYPE__ || '').toLowerCase();
    if (t === 'spare' || t === 'truck') return t;
  } catch {
    // ignore
  }
  return '';
}

function resolvePageOrderType(initType, supportsTruck) {
  if (!supportsTruck) return 'spare';
  const forced = pathForcedOrderType() || windowForcedOrderType() || String(initType || '').toLowerCase();
  return forced === 'truck' ? 'truck' : 'spare';
}

function sanitizeDraftItems(items) {
  return (Array.isArray(items) ? items : [])
    .filter((line) => Number(line?.product_id) > 0)
    .map((line) => {
      const rawQty = line.quantity;
      const quantity = rawQty === '' || rawQty == null
        ? ''
        : (Number(rawQty) > 0 ? Number(rawQty) : '');
      const next = {
        ...line,
        showDropdown: false,
        focusIndex: -1,
        quantity,
        unit_price: Number(line.unit_price) || 0,
        discount: Number(line.discount) || 0,
      };
      next.line_total = recalcLineTotal(next);
      return next;
    });
}

function readFormDraft(isQuote, orderType = '') {
  try {
    const ot = String(orderType || '').toLowerCase();
    let raw = localStorage.getItem(formDraftKey(isQuote, ot));
    // Migrate once from the shared (pre-split) draft key when types match.
    if (!raw && (ot === 'spare' || ot === 'truck')) {
      const legacyRaw = localStorage.getItem(formDraftKey(isQuote));
      if (legacyRaw) {
        const legacy = JSON.parse(legacyRaw);
        const legacyType = String(legacy?.orderType || '').toLowerCase();
        if (!legacyType || legacyType === ot) {
          raw = legacyRaw;
        }
      }
    }
    if (!raw) return null;
    const draft = JSON.parse(raw);
    return draft && typeof draft === 'object' ? draft : null;
  } catch {
    return null;
  }
}

function quoteDraftSessionActive() {
  try {
    return sessionStorage.getItem(QUOTE_DRAFT_SESSION_KEY) === '1';
  } catch {
    return false;
  }
}

function markQuoteDraftSession() {
  try {
    sessionStorage.setItem(QUOTE_DRAFT_SESSION_KEY, '1');
  } catch {
    // ignore
  }
}

function clearQuoteDraftSession() {
  try {
    sessionStorage.removeItem(QUOTE_DRAFT_SESSION_KEY);
  } catch {
    // ignore
  }
}

function writeFormDraft(isQuote, payload, orderType = '') {
  try {
    localStorage.setItem(formDraftKey(isQuote, orderType), JSON.stringify(payload));
    if (isQuote) markQuoteDraftSession();
  } catch {
    // ignore
  }
}

function clearFormDraft(isQuote, orderType = '') {
  try {
    const ot = String(orderType || '').toLowerCase();
    localStorage.removeItem(formDraftKey(isQuote, ot));
    // Also clear shared legacy key so a truck draft cannot reappear on spare.
    localStorage.removeItem(formDraftKey(isQuote));
    if (isQuote) {
      localStorage.removeItem(LEGACY_QUOTE_FORM_DRAFT_KEY);
      clearQuoteDraftSession();
    }
  } catch {
    // ignore
  }
}

function formatCurrency(val) {
  return new Intl.NumberFormat('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 }).format(val || 0);
}

function productImageUrl(product, stockUploadsBase = '') {
  if (product?.image_url) return product.image_url;
  const id = product?.id;
  const mainImage = product?.main_image;
  if (id && mainImage && stockUploadsBase) {
    return `${stockUploadsBase}/${id}/thumbnail/${mainImage}`;
  }
  return '';
}

function ProductThumb({ src, boxClassName, iconSize = 18, title }) {
  const [failed, setFailed] = useState(false);

  useEffect(() => {
    setFailed(false);
  }, [src]);

  const showImage = Boolean(src) && !failed;

  return (
    <div className={boxClassName} title={title}>
      {showImage ? (
        <img src={src} alt="" onError={() => setFailed(true)} />
      ) : (
        <ImageOff size={iconSize} className="inv-line-item-thumb-icon" aria-hidden />
      )}
    </div>
  );
}

function stripTrailingPartBracket(desc) {
  return String(desc || '').replace(/\s*\[[^\[\]]*\]\s*$/u, '').trim();
}

function extractPartFromDescription(desc) {
  const match = String(desc || '').match(/\[([^\[\]]+)\]\s*$/u);
  return match ? String(match[1] || '').trim() : '';
}

function encodePartIntoDescription(baseDesc, partNumber) {
  const base = stripTrailingPartBracket(baseDesc);
  const part = String(partNumber || '').trim();
  if (!part) return base;
  return base ? `${base} [${part}]` : `[${part}]`;
}

function defaultPartNumberFromProduct(product) {
  const oem = String(product?.oem_number || '').trim();
  if (oem) return oem;
  const model = String(product?.model_number || '').trim();
  if (model) return model;
  return String(product?.product_code || '').trim();
}

function productStockQuantity(product) {
  if (!product || typeof product !== 'object') return null;
  const raw = product.stock_quantity ?? product.stock_qty ?? product.available_qty;
  if (raw === '' || raw == null) return null;
  const n = Number(raw);
  return Number.isFinite(n) ? n : null;
}

/** Simple stock pill: in stock / low / out. */
function stockAvailability(qty) {
  if (qty == null || !Number.isFinite(Number(qty))) return null;
  const n = Math.floor(Number(qty));
  if (n <= 0) return { tone: 'out', label: 'Out of stock', short: '0' };
  if (n <= 5) return { tone: 'low', label: `Low · ${n}`, short: String(n) };
  return { tone: 'ok', label: `In stock · ${n}`, short: String(n) };
}

/** Remaining after this line qty (for the Qty box label). */
function remainingStockAfterQty(stockQty, lineQty) {
  if (stockQty == null || !Number.isFinite(Number(stockQty))) return null;
  const take = Math.max(0, Math.floor(Number(lineQty) || 0));
  return Math.floor(Number(stockQty)) - take;
}

function emptyLine(defaultTax = 18) {
  return {
    id: Date.now() + Math.random(),
    product_id: '',
    quantity: '',
    unit_price: '',
    discount: 0,
    tax_percent: defaultTax,
    line_total: 0,
    description: '',
    part_number: '',
    stock_quantity: null,
    image: '',
    searchQuery: '',
    showDropdown: false,
    focusIndex: -1,
    pendingProductIds: {},
  };
}

function recalcLineTotal(item) {
  const qty = parseFloat(item.quantity) || 0;
  const price = parseFloat(item.unit_price) || 0;
  const disc = parseFloat(item.discount) || 0;
  return qty * price * (1 - disc / 100);
}

function formatRateHint(data, code) {
  if (!data || !data.ok) return data?.error || 'Could not load BOT rate. Enter manually.';
  const src = data.via_ai ? 'BOT (AI)' : (data.source || 'BOT');
  const asOf = data.as_of ? ` as of ${data.as_of}` : '';
  return `${src} mean rate: ${Number(data.rate).toFixed(4)} TZS per 1 ${code} (${src}${asOf}). You may adjust before saving.`;
}

function ensureDotLottiePlayer() {
  if (typeof window === 'undefined' || typeof document === 'undefined') return;
  if (customElements.get('dotlottie-wc')) return;
  if (document.getElementById('inv-dotlottie-wc')) return;
  const script = document.createElement('script');
  script.id = 'inv-dotlottie-wc';
  script.type = 'module';
  script.src = 'https://unpkg.com/@lottiefiles/dotlottie-wc@0.8.5/dist/dotlottie-wc.js';
  document.head.appendChild(script);
}

function MoneySavingOverlay({ src, label = 'Creating invoice...' }) {
  useEffect(() => {
    ensureDotLottiePlayer();
  }, []);

  return (
    <div className="exp-create-money-overlay" role="status" aria-live="polite">
      <div className="exp-create-money-overlay-card">
        <div className="exp-create-money-overlay-anim" aria-hidden="true">
          {src ? (
            <dotlottie-wc src={src} autoplay loop speed="1" style={{ width: '220px', height: '220px' }} />
          ) : null}
        </div>
        <p className="exp-create-money-overlay-copy">{label}</p>
      </div>
    </div>
  );
}

export default function InvoiceCreatePage({ mode = 'create' }) {
  const isEditMode = mode === 'edit';
  const isInvoiceEdit = isEditMode && typeof window !== 'undefined' && window.__INVOICES_PAGE__ === 'invoice_edit';
  const [init, setInit] = useState(null);
  const [loading, setLoading] = useState(true);
  const [saving, setSaving] = useState(false);
  const [errors, setErrors] = useState([]);
  const [websiteQuoteNote, setWebsiteQuoteNote] = useState('');
  const [websiteQuoteNumber, setWebsiteQuoteNumber] = useState('');
  const [currencyMenuOpen, setCurrencyMenuOpen] = useState(false);
  const [rateHint, setRateHint] = useState('Select one or more currencies. BOT rates load automatically for non-TZS codes.');
  const [rateLoadingCodes, setRateLoadingCodes] = useState([]);
  const rateFetchToken = useRef(0);
  const successfulSubmitRef = useRef(false);
  const currencyRef = useRef(null);
  const productSearchRefs = useRef(new Map());
  const [productDropdownStyle, setProductDropdownStyle] = useState(null);
  const [productDropdownItemId, setProductDropdownItemId] = useState(null);

  const [customerId, setCustomerId] = useState('');
  const [invoiceDate, setInvoiceDate] = useState(todayIso());
  const [dueDate, setDueDate] = useState(dueDateIso());
  const [validUntil, setValidUntil] = useState(validUntilIso());
  const [leadTime, setLeadTime] = useState('');
  const [termsConditions, setTermsConditions] = useState('');
  const [termsOpen, setTermsOpen] = useState(false);
  const [orderType, setOrderType] = useState('spare');
  const [discountAmount, setDiscountAmount] = useState(0);
  const [taxPercentage, setTaxPercentage] = useState(18);
  const [shippingCharges, setShippingCharges] = useState(0);
  const [currencies, setCurrencies] = useState([]);
  const [primaryCurrency, setPrimaryCurrencyState] = useState('');
  const [exchangeRates, setExchangeRates] = useState({ TZS: '1.0000' });
  const [items, setItems] = useState([emptyLine()]);
  const [createdBy, setCreatedBy] = useState('');

  const closeAllProductDropdowns = useCallback(() => {
    setItems((prev) => prev.map((item) => (
      item.showDropdown
        ? { ...item, showDropdown: false, focusIndex: -1, pendingProductIds: {} }
        : item
    )));
  }, []);

  const hasOpenProductDropdown = useMemo(
    () => items.some((item) => item.showDropdown),
    [items],
  );

  const isRoadmaster = !!init?.is_roadmaster;
  const isUltimate = !!init?.is_ultimate;
  const supportsTruckInvoices = !!init?.supports_truck_invoices;
  const documentType = init?.document_type || 'invoice';
  const isQuote = documentType === 'quote';
  const lockedOrderType = resolvePageOrderType(init?.predefined_type || orderType, supportsTruckInvoices);
  const effectiveOrderType = lockedOrderType || orderType || 'spare';
  const isTruckDocument = supportsTruckInvoices && effectiveOrderType === 'truck';
  const isSpareDocument = !supportsTruckInvoices || effectiveOrderType === 'spare';
  const showImageColumn = Number(init?.show_document_image_column ?? 1) === 1;
  // Ultimate quote/invoice create does not use a Part number column (Roadmaster spares still do).
  const showPartNumberColumn = isSpareDocument && !isUltimate;
  const allowQuickSpareProduct = Number(init?.allow_quick_spare_product ?? 0) === 1
    && isSpareDocument
    && showPartNumberColumn;
  const taxMode = init?.tax_mode || 'exclusive';
  const indexUrl = init?.index_url || init?.invoices_index_url || '../index.php';
  const submitLabel = init?.submit_label || (isQuote ? 'Create Quotation' : 'Create Invoice');
  const moneyAnimSrc = init?.money_animation_url || '/assets/animations/Money.lottie';
  const isMarketCustomer = useMemo(() => {
    const list = init?.customers || [];
    const selected = list.find((c) => String(c.id) === String(customerId));
    return Boolean(selected?.from_market);
  }, [init, customerId]);
  const showMoneySavingOverlay = saving && !isQuote && isMarketCustomer;

  const loadInit = useCallback(async () => {
    setLoading(true);
    try {
      const data = isInvoiceEdit ? await fetchInvoiceEditInit() : (isEditMode ? await fetchQuoteEditInit() : await fetchCreateInit());
      setInit(data);
      const supportsTruck = !!data.supports_truck_invoices;

      if (isEditMode && data.order) {
        const order = data.order;
        setOrderType(supportsTruck ? (order.order_type || 'spare') : 'spare');
        setExchangeRates({ TZS: '1.0000', ...(order.currency_rates || data.initial_exchange_rates || {}) });
        setCustomerId(order.customer_id ? String(order.customer_id) : '');
        setInvoiceDate(order.quote_date || todayIso());
        setDueDate(order.due_date || dueDateIso());
        setValidUntil(order.valid_until || validUntilIso());
        setLeadTime(order.lead_time || '');
        setTermsConditions(order.terms_conditions || order.notes || '');
        setDiscountAmount(Number(order.discount_amount) || 0);
        setTaxPercentage(Number(order.tax_percentage) || 18);
        setShippingCharges(Number(order.shipping_charges) || 0);
        setCreatedBy(order.created_by ? String(order.created_by) : String(data.current_user_id || ''));

        const displayCodes = Array.isArray(order.display_currencies) ? order.display_currencies : [];
        const primary = String(order.currency || displayCodes[0] || data.default_currency || 'TZS').toUpperCase();
        if (supportsTruck && order.order_type === 'truck') {
          setCurrencies(displayCodes);
          setPrimaryCurrencyState(primary);
        } else {
          setCurrencies(displayCodes.length ? displayCodes : [primary]);
          setPrimaryCurrencyState(primary);
        }

        const mappedItems = (data.order_items || []).map((row) => {
          const line = emptyLine(Number(row.tax_percent) || Number(order.tax_percentage) || 18);
          const rawDesc = row.description || '';
          line.product_id = row.product_id;
          line.searchQuery = row.product_name || '';
          line.unit_price = Number(row.unit_price) || 0;
          line.part_number = extractPartFromDescription(rawDesc)
            || String(row.oem_number || row.model_number || row.product_code || '').trim();
          line.description = stripTrailingPartBracket(rawDesc);
          line.image = row.image_url || '';
          const stockProd = (data.products || []).find((p) => String(p.id) === String(row.product_id));
          line.stock_quantity = productStockQuantity(stockProd);
          line.quantity = Number(row.quantity) || 1;
          line.discount = Number(row.discount) || 0;
          line.line_total = recalcLineTotal(line);
          return line;
        });
        setItems(mappedItems.length ? mappedItems : [emptyLine()]);
        return;
      }

      const lockedType = resolvePageOrderType(data.predefined_type, supportsTruck);
      setOrderType(lockedType);
      setExchangeRates({ TZS: '1.0000', ...(data.initial_exchange_rates || {}) });
      const isTruckMode = lockedType === 'truck';
      if (isTruckMode) {
        setCurrencies([]);
        setPrimaryCurrencyState('');
      } else {
        const code = String(data.default_currency || 'TZS').toUpperCase();
        setCurrencies([code]);
        setPrimaryCurrencyState(code);
      }

      const docIsQuote = (data.document_type || 'invoice') === 'quote';
      const pageParams = new URLSearchParams(window.location.search);
      const websiteQuote = pageParams.get('website_quote') || '';
      const catalogueIdsParam = pageParams.get('catalogue_product_ids') || '';
      let hasCatalogueHandoff = Boolean(catalogueIdsParam);
      try {
        hasCatalogueHandoff = hasCatalogueHandoff
          || Boolean(localStorage.getItem(CATALOGUE_ITEMS_KEY))
          || Boolean(localStorage.getItem(CATALOGUE_SELECTION_DRAFT_KEY));
      } catch {
        // ignore
      }
      if (docIsQuote) {
        try {
          localStorage.removeItem(LEGACY_QUOTE_FORM_DRAFT_KEY);
        } catch {
          // ignore
        }
      }
      const continueQuoteDraft = !websiteQuote && (
        !docIsQuote
        || hasCatalogueHandoff
        || quoteDraftSessionActive()
        || Boolean(pageParams.get('customer_id'))
      );
      if (docIsQuote && !continueQuoteDraft) {
        clearFormDraft(true, lockedType);
      }
      const draft = websiteQuote || (docIsQuote && !continueQuoteDraft) ? null : readFormDraft(docIsQuote, lockedType);
      if (websiteQuote) {
        setWebsiteQuoteNumber(websiteQuote);
        const missing = Number(pageParams.get('website_missing')) || 0;
        setWebsiteQuoteNote(missing > 0
          ? `Filled in from website request ${websiteQuote}. ${missing} requested ${missing === 1 ? 'product is' : 'products are'} not in UltiTech yet; add ${missing === 1 ? 'it' : 'them'} manually.`
          : `Filled in from website request ${websiteQuote}.`);
        try {
          const url = new URL(window.location.href);
          url.searchParams.delete('website_quote');
          url.searchParams.delete('website_missing');
          window.history.replaceState({}, '', url.toString());
        } catch {
          // ignore URL cleanup errors
        }
      }
      if (draft) {
        if (draft.customerId) setCustomerId(String(draft.customerId));
        if (!docIsQuote && draft.invoiceDate) setInvoiceDate(String(draft.invoiceDate));
        if (draft.dueDate) setDueDate(String(draft.dueDate));
        if (draft.validUntil) setValidUntil(String(draft.validUntil));
        if (draft.leadTime != null) setLeadTime(String(draft.leadTime));
        if (draft.termsConditions != null) setTermsConditions(String(draft.termsConditions));
        // Never let a draft flip spare <-> truck on dedicated create pages.
        if (draft.discountAmount != null) setDiscountAmount(Number(draft.discountAmount) || 0);
        if (draft.taxPercentage != null) setTaxPercentage(Number(draft.taxPercentage) || 18);
        if (draft.shippingCharges != null) setShippingCharges(Number(draft.shippingCharges) || 0);
        if (Array.isArray(draft.currencies) && draft.currencies.length) setCurrencies(draft.currencies);
        if (draft.primaryCurrency) setPrimaryCurrencyState(String(draft.primaryCurrency));
        if (draft.exchangeRates && typeof draft.exchangeRates === 'object') {
          setExchangeRates({ TZS: '1.0000', ...draft.exchangeRates });
        }
        if (draft.createdBy) setCreatedBy(String(draft.createdBy));
      }
      setOrderType(lockedType);

      const picked = new URLSearchParams(window.location.search).get('customer_id')
        || localStorage.getItem('selected_customer_id');
      if (picked) {
        setCustomerId(String(picked));
        localStorage.removeItem('selected_customer_id');
        try {
          const url = new URL(window.location.href);
          if (url.searchParams.has('customer_id')) {
            url.searchParams.delete('customer_id');
            window.history.replaceState({}, '', url.toString());
          }
        } catch {
          // ignore
        }
      }

      const productsList = data.products || [];
      const mapCatalogueItems = (catItems) => catItems.map((ci) => {
        const prod = productsList.find((p) => String(p.id) === String(ci.product_id));
        if (!prod) return null;
        const rawQty = ci.quantity;
        const qty = rawQty === '' || rawQty == null
          ? ''
          : (Number(rawQty) > 0 ? Number(rawQty) : '');
        const price = parseFloat(prod.selling_price) || 0;
        const line = emptyLine(data.tax_percentage || 18);
        line.product_id = prod.id;
        line.searchQuery = prod.name;
        line.unit_price = price;
        line.description = stripTrailingPartBracket(prod.description || '');
        line.part_number = defaultPartNumberFromProduct(prod);
        line.stock_quantity = productStockQuantity(prod);
        line.image = prod.image_url || '';
        line.quantity = qty;
        line.line_total = recalcLineTotal(line);
        return line;
      }).filter(Boolean);

      let nextItems = sanitizeDraftItems(draft?.items);
      if (!nextItems.length) nextItems = [emptyLine(data.tax_percentage || 18)];

      let catalogueMapped = [];
      try {
        const raw = localStorage.getItem(CATALOGUE_ITEMS_KEY);
        if (raw) {
          const catItems = JSON.parse(raw);
          if (Array.isArray(catItems) && catItems.length > 0) {
            catalogueMapped = mapCatalogueItems(catItems);
            if (catalogueMapped.length) writeCatalogueSelectionDraft(catItems);
          }
          localStorage.removeItem(CATALOGUE_ITEMS_KEY);
        }
      } catch {
        // ignore catalogue restore errors
      }

      if (!catalogueMapped.length) {
        const idsParam = new URLSearchParams(window.location.search).get('catalogue_product_ids');
        if (idsParam) {
          const catItems = idsParam.split(',').map((part) => {
            const [id, qty] = part.split(':');
            return { product_id: Number(String(id).trim()), quantity: Math.max(1, parseFloat(qty) || 1) };
          }).filter((row) => row.product_id > 0);
          if (catItems.length > 0) {
            catalogueMapped = mapCatalogueItems(catItems);
            if (catalogueMapped.length) writeCatalogueSelectionDraft(catItems);
          }
          try {
            const url = new URL(window.location.href);
            url.searchParams.delete('catalogue_product_ids');
            window.history.replaceState({}, '', url.toString());
          } catch {
            // ignore URL cleanup errors
          }
        }
      }

      if (catalogueMapped.length) {
        nextItems = mergeCatalogueLines(nextItems, catalogueMapped, () => emptyLine(data.tax_percentage || 18));
      }
      setItems(nextItems);
      if (docIsQuote) {
        setInvoiceDate(todayIso());
      }
      if (!(draft && draft.termsConditions != null) && data.default_terms_conditions) {
        setTermsConditions(String(data.default_terms_conditions));
      }
    } catch (err) {
      setErrors([err instanceof Error ? err.message : 'Failed to load form.']);
    } finally {
      setLoading(false);
    }
  }, [isEditMode, isInvoiceEdit]);

  useEffect(() => { loadInit(); }, [loadInit]);

  const persistFormDraft = useCallback(() => {
    if (isEditMode || successfulSubmitRef.current || saving || !init || loading) return;
    const hasLines = items.some((line) => Number(line.product_id) > 0);
    if (!hasLines && !customerId) return;
    writeFormDraft(isQuote, {
      customerId,
      invoiceDate,
      dueDate,
      validUntil,
      leadTime,
      termsConditions,
      orderType: effectiveOrderType,
      discountAmount,
      taxPercentage,
      shippingCharges,
      currencies,
      primaryCurrency,
      exchangeRates,
      createdBy,
      items: sanitizeDraftItems(items),
    }, effectiveOrderType);
  }, [
    isEditMode,
    init,
    loading,
    isQuote,
    customerId,
    invoiceDate,
    dueDate,
    validUntil,
    leadTime,
    termsConditions,
    effectiveOrderType,
    orderType,
    discountAmount,
    taxPercentage,
    shippingCharges,
    currencies,
    primaryCurrency,
    exchangeRates,
    createdBy,
    items,
    saving,
  ]);

  useEffect(() => {
    if (isEditMode || !init || loading) return undefined;
    const timer = window.setTimeout(() => persistFormDraft(), 250);
    return () => window.clearTimeout(timer);
  }, [isEditMode, init, loading, persistFormDraft]);

  useEffect(() => {
    if (isEditMode) return undefined;
    const onLeave = () => persistFormDraft();
    window.addEventListener('pagehide', onLeave);
    window.addEventListener('beforeunload', onLeave);
    return () => {
      window.removeEventListener('pagehide', onLeave);
      window.removeEventListener('beforeunload', onLeave);
    };
  }, [isEditMode, persistFormDraft]);

  useEffect(() => {
    if (!currencyMenuOpen) return undefined;
    function onDocClick(e) {
      if (!currencyRef.current?.contains(e.target)) setCurrencyMenuOpen(false);
    }
    document.addEventListener('mousedown', onDocClick);
    return () => document.removeEventListener('mousedown', onDocClick);
  }, [currencyMenuOpen]);

  useEffect(() => {
    if (!hasOpenProductDropdown) return undefined;
    function onDocClick(e) {
      if (e.target.closest('.inv-product-dropdown') || e.target.closest('.inv-product-dropdown-backdrop')) {
        return;
      }
      let inside = false;
      productSearchRefs.current.forEach((el) => {
        if (el?.contains(e.target)) inside = true;
      });
      if (!inside) closeAllProductDropdowns();
    }
    document.addEventListener('mousedown', onDocClick);
    return () => document.removeEventListener('mousedown', onDocClick);
  }, [hasOpenProductDropdown, closeAllProductDropdowns]);

  useLayoutEffect(() => {
    const openItem = items.find((item) => item.showDropdown);
    if (!openItem) {
      setProductDropdownStyle(null);
      setProductDropdownItemId(null);
      return undefined;
    }

    const pendingCount = Object.keys(openItem.pendingProductIds || {}).length;
    const asPopup = pendingCount >= 2;

    const sync = () => {
      const el = productSearchRefs.current.get(openItem.id);
      const style = asPopup
        ? measureProductDropdownPopupStyle()
        : measureProductDropdownStyle(el);
      setProductDropdownItemId(openItem.id);
      setProductDropdownStyle(style);
    };

    sync();
    window.addEventListener('resize', sync);
    window.addEventListener('scroll', sync, true);
    return () => {
      window.removeEventListener('resize', sync);
      window.removeEventListener('scroll', sync, true);
    };
  }, [items]);

  const fetchBotRate = useCallback(async (code) => {
    const currencyCode = String(code || 'TZS').toUpperCase();
    if (currencyCode === 'TZS') {
      setExchangeRates((prev) => ({ ...prev, TZS: '1.0000' }));
      return;
    }
    const token = ++rateFetchToken.current;
    setRateLoadingCodes((prev) => [...new Set([...prev, currencyCode])]);
    try {
      const data = await fetchExchangeRate(currencyCode, init?.exchange_rate_api_url);
      if (token !== rateFetchToken.current) return;
      if (data?.ok && data.rate) {
        setExchangeRates((prev) => ({ ...prev, [currencyCode]: Number(data.rate).toFixed(4) }));
        setRateHint(formatRateHint(data, currencyCode));
      } else if (init?.initial_exchange_rates?.[currencyCode]) {
        setExchangeRates((prev) => ({ ...prev, [currencyCode]: init.initial_exchange_rates[currencyCode] }));
      } else {
        setRateHint(formatRateHint(data, currencyCode));
      }
    } catch {
      if (token === rateFetchToken.current) setRateHint(`Could not fetch BOT rate for ${currencyCode}. Enter manually.`);
    } finally {
      if (token === rateFetchToken.current) {
        setRateLoadingCodes((prev) => prev.filter((c) => c !== currencyCode));
      }
    }
  }, [init]);

  const displayCurrencies = useMemo(() => {
    if (!currencies.length) return [];
    const primary = primaryCurrency || currencies[0];
    const ordered = [primary];
    currencies.forEach((code) => {
      if (code !== primary && !ordered.includes(code)) ordered.push(code);
    });
    return ordered;
  }, [currencies, primaryCurrency]);

  const hasSelectedCurrencies = displayCurrencies.length > 0;

  const convertAmount = useCallback((amount, fromCode, toCode) => {
    const from = String(fromCode || 'TZS').toUpperCase();
    const to = String(toCode || 'TZS').toUpperCase();
    if (from === to) return amount;
    const toTzs = (value, code) => {
      if (code === 'TZS') return value;
      const rate = parseFloat(exchangeRates[code]) || 0;
      return rate > 0 ? value * rate : value;
    };
    const fromTzs = (tzsValue, code) => {
      if (code === 'TZS') return tzsValue;
      const rate = parseFloat(exchangeRates[code]) || 0;
      return rate > 0 ? tzsValue / rate : tzsValue;
    };
    return fromTzs(toTzs(amount, from), to);
  }, [exchangeRates]);

  const moneyLabel = useCallback((amount) => {
    if (!hasSelectedCurrencies) return 'Select currency';
    const primary = primaryCurrency || displayCurrencies[0];
    return displayCurrencies.map((code) => `${code} ${formatCurrency(convertAmount(amount, primary, code))}`).join(' | ');
  }, [hasSelectedCurrencies, displayCurrencies, primaryCurrency, convertAmount]);

  const totals = useMemo(() => {
    const grossSubtotal = items.reduce((sum, item) => sum + (parseFloat(item.line_total) || 0), 0);
    const discountAmt = parseFloat(discountAmount) || 0;
    const afterDisc = Math.max(0, grossSubtotal - discountAmt);
    const shipping = parseFloat(shippingCharges) || 0;
    if (taxMode === 'inclusive') {
      const subtotal2 = items.reduce((sum, item) => {
        const gross = parseFloat(item.line_total) || 0;
        const pct = Number.isFinite(parseFloat(item.tax_percent)) ? parseFloat(item.tax_percent) : (parseFloat(taxPercentage) || 18);
        if (pct <= 0) return sum + gross;
        return sum + gross / (1 + pct / 100);
      }, 0);
      const afterDiscSubtotal = Math.max(0, subtotal2 - discountAmt);
      let taxAmt2 = Math.max(0, grossSubtotal - subtotal2);
      if (subtotal2 > 0 && afterDiscSubtotal < subtotal2) taxAmt2 *= afterDiscSubtotal / subtotal2;
      return { subtotal: subtotal2, taxAmt: taxAmt2, grandTotal: afterDiscSubtotal + taxAmt2 + shipping };
    }
    const taxAmt = items.reduce((sum, item) => {
      const base = parseFloat(item.line_total) || 0;
      const pct = Number.isFinite(parseFloat(item.tax_percent)) ? parseFloat(item.tax_percent) : (parseFloat(taxPercentage) || 18);
      return sum + base * (pct / 100);
    }, 0);
    return { subtotal: grossSubtotal, taxAmt, grandTotal: afterDisc + taxAmt + shipping };
  }, [items, discountAmount, taxPercentage, shippingCharges, taxMode]);

  function toggleCurrency(code) {
    const currencyCode = String(code || 'TZS').toUpperCase();
    setCurrencies((prev) => {
      const selected = [...prev];
      const idx = selected.indexOf(currencyCode);
      if (idx >= 0) {
        selected.splice(idx, 1);
        setPrimaryCurrencyState((p) => (p === currencyCode ? (selected[0] || '') : p));
        return selected;
      }
      selected.push(currencyCode);
      setPrimaryCurrencyState((p) => p || currencyCode);
      if (currencyCode !== 'TZS') fetchBotRate(currencyCode);
      return selected;
    });
  }

  function setPrimaryCurrency(code) {
    const currencyCode = String(code || 'TZS').toUpperCase();
    setCurrencies((prev) => (prev.includes(currencyCode) ? prev : [...prev, currencyCode]));
    setPrimaryCurrencyState(currencyCode);
    if (currencyCode !== 'TZS' && !exchangeRates[currencyCode]) fetchBotRate(currencyCode);
  }

  function updateItem(index, patch) {
    setItems((prev) => {
      const next = [...prev];
      const item = { ...next[index], ...patch };
      item.line_total = recalcLineTotal(item);
      next[index] = item;
      return next;
    });
  }

  function lineFromProduct(product, taxPercent) {
    const line = emptyLine(taxPercent);
    line.product_id = product.id;
    line.searchQuery = String(product.name || '').toUpperCase();
    line.unit_price = parseFloat(product.selling_price) || 0;
    line.description = stripTrailingPartBracket(product.description || '');
    line.part_number = defaultPartNumberFromProduct(product);
    line.stock_quantity = productStockQuantity(product);
    line.image = productImageUrl(product, init?.stock_uploads_base) || '';
    line.quantity = '';
    line.line_total = 0;
    return line;
  }

  function resolveLineStockQty(item) {
    if (!item) return null;
    const fromLine = item.stock_quantity;
    if (fromLine != null && Number.isFinite(Number(fromLine))) return Number(fromLine);
    const pid = Number(item.product_id) || 0;
    if (!pid) return null;
    const prod = (init?.products || []).find((p) => Number(p.id) === pid);
    return productStockQuantity(prod);
  }

  function togglePendingProduct(index, productId) {
    const id = Number(productId) || 0;
    if (!id) return;
    setItems((prev) => {
      const next = [...prev];
      const item = { ...next[index] };
      const pending = { ...(item.pendingProductIds || {}) };
      if (pending[id]) delete pending[id];
      else pending[id] = true;
      item.pendingProductIds = pending;
      item.showDropdown = true;
      next[index] = item;
      return next;
    });
  }

  function applyPendingProducts(index) {
    const item = items[index];
    if (!item) return;
    const pendingIds = Object.keys(item.pendingProductIds || {})
      .map((id) => Number(id))
      .filter((id) => id > 0);
    if (pendingIds.length === 0) {
      updateItem(index, { showDropdown: false, focusIndex: -1, pendingProductIds: {} });
      return;
    }

    const productsList = init?.products || [];
    const picked = pendingIds
      .map((id) => productsList.find((p) => Number(p.id) === id))
      .filter(Boolean);
    if (!picked.length) return;

    const tax = item.tax_percent || taxPercentage || 18;

    setItems((prev) => {
      const next = [...prev];
      const first = lineFromProduct(picked[0], tax);
      // Always leave qty blank so the user types the amount.
      first.quantity = '';
      first.line_total = 0;
      first.id = item.id;
      next[index] = first;

      const extras = picked.slice(1).map((product) => lineFromProduct(product, tax));
      if (extras.length) next.splice(index + 1, 0, ...extras);
      return next;
    });

    // Dedicated spare/truck create pages stay locked; only free create can auto-flip.
    if (
      supportsTruckInvoices
      && !pathForcedOrderType()
      && !windowForcedOrderType()
      && picked.some((p) => p.item_type === 'vehicle')
      && orderType !== 'truck'
    ) {
      setOrderType('truck');
      setCurrencies([]);
      setPrimaryCurrencyState('');
    }
  }

  function openProductDropdown(index) {
    setItems((prev) => {
      const next = [...prev];
      const item = { ...next[index] };
      const pending = { ...(item.pendingProductIds || {}) };
      if (item.product_id && !Object.keys(pending).length) {
        pending[Number(item.product_id)] = true;
      }
      item.showDropdown = true;
      item.pendingProductIds = pending;
      next[index] = item;
      return next.map((row, i) => (
        i === index ? row : (row.showDropdown ? { ...row, showDropdown: false, focusIndex: -1 } : row)
      ));
    });
  }

  function buildFormData() {
    const formData = new FormData();
    if (isEditMode) {
      formData.append('order_id', String(init?.order_id || init?.order?.id || ''));
      if (isInvoiceEdit) {
        formData.append('invoice_id', String(init?.invoice_id || ''));
      } else {
        formData.append('status', String(init?.order?.status || 'quotation'));
      }
    }
    formData.append('customer_id', customerId);
    if (isQuote) {
      formData.append('quote_date', invoiceDate);
      formData.append('valid_until', validUntil);
      if (!isEditMode) {
        formData.append('status', 'quotation');
        if (websiteQuoteNumber) formData.append('website_quote', websiteQuoteNumber);
      }
      formData.append('created_by', String(createdBy || init?.current_user_id || ''));
    } else {
      formData.append('invoice_date', invoiceDate);
      formData.append('due_date', dueDate);
    }
    formData.append('lead_time', leadTime);
    formData.append('terms_conditions', termsConditions);
    formData.append('order_type', supportsTruckInvoices ? effectiveOrderType : 'spare');
    formData.append('subtotal', totals.subtotal.toFixed(2));
    formData.append('discount_amount', String(discountAmount));
    formData.append('tax_amount', totals.taxAmt.toFixed(2));
    formData.append('shipping_charges', String(shippingCharges));
    formData.append('total_amount', totals.grandTotal.toFixed(2));
    formData.append('tax_percentage', String(taxPercentage));
    formData.append('currency', primaryCurrency || displayCurrencies[0] || 'TZS');
    formData.append('display_currencies', JSON.stringify(displayCurrencies));
    formData.append('currency_rates', JSON.stringify(exchangeRates));
    items.forEach((item, index) => {
      const name = String(item.searchQuery || '').trim().toUpperCase();
      const part = String(item.part_number || '').trim();
      const hasProduct = Number(item.product_id) > 0;
      const canAutoCreate = allowQuickSpareProduct && name !== '' && part !== '';
      if (!hasProduct && !canAutoCreate) return;
      formData.append(`items[${index}][product_id]`, hasProduct ? String(item.product_id) : '0');
      formData.append(`items[${index}][product_name]`, name);
      formData.append(`items[${index}][part_number]`, part);
      formData.append(`items[${index}][quantity]`, String(item.quantity));
      formData.append(`items[${index}][unit_price]`, String(Number(item.unit_price) || 0));
      formData.append(`items[${index}][discount]`, String(item.discount));
      formData.append(`items[${index}][line_total]`, String(item.line_total));
      const descForSave = effectiveOrderType === 'spare'
        ? encodePartIntoDescription(item.description || '', part)
        : (item.description || '');
      formData.append(`items[${index}][description]`, descForSave);
    });
    return formData;
  }

  async function handleSubmit(event) {
    event.preventDefault();
    if (isTruckDocument && !hasSelectedCurrencies) {
      setErrors([`Please select at least one currency before creating the truck ${isQuote ? 'quotation' : 'invoice'}.`]);
      return;
    }
    if (!customerId) {
      setErrors(['Please select a customer.']);
      return;
    }
    const usableLines = items.filter((item) => {
      if (!(Number(item.quantity) > 0)) return false;
      if (Number(item.product_id) > 0) return true;
      if (!allowQuickSpareProduct) return false;
      return String(item.searchQuery || '').trim() !== '' && String(item.part_number || '').trim() !== '';
    });
    if (!usableLines.length) {
      setErrors([allowQuickSpareProduct
        ? 'Add at least one item with a product (or name + part number).'
        : 'Add at least one product line.']);
      return;
    }
    if (allowQuickSpareProduct) {
      const incomplete = items.find((item) => {
        const name = String(item.searchQuery || '').trim();
        const part = String(item.part_number || '').trim();
        const hasProduct = Number(item.product_id) > 0;
        if (!name && !part && !hasProduct) return false;
        if (hasProduct) return false;
        return !(name && part);
      });
      if (incomplete) {
        setErrors(['New spare lines need both a product name and part number (they are saved to stock when the quote is created).']);
        return;
      }
    }
    setSaving(true);
    setErrors([]);
    try {
      const result = isInvoiceEdit
        ? await submitInvoiceEdit(buildFormData())
        : (isEditMode
          ? await submitQuoteEdit(buildFormData())
          : (isQuote
            ? await submitCreateQuote(buildFormData())
            : await submitCreateInvoice(buildFormData())));
      successfulSubmitRef.current = true;
      clearCatalogueSelectionDraft();
      clearFormDraft(isQuote, effectiveOrderType);
      window.location.href = result.redirect || indexUrl;
    } catch (err) {
      setErrors([err instanceof Error ? err.message : `Failed to ${isEditMode ? 'update' : 'create'} ${isQuote ? 'quotation' : 'invoice'}.`]);
      setSaving(false);
    }
  }

  if (loading) {
    return (
      <div className="exp-create-loading">
        <Loader2 size={22} className="exp-create-spinner" aria-hidden />
        Loading form...
      </div>
    );
  }

  if (!init) {
    return (
      <div className="exp-create-shell">
        <div className="exp-create-alert exp-create-alert--error">{errors[0] || 'Could not load invoice form.'}</div>
      </div>
    );
  }

  const currencyOptions = init.currency_options || {};
  const nonTzsCurrencies = displayCurrencies.filter((code) => code !== 'TZS');

  return (
    <div className="exp-create-shell inv-create--enerpize">
      {showMoneySavingOverlay ? (
        <MoneySavingOverlay src={moneyAnimSrc} label={isEditMode ? 'Saving invoice...' : 'Creating invoice...'} />
      ) : null}
      {errors.length > 0 && (
        <div className="exp-create-alert exp-create-alert--error" role="alert">
          {errors.map((msg) => <div key={msg}>{msg}</div>)}
        </div>
      )}

      {websiteQuoteNote && (
        <div className="exp-create-alert exp-create-alert--info" role="status">{websiteQuoteNote}</div>
      )}

      <form onSubmit={handleSubmit}>
        <div className="exp-create-main">
          <section className="exp-create-section inv-en-card" id="invoice-general">
            <div className="inv-en-card-head">
              <h2>{isQuote ? 'Quotation details' : 'Invoice details'}</h2>
              <div className="exp-create-help">
                <a href={init.customer_catalogue_url} onClick={persistFormDraft}>Customer catalogue</a>
                {' · '}
                <a href={init.customers_index_url}>Manage customers</a>
              </div>
            </div>

            <div className="inv-en-field inv-en-field--client">
              <label className="inv-en-label">Client<span className="req">*</span></label>
              <select className="exp-create-select" value={customerId} onChange={(e) => setCustomerId(e.target.value)} required>
                <option value="">Select client</option>
                {(init.customers || []).map((c) => (
                  <option key={c.id} value={c.id}>
                    {c.company_name}{c.contact_person ? ` (${c.contact_person})` : ''}
                  </option>
                ))}
              </select>
            </div>

            <div className="inv-en-meta-grid">
              {!isQuote && (
                <div className="inv-en-field">
                  <label className="inv-en-label">Invoice number</label>
                  <input type="text" readOnly className="exp-create-input exp-create-input--readonly" value={init.next_invoice_number || '-'} />
                </div>
              )}
              <div className="inv-en-field inv-en-field--currency">
                <label className="inv-en-label">Currency<span className="req">*</span></label>
                <div ref={currencyRef} className="exp-create-currency-field">
                  <div className={`inv-currency-picker${currencyMenuOpen ? ' is-open' : ''}`}>
                    <div
                      className="inv-currency-trigger"
                      role="button"
                      tabIndex={0}
                      onClick={() => setCurrencyMenuOpen((o) => !o)}
                      onKeyDown={(e) => {
                        if (e.key === 'Enter' || e.key === ' ') {
                          e.preventDefault();
                          setCurrencyMenuOpen((o) => !o);
                        }
                      }}
                    >
                      {displayCurrencies.length > 0 ? (
                        <span className="inv-currency-chips inv-currency-chips--in-box" onClick={(e) => e.stopPropagation()}>
                          {displayCurrencies.map((code) => {
                            const meta = currencyOptions[code] || { name: code, flag: 'un' };
                            const isPrimary = primaryCurrency === code;
                            return (
                              <span key={code} className={`inv-currency-chip${isPrimary ? ' is-primary' : ''}`}>
                                <img src={`${FLAG_BASE}${meta.flag}.png`} alt="" className="inv-currency-flag" />
                                <strong>{code}</strong>
                                <button type="button" className={isPrimary ? 'is-active' : ''} onClick={() => setPrimaryCurrency(code)}>
                                  {isPrimary ? 'Billing' : 'Set billing'}
                                </button>
                                <button
                                  type="button"
                                  className="inv-currency-chip-remove"
                                  onClick={() => toggleCurrency(code)}
                                  aria-label={`Remove ${code}`}
                                  title="Remove currency"
                                >
                                  <X size={12} aria-hidden />
                                </button>
                              </span>
                            );
                          })}
                        </span>
                      ) : (
                        <span className="inv-currency-trigger-label">Select currencies</span>
                      )}
                      <span className="inv-currency-trigger-count">{displayCurrencies.length} selected</span>
                    </div>
                    {currencyMenuOpen && (
                      <div className="inv-currency-menu" role="listbox">
                        {Object.entries(currencyOptions).map(([code, meta]) => {
                          const isChecked = displayCurrencies.includes(code);
                          return (
                            <button key={code} type="button" className={`inv-currency-option${isChecked ? ' is-checked' : ''}`} onClick={() => toggleCurrency(code)}>
                              <span className="inv-currency-check">{isChecked ? '\u2713' : ''}</span>
                              <img src={`${FLAG_BASE}${meta.flag}.png`} alt="" className="inv-currency-flag" />
                              <span className="code">{code}</span>
                              <span className="name">{meta.name}</span>
                            </button>
                          );
                        })}
                      </div>
                    )}
                  </div>
                </div>
              </div>
              <div className="inv-en-field">
                <label className="inv-en-label">{isQuote ? 'Quote date' : 'Invoice date'}<span className="req">*</span></label>
                <input type="date" className="exp-create-input" value={invoiceDate} onChange={(e) => setInvoiceDate(e.target.value)} required />
              </div>
              <div className="inv-en-field">
                <label className="inv-en-label">{isQuote ? 'Valid until' : 'Due date'}<span className="req">*</span></label>
                <input
                  type="date"
                  className="exp-create-input"
                  value={isQuote ? validUntil : dueDate}
                  onChange={(e) => (isQuote ? setValidUntil(e.target.value) : setDueDate(e.target.value))}
                  required
                />
              </div>
              <div className="inv-en-field">
                <label className="inv-en-label">Payment terms <span className="exp-create-label-hint">(days)</span></label>
                <input type="number" min="0" className="exp-create-input" value={leadTime} onChange={(e) => setLeadTime(e.target.value)} placeholder="e.g. 30" />
              </div>
            </div>

            {nonTzsCurrencies.length > 0 && (
              <div className="inv-en-rates">
                <div className="inv-en-label">Exchange rates</div>
                <div className="inv-rate-grid">
                  {nonTzsCurrencies.map((code) => (
                    <div key={code} className="inv-en-field">
                      <label className="inv-en-label" htmlFor={`rate-${code}`}>{code}</label>
                      <input
                        id={`rate-${code}`}
                        type="number"
                        step="0.0001"
                        min="0"
                        className="exp-create-input"
                        value={exchangeRates[code] || ''}
                        onChange={(e) => setExchangeRates((prev) => ({ ...prev, [code]: e.target.value }))}
                        placeholder="TZS per 1 unit"
                      />
                    </div>
                  ))}
                </div>
                <div className="exp-create-help">
                  {rateLoadingCodes.length ? `Loading BOT rate for ${rateLoadingCodes.join(', ')}…` : rateHint}
                </div>
              </div>
            )}

          </section>

          <section className="exp-create-section inv-en-card" id="invoice-lines">
            <div className="inv-en-card-head">
              <h2>Items</h2>
              <div className="exp-create-help">
                <a
                  href={catalogueUrlWithSelected(init.catalogue_url, items)}
                  onClick={() => {
                    persistFormDraft();
                    writeCatalogueSelectionDraft(items);
                  }}
                >
                  Product catalogue
                </a>
              </div>
            </div>

            <div className="inv-line-table-wrap">
              <table className="inv-line-table">
                <thead>
                  <tr>
                    <th>#</th>
                    {showImageColumn ? <th className="inv-line-col-image">Image</th> : null}
                    <th>Item</th>
                    {showPartNumberColumn ? <th className="inv-line-col-part">Part number</th> : null}
                    <th className="inv-line-col-qty">Qty</th>
                    <th className="inv-line-col-price">{taxMode === 'inclusive' ? 'Unit price (inc)' : 'Unit price'}</th>
                    <th className="inv-line-col-disc">Disc %</th>
                    <th className="inv-line-col-tax">Tax %</th>
                    <th className="inv-line-col-total">{taxMode === 'inclusive' ? 'Total (inc)' : 'Total'}</th>
                    <th className="inv-line-col-action" aria-label="Actions" />
                  </tr>
                </thead>
                <tbody>
                  {items.map((item, index) => {
                    const matching = item.showDropdown
                      ? (init.products || []).filter((p) => {
                          if (!item.searchQuery) return true;
                          const q = item.searchQuery.toLowerCase();
                          return p.name?.toLowerCase().includes(q) || p.product_code?.toLowerCase().includes(q);
                        })
                      : [];
                    const pendingCount = Object.keys(item.pendingProductIds || {}).length;
                    const dropdownAsPopup = pendingCount >= 2;
                    return (
                      <tr key={item.id}>
                        <td>{index + 1}</td>
                        {showImageColumn ? (
                          <td className="inv-line-col-image">
                            <ProductThumb
                              src={item.image}
                              boxClassName="inv-line-item-thumb"
                              title={item.searchQuery || 'Product'}
                            />
                          </td>
                        ) : null}
                        <td className="inv-line-item-cell">
                          <div
                            className="inv-product-search"
                            ref={(el) => {
                              if (el) productSearchRefs.current.set(item.id, el);
                              else productSearchRefs.current.delete(item.id);
                            }}
                          >
                          <input
                            type="text"
                            className="inv-line-product-name"
                            value={item.searchQuery}
                            placeholder="Search product..."
                            onChange={(e) => updateItem(index, {
                              searchQuery: e.target.value.toUpperCase(),
                              showDropdown: true,
                              pendingProductIds: item.pendingProductIds || {},
                            })}
                            onFocus={() => openProductDropdown(index)}
                          />
                          {item.showDropdown && (() => {
                            const panel = (
                              <>
                              {dropdownAsPopup ? (
                                <div
                                  className="inv-product-dropdown-backdrop"
                                  onMouseDown={(e) => {
                                    e.preventDefault();
                                    updateItem(index, { showDropdown: false, focusIndex: -1, pendingProductIds: {} });
                                  }}
                                />
                              ) : null}
                              <div
                                className={`inv-product-dropdown inv-product-dropdown--fixed inv-product-dropdown--multi${dropdownAsPopup ? ' inv-product-dropdown--popup' : ''}`}
                                style={productDropdownItemId === item.id && productDropdownStyle ? productDropdownStyle : undefined}
                                onMouseDown={(e) => e.stopPropagation()}
                              >
                              <div className="inv-product-dropdown-header">
                                <div className="inv-product-dropdown-header-text">
                                  <span className="inv-product-dropdown-title">Select products</span>
                                  {dropdownAsPopup ? (
                                    <span className="inv-product-dropdown-count">{pendingCount} selected</span>
                                  ) : null}
                                  {allowQuickSpareProduct ? (
                                    <span className="inv-product-dropdown-hint">
                                      Not in the list? Close this and type the name + part number on the line to add it manually.
                                    </span>
                                  ) : null}
                                </div>
                                <button
                                  type="button"
                                  className="inv-product-dropdown-close"
                                  onClick={() => updateItem(index, { showDropdown: false, focusIndex: -1, pendingProductIds: {} })}
                                  aria-label="Close product search"
                                >
                                  <X size={14} aria-hidden />
                                </button>
                              </div>
                              {dropdownAsPopup ? (
                                <div className="inv-product-dropdown-search">
                                  <input
                                    type="text"
                                    value={item.searchQuery}
                                    placeholder="Search by name or code..."
                                    autoFocus
                                    onChange={(e) => updateItem(index, {
                                      searchQuery: e.target.value.toUpperCase(),
                                      showDropdown: true,
                                      pendingProductIds: item.pendingProductIds || {},
                                    })}
                                    onMouseDown={(e) => e.stopPropagation()}
                                  />
                                </div>
                              ) : null}
                              <div className="inv-product-dropdown-list">
                                {matching.length > 0 ? (
                                  matching.slice(0, dropdownAsPopup ? 120 : 50).map((p, mi) => {
                                    const thumbUrl = productImageUrl(p, init.stock_uploads_base);
                                    const checked = !!(item.pendingProductIds || {})[p.id];
                                    return (
                                      <div
                                        key={p.id}
                                        className={`inv-product-option${item.focusIndex === mi ? ' is-focused' : ''}${checked ? ' is-checked' : ''}`}
                                        onMouseDown={(e) => e.preventDefault()}
                                        onClick={() => togglePendingProduct(index, p.id)}
                                      >
                                        <input
                                          type="checkbox"
                                          className="inv-product-option-check"
                                          checked={checked}
                                          onChange={() => togglePendingProduct(index, p.id)}
                                          onClick={(e) => e.stopPropagation()}
                                          aria-label={`Select ${p.name}`}
                                        />
                                        <ProductThumb
                                          src={thumbUrl}
                                          boxClassName="inv-product-option-thumb"
                                          iconSize={16}
                                        />
                                        <div className="inv-product-option-body">
                                          <div className="inv-product-option-name">{p.name}</div>
                                          <div className="inv-product-option-meta">
                                            <span>{p.product_code || '—'}</span>
                                            {(() => {
                                              const stock = stockAvailability(productStockQuantity(p));
                                              return stock ? (
                                                <span className={`inv-stock-pill inv-stock-pill--compact inv-stock-pill--${stock.tone}`}>
                                                  {stock.label}
                                                </span>
                                              ) : null;
                                            })()}
                                            <span>{formatCurrency(p.selling_price)}</span>
                                          </div>
                                        </div>
                                      </div>
                                    );
                                  })
                                ) : (
                                  <div className="inv-product-dropdown-empty">No matching products</div>
                                )}
                              </div>
                              <div className="inv-product-dropdown-footer">
                                {dropdownAsPopup ? (
                                  <button
                                    type="button"
                                    className="inv-product-dropdown-cancel"
                                    onMouseDown={(e) => e.preventDefault()}
                                    onClick={() => updateItem(index, { showDropdown: false, focusIndex: -1, pendingProductIds: {} })}
                                  >
                                    Cancel
                                  </button>
                                ) : null}
                                <button
                                  type="button"
                                  className="inv-product-dropdown-add"
                                  disabled={pendingCount === 0}
                                  onMouseDown={(e) => e.preventDefault()}
                                  onClick={() => applyPendingProducts(index)}
                                >
                                  Add selected ({pendingCount})
                                </button>
                              </div>
                              </div>
                              </>
                            );
                            return dropdownAsPopup && typeof document !== 'undefined'
                              ? createPortal(panel, document.body)
                              : panel;
                          })()}
                          </div>
                        </td>
                        {showPartNumberColumn ? (
                          <td className="inv-line-col-part">
                            <input
                              type="text"
                              className="inv-line-part-input"
                              value={item.part_number || ''}
                              placeholder="Part no."
                              disabled={!item.product_id && !allowQuickSpareProduct}
                              onChange={(e) => updateItem(index, { part_number: e.target.value })}
                              aria-label={`Part number for line ${index + 1}`}
                            />
                          </td>
                        ) : null}
                        <td className="inv-line-col-qty">
                          {(() => {
                            const onHand = Number(item.product_id) > 0 ? resolveLineStockQty(item) : null;
                            const remaining = remainingStockAfterQty(onHand, item.quantity);
                            const stock = stockAvailability(remaining);
                            const tip = onHand == null
                              ? undefined
                              : (remaining < 0
                                ? `Need ${Math.abs(remaining)} more (have ${Math.floor(Number(onHand))})`
                                : `${stock?.label || ''} · ${Math.floor(Number(onHand))} on hand`);
                            return (
                              <div
                                className={`inv-qty-stock${stock ? ` inv-qty-stock--${stock.tone}` : ''}`}
                                title={tip}
                              >
                                {stock ? (
                                  <span className="inv-qty-stock-label">{stock.short}</span>
                                ) : null}
                                <input
                                  type="text"
                                  inputMode="numeric"
                                  pattern="[0-9]*"
                                  className="inv-line-qty-input"
                                  value={item.quantity === '' || item.quantity == null ? '' : item.quantity}
                                  placeholder=""
                                  onChange={(e) => {
                                    const raw = e.target.value.replace(/[^\d]/g, '');
                                    if (raw === '') {
                                      updateItem(index, { quantity: '' });
                                      return;
                                    }
                                    updateItem(index, { quantity: Math.max(1, parseInt(raw, 10) || 1) });
                                  }}
                                  aria-label={stock
                                    ? `Quantity for line ${index + 1}, ${tip || stock.label}`
                                    : `Quantity for line ${index + 1}`}
                                />
                              </div>
                            );
                          })()}
                        </td>
                        <td className="inv-line-col-price">
                          <input
                            type="number"
                            step="0.01"
                            min="0"
                            value={item.unit_price === '' || item.unit_price == null ? '' : item.unit_price}
                            placeholder="0.00"
                            onChange={(e) => {
                              const raw = e.target.value;
                              if (raw === '') {
                                updateItem(index, { unit_price: '' });
                                return;
                              }
                              const n = parseFloat(raw);
                              updateItem(index, { unit_price: Number.isFinite(n) ? Math.max(0, n) : '' });
                            }}
                          />
                        </td>
                        <td className="inv-line-col-disc">
                          <input type="number" min="0" max="100" value={item.discount} onChange={(e) => updateItem(index, { discount: Math.max(0, Math.min(100, parseFloat(e.target.value) || 0)) })} />
                        </td>
                        <td className="inv-line-col-tax">
                          <select value={item.tax_percent} onChange={(e) => updateItem(index, { tax_percent: parseFloat(e.target.value) || 0 })}>
                            {[0, 10, 18, 20].map((t) => <option key={t} value={t}>{t}%</option>)}
                          </select>
                        </td>
                        <td className="inv-line-col-total">{formatCurrency(item.line_total)}</td>
                        <td className="inv-line-col-action">
                          <button
                            type="button"
                            className="inv-line-btn inv-line-btn--icon"
                            onClick={() => setItems((prev) => (prev.length > 1 ? prev.filter((_, i) => i !== index) : [emptyLine()]))}
                            aria-label="Remove row"
                            title="Remove row"
                          >
                            <Trash2 size={16} aria-hidden />
                          </button>
                        </td>
                      </tr>
                    );
                  })}
                </tbody>
              </table>
            </div>

            <div className="inv-line-toolbar inv-line-toolbar--below">
              <button type="button" className="inv-line-btn inv-line-btn--primary inv-line-btn--rounded" onClick={() => setItems((prev) => [...prev, emptyLine(taxPercentage || 18)])}>
                + Add item
              </button>
            </div>

            <div className="inv-en-footer">
              <div className="inv-summary-box">
                <div className="inv-summary-row">
                  <span>{taxMode === 'inclusive' ? 'Subtotal (excl. tax)' : 'Subtotal'}</span>
                  <strong>{moneyLabel(totals.subtotal)}</strong>
                </div>
                <div className="inv-summary-row">
                  <span>Discount (-)</span>
                  <input type="number" step="0.01" className="inv-summary-input" value={discountAmount} onChange={(e) => setDiscountAmount(Math.max(0, parseFloat(e.target.value) || 0))} />
                </div>
                <div className="inv-summary-row">
                  <span>{taxMode === 'inclusive' ? 'Tax included (%)' : 'Tax (%)'}</span>
                  <div style={{ display: 'flex', gap: 8, alignItems: 'center' }}>
                    <input type="number" step="0.01" className="inv-summary-input" value={taxPercentage} onChange={(e) => setTaxPercentage(Math.max(0, Math.min(100, parseFloat(e.target.value) || 0)))} />
                    <span>{moneyLabel(totals.taxAmt)}</span>
                  </div>
                </div>
                <div className="inv-summary-row">
                  <span>Shipping (+)</span>
                  <input type="number" step="0.01" className="inv-summary-input" value={shippingCharges} onChange={(e) => setShippingCharges(Math.max(0, parseFloat(e.target.value) || 0))} />
                </div>
                <div className="inv-summary-row inv-summary-row--total">
                  <span>Grand Total</span>
                  <span className="inv-summary-total">{moneyLabel(totals.grandTotal)}</span>
                </div>
              </div>
            </div>
          </section>

          {isQuote && (
            <section className={`exp-create-section inv-en-card inv-en-card--foldable${termsOpen ? ' is-open' : ''}`} id="quote-terms">
              <button
                type="button"
                className="inv-en-card-head inv-en-card-head--toggle"
                onClick={() => setTermsOpen((open) => !open)}
                aria-expanded={termsOpen}
                aria-controls="quote-terms-panel"
              >
                <h2>
                  Terms and conditions
                  {!termsOpen ? (
                    <span className="inv-en-fold-dot" title="Click to open terms and conditions" aria-hidden="true" />
                  ) : null}
                </h2>
                <span className="inv-en-fold-meta">
                  <ChevronDown size={18} className="inv-en-fold-chevron" aria-hidden />
                </span>
              </button>
              {termsOpen ? (
                <div className="inv-en-field inv-en-field--terms" id="quote-terms-panel">
                  <textarea
                    id="quote-terms-conditions"
                    className="exp-create-input inv-en-terms-input"
                    rows={5}
                    value={termsConditions}
                    onChange={(e) => setTermsConditions(e.target.value)}
                    placeholder="Enter terms and conditions for this quotation…"
                    aria-label="Terms and conditions"
                  />
                  <div className="exp-create-help">Shown on the quotation document. Defaults from Sales settings; edit per quote as needed.</div>
                </div>
              ) : null}
            </section>
          )}

          <div className="exp-create-actions">
            <button type="button" className="exp-create-btn-cancel" onClick={() => { window.location.href = indexUrl; }} disabled={saving}>
              Cancel
            </button>
            <button type="submit" className="exp-create-btn-save" disabled={saving}>
              {saving && <Loader2 size={18} className="exp-create-spinner" aria-hidden />}
              {submitLabel}
            </button>
          </div>
        </div>
      </form>
    </div>
  );
}
