import { jsPDF } from 'jspdf';
import autoTable from 'jspdf-autotable';

function cellOrDash(value) {
  const text = value == null ? '' : String(value).trim();
  return text || '-';
}

function formatMoney(value) {
  return new Intl.NumberFormat('en-US', {
    minimumFractionDigits: 2,
    maximumFractionDigits: 2,
  }).format(Number(value) || 0);
}

function formatStatementDate(value) {
  const date = String(value || '').slice(0, 10);
  const parts = /^(\d{4})-(\d{2})-(\d{2})$/.exec(date);
  if (!parts) return '-';
  const monthNames = ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'];
  return `${parts[3]} ${monthNames[Number(parts[2]) - 1] || ''} ${parts[1]}`;
}

function formatHistoryDate(value) {
  const date = String(value || '').slice(0, 10);
  const parts = /^(\d{4})-(\d{2})-(\d{2})$/.exec(date);
  return parts ? `${parts[3]}/${parts[2]}/${parts[1]}` : '-';
}

function buildCustomerLabel(selectedCustomers = []) {
  const names = selectedCustomers
    .map((c) => String(c?.company_name ?? '').trim())
    .filter(Boolean);

  if (names.length === 0) return '';
  if (names.length === 1) {
    const code = String(selectedCustomers[0]?.customer_code ?? '').trim();
    return code ? `${names[0]} (${code})` : names[0];
  }
  return names.join('; ');
}

function safeFilenamePart(value, fallback = 'Customer') {
  const cleaned = String(value ?? '').replace(/[^A-Za-z0-9_.-]+/g, '_').replace(/^_+|_+$/g, '');
  return cleaned || fallback;
}

export function buildStatementPdfFilename(selectedCustomers = []) {
  const safeName = selectedCustomers.length === 1
    ? safeFilenamePart(selectedCustomers[0]?.customer_code, 'Customer')
    : 'Multiple_Customers';
  const stamp = new Date().toISOString().replace(/[-:T]/g, '').slice(0, 14);
  return `Customer_Statement_${safeName}_${stamp}.pdf`;
}

/**
 * Build and download a PDF that matches the on-screen statement ledger.
 *
 * @param {{ companyName?: string, statement?: object }} payload
 * @returns {Promise<string>} downloaded filename
 */
export async function exportStatementPdf({ companyName = 'Company', statement = {} }) {
  const selectedCustomers = statement.selected_customers || [];
  const transactions = statement.transactions || [];
  const customerLabel = buildCustomerLabel(selectedCustomers);
  const filename = buildStatementPdfFilename(selectedCustomers);

  const doc = new jsPDF({ orientation: 'landscape', unit: 'mm', format: 'a4' });
  const pageWidth = doc.internal.pageSize.getWidth();
  let y = 14;

  doc.setFont('helvetica', 'bold');
  doc.setFontSize(16);
  doc.text('CUSTOMER STATEMENT', pageWidth / 2, y, { align: 'center' });
  y += 8;

  if (customerLabel) {
    doc.setFontSize(11);
    doc.text(`Customer: ${customerLabel}`, pageWidth / 2, y, { align: 'center', maxWidth: pageWidth - 24 });
    y += 6;
  }

  doc.setFont('helvetica', 'normal');
  doc.setFontSize(10);
  doc.setTextColor(75, 85, 99);
  doc.text(
    `${companyName}  ·  Period: ${statement.date_from || ''} to ${statement.date_to || ''}`,
    pageWidth / 2,
    y,
    { align: 'center' },
  );
  y += 8;

  doc.setTextColor(17, 24, 39);
  doc.setFont('helvetica', 'bold');
  doc.setFontSize(10);
  const summary = [
    `Total Sales: TZS ${formatMoney(statement.grand_total)}`,
    `Total Payments: TZS ${formatMoney(statement.sum_paid)}`,
    `Outstanding Balance: TZS ${formatMoney(statement.closing_balance)}`,
  ].join('     ');
  doc.text(summary, pageWidth / 2, y, { align: 'center' });
  y += 6;

  const body = transactions.length
    ? transactions.map((row, index) => [
      String(index + 1),
      formatStatementDate(row.transaction_date),
      cellOrDash(row.description),
      cellOrDash(row.reference),
      formatMoney(row.total_sales),
      formatMoney(row.total_payments),
      formatMoney(row.balance),
      formatHistoryDate(row.generated_on),
    ])
    : [['', '', 'No transactions found for this statement period.', '', '', '', '', '']];

  autoTable(doc, {
    startY: y,
    head: [['#', 'Date', 'Description', 'Reference', 'Total Sales', 'Total Payments', 'Balance', 'Generated On']],
    body,
    theme: 'grid',
    styles: {
      font: 'helvetica',
      fontSize: 8,
      cellPadding: 2.2,
      textColor: [17, 24, 39],
      lineColor: [229, 231, 235],
      lineWidth: 0.2,
      overflow: 'linebreak',
    },
    headStyles: {
      fillColor: [243, 213, 138],
      textColor: [17, 24, 39],
      fontStyle: 'bold',
      halign: 'left',
    },
    columnStyles: {
      0: { cellWidth: 12 },
      4: { halign: 'right' },
      5: { halign: 'right' },
      6: { halign: 'right', fontStyle: 'bold' },
    },
    didParseCell: (hook) => {
      if (hook.section !== 'body' || transactions.length === 0) return;
      const row = transactions[hook.row.index];
      if (!row) return;
      if (hook.column.index === 6) {
        hook.cell.styles.textColor = Number(row.total_payments) > 0 ? [22, 163, 74] : [220, 38, 38];
      }
    },
    margin: { left: 10, right: 10 },
  });

  const pageCount = doc.getNumberOfPages();
  for (let i = 1; i <= pageCount; i += 1) {
    doc.setPage(i);
    doc.setFont('helvetica', 'normal');
    doc.setFontSize(8);
    doc.setTextColor(107, 114, 128);
    doc.text(
      `Generated ${formatHistoryDate(new Date().toISOString().slice(0, 10))}  ·  Page ${i} of ${pageCount}`,
      pageWidth / 2,
      doc.internal.pageSize.getHeight() - 8,
      { align: 'center' },
    );
  }

  doc.save(filename);
  return filename;
}
