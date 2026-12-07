import { useEffect, useMemo, useRef, useState } from 'react'
import {
  Bell,
  BookOpen,
  Compass,
  Coins,
  Globe,
  FileText,
  Inbox,
  Mail,
  Monitor,
  Download,
  Palette,
  Receipt,
  Server,
  Star,
  Users,
} from 'lucide-react'
import crmIconSrc from '../assets/crm-icon.png'
import storeIconSrc from '../assets/store-icon.png'
import stockIconSrc from '../assets/stock-icon.png'
import salesIconSrc from '../assets/sales-icon.png'
import accountingIconSrc from '../assets/accounting-icon.png'
import payrollIconSrc from '../assets/payroll-icon.png'
import pettyCashIconSrc from '../assets/petty-cash-icon.png'
import mailIconSrc from '../assets/mail-icon.png'
import outstandingIconSrc from '../assets/outstanding-icon.png'
import deliveryIconSrc from '../assets/delivery-icon.png'
import attendanceIconSrc from '../assets/attendance-icon.png'
import budgetsIconSrc from '../assets/budgets-icon.png'
import statementIconSrc from '../assets/statement-icon.png'
import dispatchIconSrc from '../assets/dispatch-icon.png'
import todoIconSrc from '../assets/todo-icon.png'
import settingsIconSrc from '../assets/settings-icon.png'
import backupIconSrc from '../assets/backup-icon.png'
import suggestionIconSrc from '../assets/suggestion-icon.png'
import reportIconSrc from '../assets/report-icon.png'
import letterIconSrc from '../assets/letter-icon.png'
import performanceIconSrc from '../assets/performance-icon.png'
import voucherIconSrc from '../assets/voucher-icon.png'

function getConfig() {
  if (typeof window !== 'undefined' && window.__SELECT_MODULE_CFG__ && typeof window.__SELECT_MODULE_CFG__ === 'object') {
    return window.__SELECT_MODULE_CFG__
  }
  return {}
}

function storageKey(kind, version, userId) {
  return `ultitech_mail_update_${kind}_${version || 'v'}_${userId || 0}`
}

function readFlag(kind, version, userId) {
  try {
    return localStorage.getItem(storageKey(kind, version, userId)) === '1'
  } catch {
    return false
  }
}

function writeFlag(kind, version, userId) {
  try {
    localStorage.setItem(storageKey(kind, version, userId), '1')
  } catch {
    /* ignore */
  }
}

const NOTIF_TIP_COUNT_KEY = 'ultitech_sm_notif_tip_count'

function dismissedNotifCount(userId) {
  try {
    const raw = localStorage.getItem(`${NOTIF_TIP_COUNT_KEY}_${userId || 0}`)
    const count = Number(raw)
    return Number.isFinite(count) ? count : 0
  } catch {
    return 0
  }
}

function markNotifTipSeen(userId, count) {
  try {
    localStorage.setItem(`${NOTIF_TIP_COUNT_KEY}_${userId || 0}`, String(Math.max(0, Number(count) || 0)))
  } catch {
    /* ignore */
  }
}

