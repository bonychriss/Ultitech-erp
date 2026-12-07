import {
  useCallback,
  useEffect,
  useLayoutEffect,
  useMemo,
  useRef,
  useState,
} from 'react';
import { createPortal } from 'react-dom';
import {
  Clock,
  EllipsisVertical,
  Download,
  Eye,
  FileText,
  Loader2,
  Receipt,
  Search,
  SlidersHorizontal,
  Truck,
  Wallet,
  Wrench,
  X,
} from 'lucide-react';
import { fetchSalesOrdersInit } from '../api/salesOrdersDesk';
import OrderDownloadModal from '../components/OrderDownloadModal.jsx';
import {
  handleInvoiceLinkClick,
  resolveInvoiceSourceLabel,
  applyInvoicedStatusToRows,
} from '../utils/invoiceTransform';
import { downloadSalesDocPdfViaPrintUrl } from '../utils/listPdfDownload';

const AVATAR_STYLES = [
  { background: '#e0f2fe', color: '#0369a1' },
  { background: '#ede9fe', color: '#6d28d9' },
  { background: '#d1fae5', color: '#047857' },
  { background: '#fef3c7', color: '#b45309' },
  { background: '#ffe4e6', color: '#be123c' },
  { background: '#cffafe', color: '#0e7490' },
  { background: '#e0e7ff', color: '#4338ca' },
  { background: '#ccfbf1', color: '#0f766e' },
];

const STATUS_OPTIONS = [
  { value: '', label: 'All statuses' },
  { value: 'quotation', label: 'Quotation' },
  { value: 'draft', label: 'Draft' },
  { value: 'confirmed', label: 'Confirmed' },
  { value: 'invoiced', label: 'Invoiced' },
  { value: 'processing', label: 'Processing' },
  { value: 'shipped', label: 'Shipped' },
  { value: 'delivered', label: 'Delivered' },
  { value: 'paid', label: 'Paid' },
  { value: 'completed', label: 'Completed' },
  { value: 'cancelled', label: 'Cancelled' },
];

function orderCanDirectInvoice(status) {
  const st = (status || '').toLowerCase().trim();
  if (['cancelled', 'canceled', 'delivered', 'invoiced', 'paid'].includes(st)) return false;
  return ['draft', 'quotation', 'sent', 'confirmed'].includes(st);
}

function rowHasInvoice(row) {
  const st = (row?.status || '').toLowerCase().trim();
  return st === 'invoiced' || st === 'paid' || Boolean(row?.has_invoice);
}

function buildInvoiceCreateHref(urls, orderId) {
  const base = urls?.invoice_create || '../invoices/create.php';
  const join = base.includes('?') ? '&' : '?';
  return `${base}${join}order_id=${encodeURIComponent(String(orderId))}`;
}

function invoiceTransformOptions(row) {
  const st = (row?.status || '').toLowerCase().trim();
  return {
    sourceLabel: resolveInvoiceSourceLabel(row?.status),
    documentNumber: row?.order_number || '',
    existingInvoice: st === 'invoiced' || st === 'paid',
    orderId: row?.id,
  };
}

function statusClass(status) {
  const st = (status || '').toLowerCase().trim();
  if (st === 'invoiced') return 'qt-status--teal';
  if (['confirmed', 'paid', 'completed', 'delivered'].includes(st)) return 'qt-status--green';
  if (['quotation', 'sent'].includes(st)) return 'qt-status--cyan';
  if (['draft', 'pending', 'processing'].includes(st)) return 'qt-status--amber';
  if (['cancelled', 'canceled'].includes(st)) return 'qt-status--red';
  if (st === 'shipped') return 'qt-status--purple';
  return 'qt-status--gray';
}

function statusLabel(status) {
  const st = (status || '').toLowerCase().trim();
  const labels = {
    draft: 'Draft',
    quotation: 'Quotation',
    confirmed: 'Confirmed',
    invoiced: 'Invoiced',
    processing: 'Processing',
    pending: 'Pending',
    shipped: 'Shipped',
    delivered: 'Delivered',
    paid: 'Paid',
    completed: 'Completed',
    cancelled: 'Cancelled',
  };
  return labels[st] || (status || '-');
}

function initials(name) {
  if (!name || !String(name).trim()) return '?';
  return String(name).split(/\s+/).map((w) => w[0]).join('').toUpperCase().slice(0, 2);
}

function avatarStyle(name) {
  const s = name && String(name).trim() || '';
  if (!s) return { background: '#f3f4f6', color: '#6b7280' };
  let h = 0;
  for (let i = 0; i < s.length; i++) h = (h << 5) - h + s.charCodeAt(i) | 0;
  return AVATAR_STYLES[Math.abs(h) % AVATAR_STYLES.length];
}

