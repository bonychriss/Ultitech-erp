<?php
$rpPdfEscape = static function ($value): string {
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
};
$rpPdfBoldNumbers = static function ($value) use ($rpPdfEscape): string {
    $escaped = $rpPdfEscape($value);
    $highlighted = preg_replace_callback(
        '/(?<![\pL\pN])(?:(?:TZS|USD)\s*)?\d[\d,]*(?:\.\d+)?%?/u',
        static function (array $match): string {
            return '<strong>' . $match[0] . '</strong>';
        },
        $escaped
    );
    return $highlighted === null ? $escaped : $highlighted;
};
$rpPdfAmount = static function ($value): string {
    return number_format((float) $value, 0, '.', ',');
};
$rpPdfPercent = static function ($value): string {
    return rtrim(rtrim(number_format((float) $value, 1, '.', ''), '0'), '.');
};
$rpPdfDate = static function ($value): string {
    $timestamp = strtotime((string) $value);
    return $timestamp === false ? (string) $value : date('d M Y', $timestamp);
};
$rpPdfSliceSummary = static function (array $slices) use ($rpPdfPercent): string {
    if ($slices === []) {
        return 'No data recorded for the selected period.';
    }
    $parts = [];
    foreach (array_slice($slices, 0, 4) as $slice) {
        $parts[] = trim((string) ($slice['label'] ?? 'Other'))
            . ' ' . $rpPdfPercent($slice['pct'] ?? 0) . '%';
    }
    return implode(', ', $parts) . '.';
};
$rpPdfRankedSummary = static function (array $items, string $labelKey, string $amountKey) use ($rpPdfAmount): string {
    if ($items === []) {
        return 'No data recorded for the selected period.';
    }
    $parts = [];
    foreach (array_slice($items, 0, 3) as $item) {
        $label = trim((string) ($item[$labelKey] ?? '')) ?: 'Unspecified';
        $parts[] = $label . ' (' . $rpPdfAmount($item[$amountKey] ?? 0) . ')';
    }
    return implode(', ', $parts) . '.';
};

$rpPdfCompanyName = trim((string) ($_SESSION['company_name'] ?? ''));
if ($rpPdfCompanyName === '' && defined('COMPANY_NAME')) {
    $rpPdfCompanyName = (string) COMPANY_NAME;
}
if ($rpPdfCompanyName === '') {
    $rpPdfCompanyName = 'Company';
}
$rpPdfPeriod = $filter_mode === 'all_time'
    ? 'All time through ' . $rpPdfDate($end_date)
    : $rpPdfDate($start_date) . ' to ' . $rpPdfDate($end_date);

$rpPdfPeakDay = null;
foreach ($daily_data as $day) {
    if ($rpPdfPeakDay === null || (float) ($day['approved_amount'] ?? 0) > (float) ($rpPdfPeakDay['approved_amount'] ?? 0)) {
        $rpPdfPeakDay = $day;
    }
}
$rpPdfDailyInsight = $rpPdfPeakDay === null
    ? 'No approved spending was recorded for the selected period.'
    : 'Highest recorded spending day: ' . $rpPdfDate($rpPdfPeakDay['date'] ?? '')
        . ' (' . $rpPdfAmount($rpPdfPeakDay['approved_amount'] ?? 0) . ').';
$rpPdfPaymentInsight = $rpPdfSliceSummary($typeSlices);
$rpPdfDepartmentInsight = $rpPdfRankedSummary($dept_data, 'department', 'approved_amount');
$rpPdfPayeeInsight = $rpPdfRankedSummary($payee_data, 'payee_name', 'total_paid');
$rpPdfBudgetInsight = $rpPdfRankedSummary($budget_data, 'budget_type', 'total_amount');
$rpPdfPurposeInsight = $rpPdfSliceSummary($purposeSlices);

