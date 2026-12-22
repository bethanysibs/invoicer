<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/layout.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect_to('index.php');
}

csrf_check();

$id = filter_var($_POST['id'] ?? null, FILTER_VALIDATE_INT);
if ($id === false || $id === null || $id < 1) {
    http_response_code(400);
    page_header('Invalid invoice');
    echo '<section class="panel"><h1>Invalid invoice</h1><p>Choose an invoice to duplicate.</p></section>';
    page_footer();
    exit;
}

$pdo = db();
$source = fetch_invoice($pdo, $id);
if ($source === null) {
    http_response_code(404);
    page_header('Invoice not found');
    echo '<section class="panel"><h1>Invoice not found</h1><p>That invoice could not be duplicated.</p><p><a class="btn" href="index.php">Back to invoices</a></p></section>';
    page_footer();
    exit;
}

try {
    $pdo->beginTransaction();
    $number = next_invoice_number($pdo);
    $rate = current_qar_to_php_rate($pdo);
    $insert = $pdo->prepare(
        'INSERT INTO invoices (invoice_number, client_id, invoice_date, subtotal, grand_total, qar_to_php_rate)
         VALUES (?, ?, ?, ?, ?, ?)'
    );
    $insert->execute([
        $number,
        $source['client_id'],
        $source['invoice_date'],
        $source['subtotal'],
        $source['grand_total'],
        $rate !== null ? format_rate($rate) : null,
    ]);
    $newId = (int) $pdo->lastInsertId();

    $itemInsert = $pdo->prepare(
        'INSERT INTO invoice_items (invoice_id, sort_order, description, quantity, unit, unit_price, line_total)
         VALUES (?, ?, ?, ?, ?, ?, ?)'
    );
    foreach ($source['items'] as $item) {
        $itemInsert->execute([
            $newId,
            $item['sort_order'],
            $item['description'],
            $item['quantity'],
            $item['unit'],
            $item['unit_price'],
            $item['line_total'],
        ]);
    }
    $pdo->commit();
} catch (PDOException $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    flash('error', 'The invoice could not be duplicated. Please try again.');
    redirect_to('index.php');
}

flash('success', 'Invoice ' . $number . ' was created from ' . $source['invoice_number'] . '. Review it, then download the PDF.');
redirect_to('edit.php?id=' . $newId);
