import { useEffect, useRef, useState } from 'react'

function cfg() {
  return window.__AI_ASSISTANT__ || {}
}

function storageKey() {
  const data = cfg()
  return 'ultitech-ai-assistant-' + (data.module || 'general')
}

function startersFor(module) {
  if (module === 'petty_cash') {
    return ['Open the cash book', 'What needs attention today?', 'Which invoices are overdue?']
  }
  return ['What needs attention today?', 'Which invoices are overdue?', 'Create an invoice']
}

function speakReply(text) {
  const value = String(text || '').trim()
  if (!value || !window.speechSynthesis) return
  window.speechSynthesis.cancel()
  const utterance = new SpeechSynthesisUtterance(value)
  utterance.lang = 'en-US'
  utterance.rate = 1
  window.speechSynthesis.speak(utterance)
}

async function postAsk(message) {
  const data = cfg()
  const body = new URLSearchParams()
  body.set('action', 'ask')
  body.set('csrf', data.csrf || '')
  body.set('message', message)
  const res = await fetch(data.apiUrl, {
    method: 'POST',
    credentials: 'same-origin',
    headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
    body: body.toString(),
  })
  return res.json()
}

function money(value) {
  const n = Number(value) || 0
  return n.toLocaleString(undefined, { maximumFractionDigits: 2 })
}

function formatTime(value) {
  if (!value) return ''
  return new Date(value).toLocaleTimeString([], { hour: 'numeric', minute: '2-digit' })
}

function greetingParts(text) {
  const match = String(text || '').match(/^(Good (?:morning|afternoon|evening), [^.!?]+[.!?])\s*(.*)$/i)
  return match ? { greeting: match[1], rest: match[2] } : null
}

function emphasizeMetrics(text) {
  const parts = String(text || '').split(/(TZS\s+[\d,.]+(?:\s?[KMB])?|\b\d+(?:,\d{3})*(?:\.\d+)?(?:\s+days?)?\b)/gi)
  return parts.map((part, index) => (
    index % 2 === 1 ? <strong key={index}>{part}</strong> : part
  ))
}

function buildTable(reply) {
  if (reply.table && Array.isArray(reply.table.columns) && Array.isArray(reply.table.rows)) return reply.table
  const invoices = (reply.invoices || []).filter((invoice) => invoice && invoice.invoice_number)
  if (invoices.length < 2) return null
  return {
    columns: ['Invoice', 'Customer', 'Due date', 'Days overdue', 'Balance due'],
    rows: invoices.map((invoice) => [
      invoice.invoice_number,
      invoice.customer_name || '',
      invoice.due_date || '',
      Number(invoice.days_overdue) > 0 ? String(invoice.days_overdue) : '-',
      money(invoice.balance_due),
    ]),
  }
}

function buildChart(reply) {
  if (reply.chart && Array.isArray(reply.chart.labels) && Array.isArray(reply.chart.values)) return reply.chart
  const invoices = (reply.invoices || []).filter((invoice) => invoice && Number(invoice.balance_due) > 0)
  if (invoices.length < 2) return null
  return {
    title: 'Balance due by invoice',
    labels: invoices.map((invoice) => invoice.invoice_number + ' - ' + (invoice.customer_name || '')),
    values: invoices.map((invoice) => Number(invoice.balance_due)),
  }
}

function safeImageUrl(url) {
  const value = String(url || '')
  return /^(https?:\/\/|\/(?!\/)|data:image\/(png|jpe?g|gif|webp);)/i.test(value) ? value : ''
}

