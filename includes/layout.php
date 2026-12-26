<?php

declare(strict_types=1);

require_once __DIR__ . '/bootstrap.php';

seed_client_from_env(db());

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

function csrf_token(): string
{
    if (empty($_SESSION['csrf']) || !is_string($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
    }

    return $_SESSION['csrf'];
}

function csrf_field(): string
{
    return '<input type="hidden" name="csrf" value="' . e(csrf_token()) . '">';
}

function csrf_check(): void
{
    $sent = (string) ($_POST['csrf'] ?? '');
    $known = (string) ($_SESSION['csrf'] ?? '');
    if ($known === '' || !hash_equals($known, $sent)) {
        http_response_code(400);
        exit('Invalid request. Go back and try again.');
    }
}

function flash(?string $type = null, ?string $message = null): ?array
{
    if ($type !== null) {
        $_SESSION['flash'] = ['type' => $type, 'message' => $message];
        return null;
    }
    if (empty($_SESSION['flash']) || !is_array($_SESSION['flash'])) {
        return null;
    }
    $flash = $_SESSION['flash'];
    unset($_SESSION['flash']);

    return $flash;
}

function set_form_state(string $error, array $old): void
{
    $_SESSION['form_error'] = $error;
    $_SESSION['form_old'] = $old;
}

function take_form_state(): array
{
    $error = $_SESSION['form_error'] ?? null;
    $old = $_SESSION['form_old'] ?? null;
    unset($_SESSION['form_error'], $_SESSION['form_old']);

    return [$error, is_array($old) ? $old : null];
}

function redirect_to(string $path): void
{
    header('Location: ' . $path);
    exit;
}

function page_header(string $title): void
{
    $flash = flash();
    $unpaid = unpaid_collection_summary();
    ?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= e($title) ?> · Bethany Sibala</title>
    <link rel="icon" href="../favicon.ico" sizes="any">
    <link rel="icon" type="image/png" sizes="32x32" href="../assets/img/favicon-32.png">
    <link rel="apple-touch-icon" href="../assets/img/apple-touch-icon.png">
    <link rel="stylesheet" href="../assets/css/app.css?v=8">
</head>
<body>
<header class="top">
    <a class="brand" href="index.php">
        <img src="../assets/img/logo.png" alt="Bethany Sibala Web Developer">
    </a>
    <div class="collect" title="Total unpaid invoice amount still to be collected">
        <span class="collect-label">To collect</span>
        <strong class="collect-amount"><?= e(format_money($unpaid['php'])) ?></strong>
        <?php if ($unpaid['qar'] !== null): ?>
            <span class="collect-qar"><?= e(format_qar($unpaid['qar'])) ?></span>
        <?php endif; ?>
        <span class="collect-count"><?= (int) $unpaid['count'] ?> unpaid</span>
    </div>
    <nav class="top-nav">
        <a class="nav-link" href="index.php">Manage Invoices</a>
        <a class="nav-link" href="settings.php">Settings</a>
        <a class="btn btn-primary" href="edit.php">New invoice</a>
    </nav>
</header>
<main class="wrap">
    <?php if ($flash): ?>
        <div class="alert alert-<?= e((string) ($flash['type'] ?? 'success')) ?>"><?= e((string) ($flash['message'] ?? '')) ?></div>
    <?php endif; ?>
    <?php
}

function page_footer(): void
{
    $today = date('Y-m-d');
    ?>
</main>
<div class="modal-backdrop" id="paid-modal" hidden>
    <div class="modal" role="dialog" aria-modal="true" aria-labelledby="paid-modal-title">
        <h2 id="paid-modal-title">Mark invoice as paid</h2>
        <p class="lead" id="paid-modal-lead">Record the payment date and upload the receipt if you have one.</p>
        <form method="post" action="mark-paid.php" enctype="multipart/form-data" id="paid-form">
            <?= csrf_field() ?>
            <input type="hidden" name="id" id="paid-invoice-id" value="">
            <input type="hidden" name="return" id="paid-return" value="view">
            <label>
                Payment date
                <input type="date" name="paid_at" id="paid-at" required max="<?= e($today) ?>" value="<?= e($today) ?>">
            </label>
            <label>
                Payment receipt
                <input type="file" name="receipt" id="paid-receipt" accept=".jpg,.jpeg,.png,.webp,.gif,.pdf,image/jpeg,image/png,image/webp,image/gif,application/pdf">
            </label>
            <p class="hint">Optional. Upload a photo or PDF of the receipt, up to <?= e(receipt_max_label()) ?>.</p>
            <div class="modal-actions">
                <button class="btn btn-primary" type="submit">Mark as paid</button>
                <button class="btn" type="button" data-close-modal>Cancel</button>
            </div>
        </form>
    </div>
</div>
<div class="modal-backdrop" id="unpaid-modal" hidden>
    <div class="modal" role="dialog" aria-modal="true" aria-labelledby="unpaid-modal-title">
        <h2 id="unpaid-modal-title">Mark invoice as unpaid</h2>
        <p class="lead" id="unpaid-modal-lead">This unlocks the invoice so it can be edited again.</p>
        <form method="post" action="mark-unpaid.php" id="unpaid-form">
            <?= csrf_field() ?>
            <input type="hidden" name="id" id="unpaid-invoice-id" value="">
            <input type="hidden" name="return" id="unpaid-return" value="view">
            <label>
                Reason
                <textarea name="unpaid_reason" id="unpaid-reason" required maxlength="1000" rows="4" placeholder="Why is this invoice being marked unpaid?"></textarea>
            </label>
            <p class="hint">A reason is required before the invoice can be marked unpaid.</p>
            <div class="modal-actions">
                <button class="btn btn-primary" type="submit">Mark as unpaid</button>
                <button class="btn" type="button" data-close-modal>Cancel</button>
            </div>
        </form>
    </div>
</div>
<script src="../assets/js/payments.js?v=1"></script>
</body>
</html>
    <?php
}

function invoice_actions(array $invoice, bool $includeView = true): void
{
    $id = (int) $invoice['id'];
    $isPaid = invoice_is_paid($invoice);
    $number = (string) ($invoice['invoice_number'] ?? '');
    ?>
    <div class="actions">
        <?php if ($includeView): ?>
            <a class="btn" href="view.php?id=<?= $id ?>">View</a>
        <?php endif; ?>
        <?php if ($isPaid): ?>
            <button
                type="button"
                class="btn"
                data-open-unpaid
                data-id="<?= $id ?>"
                data-number="<?= e($number) ?>"
            >Mark unpaid</button>
        <?php else: ?>
            <a class="btn" href="edit.php?id=<?= $id ?>">Edit</a>
            <button
                type="button"
                class="btn"
                data-open-paid
                data-id="<?= $id ?>"
                data-number="<?= e($number) ?>"
            >Mark paid</button>
        <?php endif; ?>
        <a class="btn btn-primary" href="generate-pdf.php?id=<?= $id ?>">Download PDF</a>
        <form method="post" action="duplicate.php" onsubmit="return confirm('Create a new invoice using this one as a template?');">
            <?= csrf_field() ?>
            <input type="hidden" name="id" value="<?= $id ?>">
            <button class="btn" type="submit">Duplicate</button>
        </form>
    </div>
    <?php
}

function invoice_payment_panel(array $invoice): void
{
    $isPaid = invoice_is_paid($invoice);
    $hasReceipt = invoice_has_receipt($invoice);
    ?>
    <section class="panel payment-panel">
        <div class="payment-head">
            <div>
                <h2>Payment</h2>
                <p class="lead">
                    <?php if ($isPaid): ?>
                        This invoice is marked paid and cannot be edited until it is marked unpaid.
                    <?php else: ?>
                        This invoice is unpaid and can still be edited.
                    <?php endif; ?>
                </p>
            </div>
            <?= invoice_status_badge($invoice) ?>
        </div>
        <dl class="payment-meta">
            <?php if ($isPaid && !empty($invoice['paid_at'])): ?>
                <div>
                    <dt>Paid on</dt>
                    <dd><?= e(format_invoice_date((string) $invoice['paid_at'])) ?></dd>
                </div>
            <?php endif; ?>
            <?php if ($hasReceipt): ?>
                <div>
                    <dt>Receipt</dt>
                    <dd>
                        <a href="receipt.php?id=<?= (int) $invoice['id'] ?>" target="_blank" rel="noopener">
                            <?= e((string) ($invoice['receipt_original_name'] ?: 'View receipt')) ?>
                        </a>
                    </dd>
                </div>
            <?php elseif ($isPaid): ?>
                <div>
                    <dt>Receipt</dt>
                    <dd>No receipt uploaded</dd>
                </div>
            <?php endif; ?>
            <?php if (!$isPaid && !empty($invoice['unpaid_reason'])): ?>
                <div>
                    <dt>Unpaid reason</dt>
                    <dd><?= e_multiline((string) $invoice['unpaid_reason']) ?></dd>
                </div>
            <?php endif; ?>
            <?php if (!$isPaid && !empty($invoice['paid_at'])): ?>
                <div>
                    <dt>Previous payment</dt>
                    <dd><?= e(format_invoice_date((string) $invoice['paid_at'])) ?></dd>
                </div>
            <?php endif; ?>
        </dl>
    </section>
    <?php
}

function require_invoice_id(): int
{
    $id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);
    if ($id === false || $id === null || $id < 1) {
        http_response_code(400);
        page_header('Invalid invoice');
        echo '<section class="panel"><h1>Invalid invoice</h1><p>The invoice id is missing or not a valid number.</p><p><a class="btn" href="index.php">Back to invoices</a></p></section>';
        page_footer();
        exit;
    }

    return $id;
}
