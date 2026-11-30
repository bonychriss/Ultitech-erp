import React, { useEffect, useMemo, useRef, useState } from 'react';
import { postAttendanceAction } from '../api';
import '../attendance-analytics.css';

function formatDate(value) {
  if (!value) return '-';
  const d = new Date(`${value}T12:00:00`);
  if (Number.isNaN(d.getTime())) return value;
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
    ['Summary', 'Missed sign-outs', Number(metrics.missedSignOuts || 0)],
    ['Summary', 'Avg hours/day', `${Number(metrics.avgHoursPerDay || 0)}h`],
    ['Summary', 'Total hours', `${Number(metrics.totalHours || 0)}h`],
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
  if (!isTeam) {
    (daily?.labels || []).forEach((label, idx) => {
      seriesRows.push(['Daily hours', label, Number(daily?.values?.[idx] || 0)]);
    });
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

  if (!isTeam) {
    const dailyPairs = (daily?.labels || []).map((label, idx) => [label, Number(daily?.values?.[idx] || 0)]);
    const weeklyPairs = (weekly?.labels || []).map((label, idx) => [label, Number(weekly?.values?.[idx] || 0)]);
    if (dailyPairs.length) {
      bodyHtml += `
        <h2>Daily hours</h2>
        <table>
          <thead><tr><th>Date</th><th>Hours</th></tr></thead>
          <tbody>
            ${dailyPairs.map(([label, value]) => `<tr><td>${esc(label)}</td><td>${esc(value)}</td></tr>`).join('')}
          </tbody>
        </table>
      `;
    }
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

function aggregateEmployeeTotals(series = [], labels = [], fromDate = '', toDate = '') {
  const n = labels.length;
  if (!n) return [];

  let startIdx = 0;
  let endIdx = n - 1;
  if (fromDate || toDate) {
    const from = fromDate || labels[0];
    const to = toDate || labels[n - 1];
    startIdx = labels.findIndex((d) => String(d) >= String(from));
    if (startIdx < 0) startIdx = 0;
    endIdx = labels.findLastIndex
      ? labels.findLastIndex((d) => String(d) <= String(to))
      : (() => {
          let idx = -1;
          for (let i = 0; i < n; i += 1) {
            if (String(labels[i]) <= String(to)) idx = i;
          }
          return idx;
        })();
    if (endIdx < 0) endIdx = n - 1;
    if (startIdx > endIdx) {
      startIdx = 0;
      endIdx = n - 1;
    }
  }

  return series.map((s) => {
    const values = s.values || [];
    let total = 0;
    for (let i = startIdx; i <= endIdx; i += 1) {
      total += Number(values[i] || 0);
    }
    return {
      id: s.id,
      name: s.name,
      color: s.color || '#3b82f6',
      hours: Math.round(total * 10) / 10,
      initials: initialsFromName(s.name),
      punctuality: s.punctuality != null ? Number(s.punctuality) : null,
      signInScore: s.signInScore != null ? Number(s.signInScore) : null,
      signOutScore: s.signOutScore != null ? Number(s.signOutScore) : null,
      lateIns: Number(s.lateIns || 0),
      missedOuts: Number(s.missedOuts || 0),
      kpiPoints: s.kpiPoints != null ? Number(s.kpiPoints) : 0,
      kpiBreakdown: s.kpiBreakdown || null,
    };
  });
}

function EmployeeHoursBarChart({ employees = [], periodLabel = '', metric = 'hours' }) {
  const width = 760;
  const labelSpace = 118;
  const height = 280 + labelSpace;
  const pad = { top: 28, right: 16, bottom: labelSpace, left: 40 };
  const plotW = width - pad.left - pad.right;
  const plotH = height - pad.top - pad.bottom;
  const count = employees.length;
  const showPoints = metric === 'points';

  if (!count) {
    return <div className="att-analytics-chart-empty">No team members to chart.</div>;
  }

  const valueOf = (emp) => (showPoints ? Number(emp.kpiPoints || 0) : Number(emp.hours || 0));
  const rawMax = Math.max(...employees.map((e) => valueOf(e)), showPoints ? 100 : 1);
  const niceStep = showPoints ? 10 : rawMax <= 10 ? 2 : rawMax <= 30 ? 5 : 10;
  const maxY = showPoints ? 100 : Math.ceil(rawMax / niceStep) * niceStep || niceStep;
  const tickCount = Math.max(2, Math.round(maxY / niceStep));
  const gridYs = Array.from({ length: tickCount + 1 }, (_, i) => {
    const value = (maxY / tickCount) * i;
    return {
      value,
      y: pad.top + plotH - (value / maxY) * plotH,
      label: String(Math.round(value)),
    };
  });

  const slot = plotW / count;
  const barWidth = Math.min(46, Math.max(16, slot * 0.52));
  const axisY = pad.top + plotH;

  return (
    <div className="att-analytics-emp-bars-wrap">
      <svg
        className="att-analytics-line-svg"
        viewBox={`0 0 ${width} ${height}`}
        role="img"
        aria-label={
          showPoints
            ? `Attendance KPI points${periodLabel ? ` ${periodLabel}` : ''}`
            : `Employee working hours${periodLabel ? ` ${periodLabel}` : ''}`
        }
      >
        {gridYs.map((g) => (
          <g key={`grid-${g.label}`}>
            <line x1={pad.left} x2={width - pad.right} y1={g.y} y2={g.y} className="att-analytics-line-grid" />
            <text x={pad.left - 8} y={g.y + 3} textAnchor="end" className="att-analytics-line-axis">
              {g.label}
            </text>
          </g>
        ))}
        {employees.map((emp, idx) => {
          const value = valueOf(emp);
          const hours = Number(emp.hours) || 0;
          const points = Number(emp.kpiPoints) || 0;
          const barH = Math.max(value > 0 ? 4 : 0, (value / maxY) * plotH);
          const cx = pad.left + slot * idx + slot / 2;
          const x = cx - barWidth / 2;
          const y = axisY - barH;
          const hoursLabel = Number.isInteger(hours) ? `${hours}h` : `${hours.toFixed(1)}h`;
          const pointsLabel = `${Number.isInteger(points) ? points : points.toFixed(0)} pts`;
          const topLabel = showPoints ? pointsLabel : hoursLabel;
          const displayName = String(emp.name || '').trim();
          const bd = emp.kpiBreakdown || {};
          const tipParts = [
            displayName,
            showPoints ? `${pointsLabel} / 100` : hoursLabel,
            showPoints
              ? `Att ${Number(bd.attendance || 0)} / Daily ${Number(bd.dailyTasks || 0)} / Weekly ${Number(bd.weeklyTasks || 0)}`
              : `${pointsLabel} KPI (month)`,
            emp.missedOuts > 0 ? `${emp.missedOuts} missed sign-out${emp.missedOuts === 1 ? '' : 's'}` : '',
            emp.lateIns > 0 ? `${emp.lateIns} late sign-in${emp.lateIns === 1 ? '' : 's'}` : '',
          ].filter(Boolean);
          return (
            <g key={emp.id != null ? `emp-${emp.id}` : `emp-${idx}`}>
              <rect
                className="att-analytics-emp-bar"
                x={x}
                y={y}
                width={barWidth}
                height={barH}
                rx={8}
                ry={8}
                fill={emp.color || '#3b82f6'}
              >
                <title>{tipParts.join(' / ')}</title>
              </rect>
              <text x={cx} y={y - 8} textAnchor="middle" className="att-analytics-emp-bar-value">
                {topLabel}
              </text>
              <text
                x={cx}
                y={axisY + 10}
                textAnchor="end"
                dominantBaseline="middle"
                transform={`rotate(-90 ${cx} ${axisY + 10})`}
                className="att-analytics-emp-bar-name"
              >
                {displayName}
              </text>
            </g>
          );
        })}
      </svg>
    </div>
  );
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
  const [employeeFilter, setEmployeeFilter] = useState('all');
  const [openMetric, setOpenMetric] = useState(null);
  const [openPunct, setOpenPunct] = useState(null);
  const [showKpiAbout, setShowKpiAbout] = useState(false);
  const [exportOpen, setExportOpen] = useState(false);
  const [exportError, setExportError] = useState('');
  const kpiAboutRef = useRef(null);
  const exportWrapRef = useRef(null);

  useEffect(() => {
    const start = String(state.range?.start || '');
    const end = String(state.range?.end || '');
    if (start) setBarFrom(start);
    if (end) setBarTo(end);
  }, [state.range?.start, state.range?.end]);

  useEffect(() => {
    if (!showKpiAbout && openMetric == null && openPunct == null && !exportOpen) return undefined;
    const onDocPointer = (event) => {
      const target = event.target;
      if (!(target instanceof Element)) {
        setShowKpiAbout(false);
        setOpenMetric(null);
        setOpenPunct(null);
        setExportOpen(false);
        return;
      }
      if (showKpiAbout) {
        const aboutRoot = kpiAboutRef.current;
        if (!aboutRoot || !aboutRoot.contains(target)) setShowKpiAbout(false);
      }
      if (exportOpen) {
        const exportRoot = exportWrapRef.current;
        if (!exportRoot || !exportRoot.contains(target)) setExportOpen(false);
      }
      if (openMetric != null && !target.closest('.att-analytics-kpi-wrap') && !target.closest('.att-analytics-punct-modal-card')) {
        setOpenMetric(null);
      }
      if (openPunct != null && !target.closest('.att-analytics-punct-item') && !target.closest('.att-analytics-punct-modal-card')) {
        setOpenPunct(null);
      }
    };
    const onKey = (event) => {
      if (event.key === 'Escape') {
        setShowKpiAbout(false);
        setOpenMetric(null);
        setOpenPunct(null);
        setExportOpen(false);
      }
    };
    document.addEventListener('pointerdown', onDocPointer, true);
    document.addEventListener('keydown', onKey, true);
    return () => {
      document.removeEventListener('pointerdown', onDocPointer, true);
      document.removeEventListener('keydown', onKey, true);
    };
  }, [showKpiAbout, openMetric, openPunct, exportOpen]);

  const metrics = state.metrics || {};
  const daily = state.charts?.daily || { labels: [], values: [] };
  const weekly = state.charts?.weekly || { labels: [], values: [] };
  const teamLine = state.charts?.teamLine || { labels: [], series: [], title: '' };
  const teamPunct = teamLine.punctuality || null;
  const teamKpi = teamLine.kpi || null;
  const personalKpi = state.personalKpi || initial.personalKpi || null;
  const isTeam = state.scope === 'team';

  const monthTitle = useMemo(() => {
    const start = state.range?.start;
    if (!start) return 'this month';
    const d = new Date(`${start}T12:00:00`);
    if (Number.isNaN(d.getTime())) return 'this month';
    return d.toLocaleDateString('en-US', { month: 'long', year: 'numeric' });
  }, [state.range?.start]);

  const employeeTotals = useMemo(() => {
    const series = teamLine.series || [];
    const filtered =
      employeeFilter === 'all' ? series : series.filter((s) => String(s.id) === String(employeeFilter));
    return aggregateEmployeeTotals(filtered, teamLine.labels || [], barFrom, barTo);
  }, [teamLine.series, teamLine.labels, barFrom, barTo, employeeFilter]);

  const chartMinDate = String(dateMinBound || state.range?.start || (teamLine.labels || [])[0] || '');
  const chartMaxDate = String(
    dateMaxBound || state.range?.end || (teamLine.labels || [])[(teamLine.labels || []).length - 1] || ''
  );

  const barRangeLabel = useMemo(() => {
    if (barFrom && barTo && barFrom === barTo) return formatShortDate(barFrom);
    if (barFrom || barTo) {
      return `${formatShortDate(barFrom || chartMinDate)} - ${formatShortDate(barTo || chartMaxDate)}`;
    }
    return monthTitle;
  }, [barFrom, barTo, chartMinDate, chartMaxDate, monthTitle]);

  const metricCards = useMemo(
    () => [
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
        lead: 'Sign-in and sign-out punctuality score for this period.',
        details: [
          { label: 'Late sign-ins', value: String(Number(metrics.lateDays || 0)) },
          { label: 'Missed sign-outs', value: String(Number(metrics.missedSignOuts || 0)) },
          { label: 'Longest streak', value: `${Number(metrics.longestStreak || 0)} days` },
        ],
        note: 'Late arrivals and forgotten clock-outs reduce this score.',
        icon: 'fa-clock',
        tone: 'green',
      },
      {
        key: 'avg',
        label: 'Avg hours/day',
        value: `${Number(metrics.avgHoursPerDay || 0)}h`,
        lead: 'Average hours worked per attendance day in this period.',
        details: [
          { label: 'Total hours', value: `${Number(metrics.totalHours || 0)}h` },
          { label: 'Present days', value: String(Number(metrics.presentDays || 0)) },
          { label: 'Overtime', value: `${Number(metrics.totalOt || 0)}h` },
        ],
        note: isTeam
          ? `${Number(metrics.activeMembers || 0)} of ${Number(metrics.teamHeadcount || 0)} members active`
          : 'Remember to clock out so totals stay accurate.',
        icon: 'fa-hourglass-half',
        tone: 'sky',
      },
    ],
    [metrics, isTeam]
  );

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

  const punctModal = (() => {
    if (!openPunct) return null;

    if (isTeam && teamKpi) {
      if (openPunct === 'avg') {
        return {
          title: 'Avg attendance KPI',
          value: (
            <>
              {Number(teamKpi.average || 0).toFixed(0)}
              <span>/100</span>
            </>
          ),
          lead: `Team average 100-pt attendance KPI for ${monthTitle}.`,
          rows: [
            ['Attendance', `${Number(teamKpi.weights?.attendance || 40)} pts`],
            ['Daily todos', `${Number(teamKpi.weights?.dailyTasks || 30)} pts`],
            ['Weekly tasks', `${Number(teamKpi.weights?.weeklyTasks || 30)} pts`],
          ],
        };
      }
      if (openPunct === 'top') {
        return {
          title: 'Top attendance KPI',
          value: teamKpi.top ? (
            <>
              {Number(teamKpi.top.score || 0).toFixed(0)}
              <span>/100</span>
            </>
          ) : (
            '-'
          ),
          lead: teamKpi.top ? `${teamKpi.top.name} currently leads the team.` : 'No scored employees yet.',
          rows: [
            ['Employee', teamKpi.top?.name || '-'],
            ['Grade', teamKpi.top?.grade || '-'],
            ['Score', teamKpi.top ? `${Number(teamKpi.top.score || 0).toFixed(0)}/100` : '-'],
          ],
        };
      }
      if (openPunct === 'missed') {
        return {
          title: 'Missed sign-outs',
          value: Number(teamPunct?.missedSignOuts || 0),
          lead: 'Forgotten clock-outs in the selected period.',
          rows: [
            ['Missed sign-outs', Number(teamPunct?.missedSignOuts || 0)],
            ['Penalty each', `-${Number(teamPunct?.rules?.missedOutPenalty || 40)}`],
          ],
          note: teamPunct?.rules?.note || 'Open sessions today are not penalized until clock-out.',
        };
      }
      if (openPunct === 'late') {
        return {
          title: 'Late sign-ins',
          value: Number(teamPunct?.lateIns || 0),
          lead: 'Late arrivals counted in the selected period.',
          rows: [
            ['Late sign-ins', Number(teamPunct?.lateIns || 0)],
            ['Penalty each', `-${Number(teamPunct?.rules?.lateInPenalty || 30)}`],
          ],
          note: teamPunct?.rules?.note || 'Late sign-in reduces the attendance portion of the KPI.',
        };
      }
    }

    if (!isTeam && personalKpi) {
      if (openPunct === 'p-total') {
        return {
          title: 'Total KPI',
          value: (
            <>
              {Number(personalKpi.kpiPoints || 0).toFixed(0)}
              <span>/100</span>
            </>
          ),
          lead: 'Your combined attendance KPI for this period.',
          rows: [
            ['Grade', personalKpi.grade || '-'],
            ['Attendance', `${Number(personalKpi.kpiBreakdown?.attendance || 0).toFixed(0)}/40`],
            ['Daily tasks', `${Number(personalKpi.kpiBreakdown?.dailyTasks || 0).toFixed(0)}/30`],
            ['Weekly tasks', `${Number(personalKpi.kpiBreakdown?.weeklyTasks || 0).toFixed(0)}/30`],
          ],
        };
      }
      if (openPunct === 'p-att') {
        return {
          title: 'Attendance',
          value: (
            <>
              {Number(personalKpi.kpiBreakdown?.attendance || 0).toFixed(0)}
              <span>/40</span>
            </>
          ),
          lead: 'Sign-in / sign-out attendance score.',
          rows: [
            ['Sign-in', `${Number(personalKpi.attendanceDetail?.signInPoints || 0).toFixed(0)}/20`],
            ['Sign-out', `${Number(personalKpi.attendanceDetail?.signOutPoints || 0).toFixed(0)}/20`],
            ['Late sign-ins', Number(personalKpi.attendanceDetail?.lateIns || 0)],
            ['Missed sign-outs', Number(personalKpi.attendanceDetail?.missedOuts || 0)],
          ],
        };
      }
      if (openPunct === 'p-daily') {
        return {
          title: 'Daily tasks',
          value: (
            <>
              {Number(personalKpi.kpiBreakdown?.dailyTasks || 0).toFixed(0)}
              <span>/30</span>
            </>
          ),
          lead: 'Daily todos toward the period target.',
          rows: [
            ['Completed', Number(personalKpi.kpiBreakdown?.dailyCompleted || 0)],
            ['Target', '5 per weekday'],
          ],
        };
      }
      if (openPunct === 'p-weekly') {
        return {
          title: 'Weekly tasks',
          value: (
            <>
              {Number(personalKpi.kpiBreakdown?.weeklyTasks || 0).toFixed(0)}
              <span>/30</span>
            </>
          ),
          lead: 'Weekly tasks completed in this period.',
          rows: [
            [
              'Completed',
              `${Number(personalKpi.kpiBreakdown?.weeklyCompleted || 0)}/${Number(personalKpi.kpiBreakdown?.weeklyTotal || 0)}`,
            ],
            ['Target', '7 per week'],
          ],
        };
      }
    }

    return null;
  })();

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

        <section className="att-analytics-kpi-grid" aria-label="Summary">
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
            </div>
          </div>
        ) : null}

        <section className="att-analytics-charts att-analytics-charts--single">
          {isTeam ? (
            <>
              <div className="att-analytics-chart-card att-analytics-chart-card--kpi">
                <div className="att-analytics-chart-title-row">
                  <h2 className="att-analytics-chart-title">Attendance KPI</h2>
                  <div className="att-analytics-about-wrap" ref={kpiAboutRef}>
                    <button
                      type="button"
                      className={`att-analytics-about-btn${showKpiAbout ? ' is-active' : ''}`}
                      aria-label="About attendance KPI points"
                      aria-expanded={showKpiAbout}
                      onClick={(e) => {
                        e.stopPropagation();
                        setShowKpiAbout((v) => !v);
                      }}
                    >
                      <i className="fas fa-info-circle" aria-hidden="true" />
                    </button>
                    {showKpiAbout ? (
                      <>
                        <button
                          type="button"
                          className="att-analytics-about-backdrop"
                          aria-label="Close KPI info"
                          onClick={() => setShowKpiAbout(false)}
                        />
                        <div className="att-analytics-about-pop" role="dialog" aria-label="KPI scoring info">
                          {`100-pt score in ${monthTitle}: Attendance 40 + Daily todos 30 + Weekly tasks 30`}
                        </div>
                      </>
                    ) : null}
                  </div>
                </div>
                {teamKpi ? (
                  <div className="att-analytics-punct-strip" title={teamKpi.note || ''}>
                    <button
                      type="button"
                      className={`att-analytics-punct-item${openPunct === 'avg' ? ' is-open' : ''}`}
                      aria-expanded={openPunct === 'avg'}
                      onClick={() => setOpenPunct((cur) => (cur === 'avg' ? null : 'avg'))}
                    >
                      <span className="att-analytics-punct-icon att-analytics-punct-icon--avg" aria-hidden="true">
                        <i className="fas fa-chart-pie" />
                      </span>
                      <div className="att-analytics-punct-body">
                        <span className="att-analytics-punct-label">Avg KPI</span>
                        <strong>{Number(teamKpi.average || 0).toFixed(0)}/100</strong>
                      </div>
                    </button>
                    <button
                      type="button"
                      className={`att-analytics-punct-item${openPunct === 'top' ? ' is-open' : ''}`}
                      aria-expanded={openPunct === 'top'}
                      onClick={() => setOpenPunct((cur) => (cur === 'top' ? null : 'top'))}
                    >
                      <span className="att-analytics-punct-icon att-analytics-punct-icon--top" aria-hidden="true">
                        <i className="fas fa-trophy" />
                      </span>
                      <div className="att-analytics-punct-body">
                        <span className="att-analytics-punct-label">Top KPI</span>
                        <strong>{teamKpi.top ? `${Number(teamKpi.top.score || 0).toFixed(0)}/100` : '-'}</strong>
                      </div>
                    </button>
                    <button
                      type="button"
                      className={`att-analytics-punct-item${openPunct === 'missed' ? ' is-open' : ''}`}
                      aria-expanded={openPunct === 'missed'}
                      onClick={() => setOpenPunct((cur) => (cur === 'missed' ? null : 'missed'))}
                    >
                      <span className="att-analytics-punct-icon att-analytics-punct-icon--missed" aria-hidden="true">
                        <i className="fas fa-sign-out-alt" />
                      </span>
                      <div className="att-analytics-punct-body">
                        <span className="att-analytics-punct-label">Missed outs</span>
                        <strong>{Number(teamPunct?.missedSignOuts || 0)}</strong>
                      </div>
                    </button>
                    <button
                      type="button"
                      className={`att-analytics-punct-item${openPunct === 'late' ? ' is-open' : ''}`}
                      aria-expanded={openPunct === 'late'}
                      onClick={() => setOpenPunct((cur) => (cur === 'late' ? null : 'late'))}
                    >
                      <span className="att-analytics-punct-icon att-analytics-punct-icon--late" aria-hidden="true">
                        <i className="fas fa-clock" />
                      </span>
                      <div className="att-analytics-punct-body">
                        <span className="att-analytics-punct-label">Late ins</span>
                        <strong>{Number(teamPunct?.lateIns || 0)}</strong>
                      </div>
                    </button>
                  </div>
                ) : null}
              </div>

              <div className="att-analytics-chart-card">
                <div className="att-analytics-chart-head">
                  <div>
                    <h2 className="att-analytics-chart-title">Team KPI chart</h2>
                    <p className="att-analytics-chart-sub">100-pt KPI scores for {barRangeLabel}</p>
                  </div>
                  <div className="att-analytics-chart-controls">
                    <label className="att-analytics-emp-filter">
                      <i className="fas fa-users" aria-hidden="true" />
                      <select
                        value={employeeFilter}
                        onChange={(e) => setEmployeeFilter(e.target.value)}
                        aria-label="Filter employees"
                      >
                        <option value="all">All Employees</option>
                        {(teamLine.series || []).map((s) => (
                          <option key={s.id || s.name} value={String(s.id)}>
                            {s.name}
                          </option>
                        ))}
                      </select>
                    </label>
                  </div>
                </div>
                <EmployeeHoursBarChart employees={employeeTotals} periodLabel={barRangeLabel} metric="points" />
              </div>
            </>
          ) : (
            <>
              {personalKpi ? (
                <div className="att-analytics-chart-card att-analytics-chart-card--kpi att-analytics-chart-card--personal-kpi">
                  <div className="att-analytics-chart-title-row">
                    <h2 className="att-analytics-chart-title">My KPI</h2>
                    <div className="att-analytics-about-wrap" ref={kpiAboutRef}>
                      <button
                        type="button"
                        className={`att-analytics-about-btn${showKpiAbout ? ' is-active' : ''}`}
                        aria-label="About my attendance KPI points"
                        aria-expanded={showKpiAbout}
                        onClick={(e) => {
                          e.stopPropagation();
                          setShowKpiAbout((v) => !v);
                        }}
                      >
                        <i className="fas fa-info-circle" aria-hidden="true" />
                      </button>
                      {showKpiAbout ? (
                        <>
                          <button
                            type="button"
                            className="att-analytics-about-backdrop"
                            aria-label="Close KPI info"
                            onClick={() => setShowKpiAbout(false)}
                          />
                          <div className="att-analytics-about-pop" role="dialog" aria-label="KPI scoring info">
                            Attendance 40 + Daily todos (target 5) 30 + Weekly tasks (target 7) 30 = 100
                          </div>
                        </>
                      ) : null}
                    </div>
                  </div>
                  <div className="att-analytics-punct-strip att-analytics-punct-strip--personal">
                    <button
                      type="button"
                      className={`att-analytics-punct-item${openPunct === 'p-total' ? ' is-open' : ''}`}
                      aria-expanded={openPunct === 'p-total'}
                      onClick={() => setOpenPunct((cur) => (cur === 'p-total' ? null : 'p-total'))}
                    >
                      <span className="att-analytics-punct-icon att-analytics-punct-icon--avg" aria-hidden="true">
                        <i className="fas fa-star" />
                      </span>
                      <div className="att-analytics-punct-body">
                        <span className="att-analytics-punct-label">Total</span>
                        <strong>{Number(personalKpi.kpiPoints || 0).toFixed(0)}/100</strong>
                      </div>
                    </button>
                    <button
                      type="button"
                      className={`att-analytics-punct-item${openPunct === 'p-att' ? ' is-open' : ''}`}
                      aria-expanded={openPunct === 'p-att'}
                      onClick={() => setOpenPunct((cur) => (cur === 'p-att' ? null : 'p-att'))}
                    >
                      <span className="att-analytics-punct-icon att-analytics-punct-icon--top" aria-hidden="true">
                        <i className="fas fa-user-check" />
                      </span>
                      <div className="att-analytics-punct-body">
                        <span className="att-analytics-punct-label">Attendance</span>
                        <strong>{Number(personalKpi.kpiBreakdown?.attendance || 0).toFixed(0)}/40</strong>
                      </div>
                    </button>
                    <button
                      type="button"
                      className={`att-analytics-punct-item${openPunct === 'p-daily' ? ' is-open' : ''}`}
                      aria-expanded={openPunct === 'p-daily'}
                      onClick={() => setOpenPunct((cur) => (cur === 'p-daily' ? null : 'p-daily'))}
                    >
                      <span className="att-analytics-punct-icon att-analytics-punct-icon--late" aria-hidden="true">
                        <i className="fas fa-tasks" />
                      </span>
                      <div className="att-analytics-punct-body">
                        <span className="att-analytics-punct-label">Daily tasks</span>
                        <strong>{Number(personalKpi.kpiBreakdown?.dailyTasks || 0).toFixed(0)}/30</strong>
                      </div>
                    </button>
                    <button
                      type="button"
                      className={`att-analytics-punct-item${openPunct === 'p-weekly' ? ' is-open' : ''}`}
                      aria-expanded={openPunct === 'p-weekly'}
                      onClick={() => setOpenPunct((cur) => (cur === 'p-weekly' ? null : 'p-weekly'))}
                    >
                      <span className="att-analytics-punct-icon att-analytics-punct-icon--missed" aria-hidden="true">
                        <i className="fas fa-calendar-week" />
                      </span>
                      <div className="att-analytics-punct-body">
                        <span className="att-analytics-punct-label">Weekly tasks</span>
                        <strong>{Number(personalKpi.kpiBreakdown?.weeklyTasks || 0).toFixed(0)}/30</strong>
                      </div>
                    </button>
                  </div>
                </div>
              ) : null}

              <div className="att-analytics-chart-card">
                <h2 className="att-analytics-chart-title">Daily hours worked</h2>
                <BarChart labels={daily.labels || []} values={daily.values || []} color="#0284c7" />
              </div>
            </>
          )}
        </section>

        {punctModal ? (
          <div className="att-analytics-punct-modal" role="dialog" aria-modal="true">
            <button
              type="button"
              className="att-analytics-punct-modal-backdrop"
              aria-label="Close details"
              onClick={() => setOpenPunct(null)}
            />
            <div className="att-analytics-punct-modal-card">
              <div className="att-analytics-punct-modal-head">
                <h3 className="att-analytics-punct-modal-title">{punctModal.title}</h3>
                <button
                  type="button"
                  className="att-analytics-punct-modal-close"
                  aria-label="Close"
                  onClick={() => setOpenPunct(null)}
                >
                  <i className="fas fa-times" aria-hidden="true" />
                </button>
              </div>
              <div className="att-analytics-punct-modal-value">{punctModal.value}</div>
              {punctModal.lead ? <p className="att-analytics-punct-modal-lead">{punctModal.lead}</p> : null}
              <ul className="att-analytics-punct-modal-list">
                {(punctModal.rows || []).map(([label, value]) => (
                  <li key={label}>
                    <span>{label}</span>
                    <strong>{value}</strong>
                  </li>
                ))}
              </ul>
              {punctModal.note ? <p className="att-analytics-punct-modal-note">{punctModal.note}</p> : null}
            </div>
          </div>
        ) : null}
      </div>
    </div>
  );
}