function AssistantBody({ reply }) {
  if (!reply) return null
  if (reply.pending) {
    return (
      <div className="gpt-dots" aria-label="Working">
        <span /><span /><span />
      </div>
    )
  }
  const links = []
  ;(reply.actions || []).forEach((action) => {
    if (action && action.url) links.push({ href: action.url, label: action.label || 'Open' })
  })
  ;(reply.invoices || []).forEach((invoice) => {
    if (invoice && invoice.view_url) {
      links.push({ href: invoice.view_url, label: 'View ' + (invoice.invoice_number || 'invoice') })
    }
  })
  const table = buildTable(reply)
  const chart = buildChart(reply)
  const greeting = greetingParts(reply.text)
  const maxValue = chart ? Math.max(...chart.values.map((v) => Number(v) || 0), 1) : 1
  const images = (reply.images || []).map((img) => ({ src: safeImageUrl(img && img.url), alt: (img && img.alt) || '' })).filter((img) => img.src)
  return (
    <>
      {greeting ? (
        <div className="gpt-reply-intro">
          <strong>{greeting.greeting}</strong>
          {greeting.rest ? <p>{greeting.rest}</p> : null}
        </div>
      ) : reply.text ? <p className="gpt-reply-text">{reply.text}</p> : null}
      {reply.facts ? (
        <div className="gpt-facts" role="note">
          <span className="gpt-facts-icon" aria-hidden="true">i</span>
          <p>{emphasizeMetrics(reply.facts)}</p>
        </div>
      ) : null}
      {reply.analysis ? <p className="gpt-analysis">{reply.analysis}</p> : null}
      {table ? (
        <div className="gpt-table-wrap">
          <table className="gpt-table">
            <thead>
              <tr>{table.columns.map((col, i) => <th key={i}>{col}</th>)}</tr>
            </thead>
            <tbody>
              {table.rows.map((row, r) => (
                <tr key={r}>{row.map((cell, c) => <td key={c}>{String(cell)}</td>)}</tr>
              ))}
            </tbody>
          </table>
        </div>
      ) : null}
      {chart ? (
        <div className="gpt-chart">
          {chart.title ? <div className="gpt-chart-title">{chart.title}</div> : null}
          {chart.labels.map((label, i) => {
            const value = Number(chart.values[i]) || 0
            return (
              <div className="gpt-bar-row" key={i}>
                <div className="gpt-bar-label">{label}</div>
                <div className="gpt-bar-track"><div className="gpt-bar" style={{ width: Math.max(2, (value / maxValue) * 100) + '%' }} /></div>
                <div className="gpt-bar-value">{money(value)}</div>
              </div>
            )
          })}
        </div>
      ) : null}
      {images.map((img, i) => <img key={i} className="gpt-image" src={img.src} alt={img.alt} />)}

      {links.length ? (
        <div className="gpt-links">
          {links.map((link, index) => (
            <a
              key={link.href + link.label}
              className={`gpt-action${index === links.length - 1 ? ' gpt-action-primary' : ''}`}
              href={link.href}
            >
              <span>{link.label}</span>
              {index === links.length - 1 ? (
                <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round" strokeLinejoin="round" aria-hidden="true">
                  <path d="M14 3h7v7" />
                  <path d="M10 14 21 3" />
                  <path d="M21 14v6a1 1 0 0 1-1 1H4a1 1 0 0 1-1-1V4a1 1 0 0 1 1-1h6" />
                </svg>
              ) : (
                <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="1.8" strokeLinecap="round" strokeLinejoin="round" aria-hidden="true">
                  <path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z" />
                  <path d="M14 2v6h6M8 13h8M8 17h8" />
                </svg>
              )}
            </a>
          ))}
        </div>
      ) : null}
    </>
  )
}

