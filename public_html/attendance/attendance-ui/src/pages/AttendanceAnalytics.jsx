import React, { useEffect, useMemo, useRef, useState } from 'react';
import { postAttendanceAction } from '../api';
import '../attendance-analytics.css';

function initialsFromName(name) {
  const parts = String(name || '')
    .trim()
    .split(/\s+/)
    .filter(Boolean);
  if (!parts.length) return '?';
  if (parts.length === 1) return parts[0].slice(0, 2).toUpperCase();
  return `${parts[0][0]}${parts[parts.length - 1][0]}`.toUpperCase();
}

function formatShortDate(value) {
  if (!value) return '-';
  const d = new Date(`${value}T12:00:00`);
  if (Number.isNaN(d.getTime())) return String(value);
  return d.toLocaleDateString('en-US', { month: 'short', day: 'numeric', year: 'numeric' });
}

function BarChart({ labels = [], values = [], color = '#0284c7' }) {
  const max = Math.max(...values.map((v) => Number(v) || 0), 1);
  if (!labels.length) {
    return <div className="att-analytics-chart-empty">No data for this period.</div>;
  }
  return (
    <div className="att-analytics-bars" role="img" aria-label="Hours chart">
      {labels.map((label, idx) => {
        const value = Number(values[idx] || 0);
        const height = Math.max(4, Math.round((value / max) * 100));
        const shortLabel =
          String(label).length > 6
            ? new Date(`${label}T12:00:00`).toLocaleDateString('en-US', { month: 'short', day: 'numeric' })
            : label;
        return (
          <div className="att-analytics-bar-col" key={`${label}-${idx}`}>
            <div className="att-analytics-bar-value">{value ? value.toFixed(1) : ''}</div>
            <div className="att-analytics-bar-track">
              <div
                className="att-analytics-bar-fill"
                style={{ height: `${height}%`, background: color }}
                title={`${label}: ${value}h`}
              />
            </div>
            <div className="att-analytics-bar-label">{shortLabel}</div>
          </div>
        );
      })}
    </div>
  );
}

