<?php

declare(strict_types=1);

function e(?string $value): string
{
    return htmlspecialchars($value ?? '', ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function e_multiline(?string $value): string
{
    return nl2br(e($value), false);
}

function format_money(mixed $amount): string
{
    return '₱' . number_format((float) $amount, 2);
}

function format_qar(mixed $amount): string
{
    return 'QAR ' . number_format((float) $amount, 2);
}

function format_rate(mixed $rate): string
{
    $formatted = rtrim(rtrim(number_format((float) $rate, 8, '.', ''), '0'), '.');

    return $formatted === '' ? '0' : $formatted;
}

function parse_qar_to_php_rate(mixed $value): ?float
{
    $raw = trim((string) $value);
    if ($raw === '' || !is_numeric($raw)) {
        return null;
    }

    $rate = round((float) $raw, 8);
    if ($rate <= 1) {
        return null;
    }

    return $rate;
}

function current_qar_to_php_rate(?PDO $pdo = null): ?float
{
    $pdo = $pdo ?? db();
    $stmt = $pdo->prepare('SELECT setting_value FROM settings WHERE setting_key = ? LIMIT 1');
    $stmt->execute(['qar_to_php_rate']);
    $value = $stmt->fetchColumn();
    if ($value === false) {
        return null;
    }

    return parse_qar_to_php_rate($value);
}

function save_qar_to_php_rate(PDO $pdo, float $rate): void
{
    $stmt = $pdo->prepare(
        'INSERT INTO settings (setting_key, setting_value) VALUES (?, ?)
         ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)'
    );
    $stmt->execute(['qar_to_php_rate', format_rate($rate)]);
}

function invoice_qar_to_php_rate(array $invoice): ?float
{
    $stored = parse_qar_to_php_rate($invoice['qar_to_php_rate'] ?? null);
    if ($stored !== null) {
        return $stored;
    }

    return current_qar_to_php_rate();
}

function convert_php_to_qar(mixed $amount, float $rate): float
{
    return round((float) $amount / $rate, 2);
}

function money_with_qar(mixed $amount, ?float $rate): string
{
    $html = e(format_money($amount));
    if ($rate !== null) {
        $html .= ' <span class="fx">' . e(format_qar(convert_php_to_qar($amount, $rate))) . '</span>';
    }

    return $html;
}

function format_invoice_date(string $date): string
{
    $ts = strtotime($date);
    if ($ts === false) {
        return $date;
    }

    return date('j F Y', $ts);
}

function format_quantity(mixed $quantity, ?string $unit): string
{
    $number = (float) $quantity;
    $formatted = abs($number - round($number)) < 0.001
        ? (string) (int) round($number)
        : rtrim(rtrim(number_format($number, 2, '.', ''), '0'), '.');
    $unit = trim((string) $unit);

    return $unit === '' ? $formatted : $formatted . ' ' . $unit;
}

function money_string(float $amount): string
{
    return number_format(round($amount, 2), 2, '.', '');
}

function fetch_invoice(PDO $pdo, int $id): ?array
{
    $stmt = $pdo->prepare(
        'SELECT i.id, i.invoice_number, i.client_id, i.invoice_date, i.subtotal, i.grand_total,
                i.qar_to_php_rate, i.status, i.paid_at, i.receipt_filename, i.receipt_original_name,
                i.unpaid_reason, i.unpaid_at, i.created_at, i.updated_at,
                c.name AS client_name, c.phone AS client_phone, c.email AS client_email,
                c.address AS client_address
         FROM invoices i
         INNER JOIN clients c ON c.id = i.client_id
         WHERE i.id = ?'
    );
    $stmt->execute([$id]);
    $invoice = $stmt->fetch();
    if (!$invoice) {
        return null;
    }

    $items = $pdo->prepare(
        'SELECT id, invoice_id, sort_order, description, quantity, unit, unit_price, line_total
         FROM invoice_items
         WHERE invoice_id = ?
         ORDER BY sort_order ASC, id ASC'
    );
    $items->execute([$id]);
    $invoice['items'] = $items->fetchAll();

    return $invoice;
}

function next_invoice_number(PDO $pdo, ?int $year = null): string
{
    $year = $year ?? (int) date('Y');
    $stmt = $pdo->prepare('SELECT invoice_number FROM invoices WHERE invoice_number LIKE ?');
    $stmt->execute([$year . '-%']);
    $max = 0;
    $pattern = '/^' . $year . '-(\d+)$/';
    foreach ($stmt as $row) {
        if (preg_match($pattern, (string) $row['invoice_number'], $matches)) {
            $max = max($max, (int) $matches[1]);
        }
    }

    return $year . '-' . ($max + 1);
}

function pdf_filename(string $invoiceNumber): string
{
    $safe = preg_replace('/[^A-Za-z0-9._-]/', '', $invoiceNumber) ?? '';
    if ($safe === '') {
        $safe = 'invoice';
    }

    return 'Invoice-' . $safe . '.pdf';
}

function parse_line_items(array $post): array
{
    $descriptions = $post['description'] ?? [];
    $quantities = $post['quantity'] ?? [];
    $units = $post['unit'] ?? [];
    $prices = $post['price'] ?? [];
    if (!is_array($descriptions)) {
        return [];
    }

    $items = [];
    $count = count($descriptions);
    for ($i = 0; $i < $count; $i++) {
        $description = trim((string) ($descriptions[$i] ?? ''));
        $quantity = trim((string) ($quantities[$i] ?? ''));
        $unit = trim((string) ($units[$i] ?? ''));
        $price = trim((string) ($prices[$i] ?? ''));
        if ($description === '' && $quantity === '' && $unit === '' && $price === '') {
            continue;
        }
        $items[] = [
            'description' => $description,
            'quantity' => $quantity,
            'unit' => $unit,
            'unit_price' => $price,
        ];
    }

    return $items;
}

function validate_line_items(array $items): array
{
    if ($items === []) {
        return [[], 'Add at least one line item.', '0.00'];
    }
    if (count($items) > 100) {
        return [[], 'An invoice can have at most 100 line items.', '0.00'];
    }

    $clean = [];
    $subtotal = 0.0;
    foreach ($items as $index => $item) {
        $lineNo = $index + 1;
        $description = $item['description'];
        if ($description === '') {
            return [[], 'Line ' . $lineNo . ' needs a description.', '0.00'];
        }
        if (mb_strlen($description) > 500) {
            return [[], 'Line ' . $lineNo . ' description is too long.', '0.00'];
        }
        if (!is_numeric($item['quantity']) || (float) $item['quantity'] <= 0) {
            return [[], 'Line ' . $lineNo . ' needs a quantity greater than zero.', '0.00'];
        }
        if (!is_numeric($item['unit_price']) || (float) $item['unit_price'] < 0) {
            return [[], 'Line ' . $lineNo . ' needs a valid price.', '0.00'];
        }
        $unit = $item['unit'];
        if (mb_strlen($unit) > 32) {
            return [[], 'Line ' . $lineNo . ' unit is too long.', '0.00'];
        }

        $quantity = round((float) $item['quantity'], 2);
        $price = round((float) $item['unit_price'], 2);
        $lineTotal = round($quantity * $price, 2);
        $subtotal += $lineTotal;
        $clean[] = [
            'sort_order' => $lineNo,
            'description' => $description,
            'quantity' => money_string($quantity),
            'unit' => $unit,
            'unit_price' => money_string($price),
            'line_total' => money_string($lineTotal),
        ];
    }

    return [$clean, null, money_string($subtotal)];
}

function valid_invoice_number(string $number): bool
{
    return (bool) preg_match('/^[A-Za-z0-9][A-Za-z0-9._-]{0,31}$/', $number);
}

function seed_client_from_env(PDO $pdo): void
{
    $name = trim((string) env('CLIENT_NAME', ''));
    if ($name === '') {
        return;
    }

    $count = (int) $pdo->query('SELECT COUNT(*) FROM clients')->fetchColumn();
    if ($count > 0) {
        return;
    }

    $phone = trim((string) env('CLIENT_PHONE', ''));
    $email = trim((string) env('CLIENT_EMAIL', ''));
    $address = trim((string) env('CLIENT_ADDRESS', ''));
    $stmt = $pdo->prepare('INSERT INTO clients (name, phone, email, address) VALUES (?, ?, ?, ?)');
    $stmt->execute([
        $name,
        $phone !== '' ? $phone : null,
        $email !== '' ? $email : null,
        $address !== '' ? $address : null,
    ]);
}

function invoice_number_taken(PDO $pdo, string $number, int $ignoreId = 0): bool
{
    $stmt = $pdo->prepare('SELECT id FROM invoices WHERE invoice_number = ? AND id <> ? LIMIT 1');
    $stmt->execute([$number, $ignoreId]);

    return (bool) $stmt->fetch();
}

function unpaid_collection_summary(?PDO $pdo = null): array
{
    $pdo = $pdo ?? db();
    $rows = $pdo->query(
        "SELECT grand_total, qar_to_php_rate FROM invoices WHERE status = 'unpaid'"
    )->fetchAll();

    $php = 0.0;
    $qar = 0.0;
    $qarReady = $rows !== [];
    foreach ($rows as $row) {
        $php += (float) $row['grand_total'];
        $rate = invoice_qar_to_php_rate($row);
        if ($rate === null) {
            $qarReady = false;
            continue;
        }
        $qar += convert_php_to_qar($row['grand_total'], $rate);
    }

    return [
        'count' => count($rows),
        'php' => round($php, 2),
        'qar' => $qarReady ? round($qar, 2) : null,
    ];
}

function invoice_is_paid(array $invoice): bool
{
    return (($invoice['status'] ?? 'unpaid') === 'paid');
}

function invoice_status_badge(array $invoice): string
{
    if (invoice_is_paid($invoice)) {
        return '<span class="badge badge-paid">Paid</span>';
    }

    return '<span class="badge badge-unpaid">Unpaid</span>';
}

function invoice_has_receipt(array $invoice): bool
{
    return receipt_absolute_path($invoice['receipt_filename'] ?? null) !== null;
}

function receipts_dir(): string
{
    return dirname(__DIR__) . '/storage/receipts';
}

function receipt_absolute_path(?string $filename): ?string
{
    $filename = trim((string) $filename);
    if ($filename === '' || basename($filename) !== $filename) {
        return null;
    }
    if (!preg_match('/^[A-Za-z0-9._-]+$/', $filename)) {
        return null;
    }

    $path = receipts_dir() . '/' . $filename;

    return is_file($path) ? $path : null;
}

function delete_invoice_receipt(?string $filename): void
{
    $path = receipt_absolute_path($filename);
    if ($path !== null) {
        unlink($path);
    }
}

function receipt_mime_map(): array
{
    return [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/webp' => 'webp',
        'image/gif' => 'gif',
        'application/pdf' => 'pdf',
    ];
}

function store_invoice_receipt(array $file, int $invoiceId): array
{
    $error = (int) ($file['error'] ?? UPLOAD_ERR_NO_FILE);
    if ($error === UPLOAD_ERR_NO_FILE) {
        return [null, null, null];
    }
    if ($error === UPLOAD_ERR_INI_SIZE || $error === UPLOAD_ERR_FORM_SIZE) {
        return [null, null, 'The receipt file is too large. Use a file up to ' . receipt_max_label() . '.'];
    }
    if ($error !== UPLOAD_ERR_OK) {
        return [null, null, 'The receipt could not be uploaded. Please try again.'];
    }

    $tmp = (string) ($file['tmp_name'] ?? '');
    $size = (int) ($file['size'] ?? 0);
    if ($tmp === '' || !is_uploaded_file($tmp)) {
        return [null, null, 'The receipt could not be uploaded. Please try again.'];
    }
    if ($size < 1 || $size > receipt_max_bytes()) {
        return [null, null, 'The receipt file is too large. Use a file up to ' . receipt_max_label() . '.'];
    }

    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $mime = (string) $finfo->file($tmp);
    $map = receipt_mime_map();
    if (!isset($map[$mime])) {
        return [null, null, 'Upload a receipt as a JPG, PNG, WEBP, GIF, or PDF file.'];
    }

    $dir = receipts_dir();
    if (!is_dir($dir) && !mkdir($dir, 0777, true) && !is_dir($dir)) {
        return [null, null, 'Receipt storage is not available.'];
    }
    @chmod($dir, 0777);

    $filename = 'inv' . $invoiceId . '-' . bin2hex(random_bytes(8)) . '.' . $map[$mime];
    $destination = $dir . '/' . $filename;
    if (!move_uploaded_file($tmp, $destination)) {
        return [null, null, 'The receipt could not be saved. Please try again.'];
    }

    $original = trim((string) ($file['name'] ?? ''));
    $original = $original !== '' ? mb_substr($original, 0, 255) : $filename;

    return [$filename, $original, null];
}

function receipt_content_type(string $path): string
{
    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $mime = (string) $finfo->file($path);
    $map = receipt_mime_map();

    return isset($map[$mime]) ? $mime : 'application/octet-stream';
}

function php_size_to_bytes(string $value): int
{
    $value = trim($value);
    if ($value === '') {
        return 0;
    }

    $unit = strtolower(substr($value, -1));
    $number = (float) $value;
    if ($unit === 'g') {
        $number *= 1024;
        $unit = 'm';
    }
    if ($unit === 'm') {
        $number *= 1024;
        $unit = 'k';
    }
    if ($unit === 'k') {
        $number *= 1024;
    }

    return (int) $number;
}

function receipt_max_bytes(): int
{
    $appMax = 8 * 1024 * 1024;
    $uploadMax = php_size_to_bytes((string) ini_get('upload_max_filesize'));
    $postMax = php_size_to_bytes((string) ini_get('post_max_size'));
    $limits = [$appMax];
    if ($uploadMax > 0) {
        $limits[] = $uploadMax;
    }
    if ($postMax > 0) {
        $limits[] = $postMax;
    }

    return min($limits);
}

function receipt_max_label(): string
{
    $bytes = receipt_max_bytes();
    if ($bytes >= 1024 * 1024 && $bytes % (1024 * 1024) === 0) {
        return ((int) ($bytes / (1024 * 1024))) . ' MB';
    }

    return max(1, (int) round($bytes / 1024)) . ' KB';
}

function payment_return_url(int $invoiceId): string
{
    $return = (string) ($_POST['return'] ?? 'view');

    return $return === 'index' ? 'index.php' : 'view.php?id=' . $invoiceId;
}
