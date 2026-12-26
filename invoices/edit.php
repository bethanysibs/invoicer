<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/layout.php';

$pdo = db();
$isEdit = array_key_exists('id', $_GET);
$invoice = null;
$id = 0;

if ($isEdit) {
    $id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);
    if ($id === false || $id === null || $id < 1) {
        http_response_code(400);
        page_header('Invalid invoice');
        echo '<section class="panel"><h1>Invalid invoice</h1><p>The invoice id is missing or not a valid number.</p><p><a class="btn" href="index.php">Back to invoices</a></p></section>';
        page_footer();
        exit;
    }
    $invoice = fetch_invoice($pdo, $id);
    if ($invoice === null) {
        http_response_code(404);
        page_header('Invoice not found');
        echo '<section class="panel"><h1>Invoice not found</h1><p>That invoice does not exist.</p><p><a class="btn" href="index.php">Back to invoices</a></p></section>';
        page_footer();
        exit;
    }
    if (invoice_is_paid($invoice)) {
        flash('error', 'Invoice ' . $invoice['invoice_number'] . ' is marked paid and cannot be edited. Mark it unpaid first.');
        redirect_to('view.php?id=' . $id);
    }
}

[$error, $old] = take_form_state();
$useOld = is_array($old) && (int) ($old['invoice_id'] ?? 0) === $id;

if ($useOld) {
    $form = [
        'invoice_number' => (string) ($old['invoice_number'] ?? ''),
        'invoice_date' => (string) ($old['invoice_date'] ?? ''),
        'client_id' => (string) ($old['client_id'] ?? ''),
        'client_name' => (string) ($old['client_name'] ?? ''),
        'client_phone' => (string) ($old['client_phone'] ?? ''),
        'client_email' => (string) ($old['client_email'] ?? ''),
        'client_address' => (string) ($old['client_address'] ?? ''),
    ];
    $lines = parse_line_items($old);
} elseif ($invoice) {
    $form = [
        'invoice_number' => (string) $invoice['invoice_number'],
        'invoice_date' => (string) $invoice['invoice_date'],
        'client_id' => (string) $invoice['client_id'],
        'client_name' => (string) $invoice['client_name'],
        'client_phone' => (string) ($invoice['client_phone'] ?? ''),
        'client_email' => (string) ($invoice['client_email'] ?? ''),
        'client_address' => (string) ($invoice['client_address'] ?? ''),
    ];
    $lines = [];
    foreach ($invoice['items'] as $item) {
        $lines[] = [
            'description' => (string) $item['description'],
            'quantity' => input_number($item['quantity']),
            'unit' => (string) $item['unit'],
            'unit_price' => number_format((float) $item['unit_price'], 2, '.', ''),
        ];
    }
} else {
    $form = [
        'invoice_number' => next_invoice_number($pdo),
        'invoice_date' => date('Y-m-d'),
        'client_id' => '',
        'client_name' => '',
        'client_phone' => '',
        'client_email' => '',
        'client_address' => '',
    ];
    $lines = [];
}

if ($lines === []) {
    $lines[] = ['description' => '', 'quantity' => '1', 'unit' => 'month', 'unit_price' => ''];
}

$clients = $pdo->query(
    'SELECT id, name, phone, email, address FROM clients ORDER BY name ASC'
)->fetchAll();

$clientJson = json_encode(array_map(static function (array $client): array {
    return [
        'id' => (int) $client['id'],
        'name' => (string) $client['name'],
        'phone' => (string) ($client['phone'] ?? ''),
        'email' => (string) ($client['email'] ?? ''),
        'address' => (string) ($client['address'] ?? ''),
    ];
}, $clients), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE);

$preview = 0.0;
foreach ($lines as $line) {
    if (is_numeric($line['quantity']) && is_numeric($line['unit_price'])) {
        $preview += (float) $line['quantity'] * (float) $line['unit_price'];
    }
}

$rate = $invoice ? invoice_qar_to_php_rate($invoice) : current_qar_to_php_rate($pdo);