function NotificationTip({ anchorRef, count, onDismiss }) {
  const [box, setBox] = useState(null)

  useEffect(() => {
    function place() {
      const el = anchorRef.current
      if (!el) return
      const rect = el.getBoundingClientRect()
      const width = Math.min(280, window.innerWidth - 24)
      let left = rect.right - width
      if (left < 12) left = 12
      if (left + width > window.innerWidth - 12) left = Math.max(12, window.innerWidth - width - 12)
      const beak = rect.left + rect.width / 2 - left - 7
      setBox({
        top: rect.bottom + 12,
        left,
        width,
        beak: Math.max(16, Math.min(width - 30, beak)),
      })
    }
    place()
    window.addEventListener('resize', place)
    window.addEventListener('scroll', place, true)
    return () => {
      window.removeEventListener('resize', place)
      window.removeEventListener('scroll', place, true)
    }
  }, [anchorRef])

  if (!box) return null

  return (
    <div
      className="sm-notif-tip"
      role="dialog"
      aria-label="Notifications"
      style={{ top: box.top, left: box.left, width: box.width }}
    >
      <span className="sm-notif-tip-beak" style={{ left: box.beak }} aria-hidden="true" />
      <h3 className="sm-notif-tip-title">
        {count === 1 ? 'You have a new notification' : `You have ${count} new notifications`}
      </h3>
      <p className="sm-notif-tip-body">
        {count === 1
          ? 'A new message is waiting. Tap the bell to open it.'
          : 'New messages are waiting. Tap the bell to open them.'}
      </p>
      <div className="sm-notif-tip-actions">
        <button type="button" className="sm-notif-tip-btn" onClick={onDismiss}>
          Got it
        </button>
      </div>
    </div>
  )
}

function PerformanceIcon() {
  return (
    <img
      src={performanceIconSrc}
      alt=""
      className="sm-icon sm-icon--performance"
      aria-hidden="true"
    />
  )
}

function SalesIcon() {
  return (
    <img
      src={salesIconSrc}
      alt=""
      className="sm-icon sm-icon--sales"
      aria-hidden="true"
    />
  )
}

function CrmIcon() {
  return (
    <img
      src={crmIconSrc}
      alt=""
      className="sm-icon sm-icon--crm"
      aria-hidden="true"
    />
  )
}

function StoreIcon() {
  return (
    <img
      src={storeIconSrc}
      alt=""
      className="sm-icon sm-icon--store"
      aria-hidden="true"
    />
  )
}

function StockIcon() {
  return (
    <img
      src={stockIconSrc}
      alt=""
      className="sm-icon sm-icon--stock"
      aria-hidden="true"
    />
  )
}

function AccountingIcon() {
  return (
    <img
      src={accountingIconSrc}
      alt=""
      className="sm-icon sm-icon--accounting"
      aria-hidden="true"
    />
  )
}

function PayrollIcon() {
  return (
    <img
      src={payrollIconSrc}
      alt=""
      className="sm-icon sm-icon--payroll"
      aria-hidden="true"
    />
  )
}

function PettyCashIcon() {
  return (
    <img
      src={pettyCashIconSrc}
      alt=""
      className="sm-icon sm-icon--petty-cash"
      aria-hidden="true"
    />
  )
}

function MailIcon() {
  return (
    <img
      src={mailIconSrc}
      alt=""
      className="sm-icon sm-icon--mail"
      aria-hidden="true"
    />
  )
}

function OutstandingIcon() {
  return (
    <img
      src={outstandingIconSrc}
      alt=""
      className="sm-icon sm-icon--outstanding"
      aria-hidden="true"
    />
  )
}

function DeliveryIcon() {
  return (
    <img
      src={deliveryIconSrc}
      alt=""
      className="sm-icon sm-icon--delivery"
      aria-hidden="true"
    />
  )
}

function AttendanceIcon() {
  return (
    <img
      src={attendanceIconSrc}
      alt=""
      className="sm-icon sm-icon--attendance"
      aria-hidden="true"
    />
  )
}

function BudgetsIcon() {
  return (
    <img
      src={budgetsIconSrc}
      alt=""
      className="sm-icon sm-icon--budgets"
      aria-hidden="true"
    />
  )
}

function StatementIcon() {
  return (
    <img
      src={statementIconSrc}
      alt=""
      className="sm-icon sm-icon--statement"
      aria-hidden="true"
    />
  )
}

function DispatchIcon() {
  return (
    <img
      src={dispatchIconSrc}
      alt=""
      className="sm-icon sm-icon--dispatch"
      aria-hidden="true"
    />
  )
}

function TodoIcon() {
  return (
    <img
      src={todoIconSrc}
      alt=""
      className="sm-icon sm-icon--todo"
      aria-hidden="true"
    />
  )
}

