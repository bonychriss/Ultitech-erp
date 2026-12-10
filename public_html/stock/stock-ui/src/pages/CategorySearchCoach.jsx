import React, { useEffect, useLayoutEffect, useMemo, useState } from 'react';
import { HiOutlineLightBulb, HiOutlineXMark } from 'react-icons/hi2';

const STORAGE_PREFIX = 'ultitech_stock_coach_';

function storageKey(id) {
  return `${STORAGE_PREFIX}${id || 'category_search_v1'}`;
}

function wasDismissed(id) {
  try {
    return window.localStorage.getItem(storageKey(id)) === '1';
  } catch {
    return false;
  }
}

function markDismissed(id) {
  try {
    window.localStorage.setItem(storageKey(id), '1');
  } catch {
    /* ignore */
  }
}

function padRect(rect, pad = 8) {
  if (!rect) return null;
  return {
    top: Math.max(8, rect.top - pad),
    left: Math.max(8, rect.left - pad),
    width: Math.max(40, rect.width + pad * 2),
    height: Math.max(36, rect.height + pad * 2),
  };
}

function cardStyleFor(rect, preferred = 'below') {
  if (!rect || typeof window === 'undefined') {
    return { top: 96, left: 24 };
  }
  const gap = 14;
  const cardW = Math.min(380, window.innerWidth - 24);
  let top = preferred === 'above' ? rect.top - gap : rect.top + rect.height + gap;
  let left = Math.min(
    Math.max(12, rect.left + rect.width / 2 - cardW / 2),
    window.innerWidth - cardW - 12
  );

  // Keep card on screen vertically.
  const approxHeight = 240;
  if (top + approxHeight > window.innerHeight - 12) {
    top = Math.max(12, rect.top - approxHeight - gap);
  }
  if (top < 12) top = 12;

  return { top, left, width: cardW };
}

/**
 * Google-style feature coach for category search.
 * Uses a real sample product/category from the tenant.
 */