$rpPdfPoints = [];
if (isset($dept_data[0])) {
    $rpPdfPoints[] = 'Highest reported department spending: '
        . (trim((string) ($dept_data[0]['department'] ?? '')) ?: 'Unspecified') . '.';
}
if (isset($typeSlices[0])) {
    $rpPdfPoints[] = 'Most-used payment method: '
        . (string) ($typeSlices[0]['label'] ?? 'Other') . ' ('
        . $rpPdfPercent($typeSlices[0]['pct'] ?? 0) . '%).';
}
if (isset($payee_data[0])) {
    $rpPdfPoints[] = 'Top payee: ' . (string) ($payee_data[0]['payee_name'] ?? 'Unspecified')
        . ' (TZS ' . $rpPdfAmount($payee_data[0]['total_paid'] ?? 0) . ').';
}
$rpPdfPoints[] = 'Voucher follow-up: ' . number_format((int) $pending_count)
    . ' pending actions and ' . number_format((int) $rejected_count) . ' rejected items.';
foreach ($dept_data as $departmentRow) {
    if (strtolower(trim((string) ($departmentRow['department'] ?? ''))) === 'unspecified'
        && (float) ($departmentRow['approved_amount'] ?? 0) > 0) {
        $rpPdfPoints[] = 'Some approved spending is under Unspecified department; assigning departments will make reports clearer.';
        break;
    }
}

$rpPdfRing = '<svg class="rp-pdf-donut" viewBox="0 0 200 200" role="img" aria-label="Payment methods chart">'
    . '<circle cx="100" cy="100" r="68" fill="none" stroke="#edf0f7" stroke-width="28"></circle>';
$rpPdfCircumference = 2 * M_PI * 68;
$rpPdfRingOffset = 0.0;
foreach ($typeSlices as $slice) {
    $sliceAmount = max(0, (float) ($slice['amount'] ?? 0));
    $slicePercent = $typeTotal > 0 ? ($sliceAmount / $typeTotal) * 100 : 0;
    $segmentLength = $rpPdfCircumference * ($slicePercent / 100);
    if ($segmentLength <= 0) {
        continue;
    }
    $dashArray = number_format($segmentLength, 3, '.', '') . ' '
        . number_format(max(0, $rpPdfCircumference - $segmentLength), 3, '.', '');
    $dashOffset = number_format(-$rpPdfRingOffset, 3, '.', '');
    $rpPdfRing .= '<circle cx="100" cy="100" r="68" fill="none" stroke="'
        . $rpPdfEscape($slice['color'] ?? '#94a3b8')
        . '" stroke-width="28" stroke-dasharray="' . $dashArray
        . '" stroke-dashoffset="' . $dashOffset
        . '" transform="rotate(-90 100 100)"></circle>';
    $rpPdfRingOffset += $segmentLength;
}
$rpPdfCenterLabel = trim((string) ($typeCenter['label'] ?? 'Payments')) ?: 'Payments';
$rpPdfCenterPercent = $rpPdfPercent($typeCenter['pct'] ?? 0) . '%';
$rpPdfRing .= '</svg>';

$rpPdfLegendHtml = '';
foreach ($typeSlices as $slice) {
    $rpPdfLegendHtml .= '<li><span class="rp-pdf-legend-dot" style="background:'
        . $rpPdfEscape($slice['color'] ?? '#94a3b8') . '"></span><span>'
        . $rpPdfEscape($slice['label'] ?? 'Other') . '</span><strong>'
        . $rpPdfEscape($rpPdfPercent($slice['pct'] ?? 0)) . '%</strong></li>';
}

$rpPdfPayees = array_slice($payee_data, 0, 6);
$rpPdfMaxPayee = 0.0;
foreach ($rpPdfPayees as $payee) {
    $rpPdfMaxPayee = max($rpPdfMaxPayee, (float) ($payee['total_paid'] ?? 0));
}
$rpPdfPayeeRowsHtml = '';
foreach ($rpPdfPayees as $index => $payee) {
    $amount = max(0, (float) ($payee['total_paid'] ?? 0));
    $barWidth = $rpPdfMaxPayee > 0 ? min(100, ($amount / $rpPdfMaxPayee) * 100) : 0;
    $name = trim((string) ($payee['payee_name'] ?? '')) ?: '(No payee)';
    $rpPdfPayeeRowsHtml .= '<div class="rp-pdf-payee-row">'
        . '<span class="rp-pdf-payee-rank">#' . ($index + 1) . '</span>'
        . '<span class="rp-pdf-payee-name" title="' . $rpPdfEscape($name) . '">'
        . $rpPdfEscape($name) . '</span>'
        . '<span class="rp-pdf-payee-track"><i style="width:' . number_format($barWidth, 2, '.', '') . '%"></i></span>'
        . '<strong class="rp-pdf-payee-value">TZS ' . $rpPdfEscape($rpPdfAmount($amount)) . '</strong>'
        . '</div>';
}

