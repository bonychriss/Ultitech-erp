import React, { useEffect, useMemo, useRef, useState } from 'react';
import {
  HiOutlineCube,
  HiExclamationTriangle,
  HiOutlineArchiveBoxXMark,
  HiOutlineQueueList,
  HiOutlineInbox,
  HiOutlineMagnifyingGlass,
  HiOutlineAdjustmentsHorizontal,
  HiOutlinePlus,
  HiOutlineEye,
  HiOutlinePencilSquare,
  HiOutlineDocumentDuplicate,
  HiOutlineTrash,
  HiOutlineTag,
  HiOutlinePhoto,
  HiOutlineXMark,
  HiOutlineChevronLeft,
  HiOutlineChevronRight,
  HiEllipsisVertical,
} from 'react-icons/hi2';
import ProductsDeskSkeleton from './ProductsDeskSkeleton';
import ProductThumb from './ProductThumb';
import ImageViewer from './ImageViewer';
import CategorySearchCoach, { categorySearchCoachSeen } from './CategorySearchCoach';
import './products-desk.css';

function typeLabel(type) {
  if (type === 'vehicle') return 'Truck';
  if (type === 'spare_part') return 'Spare Part';
  return 'General';
}

function typeClass(type) {
  if (type === 'vehicle') return 'prod-desk-type--truck';
  if (type === 'spare_part') return 'prod-desk-type--spare';
  return 'prod-desk-type--general';
}

function formatMoney(n) {
  return Number(n || 0).toLocaleString('en', {
    minimumFractionDigits: 2,
    maximumFractionDigits: 2,
  });
}

function hasActiveFilters({ category, itemType, supplier, brand, hasItemType }) {
  return Boolean(category || supplier || brand || (hasItemType && itemType));
}

function normalizeSearchQuery(q) {
  return String(q || '').trim().replace(/\s+/g, ' ');
}

function scoreProductMatch(q, name, code, brand = '') {
  const needle = normalizeSearchQuery(q).toLowerCase();
  const n = String(name || '').toLowerCase().trim();
  const c = String(code || '').toLowerCase().trim();
  const b = String(brand || '').toLowerCase().trim();
  if (!needle) return 99;
  if (c === needle) return 0;
  if (n === needle) return 1;
  if (c.startsWith(needle)) return 2;
  if (n.startsWith(needle)) return 3;
  if (n.includes(` ${needle}`)) return 4;
  if (c.includes(needle)) return 5;
  if (n.includes(needle)) return 6;
  if (b.includes(needle)) return 7;
  return 99;
}

function productMatchesQuery(q, product) {
  const tokens = normalizeSearchQuery(q).toLowerCase().split(' ').filter(Boolean);
  if (tokens.length === 0) return false;
  const name = String(product.name || '').toLowerCase();
  const code = String(product.product_code || '').toLowerCase();
  const brand = String(product.brand || '').toLowerCase();
  return tokens.every((t) => name.includes(t) || code.includes(t) || brand.includes(t));
}

