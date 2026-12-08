<?php
if (!class_exists('ZipArchive')) {
    throw new RuntimeException('The PHP ZIP extension is required to create Excel exports.');
}

$xlsxEscape = static function ($value): string {
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_XML1, 'UTF-8');
};
$xlsxString = static function ($value, int $style = 4) use ($xlsxEscape): array {
    return ['value' => $xlsxEscape($value), 'type' => 'string', 'style' => $style];
};
$xlsxNumber = static function ($value, int $style = 5): array {
    return ['value' => (float) $value, 'type' => 'number', 'style' => $style];
};
$rows = [];
$addRow = static function (array $cells) use (&$rows): void {
    $rows[] = $cells;
};

$companyName = trim((string) ($_SESSION['company_name'] ?? ''));
if ($companyName === '' && defined('COMPANY_NAME')) {
    $companyName = (string) COMPANY_NAME;
}
if ($companyName === '') {
    $companyName = 'Company';
}
$startTimestamp = strtotime((string) $start_date);
$endTimestamp = strtotime((string) $end_date);
$periodStart = $startTimestamp === false ? (string) $start_date : date('d M Y', $startTimestamp);
$periodEnd = $endTimestamp === false ? (string) $end_date : date('d M Y', $endTimestamp);
$periodLabel = $filter_mode === 'all_time'
    ? 'All time through ' . $periodEnd
    : $periodStart . ' to ' . $periodEnd;

$addRow([1 => $xlsxString('Unified Spending Report', 1)]);
$addRow([1 => $xlsxString('Company', 2), 2 => $xlsxString($companyName, 2)]);
$addRow([1 => $xlsxString('Period', 2), 2 => $xlsxString($periodLabel, 2)]);
$addRow([]);
$addRow([
    1 => $xlsxString('Category', 3),
    2 => $xlsxString('Description', 3),
    3 => $xlsxString('Date', 3),
    4 => $xlsxString('Amount (TZS)', 3),
    5 => $xlsxString('Amount (USD)', 3),
    6 => $xlsxString('Count', 3),
    7 => $xlsxString('Status', 3),
    8 => $xlsxString('Details', 3),
]);

$addReportRow = static function (
    string $category,
    string $description,
    string $date = '',
    ?float $amountTzs = null,
    ?float $amountUsd = null,
    ?float $count = null,
    ?float $share = null
) use ($addRow, $xlsxString, $xlsxNumber): void {
    $addRow([
        1 => $xlsxString($category, 7),
        2 => $xlsxString($description),
        3 => $xlsxString($date),
        4 => $amountTzs === null ? $xlsxString('') : $xlsxNumber($amountTzs),
        5 => $amountUsd === null ? $xlsxString('') : $xlsxNumber($amountUsd),
        6 => $count === null ? $xlsxString('') : $xlsxNumber($count),
        7 => $xlsxString('✓ Good', 8),
        8 => $share === null ? $xlsxString('-') : $xlsxNumber($share / 100, 6),
    ]);
};

$addReportRow('Summary', 'Approved Spending', '', (float) $total_spent_tzs, (float) $total_spent_usd);
$addReportRow('Summary', 'Total Vouchers', '', null, null, (float) $total_tx);
$addReportRow('Summary', 'Pending Action', '', null, null, (float) $pending_count);
$addReportRow('Summary', 'Rejected Items', '', null, null, (float) $rejected_count);

$peakDay = null;
foreach ($daily_data as $day) {
    if ($peakDay === null || (float) ($day['approved_amount'] ?? 0) > (float) ($peakDay['approved_amount'] ?? 0)) {
        $peakDay = $day;
    }
}
if ($peakDay !== null) {
    $peakTimestamp = strtotime((string) ($peakDay['date'] ?? ''));
    $peakDate = $peakTimestamp === false ? (string) ($peakDay['date'] ?? '') : date('d M Y', $peakTimestamp);
    $addReportRow(
        'Daily Spending Trend',
        'Highest Spending Day',
        $peakDate,
        (float) ($peakDay['approved_amount'] ?? 0),
        null,
        (float) ($peakDay['total_vouchers'] ?? 0)
    );
}

