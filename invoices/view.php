<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/layout.php';

$id = require_invoice_id();
$invoice = fetch_invoice(db(), $id);
if ($invoice === null) {
    http_response_code(404);
    page_header('Invoice not found');
    echo '<section class="panel"><h1>Invoice not found</h1><p>That invoice does not exist.</p><p><a class="btn" href="index.php">Back to invoices</a></p></section>';
    page_footer();
    exit;
}

page_header('Invoice ' . $invoice['invoice_number']);
?>
<section class="panel">
    <div class="panel-head">
        <div>
            <h1>Invoice <?= e((string) $invoice['invoice_number']) ?></h1>
            <p class="lead">This is the saved invoice. Download PDF creates the file from these details and does not change the record.<?php if (invoice_qar_to_php_rate($invoice) === null): ?> Set the QAR to PHP rate in <a href="settings.php">Settings</a> to show Qatari Riyal amounts.<?php endif; ?></p>
        </div>
        <?php invoice_actions($invoice, false); ?>
    </div>
</section>
<?php invoice_payment_panel($invoice); ?>
<div class="paper-scroll">
    <div class="paper">
        <style><?= invoice_styles() ?></style>
        <?= invoice_markup($invoice, false) ?>
    </div>
</div>
<?php
page_footer();
