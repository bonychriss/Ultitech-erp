import { useCallback, useEffect, useRef, useState } from 'react'
import { downloadVoucherPdf, printVoucher } from '../utils/pdf.js'
import { CFG } from '../config.js'
import { showPayablesNotification } from '../payables-notification.js'
import { fmtMoney } from '../utils/format.js'

export default function VoucherActions({
  data,
  onMarkPaid,
  onApprove,
  onAdminAction,
  onMarkPosted,
}) {
  const [open, setOpen] = useState(false)
  const [dlState, setDlState] = useState('idle')
  const [notifyState, setNotifyState] = useState('idle')
  const [sendingPayable, setSendingPayable] = useState(false)
  const menuRef = useRef(null)

  const { voucher, permissions, actions, userPendingApprovals, pendingCount, notifyTarget, shareUrl, status } = data

  const handleSendToPayables = useCallback(async () => {
    if (sendingPayable) return
    setSendingPayable(true)
    try {
      const body = new URLSearchParams({ voucher_id: String(voucher.id), csrf_token: actions.csrfToken })
      const response = await fetch(actions.sendToPayablesUrl, { method: 'POST', credentials: 'same-origin', headers: { Accept: 'application/json' }, body })
      if (!response.headers.get('content-type')?.includes('application/json')) {
        throw new Error('The server returned an unexpected response. Refresh the page and try again.')
      }
      const result = await response.json()
      if (!response.ok || !result.ok || !result.message) {
        throw new Error(result.error || result.message || 'Could not send this voucher to Payables.')
      }
      setOpen(false)
      showPayablesNotification(result.message)
    } catch (error) {
      const message = error instanceof Error ? error.message : 'Could not send this voucher to Payables.'
      if (window.Swal) window.Swal.fire('Send to Payables', message, 'error')
      else window.alert(message)
    } finally {
      setSendingPayable(false)
    }
  }, [actions.csrfToken, actions.sendToPayablesUrl, sendingPayable, voucher.id])

  useEffect(() => {
    function onDocClick(e) {
      if (!menuRef.current) return
      if (!menuRef.current.contains(e.target)) setOpen(false)
    }
    document.addEventListener('click', onDocClick)
    return () => document.removeEventListener('click', onDocClick)
  }, [])

  const handleDownload = useCallback(async (e) => {
    e.preventDefault()
    if (dlState === 'loading') return
    setDlState('loading')
    try {
      await downloadVoucherPdf(voucher.voucher_no)
      setDlState('success')
      setTimeout(() => { setDlState('idle') }, 2000)
    } catch {
      setDlState('error')
      setTimeout(() => { setDlState('idle') }, 2500)
    }
  }, [dlState, voucher.voucher_no])

  const handleShareWhatsApp = useCallback((e) => {
    e.preventDefault()
    const viewUrl = window.location.href.split('#')[0]
    const amount = fmtMoney(voucher.total_amount, voucher.currency || 'TZS')
    const lines = [
      'Voucher Details',
      `Voucher No: ${voucher.voucher_no || voucher.id || ''}`,
      `Payee: ${voucher.payee_name || 'N/A'}`,
      `Amount: ${amount}`,
    ]
    if (status?.label) {
      lines.push(`Status: ${status.label}`)
    }
    lines.push(`Details: ${viewUrl}`)
    const href = `https://wa.me/?text=${encodeURIComponent(lines.join('\n'))}`
    setOpen(false)
    window.open(href, '_blank', 'noopener,noreferrer')
  }, [status?.label, voucher.currency, voucher.id, voucher.payee_name, voucher.total_amount, voucher.voucher_no])

  const handleNotify = useCallback(async (e) => {
    e.preventDefault()
    if (!notifyTarget || notifyState === 'loading') return
    setNotifyState('loading')
    try {
      const res = await fetch(CFG.notifyUrl, {
        method: 'POST',
        credentials: 'same-origin',
        headers: { 'Content-Type': 'application/json', Accept: 'application/json' },
        body: JSON.stringify({ voucher_id: voucher.id }),
      })
      const json = await res.json().catch(() => ({}))
      if (json.ok && json.sent) {
        setNotifyState('success')
        if (window.Swal) {
          window.Swal.fire({
            toast: true,
            position: 'top-end',
            icon: 'success',
            title: json.message || `Notified ${notifyTarget.role}`,
            showConfirmButton: false,
            timer: 2800,
          })
        }
        setTimeout(() => setNotifyState('idle'), 2200)
        setOpen(false)
        return
      }
      const fallback = json.fallback_link || notifyTarget.link
      if (fallback) {
        window.open(fallback, '_blank', 'noopener,noreferrer')
        setNotifyState('idle')
        setOpen(false)
        return
      }
      setNotifyState('error')
      if (window.Swal) {
        window.Swal.fire('WhatsApp', json.error || 'Could not send notification', 'error')
      }
      setTimeout(() => setNotifyState('idle'), 2500)
    } catch {
      if (notifyTarget.link) {
        window.open(notifyTarget.link, '_blank', 'noopener,noreferrer')
        setNotifyState('idle')
        setOpen(false)
        return
      }
      setNotifyState('error')
      setTimeout(() => setNotifyState('idle'), 2500)
    }
  }, [notifyTarget, notifyState, voucher.id])

  const mainApproval = userPendingApprovals[0]
  const pairKeys = ['applicant', 'department manager']
  const pairPending = userPendingApprovals.filter((u) => {
    const key = String(u.role_key || u.role || '').toLowerCase().trim()
    return pairKeys.includes(key)
  })
  const signingApplicantAndDept = pairPending.length >= 2 && pairKeys.includes(String(mainApproval?.role_key || mainApproval?.role || '').toLowerCase().trim())
  const rolesStr = signingApplicantAndDept
    ? 'Applicant & Department Manager'
    : userPendingApprovals.map((u) => u.role).join(', ')
  const isGmFinalApproval = !!mainApproval?.is_final_approval

  return (
    <div className="vv-header-actions no-print" ref={menuRef}>
      <div className="vv-actions-dropdown">
        <button
          type="button"
          className="vv-actions-btn dropdown-btn-actions"
          onClick={() => setOpen((v) => !v)}
          aria-haspopup="true"
          aria-expanded={open}
        >
          <i className="fas fa-ellipsis-v" aria-hidden="true" /> Actions
        </button>
        <div className={`vv-actions-menu${open ? ' show-dropdown' : ''}`}>
          <a
            href="#"
            className="dropdown-item"
            onClick={handleDownload}
            aria-disabled={dlState === 'loading'}
          >
            {dlState === 'loading' ? (
              <><i className="fas fa-spinner fa-spin" aria-hidden="true" /> Preparing PDF...</>
            ) : dlState === 'success' ? (
              <><i className="fas fa-check" aria-hidden="true" /> Downloaded</>
            ) : dlState === 'error' ? (
              <><i className="fas fa-exclamation-circle" aria-hidden="true" /> Download failed</>
            ) : (
              <><i className="fas fa-download" aria-hidden="true" /> Download PDF</>
            )}
          </a>

          <button type="button" className="dropdown-item" onClick={() => { printVoucher(); setOpen(false) }}>
            <i className="fas fa-print" aria-hidden="true" /> Print
          </button>

          <button type="button" className="dropdown-item dropdown-item--success" onClick={handleShareWhatsApp}>
            <i className="fab fa-whatsapp" aria-hidden="true" /> Share via WhatsApp
          </button>

          <a
            href={actions.backUrl}
            className="dropdown-item erp-nav-back-ignore"
            onClick={(e) => {
              e.preventDefault()
              if (actions.returnFinance || actions.fromPurchases) {
                window.location.href = actions.backUrl
                return
              }
              if (window.erpNavBack && typeof window.erpNavBack.go === 'function') {
                if (window.erpNavBack.go(actions.backUrl)) return
              }
              window.location.href = actions.backUrl
            }}
          >
            <i className="fas fa-arrow-left" aria-hidden="true" /> {actions.backLabel || 'Back'}
          </a>

          {permissions.canEdit && (
            <a href={actions.editHref} className="dropdown-item">
              <i className="fas fa-edit" aria-hidden="true" /> Edit
            </a>
          )}

          {permissions.canSendToPayables && (
            <button type="button" className="dropdown-item" onClick={handleSendToPayables} disabled={sendingPayable}>
              <i className="fas fa-file-invoice-dollar" aria-hidden="true" /> {sendingPayable ? 'Sending...' : 'Send to Payables'}
            </button>
          )}

          {permissions.canMarkPaid && (
            <button type="button" className="dropdown-item dropdown-item--success" onClick={() => { onMarkPaid(); setOpen(false) }}>
              <i className="fas fa-check-circle" aria-hidden="true" /> Mark Paid
            </button>
          )}

          {permissions.canPost && (
            <button type="button" className="dropdown-item" onClick={() => { onMarkPosted(); setOpen(false) }}>
              <i className="fas fa-lock" aria-hidden="true" /> Mark Posted
            </button>
          )}

          {mainApproval && (
            <button
              type="button"
              className="dropdown-item dropdown-item--primary"
              onClick={() => { onApprove(mainApproval, rolesStr); setOpen(false) }}
            >
              <i className="fas fa-thumbs-up" aria-hidden="true" />
              {isGmFinalApproval
                ? 'Approve as General Manager'
                : signingApplicantAndDept
                  ? 'Approve as Applicant & Department Manager'
                  : `Approve ${userPendingApprovals.length > 1 ? 'All Roles' : ''}`}
            </button>
          )}

          {permissions.canFinalApprove && !permissions.blockFinalApproveOnConfirming && (
            <button type="button" className="dropdown-item dropdown-item--success" onClick={() => { onAdminAction('approved'); setOpen(false) }}>
              <i className="fas fa-check-double" aria-hidden="true" /> Final Approve
            </button>
          )}

          {permissions.canReject && (
            <button type="button" className="dropdown-item dropdown-item--danger" onClick={() => { onAdminAction('rejected'); setOpen(false) }}>
              <i className="fas fa-times-circle" aria-hidden="true" /> Reject
            </button>
          )}

          {pendingCount > 0 && (
            <div className="dropdown-item dropdown-item--muted dropdown-item--pending">
              <i className="fas fa-clock" aria-hidden="true" /> {pendingCount} Pending
            </div>
          )}

          {notifyTarget && (
            <button
              type="button"
              className="dropdown-item dropdown-item--success"
              onClick={handleNotify}
              disabled={notifyState === 'loading'}
            >
              {notifyState === 'loading' ? (
                <><i className="fas fa-spinner fa-spin" aria-hidden="true" /> Sending WhatsApp...</>
              ) : notifyState === 'success' ? (
                <><i className="fas fa-check" aria-hidden="true" /> Sent to {notifyTarget.role}</>
              ) : (
                <><i className="fab fa-whatsapp" aria-hidden="true" /> Notify {notifyTarget.role}</>
              )}
            </button>
          )}

          {shareUrl && (
            <a href={shareUrl} target="_blank" rel="noopener noreferrer" className="dropdown-item dropdown-item--success">
              <i className="fab fa-whatsapp" aria-hidden="true" /> Send to Group
            </a>
          )}
        </div>
      </div>
    </div>
  )
}
