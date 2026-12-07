import openpyxl, datetime, json, re
from collections import defaultdict

wb = openpyxl.load_workbook(r'C:\xampp\htdocs\public_html\sales rdm\SALES 2026.xlsx', data_only=True)
ws = wb['Sheet3']

def parse_date(v):
    if v is None or str(v).strip() == '':
        return None
    if isinstance(v, datetime.datetime):
        d = v.date()
        # Spreadsheet dates were typed as DMY but Excel stored many as MDY.
        if d.day <= 12:
            try:
                d = datetime.date(d.year, d.day, d.month)
            except ValueError:
                pass
        return d.isoformat()
    s = str(v).strip()
    if s.upper() == 'DATE':
        return None
    for fmt in ('%d/%m/%Y', '%d/%m/%y', '%d-%m-%Y', '%Y-%m-%d'):
        try:
            return datetime.datetime.strptime(s, fmt).date().isoformat()
        except ValueError:
            pass
    return None

items = []
pending = []
carry_date = None

def flush_pending(date_s):
    global pending
    for p in pending:
        p['date'] = date_s
        items.append(p)
    pending = []

for i, row in enumerate(ws.iter_rows(values_only=True), 1):
    if i <= 2:
        continue
    month, date, part, name, qty, price, total, customer, tin, vrn = (list(row) + [None] * 10)[:10]
    name_s = (str(name).strip() if name is not None else '')
    if not name_s:
        # still allow pure date carry updates
        d = parse_date(date)
        if d:
            carry_date = d
            flush_pending(carry_date)
        continue
    if re.search(r'total\s*sales', name_s, re.I):
        carry_date = None
        continue
    if str(part).strip().upper() == 'PART NUMBER' or str(qty).strip().upper() == 'QUANTITY' or str(date).strip().upper() == 'DATE':
        continue
    try:
        qty_f = float(qty or 0)
        price_f = float(price or 0)
        total_f = float(total or 0)
    except (TypeError, ValueError):
        continue
    if qty_f <= 0:
        continue
    if total_f <= 0:
        total_f = round(qty_f * price_f, 2)

    d = parse_date(date)
    if d:
        carry_date = d
        flush_pending(carry_date)

    rec = {
        'row': i,
        'date': carry_date,
        'part_number': '' if part is None else str(part).strip(),
        'part_name': name_s,
        'qty': qty_f,
        'unit_price': price_f,
        'total': total_f,
        'customer': '' if customer is None else str(customer).strip(),
        'tin': '' if tin is None else str(tin).strip(),
        'vrn': '' if vrn is None else str(vrn).strip(),
        'month_hint': '' if month is None else str(month).strip(),
    }
    if carry_date:
        items.append(rec)
    else:
        pending.append(rec)

flush_pending(carry_date)  # drop if still undated
items = [x for x in items if x.get('date') and x.get('customer')]

groups = defaultdict(list)
for x in items:
    groups[(x['date'], x['customer'])].append(x)

print('items', len(items))
print('invoice groups', len(groups))
print('grand total', round(sum(i['total'] for i in items), 2))
for k, v in sorted(groups.items(), key=lambda kv: (kv[0][0] or '', kv[0][1])):
    print(k, 'lines', len(v), 'sum', round(sum(i['total'] for i in v), 2))

payload = {
    'source': 'SALES 2026.xlsx',
    'tax_rate': 0.18,
    'amounts_are_vat_inclusive': True,
    'items': items,
    'groups': [
        {
            'date': d,
            'customer': c,
            'items': v,
            'gross_total': round(sum(i['total'] for i in v), 2),
        }
        for (d, c), v in sorted(groups.items(), key=lambda kv: (kv[0][0] or '', kv[0][1]))
    ],
}
out = r'C:\xampp\htdocs\public_html\sales rdm\_parsed_sales.json'
with open(out, 'w', encoding='utf-8') as f:
    json.dump(payload, f, indent=2)
print('wrote', out)