function SettingsIcon() {
  return (
    <img
      src={settingsIconSrc}
      alt=""
      className="sm-icon sm-icon--settings"
      aria-hidden="true"
    />
  )
}

function BackupIcon() {
  return (
    <img
      src={backupIconSrc}
      alt=""
      className="sm-icon sm-icon--backup"
      aria-hidden="true"
    />
  )
}

function SuggestionIcon() {
  return (
    <img
      src={suggestionIconSrc}
      alt=""
      className="sm-icon sm-icon--suggestion"
      aria-hidden="true"
    />
  )
}

function ReportIcon() {
  return (
    <img
      src={reportIconSrc}
      alt=""
      className="sm-icon sm-icon--report"
      aria-hidden="true"
    />
  )
}

function LetterIcon() {
  return (
    <img
      src={letterIconSrc}
      alt=""
      className="sm-icon sm-icon--letter"
      aria-hidden="true"
    />
  )
}

function VoucherIcon() {
  return (
    <img
      src={voucherIconSrc}
      alt=""
      className="sm-icon sm-icon--voucher"
      aria-hidden="true"
    />
  )
}

const ICONS = {
  voucher: VoucherIcon,
  users: Users,
  attendance: AttendanceIcon,
  deliveries: DeliveryIcon,
  outstanding: OutstandingIcon,
  email: MailIcon,
  expenses: Receipt,
  petty_cash: PettyCashIcon,
  payroll: PayrollIcon,
  revenue: Coins,
  accounting: AccountingIcon,
  balances: AccountingIcon,
  budgets: BudgetsIcon,
  stock: StockIcon,
  warehouses: StoreIcon,
  sales: SalesIcon,
  crm: CrmIcon,
  statement: StatementIcon,
  dispatch: DispatchIcon,
  todo: TodoIcon,
  performance: PerformanceIcon,
  settings_admin: SettingsIcon,
  settings: SettingsIcon,
  suggestions: SuggestionIcon,
  analytics: ReportIcon,
  backup: BackupIcon,
  inbox: Inbox,
  letter: LetterIcon,
  cover_page: BookOpen,
  layout: Palette,
  website: Globe,
}

function ModuleIcon({ name, color }) {
  if (name === 'performance') {
    return (
      <div className="sm-icon-box">
        <PerformanceIcon />
      </div>
    )
  }
  if (name === 'sales') {
    return (
      <div className="sm-icon-box">
        <SalesIcon />
      </div>
    )
  }
  if (name === 'crm') {
    return (
      <div className="sm-icon-box">
        <CrmIcon />
      </div>
    )
  }
  if (name === 'warehouses') {
    return (
      <div className="sm-icon-box">
        <StoreIcon />
      </div>
    )
  }
  if (name === 'stock') {
    return (
      <div className="sm-icon-box">
        <StockIcon />
      </div>
    )
  }
  if (name === 'accounting' || name === 'balances') {
    return (
      <div className="sm-icon-box">
        <AccountingIcon />
      </div>
    )
  }
  if (name === 'payroll') {
    return (
      <div className="sm-icon-box">
        <PayrollIcon />
      </div>
    )
  }
  if (name === 'petty_cash') {
    return (
      <div className="sm-icon-box">
        <PettyCashIcon />
      </div>
    )
  }
  if (name === 'email') {
    return (
      <div className="sm-icon-box">
        <MailIcon />
      </div>
    )
  }
  if (name === 'outstanding') {
    return (
      <div className="sm-icon-box">
        <OutstandingIcon />
      </div>
    )
  }
  if (name === 'deliveries') {
    return (
      <div className="sm-icon-box">
        <DeliveryIcon />
      </div>
    )
  }
  if (name === 'attendance') {
    return (
      <div className="sm-icon-box">
        <AttendanceIcon />
      </div>
    )
  }
  if (name === 'budgets') {
    return (
      <div className="sm-icon-box">
        <BudgetsIcon />
      </div>
    )
  }
  if (name === 'statement') {
    return (
      <div className="sm-icon-box">
        <StatementIcon />
      </div>
    )
  }
  if (name === 'dispatch') {
    return (
      <div className="sm-icon-box">
        <DispatchIcon />
      </div>
    )
  }
  if (name === 'todo') {
    return (
      <div className="sm-icon-box">
        <TodoIcon />
      </div>
    )
  }
  if (name === 'settings' || name === 'settings_admin') {
    return (
      <div className="sm-icon-box">
        <SettingsIcon />
      </div>
    )
  }
  if (name === 'backup') {
    return (
      <div className="sm-icon-box">
        <BackupIcon />
      </div>
    )
  }
  if (name === 'suggestions') {
    return (
      <div className="sm-icon-box">
        <SuggestionIcon />
      </div>
    )
  }
  if (name === 'analytics') {
    return (
      <div className="sm-icon-box">
        <ReportIcon />
      </div>
    )
  }
  if (name === 'letter') {
    return (
      <div className="sm-icon-box">
        <LetterIcon />
      </div>
    )
  }
  if (name === 'voucher') {
    return (
      <div className="sm-icon-box">
        <VoucherIcon />
      </div>
    )
  }
  const Icon = ICONS[name] || FileText
  return (
    <div className="sm-icon-box" style={{ color }}>
      <Icon className="sm-icon" strokeWidth={1.25} aria-hidden="true" />
    </div>
  )
}