export default function CategorySearchCoach({
  coach,
  categoryTargetRef,
  searchTargetRef,
  enabled = true,
  onTrySample,
}) {
  const sample = coach?.sample || null;
  const coachId = coach?.id || 'category_search_v1';
  const [open, setOpen] = useState(false);
  const [step, setStep] = useState(0);
  const [spot, setSpot] = useState(null);
  const [cardPos, setCardPos] = useState({ top: 96, left: 24, width: 360 });

  const steps = useMemo(() => {
    if (!sample?.category_name || !sample?.product_name) return [];
    const code = String(sample.product_code || '').trim();
    const searchHint = code || sample.product_name;
    return [
      {
        kicker: 'New',
        title: 'Search products by category',
        body:
          `Too many products? Start with a category.\n\n` +
          `1. Tap All categories\n` +
          `2. Choose ${sample.category_name}\n` +
          `3. Then search for a product inside it`,
        target: 'category',
        primary: 'Next',
        secondary: 'Not now',
      },
      {
        kicker: 'Try it',
        title: `Find ${sample.product_name}`,
        body:
          `With ${sample.category_name} selected, type ` +
          `${searchHint} in the search box.\n\n` +
          `Results stay inside that category  just like filtering first, then searching.`,
        target: 'search',
        primary: 'Try with this product',
        secondary: 'Got it',
      },
    ];
  }, [sample]);

  useEffect(() => {
    if (!enabled || !sample || steps.length === 0) return undefined;
    if (wasDismissed(coachId)) return undefined;
    const timer = window.setTimeout(() => setOpen(true), 700);
    return () => window.clearTimeout(timer);
  }, [enabled, sample, steps.length, coachId]);

  const current = steps[step] || null;
  const targetRef =
    current?.target === 'search' ? searchTargetRef : categoryTargetRef;

  const measure = () => {
    const el = targetRef?.current;
    if (!el) {
      setSpot(null);
      return;
    }
    const rect = padRect(el.getBoundingClientRect(), current?.target === 'search' ? 10 : 8);
    setSpot(rect);
    setCardPos(cardStyleFor(rect, 'below'));
  };

  useLayoutEffect(() => {
    if (!open || !current) return undefined;
    measure();
    const onResize = () => measure();
    window.addEventListener('resize', onResize);
    window.addEventListener('scroll', onResize, true);
    return () => {
      window.removeEventListener('resize', onResize);
      window.removeEventListener('scroll', onResize, true);
    };
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [open, step, current?.target]);

  useEffect(() => {
    if (!open) return undefined;
    const prev = document.body.style.overflow;
    document.body.style.overflow = 'hidden';
    const onKey = (e) => {
      if (e.key === 'Escape') dismiss();
    };
    document.addEventListener('keydown', onKey);
    return () => {
      document.body.style.overflow = prev;
      document.removeEventListener('keydown', onKey);
    };
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [open]);

  const dismiss = () => {
    markDismissed(coachId);
    setOpen(false);
  };

  const goNext = () => {
    if (step < steps.length - 1) {
      setStep((s) => s + 1);
      return;
    }
    dismiss();
  };

  const trySample = () => {
    markDismissed(coachId);
    setOpen(false);
    if (typeof onTrySample === 'function') {
      onTrySample(sample);
    }
  };

  if (!open || !current || !sample) return null;

  return (
    <div className="prod-desk-coach-root" role="dialog" aria-modal="true" aria-labelledby="prod-desk-coach-title">
      <div className="prod-desk-coach-scrim" onClick={dismiss} aria-hidden="true" />
      {spot ? (
        <div
          className="prod-desk-coach-spot"
          style={{
            top: spot.top,
            left: spot.left,
            width: spot.width,
            height: spot.height,
          }}
          aria-hidden="true"
        />
      ) : null}

      <div className="prod-desk-coach-card" style={cardPos}>
        <span className="prod-desk-coach-beak" aria-hidden="true" />
        <button type="button" className="prod-desk-coach-close" onClick={dismiss} aria-label="Dismiss tip">
          <HiOutlineXMark size={16} />
        </button>

        <div className="prod-desk-coach-head">
          <div className="prod-desk-coach-icon" aria-hidden="true">
            <HiOutlineLightBulb size={20} />
          </div>
          <div className="prod-desk-coach-head-text">
            <p className="prod-desk-coach-kicker">{current.kicker}</p>
            <h3 id="prod-desk-coach-title" className="prod-desk-coach-title">
              {current.title}
            </h3>
          </div>
        </div>

        <p className="prod-desk-coach-body">{current.body}</p>

        <div className="prod-desk-coach-sample" aria-label="Sample from your catalog">
          <span className="prod-desk-coach-sample-label">Sample from your catalog</span>
          <span className="prod-desk-coach-sample-cat">{sample.category_name}</span>
          <span className="prod-desk-coach-sample-name">{sample.product_name}</span>
          {sample.product_code ? (
            <span className="prod-desk-coach-sample-code">{sample.product_code}</span>
          ) : null}
        </div>

        <div className="prod-desk-coach-actions">
          <button
            type="button"
            className="prod-desk-coach-btn prod-desk-coach-btn--ghost"
            onClick={step === 0 ? dismiss : dismiss}
          >
            {current.secondary}
          </button>
          {step === steps.length - 1 ? (
            <button type="button" className="prod-desk-coach-btn prod-desk-coach-btn--primary" onClick={trySample}>
              {current.primary}
            </button>
          ) : (
            <button type="button" className="prod-desk-coach-btn prod-desk-coach-btn--primary" onClick={goNext}>
              {current.primary}
            </button>
          )}
        </div>

        <div className="prod-desk-coach-dots" aria-hidden="true">
          {steps.map((_, i) => (
            <span key={i} className={`prod-desk-coach-dot${i === step ? ' is-active' : ''}`} />
          ))}
        </div>
      </div>
    </div>
  );
}

export function categorySearchCoachSeen(id = 'category_search_v1') {
  return wasDismissed(id);
}
