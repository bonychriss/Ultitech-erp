<?php
/**
 * Import SALES 2026.xlsx into Roadmaster ERP DB only.
 *
 * Usage:
 *   C:\xampp\php\php.exe "sales rdm/import_roadmaster_sales.php"
 *   C:\xampp\php\php.exe "sales rdm/import_roadmaster_sales.php" --dry-run
 *   C:\xampp\php\php.exe "sales rdm/import_roadmaster_sales.php" --live
 *   C:\xampp\php\php.exe "sales rdm/import_roadmaster_sales.php" --live --dry-run
 */
declare(strict_types=1);

$dryRun = in_array('--dry-run', $argv ?? [], true);
$live = in_array('--live', $argv ?? [], true);
$jsonPath = __DIR__ . DIRECTORY_SEPARATOR . '_parsed_sales.json';
if (!is_file($jsonPath)) {
    fwrite(STDERR, "Missing {$jsonPath}. Run _parse_sales.py first.\n");
    exit(1);
}

$payload = json_decode((string) file_get_contents($jsonPath), true);
if (!is_array($payload) || empty($payload['groups'])) {
    fwrite(STDERR, "Invalid parsed sales JSON.\n");
    exit(1);
}

$dbName = 'roadmaster_db-35313030b5e8';
if ($live) {
    // Use production env.php credentials (not env.local.php).
    require dirname(__DIR__) . '/env.php';
    $dbHost = trim((string) ($ROADMASTER_DB_HOST ?? 'sdb-86.hosting.stackcp.net'));
    $dbName = trim((string) ($ROADMASTER_DB_NAME ?? $dbName));
    $dbUser = trim((string) ($DB_USER ?? ''));
    $dbPass = (string) ($DB_PASS ?? '');
    if ($dbHost === '' || $dbHost === '127.0.0.1' || $dbHost === 'localhost') {
        fwrite(STDERR, "Refusing --live: ROADMASTER_DB_HOST is local.\n");
        exit(1);
    }
    if ($dbUser === '') {
        fwrite(STDERR, "Refusing --live: DB_USER missing in env.php.\n");
        exit(1);
    }
} else {
    $dbHost = '127.0.0.1';
    $dbUser = 'root';
    $dbPass = '';
}

$pdo = new PDO(
    'mysql:host=' . $dbHost . ';dbname=' . $dbName . ';charset=utf8mb4',
    $dbUser,
    $dbPass,
    [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_TIMEOUT => 20,
    ]
);

$hostRow = $pdo->query('SELECT @@hostname AS h, DATABASE() AS db')->fetch();
echo ($live ? 'LIVE' : 'LOCAL') . " target DB: {$hostRow['db']} on {$hostRow['h']} ({$dbHost})\n";
if (stripos((string) $hostRow['db'], 'roadmaster') === false) {
    fwrite(STDERR, "Refusing to import: database is not Roadmaster.\n");
    exit(1);
}
if ($live && (stripos((string) $hostRow['h'], 'stack') === false && stripos((string) $dbHost, 'stackcp') === false)) {
    fwrite(STDERR, "Refusing --live: unexpected host '{$hostRow['h']}'.\n");
    exit(1);
}

$companyId = 2;
$userId = (int) ($pdo->query('SELECT id FROM users WHERE username = \'adminRoadmaster\' LIMIT 1')->fetchColumn() ?: 1);
$taxRate = (float) ($payload['tax_rate'] ?? 0.18);
$importTag = 'Imported from SALES 2026.xlsx';

function norm_key(string $s): string
{
    $s = strtoupper(trim($s));
    $s = preg_replace('/\s+/', ' ', $s) ?? $s;
    return $s;
}

function next_customer_code(PDO $pdo): string
{
    $year = date('Y');
    $prefix = 'CUST-' . $year . '-(';
    $max = 0;
    $stmt = $pdo->query('SELECT customer_code FROM customers WHERE customer_code LIKE ' . $pdo->quote($prefix . '%'));
    foreach ($stmt->fetchAll(PDO::FETCH_COLUMN) as $code) {
        if (preg_match('/\((\d+)\)\s*$/', (string) $code, $m)) {
            $max = max($max, (int) $m[1]);
        }
    }
    return $prefix . str_pad((string) ($max + 1), 3, '0', STR_PAD_LEFT) . ')';
}