$rpPdfExplanationRows = [
    ['Daily Spending Trend', 'How much was recorded each day', $rpPdfDailyInsight],
    ['Payment Methods', 'How approved payments were made', $rpPdfPaymentInsight],
    ['Department Spending', 'Which department spent the most', $rpPdfDepartmentInsight],
    ['Top Payees', 'Who received the most approved money', $rpPdfPayeeInsight],
    ['Budget Utilization', 'Spending by budget category', $rpPdfBudgetInsight],
    ['PV Purpose', 'Why approved payments were made', $rpPdfPurposeInsight],
];
?>
<style>
    #spending-report-pdf {
        position: fixed;
        top: 0;
        left: 0;
        z-index: -1;
        width: 680px;
        opacity: 0;
        pointer-events: none;
        background: #fff;
        color: #1e293b;
        font-family: Arial, Helvetica, sans-serif;
        font-size: 14px;
        line-height: 1.4;
    }
    #spending-report-pdf,
    #spending-report-pdf * { box-sizing: border-box; }
    #spending-report-pdf .rp-pdf-page {
        position: relative;
        width: 680px;
        height: 1010px;
        padding: 30px 8px 54px;
        overflow: hidden;
        background: #fff;
        break-inside: avoid;
        page-break-inside: avoid;
    }
    #spending-report-pdf .rp-pdf-page + .rp-pdf-page {
        break-before: page;
        page-break-before: always;
    }
    #spending-report-pdf h1 {
        margin: 0 0 2px;
        color: #111827;
        font-size: 30px;
        line-height: 1.2;
        font-weight: 700;
    }
    #spending-report-pdf .rp-pdf-subtitle {
        margin: 0 0 24px;
        color: #64748b;
        font-size: 14px;
    }
    #spending-report-pdf h2 {
        margin: 0 0 8px;
        color: #6959e8;
        font-size: 20px;
        line-height: 1.25;
        font-weight: 700;
    }
    #spending-report-pdf .rp-pdf-section { margin: 0 0 16px; }
    #spending-report-pdf .rp-pdf-section p {
        margin: 0;
        color: #1e293b;
        font-size: 14px;
        line-height: 1.4;
    }
    #spending-report-pdf .rp-pdf-table {
        width: 100%;
        border-collapse: collapse;
        table-layout: fixed;
        font-size: 13px;
        line-height: 1.35;
    }
    #spending-report-pdf .rp-pdf-table th,
    #spending-report-pdf .rp-pdf-table td {
        padding: 9px 10px;
        border: 1px solid #e4e7ef;
        text-align: left;
        vertical-align: middle;
        overflow-wrap: anywhere;
    }
    #spending-report-pdf .rp-pdf-table thead th {
        background: #6959e8;
        color: #fff;
        font-weight: 700;
    }
    #spending-report-pdf .rp-pdf-table tbody th {
        background: #f0efff;
        color: #1e293b;
        font-weight: 700;
    }
    #spending-report-pdf .rp-pdf-table--metrics col:nth-child(1) { width: 28%; }
    #spending-report-pdf .rp-pdf-table--metrics col:nth-child(2) { width: 27%; }
    #spending-report-pdf .rp-pdf-table--metrics col:nth-child(3) { width: 45%; }
    #spending-report-pdf .rp-pdf-table--charts col:nth-child(1) { width: 23%; }
    #spending-report-pdf .rp-pdf-table--charts col:nth-child(2) { width: 28%; }
    #spending-report-pdf .rp-pdf-table--charts col:nth-child(3) { width: 49%; }
    #spending-report-pdf .rp-pdf-footer {
        position: absolute;
        right: 8px;
        bottom: 20px;
        left: 8px;
        display: flex;
        justify-content: space-between;
        color: #64748b;
        font-size: 12px;
    }
    #spending-report-pdf .rp-pdf-payment-layout {
        display: flex;
        align-items: center;
        gap: 24px;
        min-height: 220px;
        margin-top: 12px;
    }
    #spending-report-pdf .rp-pdf-donut {
        display: block;
        width: 220px;
        height: 220px;
        flex: 0 0 220px;
    }
    #spending-report-pdf .rp-pdf-donut-wrap {
        position: relative;
        width: 220px;
        height: 220px;
        flex: 0 0 220px;
    }
    #spending-report-pdf .rp-pdf-donut-wrap .rp-pdf-donut {
        position: absolute;
        inset: 0;
    }
    #spending-report-pdf .rp-pdf-donut-center {
        position: absolute;
        inset: 0;
        display: flex;
        flex-direction: column;
        align-items: center;
        justify-content: center;
        text-align: center;
    }
    #spending-report-pdf .rp-pdf-donut-center strong {
        color: #111827;
        font-size: 23px;
        line-height: 1.1;
    }
    #spending-report-pdf .rp-pdf-donut-center span {
        max-width: 140px;
        margin-top: 4px;
        color: #64748b;
        font-size: 11px;
        line-height: 1.2;
    }
    #spending-report-pdf .rp-pdf-legend {
        display: grid;
        gap: 12px;
        width: 400px;
        margin: 0;
        padding: 0;
        list-style: none;
        font-size: 14px;
    }
    #spending-report-pdf .rp-pdf-legend li {
        display: grid;
        grid-template-columns: 10px 1fr auto;
        align-items: center;
        gap: 9px;
    }
    #spending-report-pdf .rp-pdf-legend-dot {
        width: 9px;
        height: 9px;
        border-radius: 50%;
    }
    #spending-report-pdf .rp-pdf-legend strong { color: #111827; }
    #spending-report-pdf .rp-pdf-payees {
        display: grid;
        gap: 12px;
        margin: 18px 0 0;
    }
    #spending-report-pdf .rp-pdf-payee-row {
        display: grid;
        grid-template-columns: 28px 220px minmax(0, 1fr) 120px;
        align-items: center;
        gap: 8px;
        min-height: 28px;
        font-size: 12px;
    }
    #spending-report-pdf .rp-pdf-payee-rank { color: #64748b; }
    #spending-report-pdf .rp-pdf-payee-name {
        color: #334155;
        text-align: right;
        overflow-wrap: anywhere;
    }
    #spending-report-pdf .rp-pdf-payee-track {
        height: 22px;
        overflow: hidden;
        background: #f1f3f8;
    }
    #spending-report-pdf .rp-pdf-payee-track i {
        display: block;
        height: 100%;
        background: #6959e8;
    }
    #spending-report-pdf .rp-pdf-payee-value {
        color: #334155;
        font-size: 11px;
        white-space: nowrap;
    }
    #spending-report-pdf .rp-pdf-points {
        display: grid;
        gap: 9px;
        margin: 6px 0 12px;
        padding: 0;
        list-style: none;
    }
    #spending-report-pdf .rp-pdf-points li {
        position: relative;
        padding-left: 18px;
        color: #1e293b;
    }
    #spending-report-pdf .rp-pdf-points li::before {
        position: absolute;
        top: 0.56em;
        left: 2px;
        width: 6px;
        height: 6px;
        border-radius: 50%;
        background: #6959e8;
        content: "";
    }
    #spending-report-pdf .rp-pdf-note {
        margin: 12px 0 0;
        color: #64748b;
        font-size: 13px;
        line-height: 1.45;
    }