page_header($invoice ? 'Edit invoice ' . $invoice['invoice_number'] : 'New invoice');
?>
<section class="panel">
    <div class="panel-head">
        <div>
            <h1><?= $invoice ? 'Edit invoice ' . e((string) $invoice['invoice_number']) : 'New invoice' ?></h1>
            <p class="lead"><?= $invoice
                ? 'Saving updates this invoice. It does not create a new one. Download PDF uses the last saved version.'
                : 'Save the invoice first. You can download its PDF from the list after it is stored.' ?></p>
        </div>
        <?php if ($invoice): ?>
            <?php invoice_actions($invoice, true); ?>
        <?php endif; ?>
    </div>

    <?php if ($error): ?>
        <div class="alert alert-error"><?= e((string) $error) ?></div>
    <?php endif; ?>

    <form method="post" action="save.php" id="invoice-form">
        <?= csrf_field() ?>
        <input type="hidden" name="invoice_id" value="<?= $id ?>">

        <div class="form-grid">
            <label>
                Invoice number
                <input name="invoice_number" required maxlength="32" value="<?= e($form['invoice_number']) ?>" pattern="[A-Za-z0-9][A-Za-z0-9._-]{0,31}">
            </label>
            <label>
                Invoice date
                <input type="date" name="invoice_date" required value="<?= e($form['invoice_date']) ?>">
            </label>
            <label class="span-2">
                Client
                <select name="client_id" id="client_id">
                    <option value="">New client</option>
                    <?php foreach ($clients as $client): ?>
                        <option value="<?= (int) $client['id'] ?>" <?= (string) $client['id'] === (string) $form['client_id'] ? 'selected' : '' ?>>
                            <?= e((string) $client['name']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </label>
            <label class="span-2">
                Client name
                <input name="client_name" id="client_name" required maxlength="255" value="<?= e($form['client_name']) ?>">
            </label>
            <label>
                Phone
                <input name="client_phone" id="client_phone" maxlength="64" value="<?= e($form['client_phone']) ?>">
            </label>
            <label>
                Email
                <input type="email" name="client_email" id="client_email" maxlength="255" value="<?= e($form['client_email']) ?>">
            </label>
            <label class="span-2">
                Address
                <textarea name="client_address" id="client_address" rows="3" maxlength="2000"><?= e($form['client_address']) ?></textarea>
            </label>
        </div>
        <p class="hint">Contact details are stored on the client. Updating them changes every invoice for that client.</p>

        <div class="table-scroll">
            <table class="lines" id="lines">
                <thead>
                    <tr>
                        <th>Description</th>
                        <th>Qty</th>
                        <th>Unit</th>
                        <th>Price (PHP)</th>
                        <th>Total</th>
                        <th></th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($lines as $line): ?>
                        <?php
                        $lineTotal = (is_numeric($line['quantity']) && is_numeric($line['unit_price']))
                            ? (float) $line['quantity'] * (float) $line['unit_price']
                            : 0;
                        ?>
                        <tr class="line-row">
                            <td><input name="description[]" maxlength="500" value="<?= e($line['description']) ?>" placeholder="Description"></td>
                            <td><input name="quantity[]" inputmode="decimal" value="<?= e($line['quantity']) ?>" placeholder="1"></td>
                            <td><input name="unit[]" maxlength="32" value="<?= e($line['unit']) ?>" placeholder="month"></td>
                            <td>
                                <input name="price[]" inputmode="decimal" value="<?= e($line['unit_price']) ?>" placeholder="0.00">
                                <?php if ($rate !== null): ?>
                                    <div class="fx-preview line-price-qar"><?= e(format_qar(convert_php_to_qar(is_numeric($line['unit_price']) ? $line['unit_price'] : 0, $rate))) ?></div>
                                <?php endif; ?>
                            </td>
                            <td class="num line-total">
                                <div class="line-total-php"><?= e(format_money($lineTotal)) ?></div>
                                <?php if ($rate !== null): ?>
                                    <div class="fx-preview line-total-qar"><?= e(format_qar(convert_php_to_qar($lineTotal, $rate))) ?></div>
                                <?php endif; ?>
                            </td>
                            <td><button type="button" class="btn btn-quiet remove-line">Remove</button></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>

        <div class="form-actions">
            <button type="button" class="btn" id="add-line">Add line</button>
            <div class="totals-preview">
                <div><span>Sub Total</span> <strong id="subtotal"><?= e(format_money($preview)) ?></strong></div>
                <?php if ($rate !== null): ?>
                    <div class="fx-preview" id="subtotal-qar"><?= e(format_qar(convert_php_to_qar($preview, $rate))) ?></div>
                <?php endif; ?>
                <div><span>Grand total</span> <strong id="grand"><?= e(format_money($preview)) ?></strong></div>
                <?php if ($rate !== null): ?>
                    <div class="fx-preview" id="grand-qar"><?= e(format_qar(convert_php_to_qar($preview, $rate))) ?></div>
                    <div class="hint">1 QAR = <?= e(format_rate($rate)) ?> PHP. <a href="settings.php">Change rate</a></div>
                <?php else: ?>
                    <div class="hint">Set the QAR to PHP rate in <a href="settings.php">Settings</a> to show Qatari Riyal amounts.</div>
                <?php endif; ?>
            </div>
        </div>

        <div class="save-row">
            <button class="btn btn-primary" type="submit">Save invoice</button>
            <a class="btn" href="index.php">Cancel</a>
        </div>
    </form>
</section>
<script>
const clients = <?= $clientJson ?: '[]' ?>;
const rate = <?= $rate !== null ? json_encode($rate) : 'null' ?>;
const clientSelect = document.getElementById('client_id');
const linesBody = document.querySelector('#lines tbody');

function money(amount) {
    return '₱' + amount.toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
}

function qar(amount) {
    return 'QAR ' + (Math.round((amount / rate) * 100) / 100).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
}

function recalc() {
    let subtotal = 0;
    linesBody.querySelectorAll('.line-row').forEach((row) => {
        const qty = parseFloat(row.querySelector('[name="quantity[]"]').value) || 0;
        const price = parseFloat(row.querySelector('[name="price[]"]').value) || 0;
        const total = Math.round(qty * price * 100) / 100;
        row.querySelector('.line-total-php').textContent = money(total);
        const priceQar = row.querySelector('.line-price-qar');
        const totalQar = row.querySelector('.line-total-qar');
        if (rate && priceQar) {
            priceQar.textContent = qar(price);
        }
        if (rate && totalQar) {
            totalQar.textContent = qar(total);
        }
        subtotal += total;
    });
    subtotal = Math.round(subtotal * 100) / 100;
    document.getElementById('subtotal').textContent = money(subtotal);
    document.getElementById('grand').textContent = money(subtotal);
    if (rate) {
        document.getElementById('subtotal-qar').textContent = qar(subtotal);
        document.getElementById('grand-qar').textContent = qar(subtotal);
    }
}

function bindRow(row) {
    row.querySelectorAll('input').forEach((input) => input.addEventListener('input', recalc));
    row.querySelector('.remove-line').addEventListener('click', () => {
        const rows = linesBody.querySelectorAll('.line-row');
        if (rows.length === 1) {
            row.querySelectorAll('input').forEach((input) => { input.value = ''; });
            row.querySelector('[name="quantity[]"]').value = '1';
            row.querySelector('[name="unit[]"]').value = 'month';
        } else {
            row.remove();
        }
        recalc();
    });
}

linesBody.querySelectorAll('.line-row').forEach(bindRow);

document.getElementById('add-line').addEventListener('click', () => {
    const row = linesBody.querySelector('.line-row').cloneNode(true);
    row.querySelectorAll('input').forEach((input) => { input.value = ''; });
    row.querySelector('[name="quantity[]"]').value = '1';
    row.querySelector('[name="unit[]"]').value = 'month';
    linesBody.appendChild(row);
    bindRow(row);
    recalc();
});

clientSelect.addEventListener('change', () => {
    const selected = clients.find((client) => String(client.id) === clientSelect.value);
    const fields = {
        client_name: selected ? selected.name : '',
        client_phone: selected ? selected.phone : '',
        client_email: selected ? selected.email : '',
        client_address: selected ? selected.address : ''
    };
    Object.entries(fields).forEach(([id, value]) => {
        document.getElementById(id).value = value;
    });
});
</script>
<?php
page_footer();

function input_number(mixed $value): string
{
    $number = (float) $value;
    if (abs($number - round($number)) < 0.001) {
        return (string) (int) round($number);
    }

    return rtrim(rtrim(number_format($number, 2, '.', ''), '0'), '.');
}