export default function ProductsList({ data }) {
  const {
    products = [],
    categories = [],
    suppliers = [],
    brands = [],
    hasItemType = false,
    showCost = false,
    baseUrl = '/staff/stock/',
    searchApiUrl = '',
    filterSearch = '',
    filterCategory = '',
    filterItemType = '',
    filterSupplier = '',
    filterBrand = '',
    filterHealth = '',
    totalDuplicateRows = 0,
    isFilteringDuplicates = false,
    bulkImportSuccess = false,
    imported = 0,
    updated = 0,
    created = false,
    stats = {},
    missingImages = null,
    featureCoach = null,
    urls = {},
    pagination = null,
  } = data;

  const listUrl = urls.list || 'index.php';
  const addUrl = urls.add || 'add.php';
  const viewUrl = (id) => (urls.view ? `${urls.view}${id}` : `view.php?id=${id}`);
  const editUrl = (id) => (urls.edit ? `${urls.edit}${id}` : `edit.php?id=${id}`);
  const listUrlWithQuery = (qs) => {
    if (!qs) return listUrl;
    return listUrl.includes('?') ? `${listUrl}&${qs}` : `${listUrl}?${qs}`;
  };

  const pageInfo = {
    page: Math.max(1, Number(pagination?.page ?? 1) || 1),
    perPage: Math.max(1, Number(pagination?.per_page ?? 48) || 48),
    total: Math.max(0, Number(pagination?.total ?? stats?.listed_count ?? products.length) || 0),
    totalPages: Math.max(1, Number(pagination?.total_pages ?? 1) || 1),
  };

  const missingImagesCount = Number(
    missingImages?.count ?? stats?.missing_images_count ?? 0
  );
  const missingImageSamples = Array.isArray(missingImages?.samples)
    ? missingImages.samples
    : [];

  const [search, setSearch] = useState(filterSearch || '');
  const [category, setCategory] = useState(filterCategory || '');
  const [itemType, setItemType] = useState(filterItemType || '');
  const [supplier, setSupplier] = useState(filterSupplier || '');
  const [brand, setBrand] = useState(filterBrand || '');
  const [selectedIds, setSelectedIds] = useState([]);
  const [dupDismissed, setDupDismissed] = useState(false);
  const [filtersOpen, setFiltersOpen] = useState(false);
  const [categoryOpen, setCategoryOpen] = useState(false);
  const [categoryQuery, setCategoryQuery] = useState('');
  const [suggestions, setSuggestions] = useState([]);
  const [suggestionsOpen, setSuggestionsOpen] = useState(false);
  const [suggestionsLoading, setSuggestionsLoading] = useState(false);
  const [activeSuggestion, setActiveSuggestion] = useState(-1);
  const [booting, setBooting] = useState(true);
  const [pageLoading, setPageLoading] = useState(false);
  const [missingImagesDismissed, setMissingImagesDismissed] = useState(() => {
    try {
      return window.sessionStorage.getItem('ultitech_stock_missing_images_notice_v1') === '1';
    } catch {
      return false;
    }
  });
  const [cardMenuId, setCardMenuId] = useState(null);
  const [viewerImage, setViewerImage] = useState(null);
  const closeViewer = React.useCallback(() => setViewerImage(null), []);

  useEffect(() => {
    if (cardMenuId == null) return undefined;
    const close = (e) => {
      if (!e.target.closest('.prod-desk-mcard-menu-wrap')) setCardMenuId(null);
    };
    document.addEventListener('pointerdown', close);
    return () => document.removeEventListener('pointerdown', close);
  }, [cardMenuId]);
  const [glowIds, setGlowIds] = useState(() =>
    products.filter((p) => p.is_recent).map((p) => p.id)
  );
  const filterWrapRef = useRef(null);
  const searchWrapRef = useRef(null);
  const searchInputRef = useRef(null);
  const categoryWrapRef = useRef(null);
  const categoryInputRef = useRef(null);
  const searchAbortRef = useRef(null);

  const buildPageHref = (pageNum) => {
    const params = new URLSearchParams();
    if (filterSearch) params.set('search', filterSearch);
    if (filterCategory) params.set('category', filterCategory);
    if (filterItemType) params.set('item_type', filterItemType);
    if (filterSupplier) params.set('supplier', filterSupplier);
    if (filterBrand) params.set('brand', filterBrand);
    if (isFilteringDuplicates) params.set('show_duplicates', '1');
    if (pageNum > 1) params.set('page', String(pageNum));
    return listUrlWithQuery(params.toString());
  };

  useEffect(() => {
    if (bulkImportSuccess && window.Swal) {
      window.Swal.fire({
        toast: true,
        position: 'top-end',
        icon: 'success',
        title: `Import successful! ${imported} added, ${updated} updated.`,
        showConfirmButton: false,
        timer: 4000,
        timerProgressBar: true,
      });
    }
    if (created && window.Swal) {
      window.Swal.fire({
        toast: true,
        position: 'top-end',
        icon: 'success',
        title: 'Product created and shown at top.',
        showConfirmButton: false,
        timer: 3500,
        timerProgressBar: true,
      });
    }
  }, [bulkImportSuccess, imported, updated, created]);

  useEffect(() => {
    const timer = window.setTimeout(() => setBooting(false), 280);
    return () => window.clearTimeout(timer);
  }, []);

  useEffect(() => {
    if (glowIds.length === 0) return undefined;
    const clear = () => setGlowIds([]);
    document.addEventListener('click', clear, { once: true });
    return () => document.removeEventListener('click', clear);
  }, [glowIds.length]);

  useEffect(() => {
    if (!filtersOpen) return undefined;
    const onDown = (e) => {
      if (!filterWrapRef.current?.contains(e.target)) setFiltersOpen(false);
    };
    const onKey = (e) => {
      if (e.key === 'Escape') setFiltersOpen(false);
    };
    document.addEventListener('mousedown', onDown);
    document.addEventListener('keydown', onKey);
    return () => {
      document.removeEventListener('mousedown', onDown);
      document.removeEventListener('keydown', onKey);
    };
  }, [filtersOpen]);

  useEffect(() => {
    if (!categoryOpen) return undefined;
    const onDown = (e) => {
      if (!categoryWrapRef.current?.contains(e.target)) {
        setCategoryOpen(false);
        setCategoryQuery('');
      }
    };
    const onKey = (e) => {
      if (e.key === 'Escape') {
        setCategoryOpen(false);
        setCategoryQuery('');
      }
    };
    document.addEventListener('mousedown', onDown);
    document.addEventListener('keydown', onKey);
    return () => {
      document.removeEventListener('mousedown', onDown);
      document.removeEventListener('keydown', onKey);
    };
  }, [categoryOpen]);

  useEffect(() => {
    if (categoryOpen && categoryInputRef.current) {
      categoryInputRef.current.focus();
    }
  }, [categoryOpen]);

  useEffect(() => {
    const onDown = (e) => {
      if (!searchWrapRef.current?.contains(e.target)) {
        setSuggestionsOpen(false);
        setActiveSuggestion(-1);
      }
    };
    document.addEventListener('mousedown', onDown);
    return () => document.removeEventListener('mousedown', onDown);
  }, []);

  useEffect(() => {
    const q = normalizeSearchQuery(search);
    if (q.length < 1) {
      setSuggestions([]);
      setSuggestionsOpen(false);
      setSuggestionsLoading(false);
      setActiveSuggestion(-1);
      if (searchAbortRef.current) {
        searchAbortRef.current.abort();
        searchAbortRef.current = null;
      }
      return undefined;
    }

    const api = searchApiUrl || `${baseUrl}modules/products/api/search.php`;
    const timer = window.setTimeout(async () => {
      if (searchAbortRef.current) searchAbortRef.current.abort();
      const controller = new AbortController();
      searchAbortRef.current = controller;
      setSuggestionsLoading(true);
      try {
        const params = new URLSearchParams();
        params.set('q', q);
        params.set('limit', '12');
        if (category) params.set('category', String(category));
        const res = await fetch(`${api}?${params.toString()}`, {
          credentials: 'same-origin',
          signal: controller.signal,
          headers: { Accept: 'application/json' },
        });
        if (!res.ok) throw new Error('Search failed');
        const json = await res.json();
        const rows = Array.isArray(json?.data) ? json.data : [];
        setSuggestions(rows);
        setSuggestionsOpen(true);
        // Keep -1 so Enter submits an in-category list search instead of opening the first hit.
        setActiveSuggestion(-1);
      } catch (err) {
        if (err?.name === 'AbortError') return;
        const local = products
          .filter((p) => {
            if (category && String(p.category_id ?? '') !== String(category)) return false;
            return productMatchesQuery(q, p);
          })
          .map((p) => ({
            id: p.id,
            name: p.name,
            product_code: p.product_code,
            unit_price: p.unit_price,
            currency: p.currency,
            image_url: p.image_url || '',
            score: scoreProductMatch(q, p.name, p.product_code, p.brand),
          }))
          .sort((a, b) => a.score - b.score || String(a.name).localeCompare(String(b.name)))
          .slice(0, 12);
        setSuggestions(local);
        setSuggestionsOpen(true);
        setActiveSuggestion(-1);
      } finally {
        setSuggestionsLoading(false);
      }
    }, 160);

    return () => {
      window.clearTimeout(timer);
    };
  }, [search, searchApiUrl, baseUrl, products, category]);

  const brandOptions = useMemo(() => {
    if (brands.length > 0) {
      return brands.map((b) => b.name).filter(Boolean);
    }
    const set = new Set();
    products.forEach((p) => {
      const b = (p.brand || '').trim();
      if (b) set.add(b);
    });
    return Array.from(set).sort((a, b) => a.localeCompare(b));
  }, [brands, products]);

  const selectedCategoryName = useMemo(() => {
    if (!category) return '';
    const hit = categories.find((c) => String(c.id) === String(category));
    return hit ? String(hit.name || '') : '';
  }, [categories, category]);

  const searchPlaceholder = selectedCategoryName
    ? `Search in ${selectedCategoryName}…`
    : 'Search products by name or code…';

  const searchAriaLabel = selectedCategoryName
    ? `Search products in ${selectedCategoryName}`
    : 'Search products';

  const filteredCategories = useMemo(() => {
    const q = categoryQuery.trim().toLowerCase();
    if (!q) return categories;
    return categories.filter((c) => String(c.name || '').toLowerCase().includes(q));
  }, [categories, categoryQuery]);

  useEffect(() => {
    if (!filterCategory || booting || pageLoading) return undefined;
    const timer = window.setTimeout(() => {
      searchInputRef.current?.focus();
    }, 320);
    return () => window.clearTimeout(timer);
  }, [filterCategory, booting, pageLoading]);

  const filtersActive = hasActiveFilters({
    category,
    itemType,
    supplier,
    brand,
    hasItemType,
  });

  const toggleSelectAll = () => {
    if (selectedIds.length === products.length) {
      setSelectedIds([]);
    } else {
      setSelectedIds(products.map((p) => p.id));
    }
  };

  const toggleSelect = (id) => {
    setSelectedIds((prev) =>
      prev.includes(id) ? prev.filter((i) => i !== id) : [...prev, id]
    );
  };

  const deleteUrl = (id) =>
    urls.delete ? `${urls.delete}${id}` : `delete.php?id=${id}`;
  const deleteBulkUrl = (ids) =>
    urls.deleteBulk
      ? `${urls.deleteBulk}${ids.join(',')}`
      : `delete_bulk.php?ids=${ids.join(',')}`;

  const handleBulkDelete = () => {
    if (selectedIds.length === 0) return;
    const count = selectedIds.length;
    const msg = `Delete ${count} selected product${count > 1 ? 's' : ''}? This cannot be undone.`;
    if (window.StockAlert) {
      window.StockAlert.confirm(msg, 'Bulk Delete', () => {
        window.location.href = deleteBulkUrl(selectedIds);
      });
    } else if (window.confirm(msg)) {
      window.location.href = deleteBulkUrl(selectedIds);
    }
  };

  const confirmDelete = (id) => {
    const url = deleteUrl(id);
    if (window.StockAlert) {
      window.StockAlert.confirm(
        'Delete this product? This action cannot be undone.',
        'Delete Product',
        () => {
          window.location.href = url;
        }
      );
    } else if (window.confirm('Delete this product?')) {
      window.location.href = url;
    }
  };

  const imageSrc = (product) => {
    if (product.image_url) return product.image_url;
    if (product.main_image) {
      return `${baseUrl}uploads/products/${product.id}/medium/${product.main_image}`;
    }
    return '';
  };

  const openImageViewer = (product) => {
    const src = imageSrc(product);
    if (!src) return;
    const large = /[?&]size=(thumbnail|medium)\b/.test(src)
      ? src.replace(/([?&]size=)(thumbnail|medium)\b/, '$1large')
      : src.replace(/\/(thumbnail|medium)\//, '/large/');
    setViewerImage({ src, large, title: product.name || '', code: product.product_code || '' });
  };

  const openSuggestion = (item) => {
    if (!item?.id) return;
    window.location.href = viewUrl(item.id);
  };

  const onSearchKeyDown = (e) => {
    if (e.key === 'Escape') {
      setSuggestionsOpen(false);
      setActiveSuggestion(-1);
      return;
    }
    if (!suggestionsOpen || suggestions.length === 0) {
      return;
    }
    if (e.key === 'ArrowDown') {
      e.preventDefault();
      setActiveSuggestion((i) => (i < 0 ? 0 : (i + 1) % suggestions.length));
    } else if (e.key === 'ArrowUp') {
      e.preventDefault();
      setActiveSuggestion((i) => (i <= 0 ? suggestions.length - 1 : i - 1));
    } else if (e.key === 'Enter' && activeSuggestion >= 0 && suggestions[activeSuggestion]) {
      // Only open a suggestion when the user highlighted one with arrow keys.
      // Plain Enter submits the form and keeps the current category filter.
      e.preventDefault();
      openSuggestion(suggestions[activeSuggestion]);
    }
  };

  const navigateWithSkeleton = (url) => {
    setPageLoading(true);
    setSuggestionsOpen(false);
    setCategoryOpen(false);
    window.location.href = url;
  };

  const buildFilterParams = (overrides = {}) => {
    const next = {
      search: search.trim(),
      category,
      itemType,
      supplier,
      brand,
      ...overrides,
    };
    const params = new URLSearchParams();
    if (isFilteringDuplicates) params.set('show_duplicates', '1');
    if (next.search) params.set('search', next.search);
    if (next.category) params.set('category', String(next.category));
    if (hasItemType && next.itemType) params.set('item_type', next.itemType);
    if (next.supplier) params.set('supplier', next.supplier);
    if (next.brand) params.set('brand', next.brand);
    return params;
  };

  const submitSearch = (e) => {
    e.preventDefault();
    setSuggestionsOpen(false);
    navigateWithSkeleton(listUrlWithQuery(buildFilterParams().toString()));
  };

  const applyFilters = () => {
    setFiltersOpen(false);
    navigateWithSkeleton(listUrlWithQuery(buildFilterParams().toString()));
  };

  const applyCategoryFilter = (nextCategoryId) => {
    const value = nextCategoryId == null || nextCategoryId === '' ? '' : String(nextCategoryId);
    setCategory(value);
    setCategoryOpen(false);
    setCategoryQuery('');
    navigateWithSkeleton(listUrlWithQuery(buildFilterParams({ category: value }).toString()));
  };

  const clearFilters = () => {
    navigateWithSkeleton(
      isFilteringDuplicates ? listUrlWithQuery('show_duplicates=1') : listUrl
    );
  };

  const tryCoachSample = (sample) => {
    if (!sample?.category_id) return;
    const searchTerm = String(sample.product_code || sample.product_name || '').trim();
    navigateWithSkeleton(
      listUrlWithQuery(
        buildFilterParams({
          category: String(sample.category_id),
          search: searchTerm,
          itemType: '',
          supplier: '',
          brand: '',
        }).toString()
      )
    );
  };

  const showCategoryNewBadge =
    Boolean(featureCoach?.sample) &&
    !filterCategory &&
    !categorySearchCoachSeen(featureCoach?.id || 'category_search_v1');

  const dismissMissingImagesNotice = () => {
    setMissingImagesDismissed(true);
    try {
      window.sessionStorage.setItem('ultitech_stock_missing_images_notice_v1', '1');
    } catch {
      /* ignore */
    }
  };

  const coachEnabled =
    Boolean(featureCoach?.sample) &&
    !filterCategory &&
    !filterSearch &&
    !booting &&
    !pageLoading;

  if (booting || pageLoading) {
    return <ProductsDeskSkeleton rows={8} />;
  }

  return (
    <div className="prod-desk-page">
      <div className="prod-desk-page-header">
        <div className="prod-desk-page-header-search">
          <form className="prod-desk-search-form" onSubmit={submitSearch} ref={searchWrapRef} autoComplete="off">
            <div
              className={`prod-desk-search-field${suggestionsOpen ? ' has-suggestions' : ''}${
                selectedCategoryName ? ' is-scoped' : ''
              }`}
            >
              <HiOutlineMagnifyingGlass className="prod-desk-search-icon" aria-hidden="true" />
              <input
                ref={searchInputRef}
                type="search"
                className="prod-desk-search-input"
                placeholder={searchPlaceholder}
                value={search}
                onChange={(e) => {
                  setSearch(e.target.value);
                  setSuggestionsOpen(true);
                }}
                onFocus={() => {
                  if (search.trim().length >= 1 && suggestions.length > 0) {
                    setSuggestionsOpen(true);
                  }
                }}
                onKeyDown={onSearchKeyDown}
                aria-label={searchAriaLabel}
                aria-autocomplete="list"
                aria-expanded={suggestionsOpen}
                aria-controls="prod-desk-search-suggestions"
              />
              {suggestionsOpen && search.trim().length >= 1 && (
                <div
                  id="prod-desk-search-suggestions"
                  className="prod-desk-suggestions"
                  role="listbox"
                  aria-label={
                    selectedCategoryName
                      ? `Product suggestions in ${selectedCategoryName}`
                      : 'Product suggestions'
                  }
                >
                  {suggestionsLoading && suggestions.length === 0 && (
                    <div className="prod-desk-suggestion-skeleton" aria-hidden="true">
                      {[0, 1, 2, 3].map((i) => (
                        <div key={i} className="prod-desk-suggestion-skeleton-row">
                          <span className="prod-desk-bone prod-desk-bone--thumb" />
                          <span className="prod-desk-skeleton-kpi-text" style={{ flex: 1 }}>
                            <span className="prod-desk-bone prod-desk-bone--name" />
                            <span className="prod-desk-bone prod-desk-bone--code" />
                          </span>
                          <span className="prod-desk-bone prod-desk-bone--cell" style={{ width: '3.5rem' }} />
                        </div>
                      ))}
                    </div>
                  )}
                  {!suggestionsLoading && suggestions.length === 0 && (
                    <div className="prod-desk-suggestion-empty">
                      {selectedCategoryName
                        ? `No products found in ${selectedCategoryName}`
                        : 'No products found'}
                    </div>
                  )}
                  {suggestions.map((item, index) => {
                    const img = item.image_url || '';
                    const isActive = index === activeSuggestion;
                    return (
                      <button
                        key={item.id}
                        type="button"
                        role="option"
                        aria-selected={isActive}
                        className={`prod-desk-suggestion${isActive ? ' is-active' : ''}`}
                        onMouseEnter={() => setActiveSuggestion(index)}
                        onClick={() => openSuggestion(item)}
                      >
                        <ProductThumb
                          src={img}
                          className="prod-desk-suggestion-thumb"
                          size={14}
                        />
                        <span className="prod-desk-suggestion-meta">
                          <span className="prod-desk-suggestion-name">{item.name}</span>
                          <span className="prod-desk-suggestion-code">
                            {item.product_code ? `CODE: ${item.product_code}` : 'No code'}
                          </span>
                        </span>
                        <span className="prod-desk-suggestion-price">
                          {formatMoney(item.unit_price)}{' '}
                          <span>{item.currency || 'USD'}</span>
                        </span>
                      </button>
                    );
                  })}
                  {suggestions.length > 0 && (
                    <button type="submit" className="prod-desk-suggestion-footer">
                      {selectedCategoryName
                        ? `Show all in ${selectedCategoryName} for “${search.trim()}”`
                        : `Show all results for “${search.trim()}”`}
                    </button>
                  )}
                </div>
              )}
            </div>
          </form>

          <div className="prod-desk-category-wrap" ref={categoryWrapRef}>
            <button
              type="button"
              className={`prod-desk-category-btn${category ? ' is-active' : ''}${categoryOpen ? ' is-open' : ''}${
                showCategoryNewBadge ? ' has-new' : ''
              }`}
              onClick={() => {
                setFiltersOpen(false);
                setCategoryOpen((v) => !v);
              }}
              aria-expanded={categoryOpen}
              aria-haspopup="listbox"
              title="Search by category"
            >
              <HiOutlineTag size={16} aria-hidden="true" />
              <span className="prod-desk-category-btn-label">
                {selectedCategoryName || 'All categories'}
              </span>
              {showCategoryNewBadge ? (
                <span className="prod-desk-category-new" aria-hidden="true">
                  New
                </span>
              ) : null}
              {category ? (
                <span
                  className="prod-desk-category-clear"
                  role="button"
                  tabIndex={0}
                  aria-label="Clear category filter"
                  onClick={(e) => {
                    e.preventDefault();
                    e.stopPropagation();
                    applyCategoryFilter('');
                  }}
                  onKeyDown={(e) => {
                    if (e.key === 'Enter' || e.key === ' ') {
                      e.preventDefault();
                      e.stopPropagation();
                      applyCategoryFilter('');
                    }
                  }}
                >
                  <HiOutlineXMark size={14} aria-hidden="true" />
                </span>
              ) : null}
            </button>
            {categoryOpen && (
              <div className="prod-desk-category-panel" role="dialog" aria-label="Search by category">
                <label className="prod-desk-category-search" htmlFor="prod-category-search">
                  <HiOutlineMagnifyingGlass size={15} aria-hidden="true" />
                  <input
                    id="prod-category-search"
                    ref={categoryInputRef}
                    type="search"
                    value={categoryQuery}
                    onChange={(e) => setCategoryQuery(e.target.value)}
                    placeholder="Search categories…"
                    autoComplete="off"
                  />
                </label>
                <div className="prod-desk-category-list" role="listbox" aria-label="Categories">
                  <button
                    type="button"
                    role="option"
                    aria-selected={!category}
                    className={`prod-desk-category-option${!category ? ' is-selected' : ''}`}
                    onClick={() => applyCategoryFilter('')}
                  >
                    All categories
                  </button>
                  {filteredCategories.length === 0 ? (
                    <div className="prod-desk-category-empty">No categories match</div>
                  ) : (
                    filteredCategories.map((c) => {
                      const selected = String(c.id) === String(category);
                      return (
                        <button
                          key={c.id}
                          type="button"
                          role="option"
                          aria-selected={selected}
                          className={`prod-desk-category-option${selected ? ' is-selected' : ''}`}
                          onClick={() => applyCategoryFilter(c.id)}
                        >
                          {c.name}
                        </button>
                      );
                    })
                  )}
                </div>
              </div>
            )}
          </div>
        </div>

        <div className="prod-desk-page-header-actions">
          <div className="prod-desk-filter-wrap" ref={filterWrapRef}>
            <button
              type="button"
              className={`prod-desk-filter-btn${filtersOpen ? ' is-active' : ''}`}
              onClick={() => setFiltersOpen((v) => !v)}
              aria-expanded={filtersOpen}
              title="Filters"
            >
              <HiOutlineAdjustmentsHorizontal size={18} aria-hidden="true" />
              {filtersActive && <span className="prod-desk-filter-dot" aria-hidden="true" />}
            </button>
            {filtersOpen && (
              <div className="prod-desk-filter-panel" role="dialog" aria-label="Product filters">
                <div className="prod-desk-filter-grid">
                  <div>
                    <label htmlFor="prod-filter-category">Category</label>
                    <select
                      id="prod-filter-category"
                      value={category}
                      onChange={(e) => setCategory(e.target.value)}
                    >
                      <option value="">All</option>
                      {categories.map((c) => (
                        <option key={c.id} value={c.id}>
                          {c.name}
                        </option>
                      ))}
                    </select>
                  </div>
                  {hasItemType && (
                    <div>
                      <label htmlFor="prod-filter-type">Type</label>
                      <select
                        id="prod-filter-type"
                        value={itemType}
                        onChange={(e) => setItemType(e.target.value)}
                      >
                        <option value="">All</option>
                        <option value="spare_part">Spare parts</option>
                        <option value="vehicle">Vehicles</option>
                        <option value="general">General</option>
                      </select>
                    </div>
                  )}
                  <div>
                    <label htmlFor="prod-filter-supplier">Supplier</label>
                    <select
                      id="prod-filter-supplier"
                      value={supplier}
                      onChange={(e) => setSupplier(e.target.value)}
                    >
                      <option value="">All</option>
                      {suppliers.map((s) => (
                        <option key={s.id} value={s.id}>
                          {s.name}
                        </option>
                      ))}
                    </select>
                  </div>
                  <div>
                    <label htmlFor="prod-filter-brand">Brand</label>
                    <select
                      id="prod-filter-brand"
                      value={brand}
                      onChange={(e) => setBrand(e.target.value)}
                    >
                      <option value="">All</option>
                      {brandOptions.map((name) => (
                        <option key={name} value={name}>
                          {name}
                        </option>
                      ))}
                    </select>
                  </div>
                </div>
                <div className="prod-desk-filter-actions">
                  <button type="button" className="prod-desk-btn prod-desk-btn-secondary" onClick={clearFilters}>
                    Clear
                  </button>
                  <button type="button" className="prod-desk-btn prod-desk-btn-primary" onClick={applyFilters}>
                    Apply
                  </button>
                </div>
              </div>
            )}
          </div>

          <a href={addUrl} className="prod-desk-btn prod-desk-btn-primary">
            <HiOutlinePlus size={16} aria-hidden="true" />
            <span className="prod-desk-btn-label-desktop">Add product</span>
            <span className="prod-desk-btn-label-mobile">New</span>
          </a>
        </div>
      </div>

      <a href={addUrl} className="prod-desk-mobile-cta">
        <HiOutlinePlus size={20} aria-hidden="true" />
        Add Product
      </a>

      {totalDuplicateRows > 0 && !isFilteringDuplicates && !dupDismissed && (
        <div className="prod-desk-alert prod-desk-alert--dup">
          <div>
            <div className="prod-desk-alert-title">Duplicate products detected</div>
            <div className="prod-desk-alert-sub">
              Found {totalDuplicateRows} potential duplicate group{totalDuplicateRows === 1 ? '' : 's'}.
            </div>
          </div>
          <div style={{ display: 'flex', gap: '0.5rem' }}>
            <a href={listUrlWithQuery('show_duplicates=1')} className="prod-desk-btn prod-desk-btn-primary">
              Resolve now
            </a>
            <button type="button" className="prod-desk-btn prod-desk-btn-secondary" onClick={() => setDupDismissed(true)}>
              Dismiss
            </button>
          </div>
        </div>
      )}

      {missingImagesCount > 0 && !missingImagesDismissed && (
        <div className="prod-desk-alert prod-desk-alert--images" role="status">
          <div className="prod-desk-alert-images-main">
            <div className="prod-desk-alert-images-icon" aria-hidden="true">
              <HiOutlinePhoto size={18} />
            </div>
            <div>
              <div className="prod-desk-alert-title">Add product images</div>
              <div className="prod-desk-alert-sub">
                {missingImagesCount === 1
                  ? '1 product has no photo. Open it and upload an image.'
                  : `${missingImagesCount} products have no photo. Open one below and upload an image.`}
              </div>
              {missingImageSamples.length > 0 ? (
                <div className="prod-desk-alert-images-samples">
                  {missingImageSamples.slice(0, 3).map((item) => (
                    <a key={item.id} href={editUrl(item.id)} className="prod-desk-alert-images-chip">
                      {item.name || item.product_code || `Product #${item.id}`}
                    </a>
                  ))}
                  {missingImagesCount > Math.min(3, missingImageSamples.length) ? (
                    <span className="prod-desk-alert-images-more">
                      +{missingImagesCount - Math.min(3, missingImageSamples.length)} more
                    </span>
                  ) : null}
                </div>
              ) : null}
            </div>
          </div>
          <div className="prod-desk-alert-images-actions">
            <button
              type="button"
              className="prod-desk-btn prod-desk-btn-secondary"
              onClick={dismissMissingImagesNotice}
            >
              Dismiss
            </button>
            <a
              href={
                missingImageSamples[0]?.id
                  ? editUrl(missingImageSamples[0].id)
                  : addUrl
              }
              className="prod-desk-btn prod-desk-btn-primary"
            >
              Add images
            </a>
          </div>
        </div>
      )}

      {isFilteringDuplicates && (
        <div className="prod-desk-alert prod-desk-alert--cleanup">
          <div>
            <div className="prod-desk-alert-title">Duplicate cleanup mode</div>
            <div className="prod-desk-alert-sub">Showing only redundant items.</div>
          </div>
          <a href={listUrl} className="prod-desk-btn" style={{ background: '#fff', color: '#0369a1' }}>
            Exit cleanup
          </a>
        </div>
      )}

      <section className="prod-desk-kpi-grid" aria-label="Summary">
        <div className="prod-desk-kpi-card">
          <div className="prod-desk-kpi-icon prod-desk-kpi-icon--violet">
            <HiOutlineCube aria-hidden="true" />
          </div>
          <div>
            <div className="prod-desk-kpi-label">total products</div>
            <div className="prod-desk-kpi-value">{stats.total_count ?? products.length}</div>
          </div>
        </div>
        <div className="prod-desk-kpi-card">
          <div className="prod-desk-kpi-icon prod-desk-kpi-icon--amber">
            <HiExclamationTriangle aria-hidden="true" />
          </div>
          <div>
            <div className="prod-desk-kpi-label">low stock</div>
            <div className="prod-desk-kpi-value">{stats.low_stock_count ?? 0}</div>
          </div>
        </div>
        <div className="prod-desk-kpi-card">
          <div className="prod-desk-kpi-icon prod-desk-kpi-icon--rose">
            <HiOutlineArchiveBoxXMark aria-hidden="true" />
          </div>
          <div>
            <div className="prod-desk-kpi-label">out of stock</div>
            <div className="prod-desk-kpi-value">{stats.out_of_stock_count ?? 0}</div>
          </div>
        </div>
        <a
          href={listUrlWithQuery(filterHealth === 'expired' ? '' : 'health=expired')}
          className={`prod-desk-kpi-card prod-desk-kpi-card--link${filterHealth === 'expired' ? ' is-active' : ''}`}
        >
          <div className="prod-desk-kpi-icon prod-desk-kpi-icon--rose">
            <HiExclamationTriangle aria-hidden="true" />
          </div>
          <div>
            <div className="prod-desk-kpi-label">expired</div>
            <div className="prod-desk-kpi-value">{stats.expired_count ?? 0}</div>
            <div className="prod-desk-kpi-helper">
              {filterHealth === 'expired' ? 'click to clear' : 'click to filter'}
            </div>
          </div>
        </a>
        <a
          href={listUrlWithQuery(filterHealth === 'expiring' ? '' : 'health=expiring')}
          className={`prod-desk-kpi-card prod-desk-kpi-card--link${filterHealth === 'expiring' ? ' is-active' : ''}`}
        >
          <div className="prod-desk-kpi-icon prod-desk-kpi-icon--amber">
            <HiOutlineQueueList aria-hidden="true" />
          </div>
          <div>
            <div className="prod-desk-kpi-label">expiring soon</div>
            <div className="prod-desk-kpi-value">{stats.expiring_count ?? 0}</div>
            <div className="prod-desk-kpi-helper">within 30 days</div>
          </div>
        </a>
      </section>

      <section className="prod-desk-results">
        <div className="prod-desk-results-head">
          <h2 className="prod-desk-results-title">
            {selectedCategoryName
              ? filterSearch
                ? `${selectedCategoryName} · “${filterSearch}”`
                : selectedCategoryName
              : filterSearch
                ? `Results for “${filterSearch}”`
                : 'All Products'}
          </h2>
          <span className="prod-desk-results-count">
            {pageInfo.total > 0
              ? `Showing ${(pageInfo.page - 1) * pageInfo.perPage + 1}–${Math.min(pageInfo.page * pageInfo.perPage, pageInfo.total)} of ${pageInfo.total}`
              : `0 results`}
          </span>
        </div>

        {products.length === 0 ? (
          <div className="prod-desk-empty">
            <HiOutlineInbox size={28} style={{ color: '#94a3b8' }} aria-hidden="true" />
            <p className="prod-desk-empty-title">
              {selectedCategoryName ? `No products in ${selectedCategoryName}` : 'No products found'}
            </p>
            <p className="prod-desk-empty-sub">
              {selectedCategoryName
                ? 'Try another product name/code, or clear the category filter.'
                : 'Try adjusting your search or filters.'}
            </p>
          </div>
        ) : (
          <div className="prod-desk-table-wrap">
            <table className="prod-desk-table">
              <thead>
                <tr>
                  <th style={{ width: 40 }}>
                    <input
                      type="checkbox"
                      checked={products.length > 0 && selectedIds.length === products.length}
                      onChange={toggleSelectAll}
                      aria-label="Select all"
                    />
                  </th>
                  <th>Product</th>
                  {hasItemType && <th>Type</th>}
                  <th>Category / Brand</th>
                  <th>Pricing</th>
                  <th style={{ textAlign: 'center' }}>Stock</th>
                  <th style={{ textAlign: 'right' }}>Actions</th>
                </tr>
              </thead>
              <tbody>
                {products.map((product) => {
                  const qty = Number(product.quantity ?? 0);
                  const low = qty <= Number(product.reorder_level ?? 0);
                  const health = String(product.health || 'none');
                  const isSelected = selectedIds.includes(product.id);
                  const glowing = glowIds.includes(product.id);
                  const img = imageSrc(product);
                  const brandName = (product.brand || '').trim() || 'No Brand';

                  return (
                    <tr
                      key={product.id}
                      className={[
                        isSelected ? 'is-selected' : '',
                        glowing ? 'is-glow' : '',
                        health === 'expired' ? 'is-expired' : '',
                        health === 'expiring' ? 'is-expiring' : '',
                      ]
                        .filter(Boolean)
                        .join(' ')}
                    >
                      <td>
                        <input
                          type="checkbox"
                          checked={isSelected}
                          onChange={() => toggleSelect(product.id)}
                          aria-label={`Select ${product.name}`}
                        />
                      </td>
                      <td>
                        <div className="prod-desk-product">
                          {img ? (
                            <button
                              type="button"
                              className="prod-desk-thumb-btn"
                              onClick={() => openImageViewer(product)}
                              aria-label={`View image of ${product.name}`}
                            >
                              <ProductThumb src={img} alt={product.name} className="prod-desk-thumb" size={14} />
                            </button>
                          ) : (
                            <ProductThumb src="" className="prod-desk-thumb" size={14} />
                          )}
                          <div style={{ minWidth: 0 }}>
                            <a href={viewUrl(product.id)} className="prod-desk-name">
                              {product.name}
                            </a>
                            <div className="prod-desk-code">CODE: {product.product_code || '—'}</div>
                          </div>
                        </div>
                      </td>
                      {hasItemType && (
                        <td>
                          <span className={`prod-desk-type ${typeClass(product.item_type)}`}>
                            {typeLabel(product.item_type)}
                          </span>
                        </td>
                      )}
                      <td>
                        <div className="prod-desk-brand-cell">
                          {product.brand_logo_url ? (
                            <ProductThumb
                              src={product.brand_logo_url}
                              className="prod-desk-brand-logo"
                              size={12}
                              alt={brandName}
                            />
                          ) : null}
                          <div style={{ minWidth: 0 }}>
                            <div style={{ fontWeight: 600 }}>{product.category_name || 'N/A'}</div>
                            <div
                              className={`prod-desk-web-status${product.on_web ? ' is-on' : ' is-off'}`}
                              title={product.on_web ? 'Listed on website' : 'Not on website'}
                            >
                              <span className="prod-desk-web-dot" aria-hidden="true" />
                              <span className="prod-desk-web-label">
                                {product.on_web ? '.web' : '.x'}
                              </span>
                            </div>
                            {!product.brand_logo_url ? (
                              <div className="prod-desk-muted" style={{ display: 'flex', alignItems: 'center', gap: 4 }}>
                                <HiOutlineTag size={11} aria-hidden="true" />
                                {brandName}
                              </div>
                            ) : brandName !== 'No Brand' ? (
                              <div className="prod-desk-muted">{brandName}</div>
                            ) : null}
                          </div>
                        </div>
                      </td>
                      <td>
                        <div className="prod-desk-muted">Selling</div>
                        <div className="prod-desk-price">
                          {formatMoney(product.unit_price)}{' '}
                          <span style={{ fontSize: '0.7rem', fontWeight: 600 }}>
                            {product.currency || 'USD'}
                          </span>
                        </div>
                        {showCost && (
                          <>
                            <div className="prod-desk-muted" style={{ marginTop: 4 }}>
                              Buying
                            </div>
                            <div className="prod-desk-muted">
                              {formatMoney(product.buying_price)} {product.currency || 'USD'}
                            </div>
                          </>
                        )}
                      </td>
                      <td style={{ textAlign: 'center' }}>
                        <div className={`prod-desk-stock${low ? ' is-low' : ''}`}>{qty}</div>
                        {low && <span className="prod-desk-badge-low">Low stock</span>}
                        {health === 'expired' ? (
                          <span className="prod-desk-badge-expired">Expired</span>
                        ) : null}
                        {health === 'expiring' ? (
                          <span className="prod-desk-badge-expiring">Expiring</span>
                        ) : null}
                        {product.nearest_expiry && (health === 'expired' || health === 'expiring') ? (
                          <div className="prod-desk-muted" style={{ marginTop: 2, fontSize: '0.7rem' }}>
                            {String(product.nearest_expiry).slice(0, 10)}
                          </div>
                        ) : null}
                      </td>
                      <td style={{ textAlign: 'right' }}>
                        <div className="prod-desk-actions">
                          <a href={viewUrl(product.id)} className="prod-desk-icon-btn prod-desk-icon-btn--view" title="View">
                            <HiOutlineEye size={16} aria-hidden="true" />
                          </a>
                          <a href={editUrl(product.id)} className="prod-desk-icon-btn prod-desk-icon-btn--edit" title="Edit">
                            <HiOutlinePencilSquare size={16} aria-hidden="true" />
                          </a>
                          <a href={`duplicate.php?id=${product.id}`} className="prod-desk-icon-btn prod-desk-icon-btn--dup" title="Duplicate">
                            <HiOutlineDocumentDuplicate size={16} aria-hidden="true" />
                          </a>
                          <button
                            type="button"
                            className="prod-desk-icon-btn prod-desk-icon-btn--del"
                            title="Delete"
                            onClick={() => confirmDelete(product.id)}
                          >
                            <HiOutlineTrash size={16} aria-hidden="true" />
                          </button>
                        </div>
                      </td>
                    </tr>
                  );
                })}
              </tbody>
            </table>
          </div>
        )}

        {products.length > 0 && (
          <div className="prod-desk-mcards">
            {products.map((product) => {
              const qty = Number(product.quantity ?? 0);
              const low = qty <= Number(product.reorder_level ?? 0);
              const health = String(product.health || 'none');
              const brandName = (product.brand || '').trim();
              let status = { label: 'In stock', cls: 'is-ok' };
              if (health === 'expired') status = { label: 'Expired', cls: 'is-bad' };
              else if (qty <= 0) status = { label: 'Out of stock', cls: 'is-bad' };
              else if (health === 'expiring') status = { label: 'Expiring', cls: 'is-warn' };
              else if (low) status = { label: 'Low stock', cls: 'is-warn' };
              const menuOpen = cardMenuId === product.id;
              return (
                <div className="prod-desk-mcard" key={product.id}>
                  {imageSrc(product) ? (
                    <button
                      type="button"
                      className="prod-desk-thumb-btn prod-desk-mcard-thumb-btn"
                      onClick={() => openImageViewer(product)}
                      aria-label={`View image of ${product.name}`}
                    >
                      <ProductThumb src={imageSrc(product)} alt={product.name} className="prod-desk-thumb prod-desk-mcard-thumb" size={16} />
                    </button>
                  ) : (
                    <span className="prod-desk-mcard-thumb-btn">
                      <ProductThumb src="" className="prod-desk-thumb prod-desk-mcard-thumb" size={16} />
                    </span>
                  )}
                  <a href={viewUrl(product.id)} className="prod-desk-mcard-main">
                    <span className="prod-desk-mcard-body">
                      <span className="prod-desk-mcard-top">
                        <span className="prod-desk-mcard-code">{product.product_code || '—'}</span>
                        <span className={`prod-desk-mcard-status ${status.cls}`}>{status.label}</span>
                      </span>
                      <span className="prod-desk-mcard-name">{product.name}</span>
                      <span className="prod-desk-mcard-price">
                        {product.currency || 'USD'} {formatMoney(product.unit_price)}
                      </span>
                      <span className="prod-desk-mcard-meta">
                        {[product.category_name, brandName].filter(Boolean).join(' · ') || typeLabel(product.item_type)}
                      </span>
                    </span>
                  </a>
                  <div className="prod-desk-mcard-foot">
                    <span className="prod-desk-mcard-qty">Qty {qty}</span>
                    <div className="prod-desk-mcard-menu-wrap">
                      <button
                        type="button"
                        className="prod-desk-mcard-menu-btn"
                        aria-label={`Actions for ${product.name}`}
                        aria-expanded={menuOpen}
                        onClick={() => setCardMenuId(menuOpen ? null : product.id)}
                      >
                        <HiEllipsisVertical size={20} aria-hidden="true" />
                      </button>
                      {menuOpen && (
                        <div className="prod-desk-mcard-menu" role="menu">
                          <a role="menuitem" href={viewUrl(product.id)}>
                            <HiOutlineEye size={16} aria-hidden="true" /> View
                          </a>
                          <a role="menuitem" href={editUrl(product.id)}>
                            <HiOutlinePencilSquare size={16} aria-hidden="true" /> Edit
                          </a>
                          <a role="menuitem" href={`duplicate.php?id=${product.id}`}>
                            <HiOutlineDocumentDuplicate size={16} aria-hidden="true" /> Duplicate
                          </a>
                          <button
                            type="button"
                            role="menuitem"
                            className="is-danger"
                            onClick={() => {
                              setCardMenuId(null);
                              confirmDelete(product.id);
                            }}
                          >
                            <HiOutlineTrash size={16} aria-hidden="true" /> Delete
                          </button>
                        </div>
                      )}
                    </div>
                  </div>
                </div>
              );
            })}
          </div>
        )}
        {pageInfo.totalPages > 1 && (
          <nav className="prod-desk-pagination" aria-label="Product pages">
            <a
              className={`prod-desk-page-btn${pageInfo.page <= 1 ? ' is-disabled' : ''}`}
              href={pageInfo.page <= 1 ? undefined : buildPageHref(pageInfo.page - 1)}
              aria-disabled={pageInfo.page <= 1}
              onClick={(e) => {
                if (pageInfo.page <= 1) e.preventDefault();
                else setPageLoading(true);
              }}
            >
              <HiOutlineChevronLeft size={16} aria-hidden="true" />
              Prev
            </a>
            <span className="prod-desk-page-status">
              Page {pageInfo.page} of {pageInfo.totalPages}
            </span>
            <a
              className={`prod-desk-page-btn${pageInfo.page >= pageInfo.totalPages ? ' is-disabled' : ''}`}
              href={pageInfo.page >= pageInfo.totalPages ? undefined : buildPageHref(pageInfo.page + 1)}
              aria-disabled={pageInfo.page >= pageInfo.totalPages}
              onClick={(e) => {
                if (pageInfo.page >= pageInfo.totalPages) e.preventDefault();
                else setPageLoading(true);
              }}
            >
              Next
              <HiOutlineChevronRight size={16} aria-hidden="true" />
            </a>
          </nav>
        )}
      </section>

      {selectedIds.length > 0 && (
        <div className="prod-desk-bulk-bar">
          <span style={{ fontSize: '0.75rem', fontWeight: 600, borderRight: '1px solid #334155', paddingRight: '0.75rem' }}>
            {selectedIds.length} selected
          </span>
          <button type="button" onClick={() => setSelectedIds([])}>
            Deselect
          </button>
          <button type="button" className="prod-desk-bulk-del" onClick={handleBulkDelete}>
            <HiOutlineTrash size={14} aria-hidden="true" /> Delete
          </button>
        </div>
      )}

      <ImageViewer image={viewerImage} onClose={closeViewer} />

      <CategorySearchCoach
        coach={featureCoach}
        categoryTargetRef={categoryWrapRef}
        searchTargetRef={searchWrapRef}
        enabled={coachEnabled}
        onTrySample={tryCoachSample}
      />
    </div>
  );
}