function TrialGuidelineModal({ open, guide, onDismiss }) {
  if (!open || !guide) return null

  return (
    <div className="sm-modal-backdrop sm-modal-backdrop--guide" role="presentation" onClick={onDismiss}>
      <div
        className="sm-modal sm-modal--guide sm-modal--trial"
        role="dialog"
        aria-modal="true"
        aria-labelledby="sm-trial-guide-title"
        onClick={(e) => e.stopPropagation()}
      >
        <div className="sm-guide-orb sm-guide-orb--trial" aria-hidden="true">
          <span className="sm-guide-orb-ring" />
          <span className="sm-guide-orb-ring sm-guide-orb-ring--delay" />
          <Compass className="sm-guide-orb-icon" strokeWidth={2} />
        </div>
        <div className="sm-modal-kicker">Quick start</div>
        <h2 id="sm-trial-guide-title" className="sm-modal-title">
          {guide.title || 'Your workspace is ready'}
        </h2>
        <p className="sm-modal-body">{guide.body}</p>
        {guide.hint ? <p className="sm-trial-hint">{guide.hint}</p> : null}
        <div className="sm-modal-actions sm-modal-actions--stack">
          <button type="button" className="sm-modal-btn sm-modal-btn--primary" onClick={onDismiss}>
            {guide.cta || 'Got it'}
          </button>
        </div>
      </div>
    </div>
  )
}

function MailGuidelineModal({ open, campaign, onDismiss, onReview }) {
  if (!open || !campaign) return null
  const guide = campaign.guideline || {}

  return (
    <div className="sm-modal-backdrop sm-modal-backdrop--guide" role="presentation" onClick={onDismiss}>
      <div
        className="sm-modal sm-modal--guide"
        role="dialog"
        aria-modal="true"
        aria-labelledby="sm-mail-guide-title"
        onClick={(e) => e.stopPropagation()}
      >
        <div className="sm-guide-orb" aria-hidden="true">
          <span className="sm-guide-orb-ring" />
          <span className="sm-guide-orb-ring sm-guide-orb-ring--delay" />
          <Mail className="sm-guide-orb-icon" strokeWidth={2} />
        </div>
        <div className="sm-modal-kicker">New update</div>
        <h2 id="sm-mail-guide-title" className="sm-modal-title">{guide.title || 'Mail app update'}</h2>
        <p className="sm-modal-body">{guide.body || 'Take a quick look at the latest Mail improvements.'}</p>
        <div className="sm-modal-actions sm-modal-actions--stack">
          <button type="button" className="sm-modal-btn sm-modal-btn--primary" onClick={onReview}>
            {guide.cta || 'Review Mail'}
          </button>
          <button type="button" className="sm-modal-btn sm-modal-btn--ghost" onClick={onDismiss}>
            {guide.dismiss || 'Maybe later'}
          </button>
        </div>
      </div>
    </div>
  )
}