foreach ($typeSlices as $slice) {
    $addReportRow(
        'Payment Methods',
        (string) ($slice['label'] ?? 'Other'),
        '',
        (float) ($slice['amount'] ?? 0),
        null,
        null,
        (float) ($slice['pct'] ?? 0)
    );
}
foreach (array_slice($dept_data, 0, 3) as $department) {
    $addReportRow(
        'Department Spending',
        (string) ($department['department'] ?? 'Unspecified'),
        '',
        (float) ($department['approved_amount'] ?? 0),
        null,
        (float) ($department['total_vouchers'] ?? 0)
    );
}
foreach (array_slice($payee_data, 0, 6) as $index => $payee) {
    $payeeName = trim((string) ($payee['payee_name'] ?? '')) ?: '(No payee)';
    $addReportRow(
        'Top Payees',
        '#' . ($index + 1) . ' ' . $payeeName,
        '',
        (float) ($payee['total_paid'] ?? 0),
        null,
        (float) ($payee['voucher_count'] ?? 0)
    );
}
foreach (array_slice($budget_data, 0, 3) as $budget) {
    $addReportRow(
        'Budget Utilization',
        (string) ($budget['budget_type'] ?? 'Unspecified'),
        '',
        (float) ($budget['total_amount'] ?? 0)
    );
}
foreach ($purposeSlices as $purpose) {
    $addReportRow(
        'PV Purpose',
        (string) ($purpose['label'] ?? 'Other'),
        '',
        (float) ($purpose['amount'] ?? 0),
        null,
        null,
        (float) ($purpose['pct'] ?? 0)
    );
}

$columnName = static function (int $number): string {
    $name = '';
    while ($number > 0) {
        $number--;
        $name = chr(65 + ($number % 26)) . $name;
        $number = intdiv($number, 26);
    }
    return $name;
};
$sheetRowsXml = '';
foreach ($rows as $rowIndex => $cells) {
    $rowNumber = $rowIndex + 1;
    $rowHeight = $rowNumber === 1 ? ' ht="30" customHeight="1"' : ($rowNumber === 5 ? ' ht="24" customHeight="1"' : '');
    $sheetRowsXml .= '<row r="' . $rowNumber . '"' . $rowHeight . '>';
    foreach ($cells as $columnIndex => $cell) {
        $reference = $columnName((int) $columnIndex) . $rowNumber;
        $styleAttribute = ' s="' . (int) $cell['style'] . '"';
        if ($cell['type'] === 'number') {
            $number = rtrim(rtrim(sprintf('%.10F', (float) $cell['value']), '0'), '.');
            $sheetRowsXml .= '<c r="' . $reference . '"' . $styleAttribute . '><v>' . ($number === '' ? '0' : $number) . '</v></c>';
        } else {
            $sheetRowsXml .= '<c r="' . $reference . '"' . $styleAttribute . ' t="inlineStr"><is><t xml:space="preserve">'
                . $cell['value'] . '</t></is></c>';
        }
    }
    $sheetRowsXml .= '</row>';
}

$lastRow = count($rows);
$sheetXml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
    . '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"'
    . ' xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
    . '<dimension ref="A1:H' . $lastRow . '"/>'
    . '<sheetViews><sheetView workbookViewId="0"><pane ySplit="5" topLeftCell="A6" activePane="bottomLeft" state="frozen"/>'
    . '<selection pane="bottomLeft" activeCell="A6" sqref="A6"/></sheetView></sheetViews>'
    . '<sheetFormatPr defaultRowHeight="20"/>'
    . '<cols>'
    . '<col min="1" max="1" width="24" customWidth="1"/>'
    . '<col min="2" max="2" width="38" customWidth="1"/>'
    . '<col min="3" max="3" width="16" customWidth="1"/>'
    . '<col min="4" max="4" width="20" customWidth="1"/>'
    . '<col min="5" max="5" width="18" customWidth="1"/>'
    . '<col min="6" max="6" width="16" customWidth="1"/>'
    . '<col min="7" max="7" width="16" customWidth="1"/>'
    . '<col min="8" max="8" width="14" customWidth="1"/>'
    . '</cols>'
    . '<sheetData>' . $sheetRowsXml . '</sheetData>'
    . '<autoFilter ref="A5:H' . $lastRow . '"/>'
    . '<mergeCells count="3"><mergeCell ref="A1:H1"/><mergeCell ref="B2:H2"/><mergeCell ref="B3:H3"/></mergeCells>'
    . '<pageMargins left="0.3" right="0.3" top="0.5" bottom="0.5" header="0.2" footer="0.2"/>'
    . '</worksheet>';