function csvEscape(value) {
  const str = value == null ? '' : String(value);
  if (/[",\n\r]/.test(str)) return `"${str.replace(/"/g, '""')}"`;
  return str;
}

function downloadTextFile(filename, content, mime = 'text/csv;charset=utf-8') {
  const blob = new Blob([content], { type: mime });
  const url = URL.createObjectURL(blob);
  const a = document.createElement('a');
  a.href = url;
  a.download = filename;
  document.body.appendChild(a);
  a.click();
  a.remove();
  URL.revokeObjectURL(url);
}

function buildAnalyticsExportRows({
  isTeam,
  metrics = {},
  employeeTotals = [],
  personalKpi = null,
  daily = null,
  weekly = null,
  rangeLabel = '',
  scopeLabel = '',
}) {
  const summaryRows = [
    ['Section', 'Metric', 'Value'],
    ['Summary', 'Scope', scopeLabel],
    ['Summary', 'Period', rangeLabel],
    ['Summary', 'Attendance rate', `${Number(metrics.attendanceRate || 0)}%`],
    ['Summary', 'Punctuality', `${Number(metrics.punctualityScore || 0)}%`],
    ['Summary', 'Late sign-ins', Number(metrics.lateDays || 0)],
    ['Summary', 'Early departures', Number(metrics.earlyOuts || 0)],
    ['Summary', 'Missed punches', Number(metrics.missedSignOuts || 0)],
    ['Summary', 'Avg hours/day', `${Number(metrics.avgHoursPerDay || 0)}h`],
    ['Summary', 'Total hours', `${Number(metrics.totalHours || 0)}h`],
    ['Summary', 'Weekday overtime', `${Number(metrics.weekdayOt || 0)}h`],
    ['Summary', 'Weekend / holiday OT', `${Number(metrics.weekendOt || 0)}h`],
    ['Summary', 'Undertime / deficit', `${Number(metrics.undertimeHours || 0)}h`],
    ['Summary', 'Total overtime', `${Number(metrics.totalOt || 0)}h`],
  ];

  if (isTeam) {
    summaryRows.push(
      ['Summary', 'Active members', Number(metrics.activeMembers || 0)],
      ['Summary', 'Team headcount', Number(metrics.teamHeadcount || 0)],
      ['Summary', 'Clock-ins', Number(metrics.presentDays || 0)],
      ['Summary', 'Expected slots', Number(metrics.expectedSlots || 0)]
    );
  } else {
    summaryRows.push(
      ['Summary', 'Present days', Number(metrics.presentDays || 0)],
      ['Summary', 'Working days', Number(metrics.workingDays || 0)],
      ['Summary', 'Longest streak', `${Number(metrics.longestStreak || 0)} days`],
      ['Summary', 'Current streak', `${Number(metrics.currentStreak || 0)} days`]
    );
  }

  const employeeRows = [['Section', 'Employee', 'Hours', 'KPI points', 'Punctuality %', 'Late sign-ins', 'Missed sign-outs', 'Attendance pts', 'Daily task pts', 'Weekly task pts']];
  if (isTeam) {
    employeeTotals.forEach((emp) => {
      const bd = emp.kpiBreakdown || {};
      employeeRows.push([
        'Employees',
        emp.name || '',
        Number(emp.hours || 0),
        Number(emp.kpiPoints || 0),
        emp.punctuality != null ? Number(emp.punctuality) : '',
        Number(emp.lateIns || 0),
        Number(emp.missedOuts || 0),
        Number(bd.attendance || 0),
        Number(bd.dailyTasks || 0),
        Number(bd.weeklyTasks || 0),
      ]);
    });
  }

  const personalRows = [['Section', 'Metric', 'Value']];
  if (!isTeam && personalKpi) {
    personalRows.push(
      ['Personal KPI', 'Total', `${Number(personalKpi.kpiPoints || 0)}/100`],
      ['Personal KPI', 'Grade', personalKpi.grade || ''],
      ['Personal KPI', 'Attendance', `${Number(personalKpi.kpiBreakdown?.attendance || 0)}/40`],
      ['Personal KPI', 'Daily tasks', `${Number(personalKpi.kpiBreakdown?.dailyTasks || 0)}/30`],
      ['Personal KPI', 'Weekly tasks', `${Number(personalKpi.kpiBreakdown?.weeklyTasks || 0)}/30`],
      ['Personal KPI', 'Daily completed', Number(personalKpi.kpiBreakdown?.dailyCompleted || 0)],
      [
        'Personal KPI',
        'Weekly completed',
        `${Number(personalKpi.kpiBreakdown?.weeklyCompleted || 0)}/${Number(personalKpi.kpiBreakdown?.weeklyTotal || 0)}`,
      ]
    );
  }

  const seriesRows = [['Section', 'Label', 'Hours']];
  (daily?.labels || []).forEach((label, idx) => {
    seriesRows.push(['Daily hours', label, Number(daily?.values?.[idx] || 0)]);
  });
  if (!isTeam) {
    (weekly?.labels || []).forEach((label, idx) => {
      seriesRows.push(['Weekly hours', label, Number(weekly?.values?.[idx] || 0)]);
    });
  }

  return { summaryRows, employeeRows, personalRows, seriesRows };
}

function rowsToCsv(sections) {
  const lines = [];
  sections.forEach((rows, sectionIdx) => {
    if (!rows || rows.length <= 1) return;
    if (sectionIdx > 0 && lines.length) lines.push('');
    rows.forEach((row) => lines.push(row.map(csvEscape).join(',')));
  });
  return `\uFEFF${lines.join('\n')}`;
}

function openAnalyticsPdf({
  title,
  rangeLabel,
  scopeLabel,
  metrics = {},
  isTeam,
  employeeTotals = [],
  personalKpi = null,
  daily = null,
  weekly = null,
}) {
  const esc = (value) =>
    String(value ?? '')
      .replace(/&/g, '&amp;')
      .replace(/</g, '&lt;')
      .replace(/>/g, '&gt;')
      .replace(/"/g, '&quot;');

  const metricItems = [
    ['Attendance rate', `${Number(metrics.attendanceRate || 0)}%`],
    ['Punctuality', `${Number(metrics.punctualityScore || 0)}%`],
    ['Late sign-ins', Number(metrics.lateDays || 0)],
    ['Missed sign-outs', Number(metrics.missedSignOuts || 0)],
    ['Avg hours/day', `${Number(metrics.avgHoursPerDay || 0)}h`],
    ['Total hours', `${Number(metrics.totalHours || 0)}h`],
    ['Total overtime', `${Number(metrics.totalOt || 0)}h`],
  ];
  if (isTeam) {
    metricItems.push(
      ['Active members', `${Number(metrics.activeMembers || 0)} / ${Number(metrics.teamHeadcount || 0)}`],
      ['Clock-ins / slots', `${Number(metrics.presentDays || 0)} / ${Number(metrics.expectedSlots || 0)}`]
    );
  } else {
    metricItems.push(
      ['Present / working days', `${Number(metrics.presentDays || 0)} / ${Number(metrics.workingDays || 0)}`],
      ['Longest streak', `${Number(metrics.longestStreak || 0)} days`]
    );
  }

  let bodyHtml = `
    <h1>${esc(title)}</h1>
    <p class="meta">${esc(scopeLabel)} Â· ${esc(rangeLabel)}</p>
    <h2>Summary</h2>
    <table>
      <thead><tr><th>Metric</th><th>Value</th></tr></thead>
      <tbody>
        ${metricItems
          .map(([label, value]) => `<tr><td>${esc(label)}</td><td>${esc(value)}</td></tr>`)
          .join('')}
      </tbody>
    </table>
  `;

  if (isTeam && employeeTotals.length) {
    bodyHtml += `
      <h2>Employees</h2>
      <table>
        <thead>
          <tr>
            <th>Employee</th><th>Hours</th><th>KPI</th><th>Punctuality</th>
            <th>Late</th><th>Missed outs</th>
          </tr>
        </thead>
        <tbody>
          ${employeeTotals
            .map((emp) => {
              const punct = emp.punctuality != null ? `${Number(emp.punctuality).toFixed(0)}%` : '-';
              return `<tr>
                <td>${esc(emp.name || '')}</td>
                <td>${esc(Number(emp.hours || 0))}</td>
                <td>${esc(Number(emp.kpiPoints || 0))}</td>
                <td>${esc(punct)}</td>
                <td>${esc(Number(emp.lateIns || 0))}</td>
                <td>${esc(Number(emp.missedOuts || 0))}</td>
              </tr>`;
            })
            .join('')}
        </tbody>
      </table>
    `;
  }

  if (!isTeam && personalKpi) {
    bodyHtml += `
      <h2>Personal KPI</h2>
      <table>
        <thead><tr><th>Metric</th><th>Value</th></tr></thead>
        <tbody>
          <tr><td>Total</td><td>${esc(`${Number(personalKpi.kpiPoints || 0)}/100`)}</td></tr>
          <tr><td>Grade</td><td>${esc(personalKpi.grade || '-')}</td></tr>
          <tr><td>Attendance</td><td>${esc(`${Number(personalKpi.kpiBreakdown?.attendance || 0)}/40`)}</td></tr>
          <tr><td>Daily tasks</td><td>${esc(`${Number(personalKpi.kpiBreakdown?.dailyTasks || 0)}/30`)}</td></tr>
          <tr><td>Weekly tasks</td><td>${esc(`${Number(personalKpi.kpiBreakdown?.weeklyTasks || 0)}/30`)}</td></tr>
        </tbody>
      </table>
    `;
  }

  const dailyPairs = (daily?.labels || []).map((label, idx) => [label, Number(daily?.values?.[idx] || 0)]);
  if (dailyPairs.length) {
    bodyHtml += `
      <h2>${isTeam ? 'Team daily hours' : 'Daily hours'}</h2>
      <table>
        <thead><tr><th>Date</th><th>Hours</th></tr></thead>
        <tbody>
          ${dailyPairs.map(([label, value]) => `<tr><td>${esc(label)}</td><td>${esc(value)}</td></tr>`).join('')}
        </tbody>
      </table>
    `;
  }
  if (!isTeam) {
    const weeklyPairs = (weekly?.labels || []).map((label, idx) => [label, Number(weekly?.values?.[idx] || 0)]);
    if (weeklyPairs.length) {
      bodyHtml += `
        <h2>Weekly distribution</h2>
        <table>
          <thead><tr><th>Day</th><th>Hours</th></tr></thead>
          <tbody>
            ${weeklyPairs.map(([label, value]) => `<tr><td>${esc(label)}</td><td>${esc(value)}</td></tr>`).join('')}
          </tbody>
        </table>
      `;
    }
  }

  const html = `<!DOCTYPE html>
<html>
<head>
  <meta charset="utf-8" />
  <title>${esc(title)}</title>
  <style>
    body { font-family: Segoe UI, Arial, sans-serif; color: #0f172a; margin: 24px; }
    h1 { font-size: 20px; margin: 0 0 4px; }
    h2 { font-size: 14px; margin: 22px 0 8px; }
    .meta { color: #64748b; margin: 0 0 16px; font-size: 12px; }
    table { width: 100%; border-collapse: collapse; font-size: 12px; }
    th, td { border: 1px solid #e2e8f0; padding: 6px 8px; text-align: left; }
    th { background: #f8fafc; }
    @media print { body { margin: 12px; } }
  </style>
</head>
<body>
  ${bodyHtml}
  <script>window.onload = function () { window.focus(); window.print(); };</script>
</body>
</html>`;

  const win = window.open('', '_blank');
  if (!win) {
    throw new Error('Pop-up blocked. Allow pop-ups to export PDF.');
  }
  win.document.open();
  win.document.write(html);
  win.document.close();
}

function aggregateEmployeeTotals(series = []) {
  return (series || []).map((s) => ({
    id: s.id,
    name: s.name,
    color: s.color || '#3b82f6',
    hours: Math.round((s.values || []).reduce((sum, v) => sum + (Number(v) || 0), 0) * 10) / 10,
    initials: initialsFromName(s.name),
    punctuality: s.punctuality != null ? Number(s.punctuality) : null,
    lateIns: Number(s.lateIns || 0),
    missedOuts: Number(s.missedOuts || 0),
    kpiPoints: s.kpiPoints != null ? Number(s.kpiPoints) : 0,
    kpiBreakdown: s.kpiBreakdown || null,
  }));
}

export default function AttendanceAnalytics({ data }) {
  const initial = data || {};
  const [state, setState] = useState(() => ({
    period: Number(initial.period || 30),
    scope: initial.scope === 'team' ? 'team' : 'personal',
    scopeOptions: initial.scopeOptions || [
      { value: 'personal', label: 'Personal' },
      { value: 'team', label: 'Team' },
    ],
    metrics: initial.metrics || {},
    charts: initial.charts || { daily: { labels: [], values: [] }, weekly: { labels: [], values: [] } },
    range: initial.range || {},
    rangeBounds: initial.rangeBounds || {},
    personalKpi: initial.personalKpi || null,
  }));
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState('');
  const [barFrom, setBarFrom] = useState(() => String(initial.range?.start || ''));
  const [barTo, setBarTo] = useState(() => String(initial.range?.end || ''));
  const rangeBounds = state.rangeBounds || initial.rangeBounds || {};
  const dateMinBound = String(rangeBounds.min || '');
  const dateMaxBound = String(rangeBounds.max || '');
  const [openMetric, setOpenMetric] = useState(null);
  const [exportOpen, setExportOpen] = useState(false);
  const [exportError, setExportError] = useState('');
  const exportWrapRef = useRef(null);

  useEffect(() => {
    const start = String(state.range?.start || '');
    const end = String(state.range?.end || '');
    if (start) setBarFrom(start);
    if (end) setBarTo(end);
  }, [state.range?.start, state.range?.end]);

  useEffect(() => {
    if (openMetric == null && !exportOpen) return undefined;
    const onDocPointer = (event) => {
      const target = event.target;
      if (!(target instanceof Element)) {
        setOpenMetric(null);
        setExportOpen(false);
        return;
      }
      if (exportOpen) {
        const exportRoot = exportWrapRef.current;
        if (!exportRoot || !exportRoot.contains(target)) setExportOpen(false);
      }
      if (openMetric != null && !target.closest('.att-analytics-kpi-wrap') && !target.closest('.att-analytics-punct-modal-card')) {
        setOpenMetric(null);
      }
    };
    const onKey = (event) => {
      if (event.key === 'Escape') {
        setOpenMetric(null);
        setExportOpen(false);
      }
    };
    document.addEventListener('pointerdown', onDocPointer, true);
    document.addEventListener('keydown', onKey, true);
    return () => {
      document.removeEventListener('pointerdown', onDocPointer, true);
      document.removeEventListener('keydown', onKey, true);
    };
  }, [openMetric, exportOpen]);

  const metrics = state.metrics || {};
  const daily = state.charts?.daily || { labels: [], values: [] };
  const weekly = state.charts?.weekly || { labels: [], values: [] };
  const teamLine = state.charts?.teamLine || { labels: [], series: [], title: '' };
  const teamKpi = teamLine.kpi || null;
  const personalKpi = state.personalKpi || initial.personalKpi || null;
  const isTeam = state.scope === 'team';

  const employeeTotals = useMemo(
    () => aggregateEmployeeTotals(teamLine.series || []),
    [teamLine.series]
  );

  const chartMinDate = String(dateMinBound || state.range?.start || '');
  const chartMaxDate = String(dateMaxBound || state.range?.end || '');

  const barRangeLabel = useMemo(() => {
    if (barFrom && barTo && barFrom === barTo) return formatShortDate(barFrom);
    if (barFrom || barTo) {
      return `${formatShortDate(barFrom || chartMinDate)} - ${formatShortDate(barTo || chartMaxDate)}`;
    }
    return 'Selected period';
  }, [barFrom, barTo, chartMinDate, chartMaxDate]);

  const metricCards = useMemo(() => {
    const cards = [
      {
        key: 'rate',
        label: 'Attendance rate',
        value: `${Number(metrics.attendanceRate || 0)}%`,
        lead: isTeam
          ? 'Share of expected team clock-in slots filled in this period.'
          : 'Share of working days with a clock-in in this period.',
        details: [
          {
            label: isTeam ? 'Clock-ins' : 'Present days',
            value: String(Number(metrics.presentDays || 0)),
          },
          {
            label: isTeam ? 'Expected slots' : 'Working days',
            value: String(Number(isTeam ? metrics.expectedSlots || 0 : metrics.workingDays || 0)),
          },
        ],
        note: isTeam
          ? `${Number(metrics.presentDays || 0)} clock-ins / ${Number(metrics.expectedSlots || 0)} slots`
          : `${Number(metrics.presentDays || 0)} of ${Number(metrics.workingDays || 0)} days`,
        icon: 'fa-chart-line',
        tone: 'violet',
      },
      {
        key: 'punctual',
        label: 'Punctuality',
        value: `${Number(metrics.punctualityScore || 0)}%`,
        lead: `${Number(metrics.lateDays || 0)} late arrival${Number(metrics.lateDays || 0) === 1 ? '' : 's'} and ${Number(metrics.earlyOuts || 0)} early departure${Number(metrics.earlyOuts || 0) === 1 ? '' : 's'} this period.`,
        details: [
          { label: 'Late sign-ins', value: String(Number(metrics.lateDays || 0)) },
          { label: 'Early departures', value: String(Number(metrics.earlyOuts || 0)) },
          { label: 'Missed punches', value: String(Number(metrics.missedSignOuts || 0)) },
          ...(isTeam
            ? [
                {
                  label: 'Active members',
                  value: `${Number(metrics.activeMembers || 0)} / ${Number(metrics.teamHeadcount || 0)}`,
                },
              ]
            : [
                { label: 'Longest streak', value: `${Number(metrics.longestStreak || 0)} days` },
                { label: 'Current streak', value: `${Number(metrics.currentStreak || 0)} days` },
              ]),
        ],
        note: 'Missed punches are days with a forgotten clock-out (open sessions today are not counted yet).',
        icon: 'fa-clock',
        tone: 'green',
      },
      {
        key: 'avg',
        label: 'Avg hours/day',
        value: `${Number(metrics.avgHoursPerDay || 0)}h`,
        lead: `Against a ${Number(metrics.scheduledHoursPerDay || 8)}h scheduled day.`,
        details: [
          { label: 'Total hours', value: `${Number(metrics.totalHours || 0)}h` },
          { label: 'Weekday overtime', value: `${Number(metrics.weekdayOt || 0)}h` },
          { label: 'Weekend / holiday OT', value: `${Number(metrics.weekendOt || 0)}h` },
          { label: 'Undertime / deficit', value: `${Number(metrics.undertimeHours || 0)}h` },
          { label: 'Scheduled / day', value: `${Number(metrics.scheduledHoursPerDay || 8)}h` },
          {
            label: isTeam ? 'Clock-ins' : 'Present days',
            value: String(Number(metrics.presentDays || 0)),
          },
        ],
        note: isTeam
          ? `${Number(metrics.activeMembers || 0)} of ${Number(metrics.teamHeadcount || 0)} members active. Undertime counts short completed weekday shifts only.`
          : 'Undertime counts short completed weekday shifts only. Open or missed clock-outs are excluded.',
        icon: 'fa-hourglass-half',
        tone: 'sky',
        href: !isTeam && initial.links?.overtime ? initial.links.overtime : null,
        hrefLabel: 'Open overtime desk',
      },
    ];

    if (!isTeam && personalKpi) {
      cards.push({
        key: 'kpi-total',
        label: 'My KPI',
        value: `${Number(personalKpi.kpiPoints || 0).toFixed(0)}/100`,
        lead: 'Combined attendance KPI for this period.',
        details: [
          { label: 'Grade', value: personalKpi.grade || '-' },
          {
            label: 'Attendance',
            value: `${Number(personalKpi.kpiBreakdown?.attendance || 0).toFixed(0)}/40`,
          },
          {
            label: 'Daily tasks',
            value: `${Number(personalKpi.kpiBreakdown?.dailyTasks || 0).toFixed(0)}/30`,
          },
          {
            label: 'Weekly tasks',
            value: `${Number(personalKpi.kpiBreakdown?.weeklyTasks || 0).toFixed(0)}/30`,
          },
        ],
        note: 'Attendance 40 + Daily todos 30 + Weekly tasks 30 = 100',
        icon: 'fa-star',
        tone: 'amber',
      });
    }

    if (isTeam && teamKpi) {
      cards.push({
        key: 'kpi-total',
        label: 'Team KPI',
        value: `${Number(teamKpi.average || 0).toFixed(0)}/100`,
        lead: 'Average 100-pt attendance KPI across scored team members.',
        details: [
          {
            label: 'Top KPI',
            value: teamKpi.top
              ? `${teamKpi.top.name} · ${Number(teamKpi.top.score || 0).toFixed(0)}/100`
              : '-',
          },
          { label: 'Grade', value: teamKpi.top?.grade || '-' },
          {
            label: 'Attendance weight',
            value: `${Number(teamKpi.weights?.attendance || 40)} pts`,
          },
          {
            label: 'Daily tasks weight',
            value: `${Number(teamKpi.weights?.dailyTasks || 30)} pts`,
          },
          {
            label: 'Weekly tasks weight',
            value: `${Number(teamKpi.weights?.weeklyTasks || 30)} pts`,
          },
        ],
        note: 'Attendance 40 + Daily todos 30 + Weekly tasks 30 = 100',
        icon: 'fa-star',
        tone: 'amber',
      });
    }

    return cards;
  }, [metrics, isTeam, personalKpi, teamKpi, initial.links?.overtime]);

  const openMetricCard = useMemo(
    () => metricCards.find((card) => card.key === openMetric) || null,
    [metricCards, openMetric]
  );

  async function loadAnalytics({ period, scope, start, end } = {}) {
    const nextPeriod = Number(period ?? state.period);
    const nextScope = (scope ?? state.scope) === 'team' ? 'team' : 'personal';
    const hasExplicitRange = start !== undefined && end !== undefined;
    const nextStart = hasExplicitRange ? String(start || '') : '';
    const nextEnd = hasExplicitRange ? String(end || '') : '';
    const usingCustomRange = hasExplicitRange && nextStart !== '' && nextEnd !== '';
    if (
      nextPeriod === state.period &&
      nextScope === state.scope &&
      period == null &&
      scope == null &&
      !hasExplicitRange
    ) {
      return;
    }
    if (
      usingCustomRange &&
      nextStart === String(state.range?.start || '') &&
      nextEnd === String(state.range?.end || '') &&
      nextScope === state.scope &&
      period == null
    ) {
      return;
    }
    setBusy(true);
    setError('');
    try {
      const payloadBody = {
        action: 'analytics',
        period: nextPeriod,
        scope: nextScope,
      };
      if (usingCustomRange) {
        payloadBody.start = nextStart;
        payloadBody.end = nextEnd;
      }
      const result = await postAttendanceAction(payloadBody);
      if (!result.success) {
        setError(result.message || 'Failed to load analytics.');
        return;
      }
      const payload = result.data || {};
      setState((cur) => ({
        ...cur,
        period: Number(payload.period || nextPeriod),
        scope: payload.scope === 'team' ? 'team' : 'personal',
        scopeOptions: payload.scopeOptions || cur.scopeOptions,
        metrics: payload.metrics || {},
        charts: payload.charts || cur.charts,
        range: payload.range || {},
        rangeBounds: payload.rangeBounds || cur.rangeBounds || {},
        personalKpi: payload.personalKpi || null,
      }));
      if (payload.range?.start) setBarFrom(String(payload.range.start));
      if (payload.range?.end) setBarTo(String(payload.range.end));
      const url = new URL(window.location.href);
      url.searchParams.set('period', String(payload.period || nextPeriod));
      url.searchParams.set('scope', payload.scope === 'team' ? 'team' : 'personal');
      url.searchParams.set('module', 'attendance');
      if (payload.range?.start && payload.range?.end) {
        url.searchParams.set('start', String(payload.range.start));
        url.searchParams.set('end', String(payload.range.end));
      } else {
        url.searchParams.delete('start');
        url.searchParams.delete('end');
      }
      window.history.replaceState({}, '', url.toString());
    } catch (err) {
      setError(err instanceof Error ? err.message : 'Failed to load analytics.');
    } finally {
      setBusy(false);
    }
  }

  const onBarFromChange = (value) => {
    const next = String(value || '');
    const nextTo = barTo && next && next > barTo ? next : barTo;
    setBarFrom(next);
    if (nextTo !== barTo) setBarTo(nextTo);
    if (next && nextTo) loadAnalytics({ scope: state.scope, start: next, end: nextTo });
  };

  const onBarToChange = (value) => {
    const next = String(value || '');
    const nextFrom = barFrom && next && next < barFrom ? next : barFrom;
    setBarTo(next);
    if (nextFrom !== barFrom) setBarFrom(nextFrom);
    if (next && nextFrom) loadAnalytics({ scope: state.scope, start: nextFrom, end: next });
  };

  const exportRangeLabel = barRangeLabel;
  const exportScopeLabel = isTeam ? 'Team' : 'Personal';
  const exportStamp = (() => {
    const start = String(barFrom || state.range?.start || '');
    const end = String(barTo || state.range?.end || '');
    if (start && end) return `${start}_to_${end}`;
    return new Date().toISOString().slice(0, 10);
  })();

  const runExport = (format) => {
    setExportError('');
    setExportOpen(false);
    try {
      const payload = {
        isTeam,
        metrics,
        employeeTotals,
        personalKpi,
        daily,
        weekly,
        rangeLabel: exportRangeLabel,
        scopeLabel: exportScopeLabel,
      };
      if (format === 'csv') {
        const { summaryRows, employeeRows, personalRows, seriesRows } = buildAnalyticsExportRows(payload);
        const csv = rowsToCsv([summaryRows, employeeRows, personalRows, seriesRows]);
        downloadTextFile(`attendance_analytics_${exportScopeLabel.toLowerCase()}_${exportStamp}.csv`, csv);
        return;
      }
      openAnalyticsPdf({
        title: 'Attendance analytics',
        rangeLabel: exportRangeLabel,
        scopeLabel: exportScopeLabel,
        metrics,
        isTeam,
        employeeTotals,
        personalKpi,
        daily,
        weekly,
      });
    } catch (err) {
      setExportError(err instanceof Error ? err.message : 'Export failed.');
    }
  };

  return (
    <div className="att-shell att-page-analytics">
      <div className="att-analytics">
        <div className="att-analytics-header">
          <div className="att-analytics-header-range">
            <div className="att-analytics-date-range" aria-label="Stats date range">
              <label className="att-analytics-date-field">
                <input
                  type="date"
                  value={barFrom || chartMinDate}
                  min={chartMinDate || undefined}
                  max={barTo || chartMaxDate || undefined}
                  onChange={(e) => onBarFromChange(e.target.value)}
                  aria-label="From date"
                />
              </label>
              <label className="att-analytics-date-field">
                <input
                  type="date"
                  value={barTo || chartMaxDate}
                  min={barFrom || chartMinDate || undefined}
                  max={chartMaxDate || undefined}
                  onChange={(e) => onBarToChange(e.target.value)}
                  aria-label="To date"
                />
              </label>
            </div>
          </div>
          <div className="att-analytics-header-controls">
            <div className="att-analytics-periods" role="tablist" aria-label="Stats scope">
              {(state.scopeOptions || []).map((opt) => (
                <button
                  key={opt.value}
                  type="button"
                  role="tab"
                  aria-selected={state.scope === opt.value}
                  className={`att-analytics-period${state.scope === opt.value ? ' is-active' : ''}`}
                  disabled={busy}
                  onClick={() => loadAnalytics({ scope: opt.value })}
                >
                  {opt.label}
                </button>
              ))}
            </div>
            <div className="att-analytics-export-wrap" ref={exportWrapRef}>
              <button
                type="button"
                className={`att-analytics-export-btn${exportOpen ? ' is-active' : ''}`}
                aria-expanded={exportOpen}
                aria-haspopup="menu"
                disabled={busy}
                onClick={() => {
                  setExportError('');
                  setExportOpen((v) => !v);
                }}
              >
                <i className="fas fa-download" aria-hidden="true" />
                Export
              </button>
              <div className={`att-analytics-export-menu${exportOpen ? ' is-open' : ''}`} role="menu">
                <button type="button" role="menuitem" onClick={() => runExport('csv')}>
                  <i className="fas fa-file-csv" aria-hidden="true" />
                  Export CSV
                </button>
                <button type="button" role="menuitem" onClick={() => runExport('pdf')}>
                  <i className="fas fa-file-pdf" aria-hidden="true" />
                  Export PDF
                </button>
              </div>
            </div>
          </div>
        </div>

        {error ? <div className="att-desk-error">{error}</div> : null}
        {exportError ? <div className="att-desk-error">{exportError}</div> : null}

        <section
          className={`att-analytics-kpi-grid${metricCards.length > 3 ? ' att-analytics-kpi-grid--personal' : ''}`}
          aria-label="Summary"
        >
          {metricCards.map((card) => {
            const isOpen = openMetric === card.key;
            return (
              <div className={`att-analytics-kpi-wrap${isOpen ? ' is-open' : ''}`} key={card.key}>
                <button
                  type="button"
                  className={`att-analytics-kpi att-analytics-kpi--chip att-analytics-kpi--${card.tone}${isOpen ? ' is-active' : ''}`}
                  aria-expanded={isOpen}
                  onClick={() => setOpenMetric((cur) => (cur === card.key ? null : card.key))}
                >
                  <span className="att-analytics-kpi-icon" aria-hidden="true">
                    <i className={`fas ${card.icon}`} />
                  </span>
                  <span className="att-analytics-kpi-text">
                    <span className="att-analytics-kpi-label">{card.label}</span>
                    <span className="att-analytics-kpi-simple">{busy ? '...' : card.value}</span>
                  </span>
                </button>
              </div>
            );
          })}
        </section>

        {openMetricCard ? (
          <div className="att-analytics-punct-modal" role="dialog" aria-modal="true">
            <button
              type="button"
              className="att-analytics-punct-modal-backdrop"
              aria-label="Close details"
              onClick={() => setOpenMetric(null)}
            />
            <div className="att-analytics-punct-modal-card">
              <div className="att-analytics-punct-modal-head">
                <h3 className="att-analytics-punct-modal-title">{openMetricCard.label}</h3>
                <button
                  type="button"
                  className="att-analytics-punct-modal-close"
                  aria-label="Close"
                  onClick={() => setOpenMetric(null)}
                >
                  <i className="fas fa-times" aria-hidden="true" />
                </button>
              </div>
              <div className="att-analytics-punct-modal-value">{busy ? '...' : openMetricCard.value}</div>
              {openMetricCard.lead ? <p className="att-analytics-punct-modal-lead">{openMetricCard.lead}</p> : null}
              <ul className="att-analytics-punct-modal-list">
                {(openMetricCard.details || []).map((row) => (
                  <li key={`${openMetricCard.key}-${row.label}`}>
                    <span>{row.label}</span>
                    <strong>{busy ? '...' : row.value}</strong>
                  </li>
                ))}
              </ul>
              {openMetricCard.note ? <p className="att-analytics-punct-modal-note">{openMetricCard.note}</p> : null}
              {openMetricCard.href ? (
                <a className="att-analytics-punct-modal-action" href={openMetricCard.href}>
                  <i className="fas fa-external-link-alt" aria-hidden="true" />
                  {openMetricCard.hrefLabel || 'Open details'}
                </a>
              ) : null}
            </div>
          </div>
        ) : null}

        <section className="att-analytics-charts att-analytics-charts--single">
          <div className="att-analytics-chart-card">
            <h2 className="att-analytics-chart-title">
              {isTeam ? 'Team daily hours' : 'Daily hours worked'}
            </h2>
            <BarChart labels={daily.labels || []} values={daily.values || []} color="#0284c7" />
          </div>
        </section>
      </div>
    </div>
  );
}