export default function App() {
  const data = cfg()
  const rawName = String(data.firstName || '').trim()
  const name = /^(system|admin|user|there)$/i.test(rawName) ? '' : rawName
  const [thread, setThread] = useState(() => {
    try {
      const saved = JSON.parse(sessionStorage.getItem(storageKey()) || '[]')
      return Array.isArray(saved) ? saved.filter((item) => item && !item.pending) : []
    } catch {
      return []
    }
  })
  const [message, setMessage] = useState('')
  const [listening, setListening] = useState(false)
  const [busy, setBusy] = useState(false)
  const scroller = useRef(null)

  useEffect(() => {
    const node = scroller.current
    if (node) node.scrollTop = node.scrollHeight
    const keep = thread.filter((item) => !item.pending)
    sessionStorage.setItem(storageKey(), JSON.stringify(keep))
  }, [thread])

  const ask = (text, voiced) => {
    const value = String(text || '').trim()
    if (!value || busy) return
    setBusy(true)
    setMessage('')
    const sentAt = Date.now()
    setThread((prev) => [
      ...prev.filter((item) => !item.pending),
      { role: 'user', text: value, createdAt: sentAt },
      { role: 'agent', pending: true },
    ])
    postAsk(value)
      .then((result) => {
        const reply = !result || !result.ok
          ? { text: (result && result.error) || 'I could not read ERP data for this company.' }
          : (result.reply || { text: 'I could not read ERP data for this company.' })
        setThread((prev) => {
          const next = prev.filter((item) => !item.pending)
          next.push({ role: 'agent', reply, createdAt: Date.now() })
          return next
        })
        if (voiced) speakReply(reply.text)
        const nextUrl = String(reply.navigate || '')
        if (nextUrl.startsWith('/') && !nextUrl.startsWith('//')) {
          window.location.assign(nextUrl)
        }
      })
      .catch(() => {
        setThread((prev) => {
          const next = prev.filter((item) => !item.pending)
          next.push({ role: 'agent', reply: { text: 'I could not read ERP data for this company.' }, createdAt: Date.now() })
          return next
        })
      })
      .finally(() => setBusy(false))
  }

  const listen = () => {
    const Speech = window.SpeechRecognition || window.webkitSpeechRecognition
    if (!Speech) {
      setThread((prev) => [...prev, { role: 'agent', reply: { text: 'This browser cannot listen. Type the command in the message box.' }, createdAt: Date.now() }])
      return
    }
    const recognition = new Speech()
    recognition.lang = 'en-US'
    recognition.interimResults = false
    recognition.onstart = () => {
      window.speechSynthesis?.cancel()
      setListening(true)
    }
    recognition.onend = () => setListening(false)
    recognition.onerror = (event) => {
      setListening(false)
      if (event.error === 'not-allowed' || event.error === 'audio-capture' || event.error === 'no-speech') {
        setThread((prev) => [...prev, { role: 'agent', reply: { text: 'I could not hear a command. Try again, or type it.' }, createdAt: Date.now() }])
      }
    }
    recognition.onresult = (event) => {
      const said = String(event.results?.[0]?.[0]?.transcript || '').trim()
      if (said) {
        setMessage(said)
        ask(said, true)
      }
    }
    recognition.start()
  }

  const empty = thread.length === 0

  return (
    <div className="gpt-app">
      <div className="gpt-scroll" ref={scroller}>
        <div className="gpt-column">
          {!empty ? (
            <div className="gpt-toolbar">
              <button
                type="button"
                className="gpt-new"
                onClick={() => {
                  sessionStorage.removeItem(storageKey())
                  setThread([])
                }}
              >
                New chat
              </button>
            </div>
          ) : null}
          {empty ? (
            <div className="gpt-empty">
              <h1>How can I help you today{name ? `, ${name}` : ''}?</h1>
              <div className="gpt-starters">
                {startersFor(data.module).map((prompt) => (
                  <button key={prompt} type="button" onClick={() => ask(prompt, false)}>{prompt}</button>
                ))}
              </div>
            </div>
          ) : (
            <div className="gpt-thread">
              {thread.map((item, index) => (
                item.role === 'user' ? (
                  <div className="gpt-row user" key={index}>
                    <div className="gpt-user">
                      <div className="gpt-user-text">{item.text}</div>
                      {item.createdAt ? (
                        <div className="gpt-user-meta">
                          <time>{formatTime(item.createdAt)}</time>
                          <svg width="17" height="14" viewBox="0 0 18 14" fill="none" aria-label="Sent">
                            <path d="m1.5 7 3.2 3.2L11 3.8M7.2 7l3.2 3.2 6.1-6.4" stroke="currentColor" strokeWidth="1.8" strokeLinecap="round" strokeLinejoin="round" />
                          </svg>
                        </div>
                      ) : null}
                    </div>
                    <div className="gpt-user-avatar" aria-hidden="true">
                      <svg width="28" height="28" viewBox="0 0 24 24" fill="currentColor">
                        <path d="M12 12a5 5 0 1 0 0-10 5 5 0 0 0 0 10Zm0 2c-5.2 0-9 2.7-9 6.2 0 .9.7 1.6 1.6 1.6h14.8c.9 0 1.6-.7 1.6-1.6 0-3.5-3.8-6.2-9-6.2Z" />
                      </svg>
                    </div>
                  </div>
                ) : (
                  <div className="gpt-row" key={index}>
                    <div className="gpt-assistant">
                      <div className="gpt-mark" aria-hidden="true">
                        <svg width="32" height="32" viewBox="0 0 24 24" fill="currentColor">
                          <path d="M12 2l1.6 6.2L20 10l-6.4 1.8L12 18l-1.6-6.2L4 10l6.4-1.8L12 2z" />
                        </svg>
                      </div>
                      <div className="gpt-body">
                        <AssistantBody reply={item.pending ? { pending: true } : item.reply} />
                        {!item.pending && item.createdAt ? <time className="gpt-agent-time">{formatTime(item.createdAt)}</time> : null}
                      </div>
                    </div>
                  </div>
                )
              ))}
            </div>
          )}
        </div>
      </div>
      <div className="gpt-compose-wrap">
        <form
          className="gpt-compose"
          onSubmit={(event) => {
            event.preventDefault()
            ask(message, false)
          }}
        >
          <label className="visually-hidden" htmlFor="ai-message" style={{ position: 'absolute', width: 1, height: 1, overflow: 'hidden' }}>
            Message
          </label>
          <input
            id="ai-message"
            type="text"
            maxLength={500}
            placeholder="Message"
            autoComplete="off"
            value={message}
            onChange={(event) => setMessage(event.target.value)}
          />
          <button type="button" className={`gpt-icon${listening ? ' is-listening' : ''}`} onClick={listen} aria-label={listening ? 'Listening' : 'Listen'}>
            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="1.75" strokeLinecap="round" strokeLinejoin="round" aria-hidden="true">
              <rect x="9" y="3" width="6" height="11" rx="3" />
              <path d="M5 11a7 7 0 0 0 14 0" />
              <path d="M12 18v3" />
            </svg>
          </button>
          <button type="submit" className="gpt-send" disabled={!message.trim() || busy} aria-label="Ask">
            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round" strokeLinejoin="round" aria-hidden="true">
              <path d="M12 19V5" />
              <path d="m5 12 7-7 7 7" />
            </svg>
          </button>
        </form>
      </div>
    </div>
  )
}