</style>

<div id="spending-report-pdf" aria-hidden="true">
    <section class="rp-pdf-page rp-pdf-page--first">
        <header>
            <h1>Unified Spending Report</h1>
            <p class="rp-pdf-subtitle"><?= $rpPdfEscape($rpPdfCompanyName) ?> | Period shown: <?= $rpPdfEscape($rpPdfPeriod) ?> | Source: ERP system</p>
        </header>

        <section class="rp-pdf-section">
            <h2>What is this report?</h2>
            <p>This report summarizes payment vouchers recorded in the system for the selected period. It turns the current voucher data into key totals, chart summaries and follow-up points.</p>
        </section>

        <section class="rp-pdf-section">
            <h2>The Main Numbers</h2>
            <table class="rp-pdf-table rp-pdf-table--metrics">
                <colgroup><col><col><col></colgroup>
                <thead><tr><th>Item</th><th>Number</th><th>Meaning</th></tr></thead>
                <tbody>
                    <tr><th scope="row">Total Approved Spent</th><td><strong>TZS <?= $rpPdfEscape($rpPdfAmount($total_spent_tzs)) ?><br>(USD <?= $rpPdfEscape($rpPdfAmount($total_spent_usd)) ?>)</strong></td><td>Approved voucher spending, shown by currency</td></tr>
                    <tr><th scope="row">Total Vouchers</th><td><strong><?= $rpPdfEscape(number_format((int) $total_tx)) ?></strong></td><td>Number of vouchers recorded in the selected period</td></tr>
                    <tr><th scope="row">Pending Action</th><td><strong><?= $rpPdfEscape(number_format((int) $pending_count)) ?></strong></td><td>Vouchers currently waiting to be handled</td></tr>
                    <tr><th scope="row">Rejected Items</th><td><strong><?= $rpPdfEscape(number_format((int) $rejected_count)) ?></strong></td><td>Vouchers rejected in the selected period</td></tr>
                </tbody>
            </table>
        </section>

        <section class="rp-pdf-section">
            <h2>The Charts Explained</h2>
            <table class="rp-pdf-table rp-pdf-table--charts">
                <colgroup><col><col><col></colgroup>
                <thead><tr><th>Part</th><th>What it shows</th><th>What we see</th></tr></thead>
                <tbody>
                    <?php foreach ($rpPdfExplanationRows as $row): ?>
                        <tr><th scope="row"><?= $rpPdfEscape($row[0]) ?></th><td><?= $rpPdfEscape($row[1]) ?></td><td><?= $rpPdfBoldNumbers($row[2]) ?></td></tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </section>

        <footer class="rp-pdf-footer">
            <span><?= $rpPdfEscape($rpPdfCompanyName) ?> - Unified Spending Report</span><span>Page 1</span>
        </footer>
    </section>

    <section class="rp-pdf-page rp-pdf-page--second">
        <section class="rp-pdf-section">
            <h2>Payment Methods</h2>
            <p><?= $rpPdfBoldNumbers(isset($typeSlices[0]) ? 'The leading method is ' . $typeSlices[0]['label'] . ' (' . $rpPdfPercent($typeSlices[0]['pct'] ?? 0) . '%) of approved payment-method spend.' : 'No payment-method data was recorded for the selected period.') ?></p>
            <div class="rp-pdf-payment-layout">
                <div class="rp-pdf-donut-wrap">
                    <?= $rpPdfRing ?>
                    <div class="rp-pdf-donut-center">
                        <strong><?= $rpPdfEscape($typeTotal > 0 ? $rpPdfCenterPercent : '0%') ?></strong>
                        <span><?= $rpPdfEscape($typeTotal > 0 ? $rpPdfCenterLabel : 'No data') ?></span>
                    </div>
                </div>
                <ul class="rp-pdf-legend"><?= $rpPdfLegendHtml !== '' ? $rpPdfLegendHtml : '<li>No payment methods recorded.</li>' ?></ul>
            </div>
        </section>

        <section class="rp-pdf-section">
            <h2>Top Payees</h2>
            <p>These are the highest-paid payees among approved vouchers in the selected period. Bars are scaled to the largest payee total.</p>
            <div class="rp-pdf-payees">
                <?= $rpPdfPayeeRowsHtml !== '' ? $rpPdfPayeeRowsHtml : '<p>No approved payee totals were recorded for the selected period.</p>' ?>
            </div>
        </section>

        <section class="rp-pdf-section">
            <h2>Quick Points to Note</h2>
            <ul class="rp-pdf-points">
                <?php foreach ($rpPdfPoints as $point): ?>
                    <li><?= $rpPdfBoldNumbers($point) ?></li>
                <?php endforeach; ?>
            </ul>
            <p class="rp-pdf-note"><strong>Note:</strong> Amounts and summaries reflect the ERP report data for the selected period. Total approved spending is separated by currency; chart summaries follow the report's underlying voucher and voucher-item data.</p>
        </section>

        <footer class="rp-pdf-footer">
            <span><?= $rpPdfEscape($rpPdfCompanyName) ?> - Unified Spending Report</span><span>Page 2</span>
        </footer>
    </section>
</div>
