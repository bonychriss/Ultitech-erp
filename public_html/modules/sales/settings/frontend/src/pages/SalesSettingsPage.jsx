import { useEffect, useLayoutEffect, useRef, useState } from 'react';
import {
  BadgeCheck,
  Calculator,
  Check,
  ChevronDown,
  CircleDollarSign,
  ExternalLink,
  FileText,
  Image,
  LayoutTemplate,
  Loader2,
  MessageSquareText,
  Package,
  Pencil,
  Plus,
  QrCode,
  Settings2,
  Target,
  Trash2,
  Truck,
  WalletCards,
  X,
} from 'lucide-react';
import { fetchMonthlyTargets, fetchSettingsInit, saveMonthlyTargets, saveSettings, saveSettingsFields } from '../api/settingsDesk';

const TAB_ICONS = {
  financials: CircleDollarSign,
  targets: Target,
  qrcode: QrCode,
  settings: LayoutTemplate,
  truck: Truck,
  spare: Package,
};

const TAB_ICON_TONES = {
  financials: 'finance',
  targets: 'target',
  qrcode: 'qr',
  settings: 'layout',
  truck: 'truck',
  spare: 'spare',
};

function TabIcon({ tabKey }) {
  const Icon = TAB_ICONS[tabKey] || Settings2;
  const tone = TAB_ICON_TONES[tabKey] || 'settings';
  return <Icon size={14} className={`ss-tab-icon ss-icon-tone ss-icon-tone--${tone}`} aria-hidden="true" />;
}

function SectionTitle({ icon: Icon, tone = 'settings', children }) {
  return (
    <h3 className="ss-form-block-title ss-form-block-title--with-icon">
      {Icon ? (
        <Icon size={14} className={`ss-section-icon ss-icon-tone ss-icon-tone--${tone}`} aria-hidden="true" />
      ) : null}
      <span>{children}</span>
    </h3>
  );
}

function LayoutCardSkeleton() {
  return (
    <div className="ss-layout-card ss-layout-card--skeleton" aria-hidden="true">
      <div className="ss-layout-thumb ss-skeleton-block" />
      <div className="ss-layout-card-body">
        <div className="ss-skeleton-line ss-skeleton-line--title" />
        <div className="ss-skeleton-line" />
        <div className="ss-skeleton-line ss-skeleton-line--short" />
      </div>
    </div>
  );
}

function DocumentLayoutPageSkeleton() {
  return (
    <div className="exp-create-shell ss-settings-shell" aria-busy="true" aria-live="polite">
      <div className="ss-hero-card" aria-hidden="true">
        <header className="ss-page-header">
          <div className="ss-skeleton-line ss-skeleton-line--heading" />
          <div className="ss-skeleton-line ss-skeleton-line--sub" />
        </header>
        <nav className="ss-settings-nav">
          <ul>
            <li><span className="ss-skeleton-nav" /></li>
            <li><span className="ss-skeleton-nav" /></li>
            <li><span className="ss-skeleton-nav ss-skeleton-nav--wide" /></li>
          </ul>
        </nav>
      </div>
      <div className="exp-create-main">
        <section className="exp-create-section ss-form-section">
          <div className="ss-layout-workspace ss-layout-workspace--single">
            <div className="ss-layout-workspace-main">
              <div className="ss-card">
                <div className="ss-skeleton-line ss-skeleton-line--title" style={{ marginBottom: '0.85rem' }} />
                <div className="ss-layout-cards">
                  {Array.from({ length: 8 }, (_, index) => (
                    <LayoutCardSkeleton key={index} />
                  ))}
                </div>
              </div>
              <div className="ss-card">
                <div className="ss-skeleton-line ss-skeleton-line--title" style={{ marginBottom: '0.85rem' }} />
                <div className="ss-form-stack">
                  <div className="ss-skeleton-block ss-skeleton-block--field" />
                  <div className="ss-skeleton-block ss-skeleton-block--field" />
                  <div className="ss-form-grid">
                    <div className="ss-skeleton-block ss-skeleton-block--input" />
                    <div className="ss-skeleton-block ss-skeleton-block--input" />
                    <div className="ss-skeleton-block ss-skeleton-block--input ss-skeleton-block--full" />
                  </div>
                </div>
              </div>
            </div>
          </div>
        </section>
      </div>
    </div>
  );
}

const ROADMASTER_TABS = [
  { key: 'financials', label: 'Tax & Finance' },
  { key: 'truck', label: 'Truck Layout' },
  { key: 'spare', label: 'Spare Layout' },
];

function tabFromLocation() {
  if (typeof window === 'undefined') return 'financials';
  const tab = new URLSearchParams(window.location.search).get('tab');
  if (tab === 'targets') return 'targets';
  if (tab === 'qrcode' || tab === 'qr' || tab === 'qr-code') return 'qrcode';
  if (tab === 'settings' || tab === 'layout') return 'settings';
  if (tab === 'truck') return 'truck';
  if (tab === 'spare') return 'spare';
  return 'financials';
}

function pageSubtitleForTab(activeTab, init) {
  if (activeTab === 'settings' || activeTab === 'truck' || activeTab === 'spare') {
    return 'Manage how your quotations and invoices look when printed or exported to PDF.';
  }
  if (activeTab === 'targets') {
    return 'Set monthly and yearly sales targets for your team.';
  }
  if (activeTab === 'qrcode') {
    return 'Control the QR code printed on invoices and quotations.';
  }
  if (activeTab === 'financials') {
    return init?.is_ultimate
      ? 'Manage tax, currency, and document defaults for your company.'
      : 'VAT, currency, and payment details for quotations and invoices.';
  }
  return 'Manage sales settings for your company.';
}

function syncTabInUrl(tabKey) {
  const url = new URL(window.location.href);
  if (tabKey === 'financials') {
    url.searchParams.delete('tab');
  } else {
    url.searchParams.set('tab', tabKey);
  }
  window.history.replaceState({}, '', url);
}

function getSettingsTabs(init) {
  const targets = { key: 'targets', label: 'Sales target' };
  const qrcode = { key: 'qrcode', label: 'QR-code' };
  if (init?.is_ultimate) {
    return [
      { key: 'financials', label: 'Tax & Finance' },
      targets,
      qrcode,
      { key: 'settings', label: 'Document Layout' },
    ];
  }

  return [...ROADMASTER_TABS, targets, qrcode];
}