function MailRatingModal({ open, campaign, onSkip, onSubmitted }) {
  const [rating, setRating] = useState(0)
  const [hover, setHover] = useState(0)
  const [comment, setComment] = useState('')
  const [busy, setBusy] = useState(false)
  const [error, setError] = useState('')

  if (!open || !campaign) return null
  const rate = campaign.rating || {}

  const submit = async () => {
    if (rating < 1) {
      setError('Choose a star rating first.')
      return
    }
    setBusy(true)
    setError('')
    try {
      const res = await fetch(campaign.rateApi || '', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json', Accept: 'application/json' },
        credentials: 'same-origin',
        body: JSON.stringify({
          rating,
          comment: comment.trim(),
          version: campaign.version,
        }),
      })
      const json = await res.json().catch(() => null)
      if (!json || json.status !== 'success') {
        setError((json && json.message) || 'Could not save rating.')
        return
      }
      onSubmitted()
    } catch (e) {
      setError(e.message || 'Network error')
    } finally {
      setBusy(false)
    }
  }

  return (
    <div className="sm-modal-backdrop sm-modal-backdrop--rate" role="presentation">
      <div
        className="sm-modal sm-modal--rate"
        role="dialog"
        aria-modal="true"
        aria-labelledby="sm-mail-rate-title"
      >
        <div className="sm-modal-kicker">Quick feedback</div>
        <h2 id="sm-mail-rate-title" className="sm-modal-title">
          {rate.title || 'How was the Mail update?'}
        </h2>
        <p className="sm-modal-body">{rate.body}</p>
        <div className="sm-stars" role="group" aria-label="Star rating">
          {[1, 2, 3, 4, 5].map((n) => {
            const active = (hover || rating) >= n
            return (
              <button
                key={n}
                type="button"
                className={`sm-star${active ? ' is-active' : ''}`}
                aria-label={`${n} star${n === 1 ? '' : 's'}`}
                aria-pressed={rating === n}
                disabled={busy}
                onMouseEnter={() => setHover(n)}
                onMouseLeave={() => setHover(0)}
                onFocus={() => setHover(n)}
                onBlur={() => setHover(0)}
                onClick={() => setRating(n)}
              >
                <Star
                  className="sm-star-icon"
                  strokeWidth={1.75}
                  fill={active ? 'currentColor' : 'none'}
                  aria-hidden="true"
                />
              </button>
            )
          })}
        </div>
        <textarea
          className="sm-modal-textarea"
          rows={3}
          placeholder="Optional comment"
          value={comment}
          disabled={busy}
          onChange={(e) => setComment(e.target.value)}
        />
        {error ? <p className="sm-modal-error">{error}</p> : null}
        <div className="sm-modal-actions sm-modal-actions--rate">
          <button type="button" className="sm-modal-btn sm-modal-btn--ghost" onClick={onSkip} disabled={busy}>
            {rate.skip || 'Not now'}
          </button>
          <button type="button" className="sm-modal-btn sm-modal-btn--primary" onClick={submit} disabled={busy}>
            {busy ? 'Saving\u2026' : rate.submit || 'Submit rating'}
          </button>
        </div>
      </div>
    </div>
  )
}

