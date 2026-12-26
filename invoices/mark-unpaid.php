<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/layout.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect_to('index.php');
}

csrf_check();

$id = filter_var($_POST['id'] ?? null, FILTER_VALIDATE_INT);
if ($id === false || $id === null || $id < 1) {
    flash('error', 'Choose an invoice to mark as unpaid.');
    redirect_to('index.php');
}

$back = payment_return_url($id);
$reason = trim((string) ($_POST['unpaid_reason'] ?? ''));
if ($reason === '') {
    flash('error', 'Enter a reason for marking this invoice unpaid.');
    redirect_to($back);
}
if (mb_strlen($reason) > 1000) {
    flash('error', 'The unpaid reason is too long.');
    redirect_to($back);
}

$pdo = db();
$invoice = fetch_invoice($pdo, $id);
if ($invoice === null) {
    flash('error', 'That invoice could not be marked as unpaid.');
    redirect_to('index.php');
}
if (!invoice_is_paid($invoice)) {
    flash('error', 'Invoice ' . $invoice['invoice_number'] . ' is already unpaid.');
    redirect_to($back);
}

try {
    $pdo->beginTransaction();
    $lock = $pdo->prepare('SELECT id, status FROM invoices WHERE id = ? FOR UPDATE');
    $lock->execute([$id]);
    $row = $lock->fetch();
    if (!$row) {
        $pdo->rollBack();
        flash('error', 'That invoice could not be marked as unpaid.');
        redirect_to('index.php');
    }
    if (($row['status'] ?? '') !== 'paid') {
        $pdo->rollBack();
        flash('error', 'Invoice ' . $invoice['invoice_number'] . ' is already unpaid.');
        redirect_to($back);
    }

    $update = $pdo->prepare(
        'UPDATE invoices
         SET status = ?, unpaid_reason = ?, unpaid_at = NOW()
         WHERE id = ?'
    );
    $update->execute(['unpaid', $reason, $id]);
    $pdo->commit();
} catch (PDOException $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    flash('error', 'The invoice could not be marked as unpaid. Please try again.');
    redirect_to($back);
}

flash('success', 'Invoice ' . $invoice['invoice_number'] . ' was marked unpaid and can be edited again.');
redirect_to($back);
