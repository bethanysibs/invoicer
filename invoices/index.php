<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/layout.php';

$invoices = db()->query(
    'SELECT i.id, i.invoice_number, i.invoice_date, i.grand_total, c.name AS client_name
     FROM invoices i
     INNER JOIN clients c ON c.id = i.client_id
     ORDER BY i.invoice_date DESC, i.id DESC'
)->fetchAll();

page_header('Manage Invoices');
?>
<section class="panel">
    <div class="panel-head">
        <div>
            <h1>Manage Invoices</h1>
            <p class="lead">Each saved invoice has its own PDF. Download uses that invoice’s database id and always reads the latest saved client, items, and totals.</p>
        </div>
    </div>

    <?php if ($invoices === []): ?>
        <div class="empty">
            <p>No invoices yet.</p>
            <a class="btn btn-primary" href="edit.php">New invoice</a>
        </div>
    <?php else: ?>
        <div class="table-scroll">
            <table class="list">
                <thead>
                    <tr>
                        <th>Invoice no</th>
                        <th>Date</th>
                        <th>Client</th>
                        <th class="num">Grand total</th>
                        <th>Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($invoices as $invoice): ?>
                        <tr>
                            <td>
                                <a class="invoice-link" href="view.php?id=<?= (int) $invoice['id'] ?>"><?= e((string) $invoice['invoice_number']) ?></a>
                            </td>
                            <td><?= e(format_invoice_date((string) $invoice['invoice_date'])) ?></td>
                            <td><?= e((string) $invoice['client_name']) ?></td>
                            <td class="num"><?= e(format_money($invoice['grand_total'])) ?></td>
                            <td><?php invoice_actions((int) $invoice['id']); ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</section>
<?php
page_footer();
