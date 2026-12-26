<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/layout.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect_to('index.php');
}

csrf_check();

$invoiceId = filter_var($_POST['invoice_id'] ?? 0, FILTER_VALIDATE_INT);
if ($invoiceId === false || $invoiceId < 0) {
    $invoiceId = 0;
}

$invoiceNumber = trim((string) ($_POST['invoice_number'] ?? ''));
$invoiceDate = trim((string) ($_POST['invoice_date'] ?? ''));
$clientId = filter_var($_POST['client_id'] ?? 0, FILTER_VALIDATE_INT);
if ($clientId === false || $clientId < 0) {
    $clientId = 0;
}
$clientName = trim((string) ($_POST['client_name'] ?? ''));
$clientPhone = trim((string) ($_POST['client_phone'] ?? ''));
$clientEmail = trim((string) ($_POST['client_email'] ?? ''));
$clientAddress = trim((string) ($_POST['client_address'] ?? ''));

$back = $invoiceId > 0 ? 'edit.php?id=' . $invoiceId : 'edit.php';

$fail = static function (string $message) use ($back): void {
    set_form_state($message, $_POST);
    redirect_to($back);
};

if (!valid_invoice_number($invoiceNumber)) {
    $fail('Enter an invoice number such as 2026-20. Use letters, numbers, dots, or dashes.');
}

$date = DateTime::createFromFormat('!Y-m-d', $invoiceDate);
if (!$date || $date->format('Y-m-d') !== $invoiceDate) {
    $fail('Enter a valid invoice date.');
}

if ($clientName === '' || mb_strlen($clientName) > 255) {
    $fail('Enter the client name.');
}
if (mb_strlen($clientPhone) > 64) {
    $fail('The client phone number is too long.');
}
if (mb_strlen($clientEmail) > 255 || ($clientEmail !== '' && filter_var($clientEmail, FILTER_VALIDATE_EMAIL) === false)) {
    $fail('Enter a valid client email, or leave it blank.');
}
if (mb_strlen($clientAddress) > 2000) {
    $fail('The client address is too long.');
}

[$cleanItems, $itemError, $subtotal] = validate_line_items(parse_line_items($_POST));
if ($itemError !== null) {
    $fail($itemError);
}

$pdo = db();
$rate = current_qar_to_php_rate($pdo);
$rateValue = $rate !== null ? format_rate($rate) : null;

try {
    $pdo->beginTransaction();

    if ($invoiceId > 0) {
        $existing = $pdo->prepare('SELECT id, status, invoice_number FROM invoices WHERE id = ? FOR UPDATE');
        $existing->execute([$invoiceId]);
        $existingInvoice = $existing->fetch();
        if (!$existingInvoice) {
            $pdo->rollBack();
            http_response_code(404);
            page_header('Invoice not found');
            echo '<section class="panel"><h1>Invoice not found</h1><p>That invoice no longer exists, so nothing was saved.</p><p><a class="btn" href="index.php">Back to invoices</a></p></section>';
            page_footer();
            exit;
        }
        if (($existingInvoice['status'] ?? '') === 'paid') {
            $pdo->rollBack();
            flash('error', 'Invoice ' . $existingInvoice['invoice_number'] . ' is marked paid and cannot be edited. Mark it unpaid first.');
            redirect_to('view.php?id=' . $invoiceId);
        }
    }

    if (invoice_number_taken($pdo, $invoiceNumber, $invoiceId)) {
        $pdo->rollBack();
        $fail('That invoice number is already used. Choose a different one.');
    }

    if ($clientId > 0) {
        $client = $pdo->prepare('SELECT id FROM clients WHERE id = ?');
        $client->execute([$clientId]);
        if (!$client->fetch()) {
            $pdo->rollBack();
            $fail('Choose a client from the list, or add a new one.');
        }
        $updateClient = $pdo->prepare(
            'UPDATE clients SET name = ?, phone = ?, email = ?, address = ? WHERE id = ?'
        );
        $updateClient->execute([
            $clientName,
            $clientPhone !== '' ? $clientPhone : null,
            $clientEmail !== '' ? $clientEmail : null,
            $clientAddress !== '' ? $clientAddress : null,
            $clientId,
        ]);
    } else {
        $insertClient = $pdo->prepare(
            'INSERT INTO clients (name, phone, email, address) VALUES (?, ?, ?, ?)'
        );
        $insertClient->execute([
            $clientName,
            $clientPhone !== '' ? $clientPhone : null,
            $clientEmail !== '' ? $clientEmail : null,
            $clientAddress !== '' ? $clientAddress : null,
        ]);
        $clientId = (int) $pdo->lastInsertId();
    }

    if ($invoiceId > 0) {
        $update = $pdo->prepare(
            'UPDATE invoices
             SET invoice_number = ?, client_id = ?, invoice_date = ?, subtotal = ?, grand_total = ?, qar_to_php_rate = ?
             WHERE id = ?'
        );
        $update->execute([$invoiceNumber, $clientId, $invoiceDate, $subtotal, $subtotal, $rateValue, $invoiceId]);
        $deleteItems = $pdo->prepare('DELETE FROM invoice_items WHERE invoice_id = ?');
        $deleteItems->execute([$invoiceId]);
        $savedId = $invoiceId;
    } else {
        $insert = $pdo->prepare(
            'INSERT INTO invoices (invoice_number, client_id, invoice_date, subtotal, grand_total, qar_to_php_rate)
             VALUES (?, ?, ?, ?, ?, ?)'
        );
        $insert->execute([$invoiceNumber, $clientId, $invoiceDate, $subtotal, $subtotal, $rateValue]);
        $savedId = (int) $pdo->lastInsertId();
    }

    $insertItem = $pdo->prepare(
        'INSERT INTO invoice_items (invoice_id, sort_order, description, quantity, unit, unit_price, line_total)
         VALUES (?, ?, ?, ?, ?, ?, ?)'
    );
    foreach ($cleanItems as $item) {
        $insertItem->execute([
            $savedId,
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
    if ((string) $e->getCode() === '23000') {
        $fail('That invoice number is already used. Choose a different one.');
    }
    $fail('The invoice could not be saved. Please try again.');
}

flash('success', 'Invoice ' . $invoiceNumber . ' saved. You can download the PDF anytime.');
redirect_to('view.php?id=' . $savedId);
