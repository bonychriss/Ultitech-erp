<?php
/**
 * Ensure imported Roadmaster invoice lines expose Excel part numbers.
 * Only fills missing "[PART]" markers in description — never overwrites an existing one.
 *
 * Usage:
 *   C:\xampp\php\php.exe "sales rdm/_fix_part_numbers.php"
 *   C:\xampp\php\php.exe "sales rdm/_fix_part_numbers.php" --live
 */
declare(strict_types=1);

$dryRun = in_array('--dry-run', $argv ?? [], true);
$live = in_array('--live', $argv ?? [], true);
$importTag = 'Imported from SALES 2026.xlsx';
$jsonPath = __DIR__ . DIRECTORY_SEPARATOR . '_parsed_sales.json';

$dbName = 'roadmaster_db-35313030b5e8';
if ($live) {
    require dirname(__DIR__) . '/env.php';
    $dbHost = trim((string) ($ROADMASTER_DB_HOST ?? 'sdb-86.hosting.stackcp.net'));
    $dbName = trim((string) ($ROADMASTER_DB_NAME ?? $dbName));
    $dbUser = trim((string) ($DB_USER ?? ''));
    $dbPass = (string) ($DB_PASS ?? '');
    if ($dbUser === '' || $dbHost === '' || $dbHost === '127.0.0.1' || $dbHost === 'localhost') {
        fwrite(STDERR, "Refusing --live: bad Roadmaster credentials/host.\n");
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
    [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]
);

echo ($live ? 'LIVE' : 'LOCAL') . ' DB=' . $pdo->query('SELECT DATABASE()')->fetchColumn() . "\n";

$payload = is_file($jsonPath) ? json_decode((string) file_get_contents($jsonPath), true) : null;
$byRow = [];
if (is_array($payload) && !empty($payload['items'])) {
    foreach ($payload['items'] as $item) {
        $row = (int) ($item['row'] ?? 0);
        $part = trim((string) ($item['part_number'] ?? ''));
        $name = trim((string) ($item['part_name'] ?? ''));
        if ($row > 0) {
            $byRow[$row] = ['part' => $part, 'name' => $name];
        }
    }
}

$invStmt = $pdo->prepare(
    "SELECT i.invoice_number, i.notes, soi.id AS line_id, soi.description, soi.quantity, soi.unit_price
     FROM invoices i
     INNER JOIN sales_order_items soi ON soi.order_id = i.order_id
     WHERE i.notes LIKE ?
     ORDER BY i.id, soi.id"
);
$invStmt->execute(['%' . $importTag . '%']);
$lines = $invStmt->fetchAll();

$fixed = 0;
$skipped = 0;

foreach ($lines as $line) {
    $desc = trim((string) ($line['description'] ?? ''));
    if ($desc !== '' && preg_match('/\[[^\[\]]+\]\s*$/u', $desc)) {
        $skipped++;
        continue; // already has a part marker
    }

    $notes = (string) ($line['notes'] ?? '');
    if (!preg_match('/source_rows=([0-9,]+)/', $notes, $m)) {
        $skipped++;
        continue;
    }
    $rowIds = array_values(array_filter(array_map('intval', explode(',', $m[1]))));
    $qty = round((float) ($line['quantity'] ?? 0), 4);
    $price = round((float) ($line['unit_price'] ?? 0), 4);

    $candidates = [];
    foreach ($rowIds as $rid) {
        if (!isset($byRow[$rid]) || $byRow[$rid]['part'] === '') {
            continue;
        }
        $name = $byRow[$rid]['name'];
        if ($desc !== '' && strcasecmp($desc, $name) !== 0) {
            continue;
        }
        $candidates[] = $byRow[$rid]['part'];
    }

    // Fallback: unique unused part among invoice rows with same name in excel.
    $candidates = array_values(array_unique($candidates));
    if (count($candidates) !== 1) {
        echo "SKIP ambiguous line={$line['line_id']} inv={$line['invoice_number']} desc={$desc}\n";
        $skipped++;
        continue;
    }

    $part = $candidates[0];
    $newDesc = $desc . ' [' . $part . ']';
    echo ($dryRun ? '[dry-run] ' : '') . "DESC line={$line['line_id']} => {$newDesc}\n";
    if (!$dryRun) {
        $pdo->prepare('UPDATE sales_order_items SET description = ? WHERE id = ?')
            ->execute([$newDesc, (int) $line['line_id']]);
    }
    $fixed++;
}

echo "desc_fixed={$fixed} skipped={$skipped}\n";