function formatCurrency(amount) {
  return new Intl.NumberFormat('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 }).format(amount || 0);
}

function formatDateTime(dateStr) {
  if (!dateStr) return '-';
  const d = new Date(dateStr.includes('T') ? dateStr : dateStr.replace(' ', 'T'));
  if (Number.isNaN(d.getTime())) return '-';
  const pad = (n) => String(n).padStart(2, '0');
  return `${pad(d.getDate())}/${pad(d.getMonth() + 1)}/${d.getFullYear()}`;
}

function parseDateOnly(dateStr) {
  if (!dateStr) return null;
  const raw = String(dateStr).trim();
  const iso = raw.match(/^(\d{4})-(\d{2})-(\d{2})/);
  if (iso) {
    return new Date(Number(iso[1]), Number(iso[2]) - 1, Number(iso[3]));
  }
  const d = new Date(raw.includes('T') ? raw : raw.replace(' ', 'T'));
  if (Number.isNaN(d.getTime())) return null;
  return new Date(d.getFullYear(), d.getMonth(), d.getDate());
}

function toInputDate(date) {
  const y = date.getFullYear();
  const m = String(date.getMonth() + 1).padStart(2, '0');
  const d = String(date.getDate()).padStart(2, '0');
  return `${y}-${m}-${d}`;
}

function formatFilterDateLabel(value) {
  if (!value) return '';
  const normalized = value.includes('T') ? value : `${value}T12:00:00`;
  return new Date(normalized).toLocaleDateString('en-US', {
    month: 'short',
    day: 'numeric',
    year: 'numeric',
  });
}

function thisMonthDateRange(now = new Date()) {
  const from = new Date(now.getFullYear(), now.getMonth(), 1);
  return {
    date_from: toInputDate(from),
    date_to: toInputDate(now),
  };
}

function isThisMonthRange(filters, now = new Date()) {
  const month = thisMonthDateRange(now);
  return (
    String(filters?.date_from || '') === month.date_from
    && String(filters?.date_to || '') === month.date_to
  );
}

function orderInDateRange(order, dateFrom, dateTo) {
  if (!dateFrom && !dateTo) return true;
  const orderDate = parseDateOnly(order?.created_at);
  if (!orderDate) return false;
  if (dateFrom) {
    const from = parseDateOnly(dateFrom);
    if (from && orderDate.getTime() < from.getTime()) return false;
  }
  if (dateTo) {
    const to = parseDateOnly(dateTo);
    if (to && orderDate.getTime() > to.getTime()) return false;
  }
  return true;
}

function fmtBig(n) {
  return new Intl.NumberFormat('en-US', { maximumFractionDigits: 0 }).format(n || 0);
}

function buildUrl(base, id) {
  if (!base) return '#';
  const sep = base.includes('?') ? '&' : '?';
  return `${base}${sep}id=${id}`;
}

function buildDownloadUrl(urls, id) {
  const raw = String(urls?.print || '').trim();
  if (!raw || !id) return '#';
  const [pathPart, queryPart = ''] = raw.split('?');
  let path = pathPart.replace(/\/$/, '');
  // Short desk URLs need /sales/print/order/{id} (rewrite does not accept ?id= alone).
  if (/\/print\/(order|invoice)$/i.test(path)) {
    path = `${path}/${encodeURIComponent(String(id))}`;
  } else if (!new RegExp(`/${id}(?:/|$)`).test(path)) {
    const params = new URLSearchParams(queryPart);
    params.set('id', String(id));
    params.set('download', 'pdf');
    return `${path}?${params.toString()}`;
  }
  const params = new URLSearchParams(queryPart);
  params.set('download', 'pdf');
  return `${path}?${params.toString()}`;
}

const LIST_STATE_KEY = 'so-list-state';

function readListState() {
  const params = new URLSearchParams(window.location.search);
  const fromUrl = {
    search: params.get('q') || '',
    status: params.get('status') || '',
    mine: params.get('mine') === '1',
    date_from: params.get('date_from') || '',
    date_to: params.get('date_to') || '',
    opened: Number(params.get('sel') || 0) || 0,
  };
  if (
    fromUrl.search
    || fromUrl.status
    || fromUrl.mine
    || fromUrl.date_from
    || fromUrl.date_to
    || fromUrl.opened
  ) {
    return fromUrl;
  }
  try {
    const saved = JSON.parse(window.sessionStorage.getItem(LIST_STATE_KEY) || 'null');
    window.sessionStorage.removeItem(LIST_STATE_KEY);
    if (saved && typeof saved === 'object') {
      return {
        search: String(saved.search || ''),
        status: String(saved.status || ''),
        mine: Boolean(saved.mine),
        date_from: String(saved.date_from || ''),
        date_to: String(saved.date_to || ''),
        opened: Number(saved.opened || 0) || 0,
      };
    }
  } catch {
    /* storage can be blocked */
  }
  return fromUrl;
}

function writeListStateToUrl(state) {
  const url = new URL(window.location.href);
  const setOrDel = (key, value) => {
    const v = String(value || '').trim();
    if (v) url.searchParams.set(key, v);
    else url.searchParams.delete(key);
  };
  setOrDel('q', state.search);
  setOrDel('status', state.status);
  setOrDel('mine', state.mine ? '1' : '');
  setOrDel('date_from', state.date_from);
  setOrDel('date_to', state.date_to);
  setOrDel('sel', state.opened ? String(state.opened) : '');
  const next = url.pathname + url.search + url.hash;
  const cur = window.location.pathname + window.location.search + window.location.hash;
  if (next !== cur) window.history.replaceState(window.history.state, '', next);
}

function saveListStateForReturn(state) {
  try {
    window.sessionStorage.setItem(LIST_STATE_KEY, JSON.stringify(state));
  } catch {
    /* storage can be blocked */
  }
}

function TypeBadge({ type }) {
  const t = (type || 'spare').toLowerCase();
  if (t === 'truck') {
    return (
      <span className="qt-type-badge qt-type-badge--truck qt-type-badge--icon" title="Truck" aria-label="Truck">
        <Truck size={16} strokeWidth={2.25} aria-hidden="true" />
      </span>
    );
  }
  return (
    <span className="qt-type-badge qt-type-badge--spare qt-type-badge--icon" title="Spare Part" aria-label="Spare Part">
      <Wrench size={16} strokeWidth={2.25} aria-hidden="true" />
    </span>
  );
}

function StatusPill({ status }) {
  return <span className={`qt-status ${statusClass(status)}`}>{statusLabel(status)}</span>;
}

export default function SalesOrdersListPage() {
  const [init, setInit] = useState(null);
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState('');
  const [restored] = useState(() => readListState());
  const [search, setSearch] = useState(restored.search);
  const [statusFilter, setStatusFilter] = useState(restored.status);
  const [myOrdersOnly, setMyOrdersOnly] = useState(restored.mine);
  const [dateFrom, setDateFrom] = useState(restored.date_from || '');
  const [dateTo, setDateTo] = useState(restored.date_to || '');
  const [openedId, setOpenedId] = useState(restored.opened);
  const [draftStatusFilter, setDraftStatusFilter] = useState('');
  const [draftMyOrdersOnly, setDraftMyOrdersOnly] = useState(false);
  const [draftDateFrom, setDraftDateFrom] = useState('');
  const [draftDateTo, setDraftDateTo] = useState('');
  const [filtersOpen, setFiltersOpen] = useState(false);
  const [searchOpen, setSearchOpen] = useState(false);
  const [selectedIds, setSelectedIds] = useState(() => new Set());
  const selectionAnchorRef = useRef(null);
  const [openMenuId, setOpenMenuId] = useState(null);
  const [filterPanelStyle, setFilterPanelStyle] = useState(null);
  const [pdfState, setPdfState] = useState('idle');
  const [pdfProgress, setPdfProgress] = useState(0);
  const [pdfMessage, setPdfMessage] = useState('Preparing document...');
  const [pdfFileName, setPdfFileName] = useState('');
  const pdfCloseTimer = useRef(null);

  const filterDropdownRef = useRef(null);
  const filterBtnRef = useRef(null);
  const filterPanelRef = useRef(null);
  const searchExpandRef = useRef(null);
  const searchInputRef = useRef(null);
  const mobileSearchInputRef = useRef(null);

  const loadInit = useCallback(async () => {
    setLoading(true);
    setError('');
    try {
      const data = await fetchSalesOrdersInit();
      setInit(data);
    } catch (err) {
      setError(err instanceof Error ? err.message : 'Failed to load sales orders.');
    } finally {
      setLoading(false);
    }
  }, []);

  useEffect(() => { loadInit(); }, [loadInit]);

  useEffect(() => {
    writeListStateToUrl({
      search,
      status: statusFilter,
      mine: myOrdersOnly,
      date_from: dateFrom,
      date_to: dateTo,
      opened: openedId,
    });
  }, [search, statusFilter, myOrdersOnly, dateFrom, dateTo, openedId]);

  useEffect(() => {
    if (!init || !openedId) return undefined;
    const timer = window.setTimeout(() => {
      const row = document.querySelector(`[data-order-id="${openedId}"]`);
      if (row && typeof row.scrollIntoView === 'function') {
        row.scrollIntoView({ block: 'nearest', behavior: 'smooth' });
      }
    }, 80);
    return () => window.clearTimeout(timer);
  }, [init, openedId]);

  useEffect(() => {
    if (openMenuId == null) return undefined;
    const close = (ev) => {
      if (ev.target?.closest?.('[data-qt-actions]')) return;
      setOpenMenuId(null);
    };
    document.addEventListener('click', close);
    return () => document.removeEventListener('click', close);
  }, [openMenuId]);

  useEffect(() => {
    if (!filtersOpen) return undefined;
    function handlePointerDown(event) {
      const target = event.target;
      if (filterDropdownRef.current?.contains(target)) return;
      if (filterPanelRef.current?.contains(target)) return;
      setFiltersOpen(false);
    }
    function handleKeyDown(event) {
      if (event.key === 'Escape') setFiltersOpen(false);
    }
    document.addEventListener('mousedown', handlePointerDown);
    document.addEventListener('keydown', handleKeyDown);
    return () => {
      document.removeEventListener('mousedown', handlePointerDown);
      document.removeEventListener('keydown', handleKeyDown);
    };
  }, [filtersOpen]);

  useLayoutEffect(() => {
    if (!filtersOpen) {
      setFilterPanelStyle(null);
      return undefined;
    }
    function syncFilterPanelPosition() {
      const btn = filterBtnRef.current;
      if (!btn) return;
      const margin = 12;
      const rect = btn.getBoundingClientRect();
      const top = Math.round(rect.bottom + 6);
      const isMobile = window.matchMedia('(max-width: 767.98px)').matches;
      const maxHeight = Math.max(220, window.innerHeight - top - margin);
      if (isMobile) {
        setFilterPanelStyle({
          top: `${top}px`,
          left: `${margin}px`,
          right: `${margin}px`,
          width: 'auto',
          maxHeight: `${maxHeight}px`,
        });
        return;
      }
      const panelWidth = Math.min(384, window.innerWidth - margin * 2);
      let left = rect.right - panelWidth;
      left = Math.max(margin, Math.min(left, window.innerWidth - panelWidth - margin));
      setFilterPanelStyle({
        top: `${top}px`,
        left: `${left}px`,
        width: `${panelWidth}px`,
        maxHeight: `${maxHeight}px`,
      });
    }
    syncFilterPanelPosition();
    window.addEventListener('resize', syncFilterPanelPosition);
    window.addEventListener('scroll', syncFilterPanelPosition, true);
    return () => {
      window.removeEventListener('resize', syncFilterPanelPosition);
      window.removeEventListener('scroll', syncFilterPanelPosition, true);
    };
  }, [filtersOpen]);

  useEffect(() => {
    if (!searchOpen) return undefined;
    function handlePointerDown(event) {
      if (!searchExpandRef.current?.contains(event.target)) {
        if (search.trim() === '') setSearchOpen(false);
      }
    }
    document.addEventListener('mousedown', handlePointerDown);
    return () => document.removeEventListener('mousedown', handlePointerDown);
  }, [searchOpen, search]);

  const orders = useMemo(
    () => applyInvoicedStatusToRows(init?.orders || []),
    [init?.orders],
  );
  const urls = init?.urls || {};
  const currentUserId = init?.current_user_id || 0;
  const isRoadmaster = !!init?.is_roadmaster;
  const supportsOrderTypeSplit = !!init?.supports_order_type_split;
  const defaultCurrency = init?.default_currency || 'TZS';

  const filteredOrders = useMemo(() => orders.filter((o) => {
    const mineOk = !myOrdersOnly || Number(o.created_by) === Number(currentUserId);
    const qSearch = search.toLowerCase();
    const matchesSearch = !qSearch
      || (o.order_number || '').toLowerCase().includes(qSearch)
      || (o.company_name || '').toLowerCase().includes(qSearch)
      || (o.salesperson || '').toLowerCase().includes(qSearch);
    const matchesStatus = !statusFilter || (o.status || '').toLowerCase() === statusFilter;
    const matchesDate = orderInDateRange(o, dateFrom, dateTo);
    return mineOk && matchesSearch && matchesStatus && matchesDate;
  }), [orders, search, statusFilter, myOrdersOnly, dateFrom, dateTo, currentUserId]);

  /** Summary cards always match the rows currently shown in the table (like invoices). */
  const orderStats = useMemo(() => {
    const terminal = new Set(['paid', 'completed', 'delivered', 'cancelled', 'canceled']);
    let totalVal = 0;
    let pipeline = 0;
    let invoiced = 0;
    filteredOrders.forEach((o) => {
      totalVal += parseFloat(o.total_amount) || 0;
      const st = (o.status || '').toLowerCase().trim();
      if (!terminal.has(st)) pipeline += 1;
      if (st === 'invoiced' || rowHasInvoice(o)) invoiced += 1;
    });
    return {
      total: filteredOrders.length,
      totalVal,
      pipeline,
      invoiced,
    };
  }, [filteredOrders]);

  const selectedList = useMemo(
    () => filteredOrders.filter((o) => selectedIds.has(o.id)),
    [filteredOrders, selectedIds],
  );
  const canInvoice = selectedList.length === 1
    && orderCanDirectInvoice(selectedList[0]?.status)
    && !rowHasInvoice(selectedList[0]);
  const hasActiveFilters = !!statusFilter || myOrdersOnly || !!dateFrom || !!dateTo;
  const hasSearchValue = search.trim() !== '';

  const activeFilterChips = useMemo(() => {
    const chips = [];
    if (dateFrom || dateTo) {
      const fromLabel = dateFrom ? formatFilterDateLabel(dateFrom) : 'Any';
      const toLabel = dateTo ? formatFilterDateLabel(dateTo) : 'Any';
      chips.push({
        key: 'date_from',
        label: isThisMonthRange({ date_from: dateFrom, date_to: dateTo })
          ? 'Date: This month'
          : `Date: ${fromLabel} – ${toLabel}`,
      });
    }
    if (statusFilter) {
      const label = STATUS_OPTIONS.find((o) => o.value === statusFilter)?.label || statusFilter;
      chips.push({ key: 'status', label: `Status: ${label}` });
    }
    if (myOrdersOnly) chips.push({ key: 'mine', label: 'My sales orders' });
    return chips;
  }, [statusFilter, myOrdersOnly, dateFrom, dateTo]);

  function toggleSelection(id) {
    selectionAnchorRef.current = id;
    setSelectedIds((prev) => {
      const next = new Set(prev);
      if (next.has(id)) next.delete(id);
      else next.add(id);
      return next;
    });
  }

  function toggleSelectAll() {
    setSelectedIds((prev) => {
      if (filteredOrders.length > 0 && prev.size === filteredOrders.length) {
        return new Set();
      }
      return new Set(filteredOrders.map((o) => o.id));
    });
  }

  function selectRange(id) {
    const ids = filteredOrders.map((o) => o.id);
    const end = ids.indexOf(id);
    const anchor = selectionAnchorRef.current;
    const start = anchor == null ? end : ids.indexOf(anchor);
    if (start < 0 || end < 0) {
      toggleSelection(id);
      return;
    }
    const from = Math.min(start, end);
    const to = Math.max(start, end);
    selectionAnchorRef.current = id;
    setSelectedIds((prev) => {
      const next = new Set(prev);
      for (let i = from; i <= to; i += 1) next.add(ids[i]);
      return next;
    });
  }

  function handleRowClick(event, order) {
    if (event.ctrlKey || event.metaKey) {
      event.preventDefault();
      toggleSelection(order.id);
      return;
    }
    if (event.shiftKey) {
      event.preventDefault();
      selectRange(order.id);
      return;
    }
    goView(order.id);
  }

  function handleNewClick() {
    if (!isRoadmaster) {
      window.location.href = urls.create_new || 'create.php?mode=new';
      return;
    }
    if (typeof window.Swal === 'undefined') {
      window.location.href = urls.create_spare || 'create.php?mode=new&type=spare';
      return;
    }
    window.Swal.fire({
      title: 'Select Quotation Type',
      text: 'What kind of quotation would you like to create?',
      icon: 'question',
      showDenyButton: true,
      showCancelButton: true,
      confirmButtonText: '<i class="fas fa-truck me-2"></i> Truck Quote',
      denyButtonText: '<i class="fas fa-cogs me-2"></i> Spare Part Quote',
      confirmButtonColor: '#714b67',
      denyButtonColor: '#008784',
      cancelButtonColor: '#94a3b8',
    }).then((result) => {
      if (result.isConfirmed) window.location.href = urls.create_truck || 'create.php?mode=new&type=truck';
      else if (result.isDenied) window.location.href = urls.create_spare || 'create.php?mode=new&type=spare';
    });
  }

  function markOpened(id) {
    const nextId = Number(id || 0);
    if (!nextId) return;
    const state = {
      search,
      status: statusFilter,
      mine: myOrdersOnly,
      date_from: dateFrom,
      date_to: dateTo,
      opened: nextId,
    };
    setOpenedId(nextId);
    writeListStateToUrl(state);
    saveListStateForReturn(state);
  }

  function goView(id) {
    markOpened(id);
    window.location.href = buildUrl(urls.view || 'view.php', id);
  }

  function closeDownloadModal(force = false) {
    if (!force && pdfState === 'loading') return;
    if (pdfCloseTimer.current) {
      window.clearTimeout(pdfCloseTimer.current);
      pdfCloseTimer.current = null;
    }
    setPdfState('idle');
    setPdfProgress(0);
    setPdfMessage('Preparing document...');
    setPdfFileName('');
  }

  async function handleDownloadClick(event, order) {
    event.preventDefault();
    event.stopPropagation();
    if (pdfState === 'loading') return;

    const orderId = order?.id;
    const href = buildDownloadUrl(urls, orderId);
    if (!href || href === '#') return;

    setOpenMenuId(null);
    markOpened(orderId);

    const displayNumber = order?.order_number || String(orderId);
    const fileName = `Order_${displayNumber}.pdf`;
    setPdfFileName(fileName);
    setPdfState('loading');
    setPdfProgress(4);
    setPdfMessage('Preparing document...');

    try {
      await downloadSalesDocPdfViaPrintUrl(href, {
        onProgress: (percent, message) => {
          setPdfProgress(percent);
          if (message) setPdfMessage(message);
        },
      });
      setPdfState('success');
      setPdfProgress(100);
      setPdfMessage('Your PDF has been saved to your downloads folder.');
      if (pdfCloseTimer.current) window.clearTimeout(pdfCloseTimer.current);
      pdfCloseTimer.current = window.setTimeout(() => closeDownloadModal(true), 1800);
    } catch (err) {
      const reason = err?.message || 'Download failed.';
      setPdfState('error');
      setPdfMessage(reason);
    }
  }

  function toggleFilters() {
    setFiltersOpen((open) => {
      const next = !open;
      if (next) {
        setDraftStatusFilter(statusFilter);
        setDraftMyOrdersOnly(myOrdersOnly);
        setDraftDateFrom(dateFrom);
        setDraftDateTo(dateTo);
      }
      return next;
    });
  }

  function setDatePreset(preset) {
    const now = new Date();
    if (preset === 'month') {
      const month = thisMonthDateRange(now);
      setDraftDateFrom(month.date_from);
      setDraftDateTo(month.date_to);
      return;
    }
    if (preset === '30d') {
      const from = new Date(now);
      from.setDate(from.getDate() - 30);
      setDraftDateFrom(toInputDate(from));
      setDraftDateTo(toInputDate(now));
      return;
    }
    setDraftDateFrom('');
    setDraftDateTo('');
  }

  function applyFilters() {
    setStatusFilter(draftStatusFilter);
    setMyOrdersOnly(draftMyOrdersOnly);
    setDateFrom(draftDateFrom);
    setDateTo(draftDateTo);
    setFiltersOpen(false);
  }

  function resetFilters() {
    setStatusFilter('');
    setMyOrdersOnly(false);
    setDateFrom('');
    setDateTo('');
    setDraftStatusFilter('');
    setDraftMyOrdersOnly(false);
    setDraftDateFrom('');
    setDraftDateTo('');
    setFiltersOpen(false);
  }

  function clearAdvancedFilter(key) {
    if (key === 'status') setStatusFilter('');
    if (key === 'mine') setMyOrdersOnly(false);
    if (key === 'date_from') {
      setDateFrom('');
      setDateTo('');
      setDraftDateFrom('');
      setDraftDateTo('');
    }
  }

  function clearSearch() {
    setSearch('');
    setSearchOpen(false);
  }

  function toggleMobileSearch() {
    setSearchOpen((open) => !open);
    if (!searchOpen) {
      window.setTimeout(() => mobileSearchInputRef.current?.focus(), 0);
    }
  }

  function renderSearchField(inputRef, id = 'so-desk-search') {
    return (
      <div className="exp-desk-search-field">
        <Search className="exp-desk-search-icon" aria-hidden="true" />
        <input
          ref={inputRef}
          id={id}
          type="search"
          className="exp-desk-search-input"
          placeholder="Search number, customer, salesperson..."
          value={search}
          onChange={(e) => setSearch(e.target.value)}
          autoComplete="off"
          aria-label="Search sales orders"
        />
        {search.trim() !== '' && (
          <button type="button" className="exp-desk-search-clear" onClick={clearSearch} aria-label="Clear search">
            <X className="w-4 h-4" />
          </button>
        )}
      </div>
    );
  }

  function renderFiltersPanel() {
    if (!filtersOpen || !filterPanelStyle) return null;
    const panel = (
      <div
        ref={filterPanelRef}
        className="exp-desk-filters-panel exp-desk-filters-panel--fixed"
        style={filterPanelStyle}
        role="dialog"
        aria-label="Filter options"
      >
        <div className="exp-desk-filters-head">
          <div>
            <h2 className="exp-desk-filters-title">Filters</h2>
            <p className="exp-desk-filters-sub">Narrow the list by date, status, or ownership.</p>
          </div>
          <button type="button" className="exp-desk-filters-close" onClick={() => setFiltersOpen(false)} aria-label="Close filters">
            <X size={16} aria-hidden="true" />
          </button>
        </div>

        <div className="exp-desk-filters-section">
          <div className="exp-desk-filters-section-label">Date range</div>
          <div className="exp-desk-date-presets" role="group" aria-label="Quick date ranges">
            <button
              type="button"
              className={`exp-desk-date-preset${isThisMonthRange({ date_from: draftDateFrom, date_to: draftDateTo }) ? ' is-active' : ''}`}
              onClick={() => setDatePreset('month')}
            >
              This month
            </button>
            <button type="button" className="exp-desk-date-preset" onClick={() => setDatePreset('30d')}>
              Last 30 days
            </button>
            <button type="button" className="exp-desk-date-preset" onClick={() => setDatePreset('clear')}>
              Clear dates
            </button>
          </div>
          <div className="exp-desk-filters-grid exp-desk-filters-grid--dates">
            <div className="exp-desk-field">
              <label htmlFor="soFilterDateFrom">From</label>
              <input
                id="soFilterDateFrom"
                type="date"
                value={draftDateFrom}
                onChange={(e) => setDraftDateFrom(e.target.value)}
              />
            </div>
            <div className="exp-desk-field">
              <label htmlFor="soFilterDateTo">To</label>
              <input
                id="soFilterDateTo"
                type="date"
                value={draftDateTo}
                onChange={(e) => setDraftDateTo(e.target.value)}
              />
            </div>
          </div>
        </div>

        <div className="exp-desk-filters-section">
          <div className="exp-desk-filters-section-label">Details</div>
          <div className="exp-desk-filters-grid">
            <div className="exp-desk-field exp-desk-field--full">
              <label htmlFor="soFilterStatus">Status</label>
              <select
                id="soFilterStatus"
                value={draftStatusFilter}
                onChange={(e) => setDraftStatusFilter(e.target.value)}
              >
                {STATUS_OPTIONS.map((opt) => (
                  <option key={opt.value || 'all'} value={opt.value}>{opt.label}</option>
                ))}
              </select>
            </div>
            <div className="exp-desk-field exp-desk-field--full">
              <label htmlFor="soFilterScope">Scope</label>
              <select
                id="soFilterScope"
                value={draftMyOrdersOnly ? 'mine' : 'all'}
                onChange={(e) => setDraftMyOrdersOnly(e.target.value === 'mine')}
              >
                <option value="all">All sales orders</option>
                <option value="mine">My sales orders</option>
              </select>
            </div>
          </div>
        </div>

        <div className="exp-desk-filters-footer">
          <button type="button" className="exp-desk-btn exp-desk-btn-ghost" onClick={() => {
            setDraftStatusFilter('');
            setDraftMyOrdersOnly(false);
            setDraftDateFrom('');
            setDraftDateTo('');
          }}
          >
            Clear
          </button>
          <button type="button" className="exp-desk-btn exp-desk-btn-primary" onClick={applyFilters}>
            Apply filters
          </button>
        </div>
      </div>
    );
    return createPortal(panel, document.body);
  }

  if (loading && !init) {
    return (
      <div className="exp-desk-page exp-desk-page--analytics-off exp-desk-boot-loading" role="status" aria-live="polite">
        <Loader2 className="exp-desk-boot-spinner" aria-hidden="true" />
        <span>Loading sales orders...</span>
      </div>
    );
  }

  if (error || !init) {
    return (
      <div className="exp-desk-page exp-desk-page--analytics-off">
        <div className="exp-desk-flash exp-desk-flash-error" role="alert">{error || 'Could not load sales orders.'}</div>
      </div>
    );
  }

  const createQuotationBtn = isRoadmaster ? (
    <button type="button" className="exp-desk-btn exp-desk-btn-primary exp-desk-btn-create" onClick={handleNewClick}>
      <span className="exp-desk-btn-label-desktop">Create quotation</span>
      <span className="exp-desk-btn-label-mobile">New</span>
    </button>
  ) : (
    <a href={urls.create_new} className="exp-desk-btn exp-desk-btn-primary exp-desk-btn-create">
      <span className="exp-desk-btn-label-desktop">Create quotation</span>
      <span className="exp-desk-btn-label-mobile">New</span>
    </a>
  );

  const pdfModalOpen = pdfState !== 'idle';

  return (
    <div className="exp-desk-page exp-desk-page--analytics-off">
      <OrderDownloadModal
        open={pdfModalOpen}
        state={pdfState}
        progress={pdfProgress}
        message={pdfMessage}
        fileName={pdfFileName}
        onClose={closeDownloadModal}
      />
      {init.flash && <div className="exp-desk-flash exp-desk-flash-success" role="status">{init.flash}</div>}
      {renderFiltersPanel()}

      <div className="exp-desk-page-header">
        <div className="exp-desk-page-header-search exp-desk-page-header-search--desktop">
          {renderSearchField(searchInputRef, 'so-desk-search-desktop')}
        </div>

        <div className="exp-desk-page-header-actions">
          <div className="exp-desk-toolbar-secondary">
            <div className={`exp-desk-search-expand${searchOpen ? ' is-open' : ''}`} ref={searchExpandRef}>
              <button
                type="button"
                className={`exp-desk-search-toggle${searchOpen ? ' is-active' : ''}${hasSearchValue ? ' has-value' : ''}`}
                onClick={toggleMobileSearch}
                aria-expanded={searchOpen}
                aria-controls="so-desk-search-mobile-panel"
                title="Search sales orders"
              >
                <Search size={18} aria-hidden="true" />
              </button>
              <div id="so-desk-search-mobile-panel" className={`exp-desk-search-panel${searchOpen ? ' is-open' : ''}`}>
                {renderSearchField(mobileSearchInputRef, 'so-desk-search-mobile')}
              </div>
            </div>

            <div className={`exp-desk-filter-dropdown${filtersOpen ? ' is-open' : ''}`} ref={filterDropdownRef}>
              <button
                ref={filterBtnRef}
                type="button"
                className={`exp-desk-filter-btn${filtersOpen ? ' is-active' : ''}`}
                onClick={toggleFilters}
                aria-expanded={filtersOpen}
                aria-haspopup="dialog"
                title="Filters"
              >
                <SlidersHorizontal size={18} aria-hidden="true" />
                {hasActiveFilters && <span className="exp-desk-filter-dot" aria-hidden="true" />}
              </button>
            </div>

            {createQuotationBtn}
          </div>
        </div>
      </div>

      {activeFilterChips.length > 0 && (
        <div className="exp-desk-active-filters" aria-label="Active filters">
          {activeFilterChips.map((chip) => (
            <button
              key={chip.key}
              type="button"
              className="exp-desk-filter-chip"
              onClick={() => clearAdvancedFilter(chip.key)}
              title="Remove filter"
            >
              <span>{chip.label}</span>
              <X size={12} aria-hidden="true" />
            </button>
          ))}
          <button type="button" className="exp-desk-filter-chip exp-desk-filter-chip--clear" onClick={resetFilters}>
            All data
          </button>
        </div>
      )}

      <section className="exp-desk-kpi-grid so-kpi-grid so-kpi-grid--slim" aria-label="Summary">
        <article className="so-kpi so-kpi--orders" title="Orders matching current filters">
          <div className="so-kpi-top">
            <span className="so-kpi-label">Total orders</span>
            <span className="so-kpi-icon"><FileText size={16} aria-hidden="true" /></span>
          </div>
          <strong className="so-kpi-value">{fmtBig(orderStats.total)}</strong>
        </article>
        <article className="so-kpi so-kpi--value" title="Sum of listed order totals">
          <div className="so-kpi-top">
            <span className="so-kpi-label">Total value</span>
            <span className="so-kpi-icon"><Wallet size={16} aria-hidden="true" /></span>
          </div>
          <strong className="so-kpi-value so-kpi-value--money">
            {defaultCurrency} {formatCurrency(orderStats.totalVal)}
          </strong>
        </article>
        <article className="so-kpi so-kpi--pipeline" title="Listed orders not yet completed, paid or cancelled">
          <div className="so-kpi-top">
            <span className="so-kpi-label">Pipeline</span>
            <span className="so-kpi-icon"><Clock size={16} aria-hidden="true" /></span>
          </div>
          <strong className="so-kpi-value">{fmtBig(orderStats.pipeline)}</strong>
        </article>
        <article className="so-kpi so-kpi--listed" title="Listed orders that already have an invoice">
          <div className="so-kpi-top">
            <span className="so-kpi-label">Invoiced</span>
            <span className="so-kpi-icon"><Receipt size={16} aria-hidden="true" /></span>
          </div>
          <strong className="so-kpi-value">{fmtBig(orderStats.invoiced)}</strong>
        </article>
      </section>

      <section className="exp-desk-results so-orders-table" aria-label="Sales orders">
        <div className="exp-desk-results-head">
          <span className="exp-desk-results-count">
            {filteredOrders.length} {filteredOrders.length === 1 ? 'order' : 'orders'}
          </span>
        </div>

        {selectedIds.size > 0 ? (
          <div className="qt-bulk-bar">
            <span>{selectedIds.size} selected</span>
            {canInvoice ? (
              <a
                className="qt-bulk-btn"
                href={buildInvoiceCreateHref(urls, Array.from(selectedIds)[0])}
                onClick={(e) => handleInvoiceLinkClick(
                  e,
                  buildInvoiceCreateHref(urls, Array.from(selectedIds)[0]),
                  { ...invoiceTransformOptions(selectedList[0]), module: init?.module || 'sales' },
                )}
              >
                <Receipt size={14} style={{ marginRight: 6 }} aria-hidden="true" />
                Invoice
              </a>
            ) : null}
          </div>
        ) : null}

        {filteredOrders.length === 0 ? (
          <div className="exp-desk-empty">
            <FileText className="exp-desk-empty-icon" aria-hidden="true" />
            <p className="exp-desk-empty-title">No sales orders found</p>
            <p className="exp-desk-empty-sub">Try adjusting your search or filters.</p>
          </div>
        ) : (
          <div className="exp-desk-table-wrap">
            <table className="exp-desk-table so-desk-table">
              <colgroup>
                <col className="so-col-check" />
                <col className="so-col-number" />
                <col className="so-col-customer" />
                <col className="so-col-salesperson" />
                <col className="so-col-date" />
                <col className="so-col-total" />
                <col className="so-col-status" />
                <col className="so-col-actions" />
              </colgroup>
              <thead>
                <tr>
                  <th className="so-col-check" title="Select all">
                    <input
                      type="checkbox"
                      checked={filteredOrders.length > 0 && selectedIds.size === filteredOrders.length}
                      onChange={toggleSelectAll}
                      aria-label="Select all"
                    />
                  </th>
                  <th className="so-col-number">Order</th>
                  <th className="so-col-customer">Customer</th>
                  <th className="so-col-salesperson">Salesperson</th>
                  <th className="so-col-date">Date</th>
                  <th className="so-col-total">Total</th>
                  <th className="so-col-status">Status</th>
                  <th className="qt-col-actions so-col-actions" aria-label="Actions" />
                </tr>
              </thead>
              <tbody>
                {filteredOrders.map((o) => {
                  const isSelected = selectedIds.has(o.id);
                  return (
                    <tr
                      key={o.id}
                      data-order-id={o.id}
                      aria-current={openedId === Number(o.id) ? 'true' : undefined}
                      className={`exp-desk-row-clickable${isSelected ? ' qt-row-selected' : ''}${openedId === Number(o.id) ? ' is-opened' : ''}`}
                      tabIndex={0}
                      onClick={(event) => handleRowClick(event, o)}
                      onKeyDown={(event) => {
                        if (event.key === 'Enter' || event.key === ' ') {
                          event.preventDefault();
                          goView(o.id);
                        }
                      }}
                    >
                      <td className="so-col-check" onClick={(e) => e.stopPropagation()}>
                        <input
                          type="checkbox"
                          checked={isSelected}
                          onChange={() => toggleSelection(o.id)}
                          aria-label={`Select ${o.order_number || o.id}`}
                        />
                      </td>
                      <td className="so-col-number">
                        <span className="so-number-cell">
                          <a
                            href={buildUrl(urls.view, o.id)}
                            className="exp-desk-ref"
                            onClick={(e) => {
                              e.stopPropagation();
                              markOpened(o.id);
                            }}
                          >
                            {o.order_number || `Order #${o.id}`}
                          </a>
                          {supportsOrderTypeSplit && o.order_type ? (
                            <span className="so-number-type"><TypeBadge type={o.order_type} /></span>
                          ) : null}
                        </span>
                      </td>
                      <td className="so-col-customer">
                        <span
                          className="exp-desk-cell-main so-cell-customer"
                          style={{ textTransform: isRoadmaster ? 'uppercase' : 'none' }}
                          title={o.company_name || ''}
                        >
                          {o.company_name || '-'}
                        </span>
                      </td>
                      <td className="so-col-salesperson">
                        <div className="qt-salesperson-cell">
                          <span className="qt-avatar" style={avatarStyle(o.salesperson)}>
                            {initials(o.salesperson)}
                          </span>
                          <span className="qt-salesperson-name" title={o.salesperson || ''}>
                            {o.salesperson || '-'}
                          </span>
                        </div>
                      </td>
                      <td className="so-col-date">
                        <span className="exp-desk-subdate so-date-value">
                          {formatDateTime(o.created_at)}
                        </span>
                      </td>
                      <td className="exp-desk-amt so-col-total">{formatCurrency(o.total_amount)}</td>
                      <td className="so-col-status"><StatusPill status={o.status} /></td>
                      <td className="qt-col-actions so-col-actions" onClick={(e) => e.stopPropagation()} data-qt-actions="1">
                        <div className="qt-actions-menu">
                          <button
                            type="button"
                            className="qt-actions-btn"
                            aria-label="Actions"
                            aria-expanded={openMenuId === o.id}
                            onClick={(e) => {
                              e.stopPropagation();
                              setOpenMenuId((id) => (id === o.id ? null : o.id));
                            }}
                          >
                            <EllipsisVertical size={18} aria-hidden="true" />
                          </button>
                          {openMenuId === o.id ? (
                            <div className="qt-actions-dropdown">
                              <a href={buildUrl(urls.view, o.id)} onClick={() => markOpened(o.id)}>
                                <Eye size={16} className="qt-action-icon qt-action-icon--view" aria-hidden="true" />
                                View
                              </a>
                              <a
                                href={buildDownloadUrl(urls, o.id)}
                                onClick={(e) => handleDownloadClick(e, o)}
                              >
                                <Download size={16} className="qt-action-icon qt-action-icon--download" aria-hidden="true" />
                                Download
                              </a>
                              {orderCanDirectInvoice(o.status) && !rowHasInvoice(o) ? (
                                <a
                                  href={buildInvoiceCreateHref(urls, o.id)}
                                  onClick={(e) => handleInvoiceLinkClick(
                                    e,
                                    buildInvoiceCreateHref(urls, o.id),
                                    { ...invoiceTransformOptions(o), module: init?.module || 'sales' },
                                  )}
                                >
                                  <Receipt size={16} className="qt-action-icon qt-action-icon--invoice" aria-hidden="true" />
                                  Invoice
                                </a>
                              ) : null}
                            </div>
                          ) : null}
                        </div>
                      </td>
                    </tr>
                  );
                })}
              </tbody>
            </table>
          </div>
        )}
      </section>
    </div>
  );
}