$stylesXml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
    . '<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
    . '<numFmts count="1"><numFmt numFmtId="164" formatCode="0.0%"/></numFmts>'
    . '<fonts count="6">'
    . '<font><sz val="11"/><name val="Arial"/><color rgb="FF1F2937"/></font>'
    . '<font><b/><sz val="18"/><name val="Arial"/><color rgb="FFFFFFFF"/></font>'
    . '<font><b/><sz val="10"/><name val="Arial"/><color rgb="FFFFFFFF"/></font>'
    . '<font><b/><sz val="11"/><name val="Arial"/><color rgb="FF111827"/></font>'
    . '<font><b/><sz val="11"/><name val="Arial"/><color rgb="FF0563C1"/></font>'
    . '<font><b/><sz val="10"/><name val="Arial"/><color rgb="FF15803D"/></font>'
    . '</fonts>'
    . '<fills count="4"><fill><patternFill patternType="none"/></fill>'
    . '<fill><patternFill patternType="gray125"/></fill>'
    . '<fill><patternFill patternType="solid"><fgColor rgb="FF003366"/></patternFill></fill>'
    . '<fill><patternFill patternType="solid"><fgColor rgb="FFE2F0D9"/></patternFill></fill></fills>'
    . '<borders count="2"><border><left/><right/><top/><bottom/><diagonal/></border>'
    . '<border><left style="thin"><color rgb="FFE4E7EF"/></left><right style="thin"><color rgb="FFE4E7EF"/></right>'
    . '<top style="thin"><color rgb="FFE4E7EF"/></top><bottom style="thin"><color rgb="FFE4E7EF"/></bottom><diagonal/></border></borders>'
    . '<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>'
    . '<cellXfs count="9">'
    . '<xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/>'
    . '<xf numFmtId="0" fontId="1" fillId="2" borderId="0" xfId="0" applyFont="1" applyFill="1" applyAlignment="1"><alignment horizontal="center" vertical="center"/></xf>'
    . '<xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/>'
    . '<xf numFmtId="0" fontId="2" fillId="2" borderId="1" xfId="0" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment horizontal="center" vertical="center" wrapText="1"/></xf>'
    . '<xf numFmtId="0" fontId="0" fillId="0" borderId="1" xfId="0" applyAlignment="1"><alignment vertical="center"/></xf>'
    . '<xf numFmtId="3" fontId="3" fillId="0" borderId="1" xfId="0" applyAlignment="1"><alignment horizontal="right" vertical="center"/></xf>'
    . '<xf numFmtId="164" fontId="3" fillId="0" borderId="1" xfId="0" applyAlignment="1"><alignment horizontal="right" vertical="center"/></xf>'
    . '<xf numFmtId="0" fontId="4" fillId="0" borderId="1" xfId="0" applyAlignment="1"><alignment vertical="center"/></xf>'
    . '<xf numFmtId="0" fontId="5" fillId="3" borderId="1" xfId="0" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment horizontal="center" vertical="center"/></xf>'
    . '</cellXfs>'
    . '<cellStyles count="1"><cellStyle name="Normal" xfId="0" builtinId="0"/></cellStyles>'
    . '</styleSheet>';

$contentTypesXml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
    . '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
    . '<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
    . '<Default Extension="xml" ContentType="application/xml"/>'
    . '<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
    . '<Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>'
    . '<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>'
    . '</Types>';
$rootRelsXml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
    . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
    . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>'
    . '</Relationships>';
$workbookXml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
    . '<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"'
    . ' xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
    . '<sheets><sheet name="Spending Report" sheetId="1" r:id="rId1"/></sheets></workbook>';
$workbookRelsXml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
    . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
    . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/>'
    . '<Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/>'
    . '</Relationships>';

$tempPath = tempnam(sys_get_temp_dir(), 'spending-report-');
if ($tempPath === false) {
    throw new RuntimeException('Could not create a temporary Excel report.');
}

try {
    $zip = new ZipArchive();
    if ($zip->open($tempPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
        throw new RuntimeException('Could not open the temporary Excel report.');
    }
    $zipEntries = [
        '[Content_Types].xml' => $contentTypesXml,
        '_rels/.rels' => $rootRelsXml,
        'xl/workbook.xml' => $workbookXml,
        'xl/_rels/workbook.xml.rels' => $workbookRelsXml,
        'xl/worksheets/sheet1.xml' => $sheetXml,
        'xl/styles.xml' => $stylesXml,
    ];
    foreach ($zipEntries as $entryName => $entryContents) {
        if (!$zip->addFromString($entryName, $entryContents)) {
            $zip->close();
            throw new RuntimeException('Could not add report data to the Excel workbook.');
        }
    }
    if (!$zip->close()) {
        throw new RuntimeException('Could not finish the Excel report.');
    }

    $filenameStart = preg_replace('/[^0-9-]/', '', (string) $start_date);
    $filenameEnd = preg_replace('/[^0-9-]/', '', (string) $end_date);
    header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
    header('Content-Disposition: attachment; filename="spending_report_' . $filenameStart . '_to_' . $filenameEnd . '.xlsx"');
    header('Content-Length: ' . filesize($tempPath));
    if (readfile($tempPath) === false) {
        throw new RuntimeException('Could not send the Excel report.');
    }
} finally {
    if (is_file($tempPath)) {
        unlink($tempPath);
    }
}
exit;