export default function SelectModulePage() {
  const cfg = getConfig()
  const companyName = cfg.companyName || 'Company'
  const logoUrl = cfg.logoUrl || ''
  const homeUrl = cfg.homeUrl || '#'
  const logoutUrl = cfg.logoutUrl || 'logout.php'
  const statusUrl = cfg.statusUrl || ''
  const showStatus = Boolean(cfg.showStatus)
  const enabledLabels = Array.isArray(cfg.enabledModuleLabels) ? cfg.enabledModuleLabels : []
  const modules = Array.isArray(cfg.modules) ? cfg.modules : []
  const mailUpdate = cfg.mailUpdate && typeof cfg.mailUpdate === 'object' ? cfg.mailUpdate : null
  const trialGuide = cfg.trialGuide && typeof cfg.trialGuide === 'object' ? cfg.trialGuide : null
  const desktopAppDownloadUrl = cfg.desktopAppDownloadUrl || ''
  const showDesktopAppDownload = Boolean(cfg.showDesktopAppDownload && desktopAppDownloadUrl)
  const initialPoReminders = Array.isArray(cfg.poReminders) ? cfg.poReminders : []
  const notificationCount = Math.max(0, Number(cfg.notificationCount) || 0)
  const notifBellRef = useRef(null)
  const enabledPreview = enabledLabels.slice(0, 4).join(', ')
  const enabledMore = enabledLabels.length > 4

  const version = mailUpdate?.version || ''
  const userId = Number(cfg.userId) || mailUpdate?.userId || 0

  const [showTrialGuide, setShowTrialGuide] = useState(Boolean(trialGuide?.active))
  const [showGuide, setShowGuide] = useState(false)
  const [showRate, setShowRate] = useState(false)
  const [rateDone, setRateDone] = useState(false)
  const [poReminderCount, setPoReminderCount] = useState(initialPoReminders.length)
  const [showNotifTip, setShowNotifTip] = useState(false)

  useEffect(() => {
    if (showTrialGuide || showGuide || showRate) return undefined
    if (notificationCount < 1) return undefined
    if (dismissedNotifCount(userId) >= notificationCount) return undefined
    const t = window.setTimeout(() => setShowNotifTip(true), 400)
    return () => window.clearTimeout(t)
  }, [showTrialGuide, showGuide, showRate, userId, notificationCount])

  const dismissNotifTip = () => {
    markNotifTipSeen(userId, notificationCount)
    setShowNotifTip(false)
  }

  useEffect(() => {
    window.ultitechPoRemindBadgeRefresh = (count) => {
      setPoReminderCount(Math.max(0, Number(count) || 0))
    }
    return () => {
      try {
        delete window.ultitechPoRemindBadgeRefresh
      } catch {
        window.ultitechPoRemindBadgeRefresh = undefined
      }
    }
  }, [])

  useEffect(() => {
    if (showTrialGuide) return
    if (!mailUpdate?.active) return
    const rated = readFlag('rated', version, userId)
    const guided = readFlag('guideline', version, userId)
    const askRate = Boolean(mailUpdate?.rating?.ask) && !rated

    if (askRate) {
      setShowRate(true)
      setShowGuide(false)
      return
    }
    if (!guided && !rated) {
      setShowGuide(true)
    }
  }, [mailUpdate, version, userId, showTrialGuide])

  useEffect(() => {
    if (!showTrialGuide) return undefined
    // Drop ?welcome=1 from the URL so refresh does not reopen the guide forever.
    try {
      const url = new URL(window.location.href)
      if (url.searchParams.has('welcome')) {
        url.searchParams.delete('welcome')
        const next = url.pathname + (url.searchParams.toString() ? `?${url.searchParams}` : '') + url.hash
        window.history.replaceState({}, '', next)
      }
    } catch (e) {
      /* ignore */
    }
    return undefined
  }, [showTrialGuide])

  useEffect(() => {
    if (!rateDone) return undefined
    const t = window.setTimeout(() => setRateDone(false), 3200)
    return () => window.clearTimeout(t)
  }, [rateDone])

  const mailHref = useMemo(() => {
    const mailMod = modules.find((m) => m.id === 'email')
    if (mailMod?.href) return mailMod.href
    if (mailUpdate?.mailHref) return mailUpdate.mailHref
    return '#'
  }, [mailUpdate, modules])

  const dismissGuide = () => {
    writeFlag('guideline', version, userId)
    setShowGuide(false)
  }

  const reviewMail = () => {
    writeFlag('guideline', version, userId)
    setShowGuide(false)
    if (/^https?:\/\//i.test(mailHref)) {
      window.open(mailHref, '_blank', 'noopener,noreferrer')
      return
    }
    window.location.href = mailHref
  }

  const skipRate = () => {
    writeFlag('rated', version, userId)
    setShowRate(false)
    setRateDone(true)
  }

  const onRated = () => {
    writeFlag('rated', version, userId)
    writeFlag('guideline', version, userId)
    setShowRate(false)
    setRateDone(true)
  }

  return (
    <div className="sm-page">
      <header className="sm-topbar">
        <a href={homeUrl} className="sm-logo-link" title={companyName}>
          {logoUrl ? (
            <img
              src={logoUrl}
              alt={companyName}
              className="sm-logo-img"
              onError={(e) => {
                e.currentTarget.remove()
              }}
            />
          ) : null}
          <span className="sm-logo-name">{companyName}</span>
        </a>

        <div className="sm-topbar-right">
          <span className="sm-chip">
            <strong>{companyName}</strong>
            {enabledPreview ? ` ? ${enabledPreview}${enabledMore ? '...' : ''}` : null}
          </span>
          <button
            type="button"
            id="sm-po-notify-bell"
            ref={notifBellRef}
            className={`sm-po-notify${notificationCount > 0 ? ' has-notifs' : ''}${poReminderCount > 0 ? ' has-unread' : ''}`}
            title={
              notificationCount > 0
                ? `${notificationCount} notification${notificationCount === 1 ? '' : 's'}`
                : 'Notifications'
            }
            aria-label={
              notificationCount > 0
                ? `${notificationCount} notification${notificationCount === 1 ? '' : 's'}`
                : 'Notifications'
            }
            onClick={() => {
              dismissNotifTip()
              if (poReminderCount > 0 && notificationCount < 1 && typeof window.ultitechShowPoVerifyReminder === 'function') {
                window.ultitechShowPoVerifyReminder()
                return
              }
              const url = typeof cfg.notificationsUrl === 'string' ? cfg.notificationsUrl : ''
              if (url) {
                window.location.href = url
              }
            }}
          >
            <span className="sm-po-notify-inner" aria-hidden="true">
              <Bell className="sm-po-notify-bell-icon" size={18} strokeWidth={2} />
              {notificationCount > 0 ? (
                <>
                  <span className="sm-po-notify-dot" aria-hidden="true" />
                  <span className="sm-po-notify-count">
                    {notificationCount > 99 ? '99+' : notificationCount}
                  </span>
                </>
              ) : poReminderCount > 0 ? (
                <span className="sm-po-notify-badge">
                  {poReminderCount > 99 ? '99+' : poReminderCount}
                </span>
              ) : null}
            </span>
          </button>
          {showNotifTip ? (
            <NotificationTip anchorRef={notifBellRef} count={notificationCount} onDismiss={dismissNotifTip} />
          ) : null}
          {showStatus && statusUrl ? (
            <a href={statusUrl} className="sm-status-btn">
              <Server size={10} aria-hidden="true" /> Status
            </a>
          ) : null}
          <a href={logoutUrl} className="sm-logout">Log Out</a>
        </div>
      </header>

      <main className="sm-container">
        <div className="sm-grid">
          {modules.map((mod) => (
            <a
              key={mod.id}
              href={mod.href}
              className={`sm-card${Number(mod.count) > 0 ? ' sm-card--has-count' : ''}`}
              style={{ '--module-glow-color': mod.color || '#111' }}
              {...(mod.external || /^https?:\/\//i.test(String(mod.href || ''))
                ? { target: '_blank', rel: 'noopener noreferrer' }
                : {})}
              onClick={() => {
                if (mod.id === 'email' && mailUpdate?.active) {
                  writeFlag('guideline', version, userId)
                }
              }}
            >
              {mod.badge ? (
                mod.badgeHref ? (
                  <span
                    role="link"
                    tabIndex={0}
                    className={`sm-badge${mod.badgeKind === 'count' ? ' sm-badge--count' : ''}`}
                    title={mod.badgeTitle || 'Needs your action'}
                    onClick={(e) => {
                      e.preventDefault()
                      e.stopPropagation()
                      window.location.href = mod.badgeHref
                    }}
                    onKeyDown={(e) => {
                      if (e.key === 'Enter' || e.key === ' ') {
                        e.preventDefault()
                        e.stopPropagation()
                        window.location.href = mod.badgeHref
                      }
                    }}
                  >
                    {mod.badgeKind === 'count' && Number(mod.badge) > 99 ? '99+' : mod.badge}
                  </span>
                ) : (
                  <span
                    className={`sm-badge${mod.id === 'email' ? ' sm-badge--mail' : ''}`}
                    title={mod.badgeTitle || 'Recently updated'}
                  >
                    {mod.badge}
                  </span>
                )
              ) : null}
              {Number(mod.count) > 0 ? (
                  <span
                    className={`sm-count${Number(mod.count) > 99 ? ' sm-count--wide' : ''}${mod.countHref ? ' sm-count--link' : ''}`}
                    title={mod.countTitle || ''}
                    aria-label={mod.countTitle || `${mod.count} new`}
                    {...(mod.countHref
                      ? {
                          role: 'link',
                          tabIndex: 0,
                          onClick: (e) => {
                            e.preventDefault()
                            e.stopPropagation()
                            window.location.href = mod.countHref
                          },
                          onKeyDown: (e) => {
                            if (e.key === 'Enter' || e.key === ' ') {
                              e.preventDefault()
                              e.stopPropagation()
                              window.location.href = mod.countHref
                            }
                          },
                        }
                      : {})}
                  >
                    {Number(mod.count) > 99 ? '99+' : mod.count}
                  </span>
                ) : null}
              <span className="sm-icon-wrap">
                <ModuleIcon name={mod.icon} color={mod.color || '#111'} />
              </span>
              <span className="sm-label">{mod.label}</span>
              <span className="sm-desc">{mod.desc}</span>
            </a>
          ))}
        </div>
      </main>

      {rateDone ? (
        <div className="sm-toast" role="status">
          Thanks. Your Mail feedback was saved.
        </div>
      ) : null}

      <MailGuidelineModal
        open={showGuide && !showTrialGuide}
        campaign={mailUpdate}
        onDismiss={dismissGuide}
        onReview={reviewMail}
      />
      <MailRatingModal
        open={showRate && !showTrialGuide}
        campaign={mailUpdate}
        onSkip={skipRate}
        onSubmitted={onRated}
      />
      <TrialGuidelineModal
        open={showTrialGuide}
        guide={trialGuide}
        onDismiss={() => setShowTrialGuide(false)}
      />

      {showDesktopAppDownload ? (
        <a
          href={desktopAppDownloadUrl}
          className="sm-desktop-download"
          title="Download UltiTech ERP for Windows"
        >
          <Monitor className="sm-desktop-download-icon" strokeWidth={1.75} aria-hidden="true" />
          <span className="sm-desktop-download-text">Desktop app</span>
          <Download className="sm-desktop-download-arrow" strokeWidth={2} aria-hidden="true" />
        </a>
      ) : null}
    </div>
  )
}