function find_or_create_customer(PDO $pdo, array $sample, bool $dryRun): int
{
    $name = trim((string) ($sample['customer'] ?? ''));
    $tin = trim((string) ($sample['tin'] ?? ''));
    $vrn = trim((string) ($sample['vrn'] ?? ''));
    if ($name === '') {
        throw new RuntimeException('Customer name missing');
    }

    $stmt = $pdo->prepare('SELECT id FROM customers WHERE UPPER(TRIM(company_name)) = UPPER(TRIM(?)) LIMIT 1');
    $stmt->execute([$name]);
    $id = (int) ($stmt->fetchColumn() ?: 0);
    if ($id > 0) {
        if ($tin !== '' || $vrn !== '') {
            $upd = $pdo->prepare('UPDATE customers SET tin = COALESCE(NULLIF(tin, \'\'), ?), vrn = COALESCE(NULLIF(vrn, \'\'), ?), tax_number = COALESCE(NULLIF(tax_number, \'\'), ?) WHERE id = ?');
            $upd->execute([$tin, $vrn, $tin, $id]);
        }
        return $id;
    }

    if ($dryRun) {
        echo "  [dry-run] create customer {$name}\n";
        return -1;
    }

    $code = next_customer_code($pdo);
    $ins = $pdo->prepare('INSERT INTO customers (customer_code, company_name, contact_person, tin, vrn, tax_number, currency, customer_type, status, created_by) VALUES (?, ?, ?, ?, ?, ?, \'TZS\', \'corporate\', \'active\', ?)');
    $ins->execute([$code, $name, $name, $tin, $vrn, $tin, $GLOBALS['userId']]);
    return (int) $pdo->lastInsertId();
}

function find_or_create_product(PDO $pdo, array $line, bool $dryRun): int
{
    $code = trim((string) ($line['part_number'] ?? ''));
    $name = trim((string) ($line['part_name'] ?? ''));
    $price = (float) ($line['unit_price'] ?? 0);

    // Prefer exact part-number match so different Excel parts never share one product.
    if ($code !== '') {
        $stmt = $pdo->prepare('SELECT id FROM products WHERE product_code = ? LIMIT 1');
        $stmt->execute([$code]);
        $id = (int) ($stmt->fetchColumn() ?: 0);
        if ($id > 0) {
            return $id;
        }
    }

    // Name fallback only when Excel had no part number.
    if ($code === '' && $name !== '') {
        $stmt = $pdo->prepare('SELECT id FROM products WHERE UPPER(TRIM(name)) = UPPER(TRIM(?)) LIMIT 1');
        $stmt->execute([$name]);
        $id = (int) ($stmt->fetchColumn() ?: 0);
        if ($id > 0) {
            return $id;
        }
    }

    if ($dryRun) {
        echo "  [dry-run] create product " . ($code !== '' ? $code : $name) . "\n";
        return -1;
    }

    if ($code === '') {
        // Excel had no PART NUMBER — still give a readable stable code.
        $slug = strtoupper(trim((string) preg_replace('/[^A-Za-z0-9]+/', '-', $name), '-'));
        if ($slug === '') {
            $slug = 'ITEM';
        }
        $code = 'NP-' . substr($slug, 0, 24);
        $stmt = $pdo->prepare('SELECT id FROM products WHERE product_code = ? LIMIT 1');
        $stmt->execute([$code]);
        $id = (int) ($stmt->fetchColumn() ?: 0);
        if ($id > 0) {
            return $id;
        }
    }

    $cols = $pdo->query('SHOW COLUMNS FROM products')->fetchAll(PDO::FETCH_COLUMN, 0) ?: [];
    $fields = ['product_code', 'name'];
    $values = [$code, $name !== '' ? $name : $code];
    if (in_array('price', $cols, true)) {
        $fields[] = 'price';
        $values[] = $price;
    }
    if (in_array('unit_price', $cols, true)) {
        $fields[] = 'unit_price';
        $values[] = $price;
    }
    if (in_array('selling_price', $cols, true)) {
        $fields[] = 'selling_price';
        $values[] = $price;
    }
    if (in_array('item_type', $cols, true)) {
        $fields[] = 'item_type';
        $values[] = 'spare_part';
    }
    if (in_array('company_id', $cols, true)) {
        $fields[] = 'company_id';
        $values[] = $GLOBALS['companyId'];
    }
    if (in_array('created_by', $cols, true)) {
        $fields[] = 'created_by';
        $values[] = $GLOBALS['userId'];
    }
    if (in_array('status', $cols, true)) {
        $fields[] = 'status';
        $values[] = 'active';
    }

    $sql = 'INSERT INTO products (' . implode(', ', $fields) . ') VALUES (' . implode(', ', array_fill(0, count($fields), '?')) . ')';
    $pdo->prepare($sql)->execute($values);
    return (int) $pdo->lastInsertId();
}

