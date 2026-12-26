<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/layout.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect_to('index.php');
}

csrf_check();

$id = filter_var($_POST['id'] ?? null, FILTER_VALIDATE_INT);
if ($id === false || $id === null || $id < 1) {
    flash('error', 'Choose an invoice to mark as paid.');
    redirect_to('index.php');
}

$back = payment_return_url($id);
$paidAt = trim((string) ($_POST['paid_at'] ?? ''));
$date = DateTime::createFromFormat('!Y-m-d', $paidAt);
if (!$date || $date->format('Y-m-d') !== $paidAt) {
    flash('error', 'Enter the date this invoice was paid.');
    redirect_to($back);
}
if ($paidAt > date('Y-m-d')) {
    flash('error', 'The payment date cannot be in the future.');
    redirect_to($back);
}

$pdo = db();
$invoice = fetch_invoice($pdo, $id);
if ($invoice === null) {
    flash('error', 'That invoice could not be marked as paid.');
    redirect_to('index.php');
}
if (invoice_is_paid($invoice)) {
    flash('error', 'Invoice ' . $invoice['invoice_number'] . ' is already marked paid.');
    redirect_to($back);
}

[$receiptFilename, $receiptOriginal, $receiptError] = store_invoice_receipt($_FILES['receipt'] ?? [], $id);
if ($receiptError !== null) {
    flash('error', $receiptError);
    redirect_to($back);
}

try {
    $pdo->beginTransaction();
    $lock = $pdo->prepare('SELECT id, status, receipt_filename FROM invoices WHERE id = ? FOR UPDATE');
    $lock->execute([$id]);
    $row = $lock->fetch();
    if (!$row) {
        $pdo->rollBack();
        if ($receiptFilename !== null) {
            delete_invoice_receipt($receiptFilename);
        }
        flash('error', 'That invoice could not be marked as paid.');
        redirect_to('index.php');
    }
    if (($row['status'] ?? '') === 'paid') {
        $pdo->rollBack();
        if ($receiptFilename !== null) {
            delete_invoice_receipt($receiptFilename);
        }
        flash('error', 'Invoice ' . $invoice['invoice_number'] . ' is already marked paid.');
        redirect_to($back);
    }

    $keepExistingReceipt = $receiptFilename === null;
    $update = $pdo->prepare(
        'UPDATE invoices
         SET status = ?, paid_at = ?, receipt_filename = ?, receipt_original_name = ?, unpaid_reason = NULL, unpaid_at = NULL
         WHERE id = ?'
    );
    $update->execute([
        'paid',
        $paidAt,
        $keepExistingReceipt ? ($invoice['receipt_filename'] ?? null) : $receiptFilename,
        $keepExistingReceipt ? ($invoice['receipt_original_name'] ?? null) : $receiptOriginal,
        $id,
    ]);
    $pdo->commit();

    if (!$keepExistingReceipt && !empty($invoice['receipt_filename']) && $invoice['receipt_filename'] !== $receiptFilename) {
        delete_invoice_receipt((string) $invoice['receipt_filename']);
    }
} catch (PDOException $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    if ($receiptFilename !== null) {
        delete_invoice_receipt($receiptFilename);
    }
    flash('error', 'The invoice could not be marked as paid. Please try again.');
    redirect_to($back);
}

flash('success', 'Invoice ' . $invoice['invoice_number'] . ' was marked paid on ' . format_invoice_date($paidAt) . '.');
redirect_to($back);