function normalizeQrPreviewUrl(value) {
  const raw = String(value || '').trim();
  if (!raw) return '';
  if (/^https?:\/\//i.test(raw)) return raw;
  return `https://${raw.replace(/^\/+/, '')}`;
}

function qrPreviewImageUrl(targetUrl) {
  const text = normalizeQrPreviewUrl(targetUrl);
  if (!text) return '';
  const params = new URLSearchParams({ text, size: '112' });
  try {
    return new URL(`/modules/sales/document-qr-image.php?${params.toString()}`, window.location.origin).toString();
  } catch {
    return `/modules/sales/document-qr-image.php?${params.toString()}`;
  }
}

function yearlyFromMonthly(amount) {
  const value = Number(String(amount ?? '').replace(/,/g, '').trim());
  if (!Number.isFinite(value) || value <= 0) return '';
  const yearly = Math.round(value * 12 * 100) / 100;
  return String(yearly).replace(/\.0+$/, '').replace(/(\.\d*?)0+$/, '$1');
}

function withYearlyDefaults(data) {
  const people = Array.isArray(data?.people) ? data.people : [];
  return {
    sharedYearly: '',
    people: people.map((person) => ({
      ...person,
      yearly_amount: '',
    })),
  };
}

function formatTargetMoney(amount, currency) {
  const value = Number(amount);
  if (!Number.isFinite(value) || value <= 0) return '';
  const formatted = new Intl.NumberFormat('en-TZ', { maximumFractionDigits: 0 }).format(value);
  return `${formatted} ${currency || 'TZS'}`;
}

function getLayoutTabConfig(activeTab) {
  if (activeTab === 'settings') {
    return {
      layoutField: 'spare_part_layout',
      fieldPrefix: 'spare',
      previewType: 'spare',
      catalogKey: 'ultimate',
      sectionTitle: 'Sales Settings',
      sectionDescription: 'Manage how your quotations and invoices look when printed or exported to PDF.',
      chooseTitle: 'Choose Document Layout',
      footerTitle: 'Document Footer Content',
      footerDescription: 'Weblink and closing message printed at the bottom of quotations, invoices, and delivery notes.',
      documentLabel: 'Ultimate',
      saveLabel: 'Document',
      showTruckRemarks: false,
      hideLayoutPicker: false,
    };
  }

  if (activeTab === 'truck') {
    return {
      layoutField: 'truck_layout',
      fieldPrefix: 'truck',
      previewType: 'truck',
      catalogKey: 'truck',
      sectionTitle: 'Sales Settings',
      sectionDescription: 'Manage how truck quotations and invoices look when printed or exported to PDF.',
      chooseTitle: 'Choose Truck Document Layout',
      footerTitle: 'Document Footer Content',
      footerDescription: 'Weblink and closing message printed at the bottom of truck quotations, invoices, and delivery notes.',
      documentLabel: 'truck',
      saveLabel: 'Truck',
      showTruckRemarks: true,
    };
  }

  return {
    layoutField: 'spare_part_layout',
    fieldPrefix: 'spare',
    previewType: 'spare',
    catalogKey: 'spare',
    sectionTitle: 'Sales Settings',
    sectionDescription: 'Manage how spare part quotations and invoices look when printed or exported to PDF.',
    chooseTitle: 'Choose Spare Document Layout',
    footerTitle: 'Document Footer Content',
    footerDescription: 'Weblink and closing message printed at the bottom of spare part quotations, invoices, and delivery notes.',
    documentLabel: 'spare part',
    saveLabel: 'Spare',
    showTruckRemarks: false,
  };
}

function isLayoutSettingsTab(activeTab) {
  return activeTab === 'truck' || activeTab === 'spare' || activeTab === 'settings';
}

const SS_TOAST_ICONS = {
  success: '<svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><path d="M20 6 9 17l-5-5"/></svg>',
  error: '<svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="9"/><path d="M12 8v5M12 16.5v.01"/></svg>',
  info: '<svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="9"/><path d="M12 11v5M12 7.5v.01"/></svg>',
};

function showToast(message, icon = 'success') {
  if (typeof document === 'undefined') return;
  const kind = SS_TOAST_ICONS[icon] ? icon : (icon === 'error' ? 'error' : 'success');
  const hostId = 'ss-toast-host';
  let host = document.getElementById(hostId);
  if (!host) {
    host = document.createElement('div');
    host.id = hostId;
    host.className = 'ss-toast-host';
    host.setAttribute('aria-live', 'polite');
    document.body.appendChild(host);
  }

  const el = document.createElement('div');
  el.className = `ss-toast ss-toast--${kind}`;
  el.setAttribute('role', 'status');

  const iconWrap = document.createElement('i');
  iconWrap.setAttribute('aria-hidden', 'true');
  iconWrap.innerHTML = SS_TOAST_ICONS[kind] || SS_TOAST_ICONS.success;

  const text = document.createElement('span');
  text.textContent = String(message || '');

  const close = document.createElement('button');
  close.type = 'button';
  close.className = 'ss-toast-close';
  close.setAttribute('aria-label', 'Dismiss');
  close.innerHTML = '&times;';

  const dismiss = () => {
    el.classList.remove('is-in');
    window.setTimeout(() => el.remove(), 220);
  };
  close.addEventListener('click', dismiss);

  el.append(iconWrap, text, close);
  host.appendChild(el);
  requestAnimationFrame(() => el.classList.add('is-in'));
  window.setTimeout(dismiss, 3200);
}

const LIBRARY_LAYOUT_LABELS = {
  11: 'Purple Classic',
  12: 'Purple Brand Name',
  13: 'Navy & Orange Swoosh',
  14: 'Pixel Mart Red & Black',
  15: 'Yellow Bar Classic',
};

function layoutLabel(activeTab, id) {
  if (LIBRARY_LAYOUT_LABELS[id]) {
    return LIBRARY_LAYOUT_LABELS[id];
  }
  if (activeTab === 'truck') {
    if (id === 2) return 'Classic';
    if (id === 3) return 'Minimalist';
    return 'Watermark';
  }
  if (activeTab === 'settings' || activeTab === 'ultimate') {
    if (id === 2) return 'Classic';
    if (id === 3) return 'Minimalist';
    if (id === 4) return 'Formal';
    return 'Standard';
  }
  if (id === 1) return 'Premium';
  if (id === 2) return 'Classic';
  return 'Minimalist';
}

function getLayoutOptions(init, catalogKey) {
  const entries = init?.layouts?.[catalogKey];
  if (Array.isArray(entries) && entries.length > 0) {
    return entries;
  }
  const fallbackIds = catalogKey === 'truck' ? [1, 2, 3] : [1, 2, 3];
  return fallbackIds.map((id) => ({
    id,
    label: layoutLabel(catalogKey === 'truck' ? 'truck' : 'spare', id),
    description: '',
    comingSoon: false,
  }));
}

function getLayoutMeta(init, catalogKey, layoutId) {
  const options = getLayoutOptions(init, catalogKey);
  const match = options.find((entry) => Number(entry.id) === Number(layoutId));
  if (match) return match;
  return {
    id: layoutId,
    label: layoutLabel(catalogKey === 'truck' ? 'truck' : 'spare', layoutId),
    description: '',
  };
}

function normalizeHexColor(value, fallback = '#504a90') {
  const raw = String(value || '').trim();
  const hex = raw.replace(/^#/, '');
  if (!/^[0-9a-fA-F]{6}$/.test(hex)) return fallback;
  return `#${hex.toLowerCase()}`;
}

function isPurpleBrandLayout(layout) {
  if (!layout) return false;
  if (Number(layout.id) === 12) return true;
  return String(layout.label || '').trim().toLowerCase() === 'purple brand name';
}

function buildLayoutPreviewUrl(init, previewType, layoutId, mode = '', accentColor = '') {
  if (!init?.urls?.layoutPreview) return '';
  const params = new URLSearchParams();
  const module = new URLSearchParams(window.location.search).get('module');
  if (module) params.set('module', module);
  params.set('type', previewType);
  params.set('layout', String(layoutId));
  if (mode === 'card') params.set('card', '1');
  if (mode === 'modal') params.set('modal', '1');
  if (mode === 'full') params.set('full', '1');
  if (Number(layoutId) === 12 && accentColor) {
    params.set('color', normalizeHexColor(accentColor));
  }
  return `${init.urls.layoutPreview}?${params.toString()}`;
}

function LayoutThumb({ init, previewType, layoutId, label, comingSoon, accentColor = '' }) {
  const previewUrl = !comingSoon
    ? buildLayoutPreviewUrl(init, previewType, layoutId, 'card', accentColor)
    : '';
  const [activeUrl, setActiveUrl] = useState(previewUrl);
  const [pendingUrl, setPendingUrl] = useState('');
  const [hasLoadedOnce, setHasLoadedOnce] = useState(false);

  useEffect(() => {
    if (!previewUrl) {
      setActiveUrl('');
      setPendingUrl('');
      setHasLoadedOnce(false);
      return;
    }
    if (previewUrl === activeUrl || previewUrl === pendingUrl) return;
    if (!activeUrl) {
      setActiveUrl(previewUrl);
      return;
    }
    setPendingUrl(previewUrl);
  }, [previewUrl, activeUrl, pendingUrl]);

  if (!previewUrl && !activeUrl) {
    return (
      <div className="ss-layout-thumb ss-layout-thumb--empty" aria-hidden="true">
        <span className="ss-layout-thumb-empty-label">{comingSoon ? 'Coming soon' : 'Preview'}</span>
      </div>
    );
  }

  const showSkeleton = !hasLoadedOnce;

  return (
    <div className={`ss-layout-thumb ss-layout-thumb--live${hasLoadedOnce ? ' is-loaded' : ''}`} aria-hidden="true">
      {showSkeleton ? (
        <div className="ss-layout-thumb-skeleton" aria-hidden="true">
          <span className="ss-skeleton-line ss-skeleton-line--thumb-top" />
          <span className="ss-skeleton-line ss-skeleton-line--thumb-mid" />
          <span className="ss-skeleton-line ss-skeleton-line--thumb-mid ss-skeleton-line--short" />
          <span className="ss-skeleton-block ss-skeleton-block--thumb-table" />
          <span className="ss-skeleton-block ss-skeleton-block--thumb-total" />
        </div>
      ) : null}
      {activeUrl ? (
        <iframe
          className={`ss-layout-thumb-frame${hasLoadedOnce ? ' is-visible' : ''}`}
          src={activeUrl}
          title={`${label} layout preview`}
          tabIndex={-1}
          onLoad={() => setHasLoadedOnce(true)}
        />
      ) : null}
      {pendingUrl ? (
        <iframe
          className="ss-layout-thumb-frame ss-layout-thumb-frame--pending"
          src={pendingUrl}
          title={`${label} layout preview loading`}
          tabIndex={-1}
          onLoad={() => {
            setActiveUrl(pendingUrl);
            setPendingUrl('');
            setHasLoadedOnce(true);
          }}
        />
      ) : null}
    </div>
  );
}

function TaxToggleRow({ title, subtitle, enabled, onChange }) {
  const isOn = Number(enabled) === 1;

  return (
    <div className="ss-tax-option">
      <div className="ss-tax-option-copy">
        <div className="ss-tax-option-title">{title}</div>
        {subtitle ? <div className="ss-tax-option-desc">{subtitle}</div> : null}
      </div>
      <button
        type="button"
        className={`ss-switch ss-switch--pill${isOn ? ' is-on' : ''}`}
        role="switch"
        aria-checked={isOn}
        aria-label={`${title}: ${isOn ? 'On' : 'Off'}`}
        onClick={() => onChange(isOn ? 0 : 1)}
      >
        <span className="ss-switch-thumb" aria-hidden="true" />
      </button>
    </div>
  );
}

function normalizeCurrencyCodes(value) {
  if (Array.isArray(value)) {
    return [...new Set(value.map((code) => String(code || '').trim().toUpperCase()).filter(Boolean))];
  }
  const raw = String(value || '').trim();
  if (!raw) return [];
  return [...new Set(raw.split(/[,|/]+/).map((code) => code.trim().toUpperCase()).filter(Boolean))];
}

function emptyPaymentAccount() {
  return {
    id: `pa_${Date.now().toString(36)}_${Math.random().toString(36).slice(2, 7)}`,
    label: '',
    label_slug: '',
    label_logo: '',
    currency: '',
    currencies: [],
    account_name: '',
    account_number: '',
    account_numbers: {},
    show_spare: 1,
    show_truck: 1,
  };
}

function syncPaymentAccountCurrencies(row, codes) {
  const nextCodes = normalizeCurrencyCodes(codes);
  const prevMap = row?.account_numbers && typeof row.account_numbers === 'object' && !Array.isArray(row.account_numbers)
    ? { ...row.account_numbers }
    : {};
  const legacyNumber = String(row?.account_number || '').trim();
  if (legacyNumber && nextCodes[0] && !String(prevMap[nextCodes[0]] || '').trim()) {
    prevMap[nextCodes[0]] = legacyNumber;
  }
  const accountNumbers = {};
  nextCodes.forEach((code) => {
    accountNumbers[code] = String(prevMap[code] || '').trim();
  });
  const primaryNumber = nextCodes.length === 1
    ? (accountNumbers[nextCodes[0]] || '')
    : (legacyNumber || Object.values(accountNumbers).find((value) => String(value || '').trim()) || '');
  return {
    currencies: nextCodes,
    currency: nextCodes.join(' / '),
    account_numbers: accountNumbers,
    account_number: primaryNumber,
  };
}

function InstitutionMark({ institution, size = 28 }) {
  if (!institution) return null;
  if (institution.logo_url) {
    return (
      <img
        src={institution.logo_url}
        alt=""
        className="ss-inst-mark-img"
        style={{ width: size, height: size }}
        loading="lazy"
      />
    );
  }
  const initials = (institution.badge || institution.name || '?').slice(0, 3).toUpperCase();
  return (
    <span
      className="ss-inst-mark-badge"
      style={{
        width: size,
        height: size,
        background: institution.color || '#64748b',
      }}
      aria-hidden="true"
    >
      {initials}
    </span>
  );
}

function currencyFlagUrl(flagOrUrl) {
  const value = String(flagOrUrl || '').trim();
  if (!value) return '';
  if (/^https?:\/\//i.test(value) || value.startsWith('/')) return value;
  return `https://flagcdn.com/w40/${value.toLowerCase()}.png`;
}

function CurrencyFlag({ currency, size = 22 }) {
  if (!currency) return null;
  const src = currencyFlagUrl(currency.flag_url || currency.flag);
  if (!src) {
    return <span className="ss-cur-flag-fallback" aria-hidden="true">{(currency.code || '?').slice(0, 2)}</span>;
  }
  return (
    <img
      src={src}
      alt=""
      className="ss-cur-flag"
      style={{ width: size, height: Math.round(size * 0.72) }}
      loading="lazy"
    />
  );
}

function CurrencyFlagPicker({ currencies, value, onChange }) {
  const [open, setOpen] = useState(false);
  const [query, setQuery] = useState('');
  const rootRef = useRef(null);
  const list = Array.isArray(currencies) && currencies.length
    ? currencies
    : [
        { code: 'TZS', name: 'Tanzanian Shilling', flag: 'tz' },
        { code: 'USD', name: 'US Dollar', flag: 'us' },
        { code: 'EUR', name: 'Euro', flag: 'eu' },
        { code: 'GBP', name: 'British Pound', flag: 'gb' },
        { code: 'KES', name: 'Kenyan Shilling', flag: 'ke' },
        { code: 'UGX', name: 'Ugandan Shilling', flag: 'ug' },
        { code: 'RWF', name: 'Rwandan Franc', flag: 'rw' },
        { code: 'ZAR', name: 'South African Rand', flag: 'za' },
      ];
  const selectedCodes = normalizeCurrencyCodes(value);
  const selectedItems = selectedCodes.map((code) => (
    list.find((item) => item.code === code) || { code, name: code, flag: '' }
  ));
  const q = query.trim().toLowerCase();
  const filtered = list.filter((item) => {
    if (!q) return true;
    return (
      String(item.code || '').toLowerCase().includes(q)
      || String(item.name || '').toLowerCase().includes(q)
    );
  });

  useEffect(() => {
    if (!open) return undefined;
    const onDoc = (event) => {
      if (rootRef.current && !rootRef.current.contains(event.target)) setOpen(false);
    };
    const onKey = (event) => {
      if (event.key === 'Escape') setOpen(false);
    };
    document.addEventListener('mousedown', onDoc);
    document.addEventListener('keydown', onKey);
    return () => {
      document.removeEventListener('mousedown', onDoc);
      document.removeEventListener('keydown', onKey);
    };
  }, [open]);

  function emit(nextCodes) {
    onChange(normalizeCurrencyCodes(nextCodes));
  }

  function toggle(code) {
    const next = selectedCodes.includes(code)
      ? selectedCodes.filter((item) => item !== code)
      : [...selectedCodes, code];
    emit(next);
  }

  function removeCode(code, event) {
    event.stopPropagation();
    emit(selectedCodes.filter((item) => item !== code));
  }

  function clearAll() {
    emit([]);
  }

  return (
    <div className={`ss-cur-picker${open ? ' is-open' : ''}`} ref={rootRef}>
      <button
        type="button"
        className="ss-cur-picker-trigger"
        onClick={() => setOpen((prev) => !prev)}
        aria-haspopup="listbox"
        aria-expanded={open}
      >
        {selectedItems.length ? (
          <span className="ss-cur-picker-chips">
            {selectedItems.map((item) => (
              <span key={item.code} className="ss-cur-chip">
                <CurrencyFlag currency={item} size={18} />
                <span>{item.code}</span>
                <span
                  className="ss-cur-chip-remove"
                  role="button"
                  tabIndex={-1}
                  aria-label={`Remove ${item.code}`}
                  onClick={(event) => removeCode(item.code, event)}
                  onKeyDown={(event) => {
                    if (event.key === 'Enter' || event.key === ' ') removeCode(item.code, event);
                  }}
                >
                  <X size={12} aria-hidden="true" />
                </span>
              </span>
            ))}
          </span>
        ) : (
          <span className="ss-cur-picker-placeholder">Select one or more currencies…</span>
        )}
        <ChevronDown size={16} className="ss-cur-picker-caret" aria-hidden="true" />
      </button>
      {open ? (
        <div className="ss-cur-picker-menu" role="listbox" aria-multiselectable="true">
          <div className="ss-cur-picker-search">
            <input
              type="search"
              value={query}
              onChange={(e) => setQuery(e.target.value)}
              placeholder="Search TZS, USD, Kenya…"
              autoFocus
            />
          </div>
          {selectedCodes.length ? (
            <button type="button" className="ss-cur-option ss-cur-option--clear" onClick={clearAll}>
              Clear all
            </button>
          ) : null}
          {filtered.map((item) => {
            const active = selectedCodes.includes(item.code);
            return (
              <button
                key={item.code}
                type="button"
                className={`ss-cur-option${active ? ' is-selected' : ''}`}
                onClick={() => toggle(item.code)}
                aria-selected={active}
              >
                <span className={`ss-cur-check${active ? ' is-on' : ''}`} aria-hidden="true">
                  {active ? <Check size={12} /> : null}
                </span>
                <CurrencyFlag currency={item} size={24} />
                <span className="ss-cur-option-code">{item.code}</span>
                <span className="ss-cur-option-name">{item.name}</span>
              </button>
            );
          })}
          {filtered.length === 0 ? (
            <div className="ss-cur-empty">No matching currencies</div>
          ) : null}
        </div>
      ) : null}
    </div>
  );
}

function PaymentInstitutionPicker({ institutions, valueSlug, onSelect }) {
  const [open, setOpen] = useState(false);
  const [query, setQuery] = useState('');
  const rootRef = useRef(null);
  const list = Array.isArray(institutions) ? institutions : [];
  const selected = list.find((item) => item.slug === valueSlug) || null;
  const mobile = list.filter((item) => item.type === 'mobile');
  const banks = list.filter((item) => item.type !== 'mobile');
  const q = query.trim().toLowerCase();
  const match = (item) => !q || String(item.name || '').toLowerCase().includes(q) || String(item.slug || '').toLowerCase().includes(q);

  useEffect(() => {
    if (!open) return undefined;
    const onDoc = (event) => {
      if (rootRef.current && !rootRef.current.contains(event.target)) setOpen(false);
    };
    const onKey = (event) => {
      if (event.key === 'Escape') setOpen(false);
    };
    document.addEventListener('mousedown', onDoc);
    document.addEventListener('keydown', onKey);
    return () => {
      document.removeEventListener('mousedown', onDoc);
      document.removeEventListener('keydown', onKey);
    };
  }, [open]);

  function choose(item) {
    onSelect(item);
    setOpen(false);
    setQuery('');
  }

  function clear() {
    onSelect(null);
    setOpen(false);
    setQuery('');
  }

  return (
    <div className={`ss-inst-picker${open ? ' is-open' : ''}`} ref={rootRef}>
      <button
        type="button"
        className="ss-inst-picker-trigger"
        onClick={() => setOpen((prev) => !prev)}
        aria-haspopup="listbox"
        aria-expanded={open}
      >
        {selected ? (
          <>
            <InstitutionMark institution={selected} size={26} />
            <span className="ss-inst-picker-name">{selected.name}</span>
            <span className={`ss-inst-type ss-inst-type--${selected.type}`}>
              {selected.type === 'mobile' ? 'Mobile' : 'Bank'}
            </span>
          </>
        ) : (
          <span className="ss-inst-picker-placeholder">Select bank or mobile money…</span>
        )}
        <ChevronDown size={16} className="ss-inst-picker-caret" aria-hidden="true" />
      </button>
      {open ? (
        <div className="ss-inst-picker-menu" role="listbox">
          <div className="ss-inst-picker-search">
            <input
              type="search"
              value={query}
              onChange={(e) => setQuery(e.target.value)}
              placeholder="Search CRDB, M-Pesa, Airtel…"
              autoFocus
            />
          </div>
          {selected ? (
            <button type="button" className="ss-inst-option ss-inst-option--clear" onClick={clear}>
              Clear selection
            </button>
          ) : null}
          {mobile.some(match) ? (
            <div className="ss-inst-group">
              <div className="ss-inst-group-label">Mobile money</div>
              {mobile.filter(match).map((item) => (
                <button
                  key={item.slug}
                  type="button"
                  className={`ss-inst-option${item.slug === valueSlug ? ' is-selected' : ''}`}
                  onClick={() => choose(item)}
                >
                  <InstitutionMark institution={item} size={28} />
                  <span>{item.name}</span>
                </button>
              ))}
            </div>
          ) : null}
          {banks.some(match) ? (
            <div className="ss-inst-group">
              <div className="ss-inst-group-label">Banks</div>
              {banks.filter(match).map((item) => (
                <button
                  key={item.slug}
                  type="button"
                  className={`ss-inst-option${item.slug === valueSlug ? ' is-selected' : ''}`}
                  onClick={() => choose(item)}
                >
                  <InstitutionMark institution={item} size={28} />
                  <span>{item.name}</span>
                </button>
              ))}
            </div>
          ) : null}
          {!mobile.some(match) && !banks.some(match) ? (
            <div className="ss-inst-empty">No matching institutions</div>
          ) : null}
        </div>
      ) : null}
    </div>
  );
}

function paymentAccountLooksFilled(row) {
  if (!row || typeof row !== 'object') return false;
  if (String(row.label || '').trim() || String(row.label_slug || '').trim()) return true;
  if (String(row.account_name || '').trim()) return true;
  if (String(row.account_number || '').trim()) return true;
  if (normalizeCurrencyCodes(row.currencies?.length ? row.currencies : row.currency).length) return true;
  const numbers = row.account_numbers && typeof row.account_numbers === 'object' ? row.account_numbers : {};
  return Object.values(numbers).some((value) => String(value || '').trim() !== '');
}

function paymentAccountNumberValue(row, code = '') {
  const numbers = row?.account_numbers && typeof row.account_numbers === 'object' ? row.account_numbers : {};
  if (code) {
    const byCode = String(numbers[code] || '').trim();
    if (byCode) return byCode;
  }
  return String(row?.account_number || '').trim();
}

function paymentAccountMissingNumberCodes(row) {
  const codes = normalizeCurrencyCodes(row?.currencies?.length ? row.currencies : row?.currency);
  if (codes.length === 0) {
    return paymentAccountNumberValue(row) ? [] : ['_'];
  }
  return codes.filter((code) => !paymentAccountNumberValue(row, code));
}

function findPaymentAccountValidationIssues(accounts) {
  const list = Array.isArray(accounts) ? accounts : [];
  const missingNames = [];
  const missingNumbers = [];
  list.forEach((row, index) => {
    if (!paymentAccountLooksFilled(row)) return;
    const n = index + 1;
    if (String(row.account_name || '').trim() === '') missingNames.push(n);
    if (paymentAccountMissingNumberCodes(row).length) missingNumbers.push(n);
  });
  return { missingNames, missingNumbers };
}

function clonePaymentAccount(row = null) {
  const base = row && typeof row === 'object' ? { ...emptyPaymentAccount(), ...row } : emptyPaymentAccount();
  const synced = syncPaymentAccountCurrencies(base, base.currencies?.length ? base.currencies : base.currency);
  return {
    ...base,
    ...synced,
    account_numbers: { ...(synced.account_numbers || {}) },
    show_spare: Number(base.show_spare ?? 1) === 1 ? 1 : 0,
    show_truck: Number(base.show_truck ?? 1) === 1 ? 1 : 0,
  };
}

function paymentAccountCurrencyLines(row) {
  const codes = normalizeCurrencyCodes(row?.currencies?.length ? row.currencies : row?.currency);
  const numbers = row?.account_numbers && typeof row.account_numbers === 'object' ? row.account_numbers : {};
  if (codes.length === 0) {
    const number = String(row?.account_number || '').trim();
    return number ? [{ code: '', number }] : [];
  }
  return codes.map((code) => ({
    code,
    number: String(numbers[code] || (codes.length === 1 ? row?.account_number : '') || '').trim(),
  }));
}

function PaymentAccountFormFields({
  draft,
  institutions,
  currencies,
  nameError,
  numberErrorCodes = [],
  onChange,
}) {
  const selectedCodes = normalizeCurrencyCodes(draft.currencies?.length ? draft.currencies : draft.currency);
  const multi = selectedCodes.length > 1;
  const numberErrorSet = new Set(numberErrorCodes);
  const singleNumberMissing = !multi && (numberErrorSet.has(selectedCodes[0] || '_') || numberErrorSet.size > 0);

  return (
    <div className="ss-pay-account-form">
      <div className="ss-field ss-field--full">
        <label className="ss-field-label">Label</label>
        <PaymentInstitutionPicker
          institutions={institutions}
          valueSlug={draft.label_slug || ''}
          onSelect={(item) => onChange(item ? {
            label: item.name || '',
            label_slug: item.slug || '',
            label_logo: item.logo_url || '',
          } : {
            label: '',
            label_slug: '',
            label_logo: '',
          })}
        />
      </div>
      <div className="ss-field ss-field--full">
        <label className="ss-field-label">Currency</label>
        <CurrencyFlagPicker
          currencies={currencies}
          value={draft.currencies?.length ? draft.currencies : draft.currency}
          onChange={(codes) => onChange(syncPaymentAccountCurrencies(draft, codes))}
        />
      </div>
      <div className={`ss-field ss-field--full${nameError ? ' ss-field--error' : ''}`}>
        <label className="ss-field-label" htmlFor="pay-account-name-modal">
          Account name <span className="ss-required" aria-hidden="true">*</span>
        </label>
        <input
          id="pay-account-name-modal"
          type="text"
          className="ss-field-input"
          value={draft.account_name || ''}
          onChange={(e) => onChange({ account_name: e.target.value })}
          placeholder="Company account name"
          required
          aria-required="true"
        />
        {nameError ? (
          <p className="ss-field-help ss-field-help--error">Account name is required.</p>
        ) : null}
      </div>
      {!multi ? (
        <div className={`ss-field ss-field--full${singleNumberMissing ? ' ss-field--error' : ''}`}>
          <label className="ss-field-label">
            {selectedCodes[0] ? `${selectedCodes[0]} account number` : 'Account number'}{' '}
            <span className="ss-required" aria-hidden="true">*</span>
          </label>
          <input
            type="text"
            className="ss-field-input"
            value={
              selectedCodes[0] && draft.account_numbers?.[selectedCodes[0]] != null
                ? draft.account_numbers[selectedCodes[0]]
                : (draft.account_number || '')
            }
            onChange={(e) => {
              const value = e.target.value;
              const singleCode = selectedCodes[0] || '';
              if (!singleCode) {
                onChange({ account_number: value, account_numbers: {} });
                return;
              }
              onChange({
                account_number: value,
                account_numbers: { ...(draft.account_numbers || {}), [singleCode]: value },
              });
            }}
            placeholder="Account / wallet number"
            required
            aria-required="true"
          />
          {singleNumberMissing ? (
            <p className="ss-field-help ss-field-help--error">Account number is required.</p>
          ) : null}
        </div>
      ) : (
        <div className={`ss-field ss-field--full${numberErrorSet.size ? ' ss-field--error' : ''}`}>
          <label className="ss-field-label">
            Account numbers <span className="ss-required" aria-hidden="true">*</span>
          </label>
          <div className="ss-pay-currency-numbers">
            {selectedCodes.map((code) => {
              const meta = (currencies || []).find((item) => item.code === code) || { code, flag: '' };
              const codeMissing = numberErrorSet.has(code);
              return (
                <div key={code} className={`ss-pay-currency-number-row${codeMissing ? ' is-invalid' : ''}`}>
                  <span className="ss-pay-currency-number-label">
                    <CurrencyFlag currency={meta} size={20} />
                    <span>{code}</span>
                  </span>
                  <input
                    type="text"
                    className="ss-field-input"
                    value={draft.account_numbers?.[code] || ''}
                    onChange={(e) => {
                      const value = e.target.value;
                      const nextNumbers = { ...(draft.account_numbers || {}), [code]: value };
                      onChange({
                        account_numbers: nextNumbers,
                        account_number: Object.values(nextNumbers).find((item) => String(item || '').trim()) || '',
                      });
                    }}
                    placeholder={`${code} account / wallet number`}
                    required
                    aria-required="true"
                  />
                </div>
              );
            })}
          </div>
          {numberErrorSet.size ? (
            <p className="ss-field-help ss-field-help--error">Account number is required for each selected currency.</p>
          ) : null}
        </div>
      )}
      <div className="ss-pay-account-vis">
        <TaxToggleRow
          title="Show on spare"
          subtitle=""
          enabled={draft.show_spare ?? 1}
          onChange={(value) => onChange({ show_spare: value })}
        />
        <TaxToggleRow
          title="Show on truck"
          subtitle=""
          enabled={draft.show_truck ?? 1}
          onChange={(value) => onChange({ show_truck: value })}
        />
      </div>
    </div>
  );
}

function PaymentAccountsEditor({
  accounts,
  institutions,
  currencies,
  onChange,
  onPersist,
  missingNameIndexes = [],
  missingNumberIndexes = [],
}) {
  const list = Array.isArray(accounts) ? accounts : [];
  const missingNameSet = new Set(missingNameIndexes);
  const missingNumberSet = new Set(missingNumberIndexes);
  const [draft, setDraft] = useState(null);
  const [draftMode, setDraftMode] = useState(null); // 'create' | 'edit'
  const [nameError, setNameError] = useState(false);
  const [numberErrorCodes, setNumberErrorCodes] = useState([]);
  const editingIndex = draftMode === 'edit'
    ? list.findIndex((row) => row.id === draft?.id)
    : -1;

  useEffect(() => {
    if (!draft) return undefined;
    const onKey = (event) => {
      if (event.key === 'Escape') {
        setDraft(null);
        setDraftMode(null);
        setNameError(false);
        setNumberErrorCodes([]);
      }
    };
    document.addEventListener('keydown', onKey);
    const prevOverflow = document.body.style.overflow;
    document.body.style.overflow = 'hidden';
    return () => {
      document.removeEventListener('keydown', onKey);
      document.body.style.overflow = prevOverflow;
    };
  }, [draft]);

  function openCreate() {
    setDraft(clonePaymentAccount());
    setDraftMode('create');
    setNameError(false);
    setNumberErrorCodes([]);
  }

  function openEdit(row) {
    setDraft(clonePaymentAccount(row));
    setDraftMode('edit');
    setNameError(false);
    setNumberErrorCodes([]);
  }

  function closeModal() {
    setDraft(null);
    setDraftMode(null);
    setNameError(false);
    setNumberErrorCodes([]);
  }

  function patchDraft(patch) {
    setDraft((prev) => {
      const next = prev ? { ...prev, ...patch } : prev;
      if (!next) return prev;
      if (Object.prototype.hasOwnProperty.call(patch, 'account_name')) {
        setNameError(String(patch.account_name || '').trim() === '');
      }
      if (
        Object.prototype.hasOwnProperty.call(patch, 'account_number')
        || Object.prototype.hasOwnProperty.call(patch, 'account_numbers')
        || Object.prototype.hasOwnProperty.call(patch, 'currencies')
        || Object.prototype.hasOwnProperty.call(patch, 'currency')
      ) {
        setNumberErrorCodes(paymentAccountMissingNumberCodes(next));
      }
      return next;
    });
  }

  function saveDraft() {
    if (!draft) return;
    const missingName = String(draft.account_name || '').trim() === '';
    const missingCodes = paymentAccountMissingNumberCodes(draft);
    setNameError(missingName);
    setNumberErrorCodes(missingCodes);
    if (missingName) {
      showToast('Account name is required', 'error');
      return;
    }
    if (missingCodes.length) {
      showToast('Account number is required', 'error');
      return;
    }
    const nextRow = clonePaymentAccount(draft);
    const mode = draftMode;
    const currentList = list;
    const nextList = (mode === 'edit' && nextRow.id && currentList.some((row) => row.id === nextRow.id))
      ? currentList.map((row) => (row.id === nextRow.id ? nextRow : row))
      : [...currentList, nextRow];
    // Close popup first, then commit + persist so refresh keeps the account.
    setDraft(null);
    setDraftMode(null);
    setNameError(false);
    setNumberErrorCodes([]);
    onChange(nextList);
    if (typeof onPersist === 'function') {
      void onPersist(nextList, mode === 'edit' ? 'Payment account updated' : 'Payment account added');
    } else {
      showToast(mode === 'edit' ? 'Payment account updated' : 'Payment account added');
    }
  }

  function removeAccount(id) {
    const nextList = list.filter((row) => row.id !== id);
    onChange(nextList);
    if (typeof onPersist === 'function') {
      void onPersist(nextList, 'Payment account removed');
    }
  }

  return (
    <div className="ss-pay-accounts">
      {list.length === 0 ? (
        <p className="ss-pay-accounts-empty">No payment accounts yet. Add one for each bank or mobile money line.</p>
      ) : (
        <div className="ss-pay-account-rows" role="list">
          {list.map((row, index) => {
            const institution = (institutions || []).find((item) => item.slug === row.label_slug)
              || (row.label || row.label_logo
                ? { name: row.label, logo_url: row.label_logo, slug: row.label_slug, type: 'bank' }
                : null);
            const currencyLines = paymentAccountCurrencyLines(row);
            return (
              <div
                key={row.id || `pay-${index}`}
                className={`ss-pay-account-row${(missingNameSet.has(index + 1) || missingNumberSet.has(index + 1)) ? ' is-invalid' : ''}`}
                role="listitem"
              >
                <div className="ss-pay-account-row-mark">
                  {institution ? <InstitutionMark institution={institution} size={28} /> : (
                    <span className="ss-pay-account-row-fallback" aria-hidden="true">{index + 1}</span>
                  )}
                </div>

                <div className="ss-pay-account-row-body">
                  <div className="ss-pay-account-row-identity">
                    <strong className="ss-pay-account-row-name">{row.account_name || `Account ${index + 1}`}</strong>
                    {row.label ? <span className="ss-pay-account-row-bank">{row.label}</span> : null}
                  </div>

                  <div className="ss-pay-account-row-currencies">
                    {currencyLines.length ? currencyLines.map((line) => {
                      const meta = line.code
                        ? ((currencies || []).find((item) => item.code === line.code) || { code: line.code, flag: '' })
                        : null;
                      return (
                        <span key={line.code || 'acct'} className="ss-pay-account-row-currency">
                          {meta ? <CurrencyFlag currency={meta} size={14} /> : null}
                          {line.code ? <span className="ss-pay-account-row-flag">{line.code}</span> : null}
                          <span className="ss-pay-account-row-number">{line.number || '—'}</span>
                        </span>
                      );
                    }) : (
                      <span className="ss-pay-account-row-currency ss-pay-account-row-currency--empty">No account number</span>
                    )}
                  </div>

                  <div className="ss-pay-account-row-side">
                    <div className="ss-pay-account-row-tags">
                      {Number(row.show_spare ?? 1) === 1 ? <span className="ss-pay-tag ss-pay-tag--spare">Spare</span> : null}
                      {Number(row.show_truck ?? 1) === 1 ? <span className="ss-pay-tag ss-pay-tag--truck">Truck</span> : null}
                      {missingNameSet.has(index + 1) ? <span className="ss-pay-tag ss-pay-tag--error">Name</span> : null}
                      {missingNumberSet.has(index + 1) ? <span className="ss-pay-tag ss-pay-tag--error">Number</span> : null}
                    </div>
                    <div className="ss-pay-account-row-actions">
                      <button
                        type="button"
                        className="ss-pay-account-row-btn"
                        onClick={() => openEdit(row)}
                        aria-label={`Edit account ${index + 1}`}
                        title="Edit"
                      >
                        <Pencil size={14} aria-hidden="true" />
                      </button>
                      <button
                        type="button"
                        className="ss-pay-account-row-btn ss-pay-account-row-btn--danger"
                        onClick={() => removeAccount(row.id)}
                        aria-label={`Remove account ${index + 1}`}
                        title="Remove"
                      >
                        <Trash2 size={14} aria-hidden="true" />
                      </button>
                    </div>
                  </div>
                </div>
              </div>
            );
          })}
        </div>
      )}

      <button type="button" className="ss-btn ss-btn--primary ss-btn--round ss-pay-account-add" onClick={openCreate}>
        <Plus size={15} aria-hidden="true" />
        Add payment account
      </button>

      {draft ? (
        <div
          className="ss-pay-modal"
          role="dialog"
          aria-modal="true"
          aria-labelledby="ss-pay-modal-title"
          onMouseDown={(event) => {
            if (event.target === event.currentTarget) closeModal();
          }}
        >
          <div className="ss-pay-modal-panel">
            <button type="button" className="ss-pay-modal-x" onClick={closeModal} aria-label="Close">
              <X size={18} aria-hidden="true" />
            </button>
            <p className="ss-pay-modal-eyebrow">Payment account</p>
            <h3 id="ss-pay-modal-title" className="ss-pay-modal-title">
              {draftMode === 'edit'
                ? `Edit account ${editingIndex >= 0 ? editingIndex + 1 : ''}`.trim()
                : `Account ${list.length + 1}`}
            </h3>
            <PaymentAccountFormFields
              draft={draft}
              institutions={institutions}
              currencies={currencies}
              nameError={nameError}
              numberErrorCodes={numberErrorCodes}
              onChange={patchDraft}
            />
            <div className="ss-pay-modal-actions">
              <button type="button" className="ss-btn ss-btn--ghost" onClick={closeModal}>
                Cancel
              </button>
              <button type="button" className="ss-btn ss-btn--primary ss-btn--round" onClick={saveDraft}>
                {draftMode === 'edit' ? 'Save account' : 'Add account'}
              </button>
            </div>
          </div>
        </div>
      ) : null}
    </div>
  );
}

const FONT_STACK_FALLBACKS = {
  dm_sans: "'DM Sans', system-ui, -apple-system, 'Segoe UI', sans-serif",
  poppins: "'Poppins', system-ui, -apple-system, 'Segoe UI', Roboto, sans-serif",
  arima: "'Arima', Arial, 'Helvetica Neue', Helvetica, sans-serif",
  inter: "'Inter', system-ui, -apple-system, 'Segoe UI', sans-serif",
  outfit: "'Outfit', system-ui, -apple-system, sans-serif",
  roboto: "'Roboto', system-ui, -apple-system, sans-serif",
  open_sans: "'Open Sans', system-ui, -apple-system, sans-serif",
  lato: "'Lato', system-ui, -apple-system, sans-serif",
  montserrat: "'Montserrat', system-ui, -apple-system, sans-serif",
  nunito_sans: "'Nunito Sans', system-ui, -apple-system, sans-serif",
  source_sans_3: "'Source Sans 3', system-ui, -apple-system, sans-serif",
  raleway: "'Raleway', system-ui, -apple-system, sans-serif",
  ubuntu: "'Ubuntu', system-ui, -apple-system, sans-serif",
  merriweather: "'Merriweather', Georgia, 'Times New Roman', serif",
  playfair_display: "'Playfair Display', Georgia, 'Times New Roman', serif",
  system_ui: "system-ui, -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, 'Helvetica Neue', Arial, sans-serif",
};

function resolveFontStack(fontOrKey, init = null) {
  if (fontOrKey && typeof fontOrKey === 'object') {
    if (fontOrKey.stack) return String(fontOrKey.stack);
    return FONT_STACK_FALLBACKS[fontOrKey.key] || 'system-ui, sans-serif';
  }
  const key = String(fontOrKey || '');
  const match = init?.fontCatalog?.find((entry) => entry.key === key);
  if (match?.stack) return String(match.stack);
  return FONT_STACK_FALLBACKS[key] || 'system-ui, sans-serif';
}

function getSelectedFontStack(init, fontKey) {
  return resolveFontStack(fontKey, init);
}

function ensureFontStylesheet(href, marker) {
  if (!href || typeof document === 'undefined') return null;
  const safeMarker = String(marker).replace(/["\\]/g, '');
  const existing = document.querySelector(`link[data-ss-font="${safeMarker}"]`);
  if (existing) return existing;
  const link = document.createElement('link');
  link.rel = 'stylesheet';
  link.href = href;
  link.dataset.ssFont = marker;
  document.head.appendChild(link);
  return link;
}

function useDocumentFontCatalog(init) {
  useEffect(() => {
    if (!init?.fontCatalog?.length) return undefined;

    const loaders = [];
    init.fontCatalog.forEach((font) => {
      if (font.localCss) {
        ensureFontStylesheet(font.localCss, `local-${font.key}`);
      }
      if (font.google) {
        ensureFontStylesheet(font.google, `google-${font.key}`);
      }
      const family = String(font.stack || '').split(',')[0].replace(/['"]/g, '').trim();
      if (family && document.fonts?.load) {
        loaders.push(document.fonts.load(`400 16px "${family}"`).catch(() => null));
        loaders.push(document.fonts.load(`700 16px "${family}"`).catch(() => null));
      }
    });

    // Inject after erp-system-font-final so each option face wins.
    let style = document.getElementById('ss-font-select-override');
    if (!style) {
      style = document.createElement('style');
      style.id = 'ss-font-select-override';
      document.body.appendChild(style);
    }
    const rules = init.fontCatalog.map((font) => {
      const stack = String(font.stack || 'system-ui, sans-serif').replace(/;/g, '');
      const key = String(font.key || '').replace(/[^a-z0-9_-]/gi, '');
      if (!key) return '';
      return [
        `html body .ss-font-select-value[data-font="${key}"]`,
        `html body .ss-font-select-option[data-font="${key}"]`,
        `html body .ss-font-select-option[data-font="${key}"] .ss-font-select-option-label`,
        `html body button.ss-font-select-option[data-font="${key}"]`,
        `html body.dashboard .ss-font-select-value[data-font="${key}"]`,
        `html body.dashboard button.ss-font-select-option[data-font="${key}"]`,
        `html body.dashboard button.ss-font-select-option[data-font="${key}"] .ss-font-select-option-label`,
        `html body.page-exp-desk button.ss-font-select-option[data-font="${key}"]`,
        `html body.page-exp-desk button.ss-font-select-option[data-font="${key}"] .ss-font-select-option-label`,
      ].join(',') + `{font-family:${stack}!important;}`;
    }).filter(Boolean).join('\n');
    style.textContent = rules;

    Promise.all(loaders).then(() => {
      document.dispatchEvent(new CustomEvent('ss-fonts-ready'));
    });

    return undefined;
  }, [init]);
}

function applyImportantFont(node, stack) {
  if (!node || !stack) return;
  node.style.setProperty('font-family', stack, 'important');
}

function FontSelect({ id, name, value, fonts, onChange }) {
  const [open, setOpen] = useState(false);
  const rootRef = useRef(null);
  const valueRef = useRef(null);
  const optionRefs = useRef({});
  const selected = fonts.find((font) => font.key === value) || fonts[0] || null;
  const selectedStack = resolveFontStack(selected || value);

  useLayoutEffect(() => {
    const paint = () => {
      applyImportantFont(valueRef.current, selectedStack);
      fonts.forEach((font) => {
        applyImportantFont(optionRefs.current[font.key], resolveFontStack(font));
      });
    };
    paint();
    document.addEventListener('ss-fonts-ready', paint);
    return () => document.removeEventListener('ss-fonts-ready', paint);
  }, [fonts, open, selectedStack, value]);

  useEffect(() => {
    if (!open) return undefined;
    const onPointerDown = (event) => {
      if (rootRef.current && !rootRef.current.contains(event.target)) {
        setOpen(false);
      }
    };
    const onKeyDown = (event) => {
      if (event.key === 'Escape') setOpen(false);
    };
    document.addEventListener('mousedown', onPointerDown);
    document.addEventListener('keydown', onKeyDown);
    return () => {
      document.removeEventListener('mousedown', onPointerDown);
      document.removeEventListener('keydown', onKeyDown);
    };
  }, [open]);

  return (
    <div className={`ss-font-select${open ? ' is-open' : ''}`} ref={rootRef}>
      <input type="hidden" id={id} name={name} value={value || ''} />
      <button
        type="button"
        className="ss-font-select-trigger ss-field-input"
        aria-haspopup="listbox"
        aria-expanded={open}
        aria-label="Document font"
        onClick={() => setOpen((prev) => !prev)}
      >
        <span
          ref={valueRef}
          className="ss-font-select-value"
          data-font={selected?.key || ''}
          style={{ '--ss-option-font': selectedStack }}
        >
          {selected?.label || 'Select font'}
        </span>
        <ChevronDown size={16} aria-hidden="true" />
      </button>
      {open ? (
        <ul className="ss-font-select-menu" role="listbox" aria-label="Document fonts">
          {fonts.map((font) => {
            const isSelected = font.key === value;
            const stack = resolveFontStack(font);
            return (
              <li key={font.key} role="option" aria-selected={isSelected}>
                <button
                  type="button"
                  ref={(node) => {
                    if (node) {
                      optionRefs.current[font.key] = node;
                      applyImportantFont(node, stack);
                    } else {
                      delete optionRefs.current[font.key];
                    }
                  }}
                  className={`ss-font-select-option${isSelected ? ' is-selected' : ''}`}
                  data-font={font.key}
                  style={{ '--ss-option-font': stack }}
                  onClick={() => {
                    onChange({ target: { name, value: font.key } });
                    setOpen(false);
                  }}
                >
                  <span
                    className="ss-font-select-option-label"
                    ref={(node) => applyImportantFont(node, stack)}
                    style={{ '--ss-option-font': stack }}
                  >
                    {font.label}
                  </span>
                </button>
              </li>
            );
          })}
        </ul>
      ) : null}
    </div>
  );
}

export default function SalesSettingsPage() {
  const [init, setInit] = useState(null);
  const [settings, setSettings] = useState(null);
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState('');
  const [activeTab, setActiveTab] = useState(tabFromLocation);
  const [saving, setSaving] = useState(false);
  const [paymentAccountsSaving, setPaymentAccountsSaving] = useState(false);
  const [paymentAccountNameErrors, setPaymentAccountNameErrors] = useState([]);
  const [paymentAccountNumberErrors, setPaymentAccountNumberErrors] = useState([]);
  const [layoutTeaser, setLayoutTeaser] = useState(null);
  const [layoutPreview, setLayoutPreview] = useState(null);
  const [layout12AccentDraft, setLayout12AccentDraft] = useState(null);
  const layout12ColorTimerRef = useRef(null);
  const [targetMonth, setTargetMonth] = useState('');
  const [targetScope, setTargetScope] = useState('ongoing');
  const [targetMode, setTargetMode] = useState('all');
  const [sharedAmount, setSharedAmount] = useState('');
  const [ongoingShared, setOngoingShared] = useState('');
  const [yearlyShared, setYearlyShared] = useState('');
  const [targetPeople, setTargetPeople] = useState([]);
  const [targetsLoading, setTargetsLoading] = useState(false);
  const [targetsSaving, setTargetsSaving] = useState(false);

  useDocumentFontCatalog(init);

  useEffect(() => {
    let cancelled = false;

    fetchSettingsInit()
      .then((data) => {
        if (cancelled) return;
        setInit(data);
        setSettings(data.settings || {});
        setTargetMonth(data.monthlyTargets?.month || '');
        setSharedAmount(data.monthlyTargets?.shared_amount || '');
        setOngoingShared(data.monthlyTargets?.ongoing_shared || '');
        const seeded = withYearlyDefaults(data.monthlyTargets);
        setYearlyShared(seeded.sharedYearly);
        setTargetMode('all');
        setTargetScope('ongoing');
        setTargetPeople(seeded.people);
        setLoading(false);
      })
      .catch((err) => {
        if (cancelled) return;
        setError(err.message || 'Failed to load settings.');
        showToast('Failed to load settings. Please check your connection or login status.', 'error');
        setLoading(false);
      });

    return () => {
      cancelled = true;
    };
  }, []);

  function handleInputChange(event) {
    const { name, value } = event.target;
    setSettings((prev) => ({ ...prev, [name]: value }));
  }

  async function handleLayoutChange(type, layoutId) {
    const layoutConfig = getLayoutTabConfig(type);
    const field = layoutConfig.layoutField;
    setSettings((prev) => ({ ...prev, [field]: layoutId }));

    try {
      await saveSettingsFields(init.urls.save, { [field]: layoutId });
      showToast(`${layoutConfig.saveLabel} layout updated`);
    } catch (err) {
      showToast(err.message || 'Connection error', 'error');
    }
  }

  async function persistToggleFields(patch, successMessage) {
    if (!init?.urls?.save) return;
    setSettings((prev) => ({ ...prev, ...patch }));
    try {
      await saveSettingsFields(init.urls.save, patch);
      if (successMessage) showToast(successMessage);
    } catch (err) {
      showToast(err.message || 'Could not save setting', 'error');
    }
  }

  function handleTaxModeToggle(mode, enabled) {
    const on = Number(enabled) === 1 ? 1 : 0;
    const patch = mode === 'inclusive'
      ? { enable_tax_inclusive: on, enable_tax_exclusive: on ? 0 : 1 }
      : { enable_tax_exclusive: on, enable_tax_inclusive: on ? 0 : 1 };
    void persistToggleFields(patch, on ? `Tax ${mode} enabled` : `Tax ${mode} disabled`);
  }

  function handleImageColumnToggle(kind, enabled) {
    const on = Number(enabled) === 1 ? 1 : 0;
    if (kind === 'spare') {
      void persistToggleFields({
        show_spare_document_image_column: on,
        show_document_image_column: on,
      }, on ? 'Spare image column on' : 'Spare image column off');
      return;
    }
    void persistToggleFields({
      show_truck_document_image_column: on,
    }, on ? 'Truck image column on' : 'Truck image column off');
  }

  function handleDocumentQrToggle(kind, enabled) {
    const on = Number(enabled) === 1 ? 1 : 0;
    if (kind === 'invoice') {
      void persistToggleFields({
        show_invoice_qr: on,
      }, on ? 'Invoice QR on' : 'Invoice QR off');
      return;
    }
    void persistToggleFields({
      show_quotation_qr: on,
    }, on ? 'Quotation QR on' : 'Quotation QR off');
  }

  function handleDocumentQrModeChange(mode) {
    const next = mode === 'product_ad' ? 'product_ad' : 'link';
    setSettings((prev) => ({
      ...prev,
      document_qr_mode: next,
      ...(next === 'product_ad' && !String(prev.document_qr_caption || '').trim()
        ? { document_qr_caption: 'Scan to browse products' }
        : {}),
    }));
    void persistToggleFields({
      document_qr_mode: next,
      ...(next === 'product_ad' && !String(settings?.document_qr_caption || '').trim()
        ? { document_qr_caption: 'Scan to browse products' }
        : {}),
    }, next === 'product_ad' ? 'Product advertisement QR selected' : 'Custom link QR selected');
  }

  function handleLayoutSelect(type, option) {
    if (option.comingSoon) {
      setLayoutTeaser({ id: option.id, label: option.label });
      setLayoutPreview(null);
      return;
    }

    setLayoutTeaser(null);
    const tabConfig = getLayoutTabConfig(type);
    const accent = Number(option.id) === 12
      ? normalizeHexColor(settings?.library_layout_12_color)
      : '';
    setLayoutPreview({
      id: option.id,
      label: option.label,
      description: option.description || '',
      tab: type,
      previewType: tabConfig.previewType,
      documentLabel: tabConfig.documentLabel,
      previewUrl: buildLayoutPreviewUrl(init, tabConfig.previewType, option.id, 'modal', accent),
    });
  }

  function handleLayout12ColorChange(nextColor) {
    const color = normalizeHexColor(nextColor);
    setLayout12AccentDraft(color);

    if (layout12ColorTimerRef.current) {
      clearTimeout(layout12ColorTimerRef.current);
    }

    layout12ColorTimerRef.current = setTimeout(async () => {
      setSettings((prev) => ({ ...prev, library_layout_12_color: color }));
      setLayout12AccentDraft(null);
      setLayoutPreview((prev) => {
        if (!prev || !isPurpleBrandLayout(prev)) return prev;
        return {
          ...prev,
          previewUrl: buildLayoutPreviewUrl(init, prev.previewType, 12, 'modal', color),
        };
      });
      if (!init?.urls?.save) return;
      try {
        await saveSettingsFields(init.urls.save, { library_layout_12_color: color });
      } catch (err) {
        showToast(err.message || 'Could not save accent color', 'error');
      }
    }, 350);
  }

  useEffect(() => () => {
    if (layout12ColorTimerRef.current) {
      clearTimeout(layout12ColorTimerRef.current);
    }
  }, []);

  function closeLayoutPreview() {
    setLayoutPreview(null);
  }

  function useLayoutFromPreview() {
    if (!layoutPreview) return;
    handleLayoutChange(layoutPreview.tab, layoutPreview.id);
    setLayoutPreview(null);
  }

  useEffect(() => {
    if (!layoutPreview) return undefined;

    function onKeyDown(event) {
      if (event.key === 'Escape') {
        setLayoutPreview(null);
      }
    }

    const previousOverflow = document.body.style.overflow;
    document.body.style.overflow = 'hidden';
    window.addEventListener('keydown', onKeyDown);

    return () => {
      document.body.style.overflow = previousOverflow;
      window.removeEventListener('keydown', onKeyDown);
    };
  }, [layoutPreview]);

  async function changeTargetMonth(month) {
    setTargetMonth(month);
    setTargetsLoading(true);
    try {
      const data = await fetchMonthlyTargets(month);
      setTargetMonth(data.month || month);
      setSharedAmount(data.shared_amount || '');
      setOngoingShared(data.ongoing_shared || '');
      const seeded = withYearlyDefaults(data);
      setYearlyShared(seeded.sharedYearly);
      setTargetPeople(seeded.people);
    } catch (err) {
      showToast(err.message || 'Could not load targets', 'error');
    } finally {
      setTargetsLoading(false);
    }
  }

  function scopePersonAmount(person) {
    if (targetScope === 'ongoing') return person.ongoing_amount || '';
    if (targetScope === 'year') return person.yearly_amount || '';
    return person.amount || '';
  }

  function changeTargetAmount(userId, amount) {
    const field = targetScope === 'ongoing' ? 'ongoing_amount' : 'amount';
    setTargetPeople((prev) => prev.map((person) => (
      person.id === userId
        ? { ...person, [field]: amount, yearly_amount: yearlyFromMonthly(amount) }
        : person
    )));
  }

  function changePersonYearly(userId, amount) {
    setTargetPeople((prev) => prev.map((person) => (
      person.id === userId ? { ...person, yearly_amount: amount } : person
    )));
  }

  async function saveTargets() {
    if (!targetMonth) return;
    const activeShared = targetScope === 'ongoing' ? ongoingShared : (targetScope === 'year' ? yearlyShared : sharedAmount);
    const activePeople = targetPeople.map((person) => ({
      id: person.id,
      amount: scopePersonAmount(person),
      yearly_amount: person.yearly_amount || '',
    }));
    setTargetsSaving(true);
    try {
      const data = await saveMonthlyTargets(targetMonth, activePeople, targetMode, activeShared, targetScope, yearlyShared);
      setTargetMonth(data.month || targetMonth);
      setSharedAmount(data.shared_amount || '');
      setOngoingShared(data.ongoing_shared || '');
      setTargetPeople((current) => withYearlyDefaults(data).people.map((person) => {
        const previous = current.find((item) => item.id === person.id);
        return { ...person, yearly_amount: previous?.yearly_amount || '' };
      }));
      showToast('Sales target saved');
    } catch (err) {
      showToast(err.message || 'Could not save targets', 'error');
    } finally {
      setTargetsSaving(false);
    }
  }

  function validatePaymentAccountsOrToast(accounts) {
    const issues = findPaymentAccountValidationIssues(accounts);
    setPaymentAccountNameErrors(issues.missingNames);
    setPaymentAccountNumberErrors(issues.missingNumbers);
    if (issues.missingNames.length === 0 && issues.missingNumbers.length === 0) return true;
    if (issues.missingNames.length) {
      const label = issues.missingNames.length === 1
        ? `Account ${issues.missingNames[0]}`
        : `Accounts ${issues.missingNames.join(', ')}`;
      showToast(`${label}: account name is required`, 'error');
      return false;
    }
    const label = issues.missingNumbers.length === 1
      ? `Account ${issues.missingNumbers[0]}`
      : `Accounts ${issues.missingNumbers.join(', ')}`;
    showToast(`${label}: account number is required`, 'error');
    return false;
  }

  function paymentAccountsSaveUrl() {
    if (init?.urls?.save) return init.urls.save;
    const base = typeof window !== 'undefined' && window.__SALES_SETTINGS_API_BASE__
      ? String(window.__SALES_SETTINGS_API_BASE__).replace(/\/$/, '')
      : '';
    if (!base) return '';
    const params = new URLSearchParams(window.location.search);
    const qs = params.toString();
    return `${base}/save.php${qs ? `?${qs}` : ''}`;
  }

  async function persistPaymentAccountsList(accounts, successMessage = 'Payment accounts saved') {
    const saveUrl = paymentAccountsSaveUrl();
    if (!saveUrl) return false;
    const list = Array.isArray(accounts) ? accounts : [];
    if (!validatePaymentAccountsOrToast(list)) return false;
    setPaymentAccountsSaving(true);
    setSettings((prev) => ({ ...prev, payment_accounts: list }));
    try {
      const result = await saveSettingsFields(saveUrl, {
        payment_accounts: JSON.stringify(list),
      });
      if (Array.isArray(result?.payment_accounts)) {
        setSettings((prev) => ({ ...prev, payment_accounts: result.payment_accounts }));
      } else {
        setSettings((prev) => ({ ...prev, payment_accounts: list }));
      }
      setPaymentAccountNameErrors([]);
      setPaymentAccountNumberErrors([]);
      if (successMessage) showToast(successMessage);
      return true;
    } catch (err) {
      showToast(err.message || 'Could not save payment accounts', 'error');
      return false;
    } finally {
      setPaymentAccountsSaving(false);
    }
  }

  async function saveAll(event) {
    event?.preventDefault?.();
    if (!init?.urls?.save || !settings) return;
    if (!validatePaymentAccountsOrToast(settings.payment_accounts)) return;

    setSaving(true);
    const formData = new FormData();
    Object.entries(settings).forEach(([key, value]) => {
      if (value === null || value === undefined) return;
      if (key === 'payment_accounts') {
        formData.append(key, JSON.stringify(Array.isArray(value) ? value : []));
        return;
      }
      if (typeof value === 'object') {
        formData.append(key, JSON.stringify(value));
        return;
      }
      formData.append(key, String(value));
    });

    try {
      await saveSettings(init.urls.save, formData);
      setPaymentAccountNameErrors([]);
      setPaymentAccountNumberErrors([]);
      showToast('Settings saved successfully');
    } catch (err) {
      showToast(err.message || 'Server error', 'error');
    } finally {
      setSaving(false);
    }
  }

  if (loading) {
    return <DocumentLayoutPageSkeleton />;
  }

  if (error || !settings || !init) {
    return (
      <div className="exp-create-shell">
        <div className="exp-create-alert exp-create-alert--error" role="alert">
          {error || 'Could not load sales settings.'}
        </div>
      </div>
    );
  }

  const settingsTabs = getSettingsTabs(init);
  const layoutConfig = isLayoutSettingsTab(activeTab) ? getLayoutTabConfig(activeTab) : null;
  const layoutOptions = layoutConfig ? getLayoutOptions(init, layoutConfig.catalogKey) : [];
  const selectedLayoutId = layoutConfig
    ? Number(layoutConfig.fixedLayoutId ?? settings[layoutConfig.layoutField]) || Number(layoutOptions[0]?.id) || 1
    : 1;
  const selectedLayout = layoutConfig
    ? getLayoutMeta(init, layoutConfig.catalogKey, selectedLayoutId)
    : null;
  const fieldPrefix = layoutConfig?.fieldPrefix || activeTab;
  const pageSubtitle = pageSubtitleForTab(activeTab, init);
  const layout12AccentSaved = normalizeHexColor(settings.library_layout_12_color);
  const layout12Accent = layout12AccentDraft ?? layout12AccentSaved;
  const showLayout12Color = layoutConfig && Number(selectedLayoutId) === 12;

  return (
    <div className="exp-create-shell ss-settings-shell">
      <div className="ss-hero-card">
        <header className="ss-page-header">
          <h1 className="ss-page-title">
            <Settings2 size={20} className="ss-page-title-icon ss-icon-tone ss-icon-tone--settings" aria-hidden="true" />
            <span>Sales Settings</span>
          </h1>
          <p className="ss-page-subtitle">{pageSubtitle}</p>
        </header>

        <nav className="ss-settings-nav" aria-label="Settings sections">
          <ul>
            {settingsTabs.map((tab) => (
              <li key={tab.key}>
                <button
                  type="button"
                  className={activeTab === tab.key ? 'is-active' : ''}
                  onClick={() => {
                    setActiveTab(tab.key);
                    setLayoutTeaser(null);
                    setLayoutPreview(null);
                    syncTabInUrl(tab.key);
                  }}
                >
                  <TabIcon tabKey={tab.key} />
                  <span>{tab.label}</span>
                </button>
              </li>
            ))}
          </ul>
        </nav>
      </div>

      <form className="ss-settings-form" onSubmit={saveAll}>
        <div className="exp-create-main">
          {activeTab === 'financials' && (
            <section className="exp-create-section ss-form-section ss-doc-layout-page" id="settings-financials">
              <div className="ss-doc-block ss-doc-block--financials">
                <SectionTitle icon={BadgeCheck} tone="register">Registration</SectionTitle>
                <div className="ss-form-grid">
                  <div className="ss-field">
                    <label className="ss-field-label" htmlFor="company_tin">TIN</label>
                    <input
                      id="company_tin"
                      name="company_tin"
                      className="ss-field-input"
                      value={settings.company_tin || ''}
                      onChange={handleInputChange}
                      placeholder="e.g. 156-585-246"
                      autoComplete="off"
                    />
                  </div>
                  <div className="ss-field">
                    <label className="ss-field-label" htmlFor="company_vat">VRN / VAT registration</label>
                    <input
                      id="company_vat"
                      name="company_vat"
                      className="ss-field-input"
                      value={settings.company_vat || ''}
                      onChange={handleInputChange}
                      placeholder="e.g. 40-048025-L"
                      autoComplete="off"
                    />
                  </div>
                  <div className="ss-field">
                    <label className="ss-field-label" htmlFor="default_currency">Primary currency</label>
                    <input
                      id="default_currency"
                      name="default_currency"
                      className="ss-field-input"
                      value={settings.default_currency || ''}
                      onChange={handleInputChange}
                      placeholder="TZS"
                      autoComplete="off"
                    />
                  </div>
                  <div className="ss-field">
                    <label className="ss-field-label" htmlFor="sales_document_font">Document font</label>
                    <FontSelect
                      id="sales_document_font"
                      name="sales_document_font"
                      value={settings.sales_document_font || 'arima'}
                      fonts={init.fontCatalog || []}
                      onChange={handleInputChange}
                    />
                    <p className="ss-field-help">Used when printing or exporting PDF.</p>
                  </div>
                </div>
              </div>

              <div className="ss-doc-block">
                <div className="ss-doc-block-head">
                  <SectionTitle icon={Calculator} tone="tax">Tax calculation</SectionTitle>
                  <p className="ss-doc-block-sub">Choose how VAT is calculated on quotations and invoices.</p>
                </div>
                <div className="ss-tax-options">
                  <TaxToggleRow
                    title="Tax inclusive"
                    subtitle="Calculate tax backwards from the total price."
                    enabled={settings.enable_tax_inclusive}
                    onChange={(value) => handleTaxModeToggle('inclusive', value)}
                  />
                  <TaxToggleRow
                    title="Tax exclusive"
                    subtitle="Add tax on top of the product subtotal."
                    enabled={settings.enable_tax_exclusive}
                    onChange={(value) => handleTaxModeToggle('exclusive', value)}
                  />
                </div>
              </div>

              <div className="ss-doc-block">
                <div className="ss-doc-block-head">
                  <SectionTitle icon={Image} tone="layout">Document columns</SectionTitle>
                  <p className="ss-doc-block-sub">Control the product image column separately for spare and truck documents. Changes save immediately.</p>
                </div>
                <div className="ss-tax-options">
                  <TaxToggleRow
                    title="Spare image column"
                    subtitle="Show product photos on spare invoices, quotations, and delivery notes."
                    enabled={settings.show_spare_document_image_column ?? settings.show_document_image_column ?? 1}
                    onChange={(value) => handleImageColumnToggle('spare', value)}
                  />
                  <TaxToggleRow
                    title="Truck image column"
                    subtitle="Show product photos on truck invoices, quotations, and delivery notes."
                    enabled={settings.show_truck_document_image_column ?? settings.show_document_image_column ?? 1}
                    onChange={(value) => handleImageColumnToggle('truck', value)}
                  />
                </div>
              </div>

              <div className="ss-doc-block">
                <div className="ss-doc-block-head">
                  <SectionTitle icon={WalletCards} tone="finance">Payment accounts</SectionTitle>
                  <p className="ss-doc-block-sub">
                    Add one or more bank / mobile money accounts. Use the spare and truck toggles when an account should appear on only one document type.
                  </p>
                </div>
                <PaymentAccountsEditor
                  accounts={settings.payment_accounts || []}
                  institutions={init.paymentInstitutions || []}
                  currencies={init.currencyOptions || []}
                  missingNameIndexes={paymentAccountNameErrors}
                  missingNumberIndexes={paymentAccountNumberErrors}
                  onChange={(next) => {
                    setSettings((prev) => ({ ...prev, payment_accounts: next }));
                    const issues = findPaymentAccountValidationIssues(next);
                    setPaymentAccountNameErrors(issues.missingNames);
                    setPaymentAccountNumberErrors(issues.missingNumbers);
                  }}
                  onPersist={persistPaymentAccountsList}
                />
              </div>

              <div className="ss-doc-block">
                <div className="ss-doc-block-head">
                  <SectionTitle icon={MessageSquareText} tone="text">Customer-facing text</SectionTitle>
                  <p className="ss-doc-block-sub">Fallback payment notes and footer copy shown on quotations and invoices.</p>
                </div>
                <div className="ss-form-stack">
                  <div className="ss-field ss-field--full">
                    <label className="ss-field-label" htmlFor="bank_details">Fallback payment notes</label>
                    <textarea
                      id="bank_details"
                      name="bank_details"
                      className="ss-field-input ss-field-textarea"
                      rows={3}
                      value={settings.bank_details || ''}
                      onChange={handleInputChange}
                      placeholder="Used only when no payment accounts are set above"
                    />
                    <p className="ss-field-help">
                      Optional free-text fallback. Prefer Payment accounts above when you have multiple accounts or spare/truck differences.
                    </p>
                  </div>
                  <div className="ss-field ss-field--full">
                    <label className="ss-field-label" htmlFor="document_footer_message">Document footer</label>
                    <textarea
                      id="document_footer_message"
                      name="document_footer_message"
                      className="ss-field-input ss-field-textarea"
                      rows={2}
                      value={settings.document_footer_message ?? ''}
                      onChange={handleInputChange}
                      placeholder="e.g. Visit our website at roadmasterspares.com"
                    />
                    <p className="ss-field-help">
                      Printed at the bottom of quotations, invoices, and delivery notes. A website/domain here becomes a clickable weblink.
                    </p>
                  </div>
                </div>
              </div>
            </section>
          )}

          {activeTab === 'qrcode' && (
            <section className="exp-create-section ss-form-section ss-doc-layout-page" id="settings-qrcode">
              <div className="ss-doc-block">
                <div className="ss-doc-block-head">
                  <SectionTitle icon={QrCode} tone="qr">QR-code</SectionTitle>
                  <p className="ss-doc-block-sub">
                    Print a QR code at the bottom of invoices and quotations. Changes to the toggles save immediately.
                  </p>
                </div>
                <div className="ss-tax-options">
                  <TaxToggleRow
                    title="Invoices"
                    subtitle="Show the QR code on printed and PDF invoices."
                    enabled={settings.show_invoice_qr ?? 0}
                    onChange={(value) => handleDocumentQrToggle('invoice', value)}
                  />
                  <TaxToggleRow
                    title="Quotations"
                    subtitle="Show the QR code on printed and PDF quotations."
                    enabled={settings.show_quotation_qr ?? 0}
                    onChange={(value) => handleDocumentQrToggle('quotation', value)}
                  />
                </div>
              </div>

              <div className="ss-doc-block">
                <div className="ss-doc-block-head">
                  <SectionTitle icon={FileText} tone="text">QR content</SectionTitle>
                  <p className="ss-doc-block-sub">
                    Choose what the QR opens when scanned.
                  </p>
                </div>
                <div className="ss-tax-options ss-qr-mode-options">
                  <label className={`ss-qr-mode${(settings.document_qr_mode || 'link') !== 'product_ad' ? ' is-selected' : ''}`}>
                    <input
                      type="radio"
                      name="document_qr_mode"
                      checked={(settings.document_qr_mode || 'link') !== 'product_ad'}
                      onChange={() => handleDocumentQrModeChange('link')}
                    />
                    <span>
                      <strong>Custom / website link</strong>
                      <em>Opens your company website or a custom URL.</em>
                    </span>
                  </label>
                  <label className={`ss-qr-mode${(settings.document_qr_mode || 'link') === 'product_ad' ? ' is-selected' : ''}`}>
                    <input
                      type="radio"
                      name="document_qr_mode"
                      checked={(settings.document_qr_mode || 'link') === 'product_ad'}
                      onChange={() => handleDocumentQrModeChange('product_ad')}
                    />
                    <span>
                      <strong>Product advertisement</strong>
                      <em>Opens a page like the delivery-note ads: browse related products and request a price.</em>
                    </span>
                  </label>
                </div>

                {(settings.document_qr_mode || 'link') === 'product_ad' ? (
                  <div className="ss-form-stack" style={{ marginTop: '1rem' }}>
                    <p className="ss-field-help">
                      Each invoice or quotation gets its own secure link. Customers can view related products and send a price request (optionally continue on WhatsApp).
                    </p>
                    <div className="ss-field ss-field--full">
                      <label className="ss-field-label" htmlFor="document_qr_caption">Caption under QR</label>
                      <input
                        id="document_qr_caption"
                        name="document_qr_caption"
                        className="ss-field-input"
                        value={settings.document_qr_caption || ''}
                        onChange={handleInputChange}
                        placeholder="Scan to browse products"
                        autoComplete="off"
                        maxLength={120}
                      />
                    </div>
                  </div>
                ) : (
                  <div className="ss-form-stack" style={{ marginTop: '1rem' }}>
                    <div className="ss-field ss-field--full">
                      <label className="ss-field-label" htmlFor="document_qr_url">QR link</label>
                      <input
                        id="document_qr_url"
                        name="document_qr_url"
                        className="ss-field-input"
                        value={settings.document_qr_url || ''}
                        onChange={handleInputChange}
                        placeholder={settings.company_website || 'e.g. https://example.com'}
                        autoComplete="off"
                        spellCheck={false}
                      />
                      <p className="ss-field-help">
                        {settings.document_qr_url
                          ? 'Custom link will be encoded into the QR code.'
                          : (settings.company_website
                            ? `Using company website: ${settings.company_website}`
                            : 'Set a custom link or add a company website under Tax & Finance / company settings.')}
                      </p>
                    </div>
                    <div className="ss-field ss-field--full">
                      <label className="ss-field-label" htmlFor="document_qr_caption">Caption under QR</label>
                      <input
                        id="document_qr_caption"
                        name="document_qr_caption"
                        className="ss-field-input"
                        value={settings.document_qr_caption || ''}
                        onChange={handleInputChange}
                        placeholder="Scan for more info"
                        autoComplete="off"
                        maxLength={120}
                      />
                    </div>
                  </div>
                )}
              </div>

              <div className="ss-doc-block">
                <div className="ss-doc-block-head">
                  <SectionTitle icon={QrCode} tone="qr">Preview</SectionTitle>
                  <p className="ss-doc-block-sub">How the QR will look when at least one document toggle is on.</p>
                </div>
                {(() => {
                  const isProductAd = (settings.document_qr_mode || 'link') === 'product_ad';
                  const productAdPreviewUrl = String(init?.urls?.productAdPreview || '').trim();
                  const linkPreviewUrl = normalizeQrPreviewUrl(
                    settings.document_qr_url || settings.company_website || ''
                  );
                  const previewTargetLabel = isProductAd
                    ? 'Product advertisement page (unique per invoice / quotation)'
                    : linkPreviewUrl;
                  const openPreviewUrl = isProductAd ? productAdPreviewUrl : linkPreviewUrl;
                  const previewSrc = isProductAd
                    ? qrPreviewImageUrl(productAdPreviewUrl || 'https://ultitech.io/products')
                    : qrPreviewImageUrl(linkPreviewUrl);
                  const anyEnabled = Number(settings.show_invoice_qr) === 1 || Number(settings.show_quotation_qr) === 1;
                  if (!isProductAd && !previewSrc) {
                    return (
                      <p className="ss-field-help">
                        Add a QR link or company website to preview the code.
                      </p>
                    );
                  }
                  return (
                    <div className="ss-qr-preview">
                      <img src={previewSrc} alt="QR code preview" width={96} height={96} />
                      <div className="ss-qr-preview-meta">
                        <strong>
                          {settings.document_qr_caption
                            || (isProductAd ? 'Scan to browse products' : 'Scan for more info')}
                        </strong>
                        <span>{previewTargetLabel}</span>
                        <em>
                          {anyEnabled
                            ? [
                                Number(settings.show_invoice_qr) === 1 ? 'Invoices' : null,
                                Number(settings.show_quotation_qr) === 1 ? 'Quotations' : null,
                              ].filter(Boolean).join(' · ')
                            : 'Currently hidden on both invoices and quotations'}
                        </em>
                        {openPreviewUrl ? (
                          <a
                            className="ss-qr-preview-link"
                            href={openPreviewUrl}
                            target="_blank"
                            rel="noopener noreferrer"
                          >
                            <ExternalLink size={14} aria-hidden="true" />
                            <span>Open preview</span>
                          </a>
                        ) : (
                          <p className="ss-field-help" style={{ margin: 0 }}>
                            {isProductAd
                              ? 'Create an invoice or quotation first to generate a live preview link.'
                              : null}
                          </p>
                        )}
                      </div>
                    </div>
                  );
                })()}
              </div>
            </section>
          )}

          {activeTab === 'targets' && (
            <section className="exp-create-section ss-form-section" id="settings-targets">
              <div className="exp-create-section-header">
                <h2 className="ss-section-heading--with-icon">
                  <Target size={18} className="ss-section-icon ss-icon-tone ss-icon-tone--target" aria-hidden="true" />
                  <span>Sales target</span>
                </h2>
                <p>The revenue a salesperson should reach. One amount applies to everyone unless you set a different amount for a person.</p>
              </div>

              <div className="ss-form-block">
                <div className="ss-target-modes" role="radiogroup" aria-label="Which months this amount covers">
                  <label className={targetScope === 'ongoing' ? 'is-selected' : ''}>
                    <input
                      type="radio"
                      name="sales-target-scope"
                      checked={targetScope === 'ongoing'}
                      onChange={() => setTargetScope('ongoing')}
                    />
                    All months until changed
                  </label>
                  <label className={targetScope === 'month' ? 'is-selected' : ''}>
                    <input
                      type="radio"
                      name="sales-target-scope"
                      checked={targetScope === 'month'}
                      onChange={() => setTargetScope('month')}
                    />
                    Specific month
                  </label>
                </div>

                {targetScope === 'month' ? (
                  <div className="ss-field ss-target-month">
                    <label className="ss-field-label" htmlFor="sales-target-month">Month</label>
                    <input
                      id="sales-target-month"
                      className="ss-field-input"
                      type="month"
                      value={targetMonth}
                      onChange={(event) => changeTargetMonth(event.target.value)}
                    />
                    <p className="ss-field-help">Choose this month or any other month. This amount is used only for that month.</p>
                  </div>
                ) : (
                  <p className="ss-field-help ss-target-scope-note">Used every month until you save a new amount. A specific month still overrides it.</p>
                )}

                <div className="ss-target-modes" role="radiogroup" aria-label="How to set the monthly amount">
                  <label className={targetMode === 'all' ? 'is-selected' : ''}>
                    <input
                      type="radio"
                      name="sales-target-mode"
                      checked={targetMode === 'all'}
                      onChange={() => setTargetMode('all')}
                    />
                    One amount for everyone
                  </label>
                  <label className={targetMode === 'each' ? 'is-selected' : ''}>
                    <input
                      type="radio"
                      name="sales-target-mode"
                      checked={targetMode === 'each'}
                      onChange={() => setTargetMode('each')}
                    />
                    Set each person
                  </label>
                </div>

                {targetMode === 'all' ? (
                  <div className="ss-target-pair">
                    <div className="ss-field ss-target-shared">
                      <label className="ss-field-label" htmlFor="sales-target-shared">Monthly amount</label>
                      <input
                        id="sales-target-shared"
                        className="ss-field-input"
                        inputMode="decimal"
                        value={targetScope === 'ongoing' ? ongoingShared : sharedAmount}
                        onChange={(event) => {
                          const value = event.target.value;
                          if (targetScope === 'ongoing') setOngoingShared(value);
                          else setSharedAmount(value);
                          setYearlyShared(yearlyFromMonthly(value));
                        }}
                        placeholder={settings.default_currency || 'TZS'}
                        autoComplete="off"
                      />
                      <p className="ss-field-help">
                        {targetScope === 'ongoing'
                          ? 'Every salesperson meets this amount each month until you change it.'
                          : 'Every salesperson meets this amount for the selected month.'}
                      </p>
                    </div>
                    <div className="ss-field ss-target-shared">
                      <label className="ss-field-label" htmlFor="sales-target-yearly">Yearly amount</label>
                      <input
                        id="sales-target-yearly"
                        className="ss-field-input"
                        inputMode="decimal"
                        value={yearlyShared}
                        onChange={(event) => setYearlyShared(event.target.value)}
                        autoComplete="off"
                      />
                      <p className="ss-field-help">Filled from the monthly amount times 12. You can change it.</p>
                    </div>
                  </div>
                ) : targetsLoading ? (
                  <p className="ss-field-help">Loading targets…</p>
                ) : targetPeople.length === 0 ? (
                  <p className="ss-field-help">No salespeople are on the active list.</p>
                ) : (
                  <div className="ss-target-list">
                    {targetPeople.map((person) => {
                      const personAmount = scopePersonAmount(person);
                      const fallback = targetScope === 'ongoing' ? ongoingShared : (sharedAmount || ongoingShared);
                      const hint = !personAmount && fallback
                        ? `Uses ${formatTargetMoney(fallback, settings.default_currency)} until you set a different amount.`
                        : (!personAmount && targetScope === 'month' && person.yearly_monthly
                          ? `Yearly target works out to ${formatTargetMoney(person.yearly_monthly, settings.default_currency)} a month until you set this month.`
                          : '');
                      return (
                        <div className="ss-target-row" key={person.id}>
                          <label className="ss-field-label" htmlFor={`sales-target-${person.id}`}>{person.name}</label>
                          <div className="ss-field">
                            <span className="ss-field-label">Monthly</span>
                            <input
                              id={`sales-target-${person.id}`}
                              className="ss-field-input"
                              inputMode="decimal"
                              value={personAmount}
                              onChange={(event) => changeTargetAmount(person.id, event.target.value)}
                              placeholder={fallback || settings.default_currency || 'TZS'}
                              autoComplete="off"
                            />
                            {hint ? <p className="ss-field-help">{hint}</p> : null}
                          </div>
                          <div className="ss-field">
                            <label className="ss-field-label" htmlFor={`sales-target-year-${person.id}`}>Yearly</label>
                            <input
                              id={`sales-target-year-${person.id}`}
                              className="ss-field-input"
                              inputMode="decimal"
                              value={person.yearly_amount || ''}
                              onChange={(event) => changePersonYearly(person.id, event.target.value)}
                              autoComplete="off"
                            />
                          </div>
                        </div>
                      );
                    })}
                  </div>
                )}
              </div>

              <div className="ss-form-actions">
                <button
                  type="button"
                  className="ss-btn ss-btn--primary ss-btn--round"
                  disabled={targetsSaving || targetsLoading}
                  onClick={saveTargets}
                >
                  {targetsSaving && <Loader2 size={18} className="exp-create-spinner" aria-hidden="true" />}
                  {targetsSaving ? 'Saving…' : 'Save targets'}
                </button>
              </div>
            </section>
          )}

          {layoutConfig && (
            <>
              <section className="exp-create-section ss-form-section ss-doc-layout-page" id={`settings-${activeTab}`}>
                <div className="ss-doc-block ss-doc-block--layouts">
                  <div className="ss-doc-block-head">
                    <SectionTitle icon={LayoutTemplate} tone="layout">{layoutConfig.chooseTitle || 'Choose Document Layout'}</SectionTitle>
                    <p className="ss-doc-block-sub">Select one layout to use for all your quotations and invoices.</p>
                  </div>

                  {layoutConfig.hideLayoutPicker ? (
                    <div className="ss-layout-current">
                      <span className="ss-layout-current-badge">Current</span>
                      <div className="ss-layout-current-copy">
                        <strong className="ss-layout-current-name">{selectedLayout.label}</strong>
                        <span className="ss-layout-current-meta">
                          Active layout for {layoutConfig.documentLabel} quotations and invoices
                        </span>
                      </div>
                    </div>
                  ) : (
                    <div className="ss-layout-cards" role="radiogroup" aria-label="Choose document layout">
                      {layoutOptions.map((option) => {
                        const selected = !option.comingSoon && Number(selectedLayoutId) === Number(option.id);
                        const teaserActive = layoutTeaser && Number(layoutTeaser.id) === Number(option.id);
                        return (
                          <button
                            key={option.id}
                            type="button"
                            role="radio"
                            aria-checked={selected || Boolean(teaserActive)}
                            aria-disabled={option.comingSoon || undefined}
                            title={option.description || option.label}
                            className={`ss-layout-card${selected ? ' is-selected' : ''}${option.comingSoon ? ' is-coming-soon' : ''}${teaserActive ? ' is-teaser-active' : ''}`}
                            onClick={() => handleLayoutSelect(activeTab, option)}
                          >
                            <span className={`ss-layout-card-radio${selected ? ' is-on' : ''}`} aria-hidden="true">
                              {selected ? <span className="ss-layout-card-radio-check">✓</span> : null}
                            </span>
                            {selected ? <span className="ss-layout-card-current">Current</span> : null}
                            {option.comingSoon ? <span className="ss-layout-card-current ss-layout-card-current--soon">Soon</span> : null}
                            <LayoutThumb
                              init={init}
                              previewType={layoutConfig.previewType}
                              layoutId={option.id}
                              label={option.label}
                              comingSoon={Boolean(option.comingSoon)}
                              accentColor={Number(option.id) === 12 ? layout12AccentSaved : ''}
                            />
                            <div className="ss-layout-card-body">
                              <span className="ss-layout-card-name">{option.id}. {option.label}</span>
                              {option.description ? (
                                <p className="ss-layout-card-desc">{option.description}</p>
                              ) : null}
                            </div>
                          </button>
                        );
                      })}
                    </div>
                  )}

                  {showLayout12Color ? (
                    <div className="ss-layout-accent">
                      <div className="ss-layout-accent-copy">
                        <strong className="ss-layout-accent-title">Brand accent color</strong>
                        <p className="ss-layout-accent-desc">
                          Applies to the company name, document title, table header pill, TOTAL bar, and footer wave.
                        </p>
                      </div>
                      <div className="ss-layout-accent-controls">
                        <label className="ss-layout-accent-swatch" htmlFor="library_layout_12_color_picker" title="Pick accent color">
                          <input
                            id="library_layout_12_color_picker"
                            type="color"
                            value={layout12Accent}
                            onChange={(event) => handleLayout12ColorChange(event.target.value)}
                            aria-label="Purple Brand Name accent color"
                          />
                        </label>
                        <input
                          id="library_layout_12_color"
                          name="library_layout_12_color"
                          className="ss-field-input ss-layout-accent-hex"
                          value={layout12Accent}
                          onChange={(event) => handleLayout12ColorChange(event.target.value)}
                          placeholder="#504a90"
                          autoComplete="off"
                          spellCheck={false}
                        />
                        <button
                          type="button"
                          className="ss-btn ss-btn--ghost ss-layout-accent-reset"
                          onClick={() => handleLayout12ColorChange('#504a90')}
                        >
                          Reset
                        </button>
                      </div>
                    </div>
                  ) : null}
                </div>
              </section>

              <section className="exp-create-section ss-form-section ss-doc-layout-page" id={`settings-${activeTab}-footer`}>
                <div className="ss-doc-block ss-doc-block--footer">
                  <div className="ss-doc-block-head">
                    <SectionTitle icon={FileText} tone="footer">{layoutConfig.footerTitle || 'Document Footer Content'}</SectionTitle>
                    <p className="ss-doc-block-sub">
                      {layoutConfig.footerDescription || 'This content will be printed at the bottom of your quotations and invoices.'}
                    </p>
                  </div>

                  <div className="ss-footer-grid">
                    <div className="ss-field">
                      <label className="ss-field-label" htmlFor={`${fieldPrefix}_payment_details`}>Payment Details</label>
                      <textarea
                        id={`${fieldPrefix}_payment_details`}
                        name={`${fieldPrefix}_payment_details`}
                        className="ss-field-input ss-field-textarea"
                        rows={4}
                        value={settings[`${fieldPrefix}_payment_details`] ?? ''}
                        onChange={handleInputChange}
                        placeholder="Synced from Company Settings → Finance when empty"
                      />
                      <p className="ss-field-help">
                        Optional extra notes for this layout only. Bank accounts with spare/truck visibility are managed under Settings → Payment accounts.
                      </p>
                    </div>

                    <div className="ss-field">
                      <label className="ss-field-label" htmlFor={`${fieldPrefix}_terms`}>Terms &amp; Conditions</label>
                      <textarea
                        id={`${fieldPrefix}_terms`}
                        name={`${fieldPrefix}_terms`}
                        className="ss-field-input ss-field-textarea"
                        rows={4}
                        value={settings[`${fieldPrefix}_terms`] ?? ''}
                        onChange={handleInputChange}
                        placeholder="e.g. Payment terms, order conditions..."
                      />
                    </div>

                    <div className="ss-field">
                      <label className="ss-field-label" htmlFor={`${fieldPrefix}_validity`}>Validity Period</label>
                      <textarea
                        id={`${fieldPrefix}_validity`}
                        name={`${fieldPrefix}_validity`}
                        className="ss-field-input ss-field-textarea"
                        rows={4}
                        value={settings[`${fieldPrefix}_validity`] ?? ''}
                        onChange={handleInputChange}
                        placeholder="e.g. Quotation valid for 30 days..."
                      />
                    </div>

                    <div className="ss-field">
                      <label className="ss-field-label" htmlFor={`${fieldPrefix}_return_policy`}>Return Policy</label>
                      <textarea
                        id={`${fieldPrefix}_return_policy`}
                        name={`${fieldPrefix}_return_policy`}
                        className="ss-field-input ss-field-textarea"
                        rows={4}
                        value={settings[`${fieldPrefix}_return_policy`] ?? ''}
                        onChange={handleInputChange}
                        placeholder="e.g. Returns and warranty policy..."
                      />
                    </div>

                    <div className="ss-field ss-field--full">
                      <label className="ss-field-label" htmlFor="document_footer_message_layout">Document footer</label>
                      <textarea
                        id="document_footer_message_layout"
                        name="document_footer_message"
                        className="ss-field-input ss-field-textarea"
                        rows={3}
                        value={settings.document_footer_message ?? ''}
                        onChange={handleInputChange}
                        placeholder="e.g. Visit our website at roadmasterspares.com"
                      />
                      <p className="ss-field-help">
                        Printed at the bottom of invoices, quotations, and delivery notes. Enter a website/domain to show a clickable weblink.
                      </p>
                    </div>

                  </div>

                  {layoutConfig.showTruckRemarks ? (
                    <div className="ss-field ss-field--full" style={{ marginTop: '1rem' }}>
                      <label className="ss-field-label" htmlFor="truck_remarks">Truck remarks</label>
                      <textarea
                        id="truck_remarks"
                        name="truck_remarks"
                        className="ss-field-input ss-field-textarea"
                        rows={4}
                        value={settings.truck_remarks ?? ''}
                        onChange={handleInputChange}
                        placeholder="Appears on the second page of truck documents..."
                      />
                    </div>
                  ) : null}
                </div>

                <div className="ss-form-actions ss-form-actions--end">
                  <button type="submit" className="ss-btn ss-btn--primary ss-btn--round" disabled={saving}>
                    {saving && <Loader2 size={18} className="exp-create-spinner" aria-hidden="true" />}
                    {saving ? 'Saving…' : 'Save Changes'}
                  </button>
                </div>
              </section>
            </>
          )}

          {activeTab !== 'targets' && !layoutConfig && (
          <div className="ss-form-actions">
            <button
              type="button"
              className="ss-btn ss-btn--ghost"
              onClick={() => { window.location.href = init.urls.dashboard; }}
            >
              Cancel
            </button>
            <button type="submit" className="ss-btn ss-btn--primary ss-btn--round" disabled={saving}>
              {saving && <Loader2 size={18} className="exp-create-spinner" aria-hidden="true" />}
              {saving ? 'Saving…' : 'Save changes'}
            </button>
          </div>
          )}
        </div>
      </form>

      {layoutPreview ? (
        <div
          className="ss-layout-modal"
          role="dialog"
          aria-modal="true"
          aria-labelledby="ss-layout-modal-title"
          onClick={closeLayoutPreview}
        >
          <div
            className="ss-layout-modal-panel"
            onClick={(event) => event.stopPropagation()}
          >
            <button
              type="button"
              className="ss-layout-modal-x"
              onClick={closeLayoutPreview}
              aria-label="Close layout preview"
            >
              <span aria-hidden="true">×</span>
            </button>

            <div className="ss-layout-modal-grid">
              <div className="ss-layout-modal-media">
                <div className="ss-layout-modal-media-frame">
                  {layoutPreview.previewUrl ? (
                    <iframe
                      key={layoutPreview.previewUrl}
                      className="ss-layout-modal-frame"
                      src={layoutPreview.previewUrl}
                      title={`${layoutPreview.label} layout preview`}
                    />
                  ) : (
                    <div className="ss-layout-modal-empty">Preview unavailable</div>
                  )}
                </div>
              </div>

              <div className="ss-layout-modal-info">
                <p className="ss-layout-modal-eyebrow">Document layout</p>
                <h3 id="ss-layout-modal-title" className="ss-layout-modal-title">
                  {layoutPreview.label}
                </h3>
                <div className="ss-layout-modal-pill">
                  {Number(selectedLayoutId) === Number(layoutPreview.id) ? 'Active layout' : 'Preview'}
                </div>

                {layoutPreview.description ? (
                  <p className="ss-layout-modal-desc">{layoutPreview.description}</p>
                ) : null}

                {isPurpleBrandLayout(layoutPreview) ? (
                  <div className="ss-layout-accent ss-layout-accent--modal">
                    <div className="ss-layout-accent-copy">
                      <strong className="ss-layout-accent-title">Brand accent color</strong>
                      <p className="ss-layout-accent-desc">
                        Pick a color for the title, pills, TOTAL bar, and footer wave.
                      </p>
                    </div>
                    <div className="ss-layout-accent-controls">
                      <label className="ss-layout-accent-swatch" htmlFor="library_layout_12_color_modal_picker" title="Pick accent color">
                        <input
                          id="library_layout_12_color_modal_picker"
                          type="color"
                          value={layout12Accent}
                          onChange={(event) => handleLayout12ColorChange(event.target.value)}
                          aria-label="Purple Brand Name accent color"
                        />
                      </label>
                      <input
                        id="library_layout_12_color_modal"
                        className="ss-field-input ss-layout-accent-hex"
                        value={layout12Accent}
                        onChange={(event) => handleLayout12ColorChange(event.target.value)}
                        placeholder="#504a90"
                        autoComplete="off"
                        spellCheck={false}
                      />
                      <button
                        type="button"
                        className="ss-btn ss-btn--ghost ss-layout-accent-reset"
                        onClick={() => handleLayout12ColorChange('#504a90')}
                      >
                        Reset
                      </button>
                    </div>
                  </div>
                ) : null}

                <div className="ss-layout-modal-meta">
                  <div className="ss-layout-modal-meta-row">
                    <span>Applies to</span>
                    <strong>{layoutPreview.documentLabel} documents</strong>
                  </div>
                  <div className="ss-layout-modal-meta-row">
                    <span>Layout ID</span>
                    <strong>{layoutPreview.id}</strong>
                  </div>
                  {isPurpleBrandLayout(layoutPreview) ? (
                    <div className="ss-layout-modal-meta-row">
                      <span>Accent</span>
                      <strong className="ss-layout-modal-accent-value">
                        <span
                          className="ss-layout-modal-accent-dot"
                          style={{ background: layout12Accent }}
                          aria-hidden="true"
                        />
                        {layout12Accent}
                      </strong>
                    </div>
                  ) : null}
                  <div className="ss-layout-modal-meta-row">
                    <span>Status</span>
                    <strong className={Number(selectedLayoutId) === Number(layoutPreview.id) ? 'is-active' : ''}>
                      {Number(selectedLayoutId) === Number(layoutPreview.id) ? 'In use' : 'Available'}
                    </strong>
                  </div>
                </div>

                <div className="ss-layout-modal-actions">
                  <button
                    type="button"
                    className="ss-layout-modal-btn ss-layout-modal-btn--primary"
                    onClick={useLayoutFromPreview}
                    disabled={Number(selectedLayoutId) === Number(layoutPreview.id)}
                  >
                    {Number(selectedLayoutId) === Number(layoutPreview.id) ? 'Currently active' : 'Use this layout'}
                  </button>
                  <button
                    type="button"
                    className="ss-layout-modal-btn ss-layout-modal-btn--ghost"
                    onClick={closeLayoutPreview}
                  >
                    Close
                  </button>
                </div>
              </div>
            </div>
          </div>
        </div>
      ) : null}
    </div>
  );
}