function next_invoice_number(PDO $pdo, int $companyId): string
{
    $year = (int) date('Y');
    $ownTx = !$pdo->inTransaction();
    if ($ownTx) {
        $pdo->beginTransaction();
    }
    try {
        $stmt = $pdo->prepare('SELECT id, prefix, next_number, padding FROM document_sequences WHERE company_id = ? AND document_type = ? AND year = ? FOR UPDATE');
        $stmt->execute([$companyId, 'invoice', $year]);
        $row = $stmt->fetch();
        if (!$row) {
            $prefix = 'Inv/{YEAR}/';
            $next = 1;
            $padding = 3;
            $pdo->prepare('INSERT INTO document_sequences (company_id, document_type, prefix, next_number, padding, year) VALUES (?, \'invoice\', ?, ?, ?, ?)')
                ->execute([$companyId, $prefix, 2, $padding, $year]);
        } else {
            $prefix = (string) $row['prefix'];
            $next = (int) $row['next_number'];
            $padding = (int) ($row['padding'] ?? 3);
            $pdo->prepare('UPDATE document_sequences SET next_number = next_number + 1, updated_at = NOW() WHERE id = ?')
                ->execute([(int) $row['id']]);
        }
        if ($ownTx) {
            $pdo->commit();
        }
    } catch (Throwable $e) {
        if ($ownTx && $pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }

    $num = str_pad((string) $next, max(1, $padding), '0', STR_PAD_LEFT);
    return str_replace('{YEAR}', (string) $year, $prefix) . $num;
}

function next_order_number(PDO $pdo): string
{
    $year = date('Y');
    $stmt = $pdo->query("SELECT order_number FROM sales_orders WHERE order_number LIKE 'SO-{$year}-%'");
    $max = 0;
    foreach ($stmt->fetchAll(PDO::FETCH_COLUMN) as $num) {
        if (preg_match('/SO-\d{4}-(\d+)/', (string) $num, $m)) {
            $max = max($max, (int) $m[1]);
        }
    }
    return 'SO-' . $year . '-' . str_pad((string) ($max + 1), 5, '0', STR_PAD_LEFT);
}

function invoice_already_imported(PDO $pdo, int $customerId, string $date, float $gross): ?string
{
    $stmt = $pdo->prepare(
        "SELECT invoice_number FROM invoices
         WHERE customer_id = ? AND invoice_date = ? AND ABS(total_amount - ?) < 0.05
           AND notes LIKE ?
         LIMIT 1"
    );
    $stmt->execute([$customerId, $date, $gross, '%' . $GLOBALS['importTag'] . '%']);
    $num = $stmt->fetchColumn();
    return $num ? (string) $num : null;
}

$created = 0;
$skipped = 0;
$errors = 0;

echo ($dryRun ? "DRY RUN � " : '') . 'Importing ' . count($payload['groups']) . " invoice groups into Roadmaster...\n";

foreach ($payload['groups'] as $group) {
    $date = (string) ($group['date'] ?? '');
    $customerName = (string) ($group['customer'] ?? '');
    $lines = $group['items'] ?? [];
    $gross = round((float) ($group['gross_total'] ?? 0), 2);
    if ($date === '' || $customerName === '' || $lines === [] || $gross <= 0) {
        echo "SKIP invalid group: {$date} / {$customerName}\n";
        $skipped++;
        continue;
    }

    $sample = $lines[0];
    try {
        if (!$dryRun) {
            $pdo->beginTransaction();
        }

        $customerId = find_or_create_customer($pdo, $sample, $dryRun);
        if (!$dryRun) {
            $existing = invoice_already_imported($pdo, $customerId, $date, $gross);
            if ($existing) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                echo "SKIP already imported {$date} {$customerName} => {$existing}\n";
                $skipped++;
                continue;
            }
        }

        $subtotal = round($gross / (1 + $taxRate), 2);
        $tax = round($gross - $subtotal, 2);
        $due = (new DateTimeImmutable($date))->modify('+30 days')->format('Y-m-d');

        $productIds = [];
        foreach ($lines as $line) {
            $productIds[] = find_or_create_product($pdo, $line, $dryRun);
        }

        if ($dryRun) {
            echo "OK plan {$date} {$customerName} lines=" . count($lines) . " gross={$gross} tax={$tax} subtotal={$subtotal}\n";
            $created++;
            continue;
        }

        $orderNumber = next_order_number($pdo);
        $orderSql = 'INSERT INTO sales_orders (
            order_number, customer_id, created_by, doc_type, status, order_type, company_id,
            quote_date, valid_until, subtotal, discount_amount, tax_amount, shipping_charges, total_amount, currency
        ) VALUES (?, ?, ?, \'invoice\', \'invoiced\', \'spare\', ?, ?, ?, ?, 0, ?, 0, ?, \'TZS\')';
        $pdo->prepare($orderSql)->execute([
            $orderNumber,
            $customerId,
            $userId,
            $companyId,
            $date,
            $due,
            $subtotal,
            $tax,
            $gross,
        ]);
        $orderId = (int) $pdo->lastInsertId();

        $soiCols = $pdo->query('SHOW COLUMNS FROM sales_order_items')->fetchAll(PDO::FETCH_COLUMN, 0) ?: [];
        $textCol = in_array('description', $soiCols, true) ? 'description'
            : (in_array('notes', $soiCols, true) ? 'notes' : null);
        $itemFields = ['order_id', 'product_id', 'quantity', 'unit_price'];
        if (in_array('discount_percentage', $soiCols, true)) {
            $itemFields[] = 'discount_percentage';
        }
        if (in_array('line_total', $soiCols, true)) {
            $itemFields[] = 'line_total';
        }
        if ($textCol !== null) {
            $itemFields[] = $textCol;
        }
        $itemSql = 'INSERT INTO sales_order_items (' . implode(', ', $itemFields) . ') VALUES ('
            . implode(', ', array_fill(0, count($itemFields), '?')) . ')';
        $itemStmt = $pdo->prepare($itemSql);
        foreach ($lines as $idx => $line) {
            $qty = (float) $line['qty'];
            $unit = (float) $line['unit_price'];
            $lineTotal = round((float) ($line['total'] ?: ($qty * $unit)), 2);
            $desc = trim((string) $line['part_name']);
            if (!empty($line['part_number'])) {
                $desc .= ' [' . $line['part_number'] . ']';
            }
            $vals = [$orderId, $productIds[$idx], $qty, $unit];
            if (in_array('discount_percentage', $itemFields, true)) {
                $vals[] = 0;
            }
            if (in_array('line_total', $itemFields, true)) {
                $vals[] = $lineTotal;
            }
            if ($textCol !== null) {
                $vals[] = $desc;
            }
            $itemStmt->execute($vals);
        }

        $invoiceNumber = next_invoice_number($pdo, $companyId);
        $notes = $importTag . ' | source_rows=' . implode(',', array_map(static fn ($l) => (string) $l['row'], $lines));
        $invSql = 'INSERT INTO invoices (
            invoice_number, order_id, customer_id, invoice_date, due_date,
            subtotal, discount_amount, tax_amount, shipping_charges, total_amount,
            amount_paid, status, notes, created_by
        ) VALUES (?, ?, ?, ?, ?, ?, 0, ?, 0, ?, 0, \'sent\', ?, ?)';
        $pdo->prepare($invSql)->execute([
            $invoiceNumber,
            $orderId,
            $customerId,
            $date,
            $due,
            $subtotal,
            $tax,
            $gross,
            $notes,
            $userId,
        ]);
        $invoiceId = (int) $pdo->lastInsertId();

        $pdo->commit();
        echo "OK {$invoiceNumber} {$date} {$customerName} lines=" . count($lines) . " total={$gross}\n";
        $created++;
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        $errors++;
        echo "ERROR {$date} {$customerName}: " . $e->getMessage() . "\n";
    }
}

echo "\nDone. created={$created} skipped={$skipped} errors={$errors}\n";
if ($errors > 0) {
    exit(1);
}
