<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/layout.php';

$pdo = db();
$error = null;
$rate = current_qar_to_php_rate($pdo);
$postedRate = $rate !== null ? format_rate($rate) : '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $postedRate = trim((string) ($_POST['qar_to_php_rate'] ?? ''));
    $parsed = parse_qar_to_php_rate($postedRate);
    if ($parsed === null) {
        $error = 'Enter how many PHP equal 1 QAR. Example: 17.56. The rate must be greater than 1.';
    } else {
        save_qar_to_php_rate($pdo, $parsed);
        flash('success', 'QAR to PHP conversion rate saved. New invoices will use this rate.');
        redirect_to('settings.php');
    }
}

$previewPhp = 1000.0;
$previewRate = parse_qar_to_php_rate($postedRate);

page_header('Settings');
?>
<section class="panel settings-panel">
    <div class="panel-head">
        <div>
            <h1>Settings</h1>
            <p class="lead">Set the Qatari Riyal to Philippine Peso conversion used on invoice prices and totals.</p>
        </div>
    </div>

    <?php if ($error): ?>
        <div class="alert alert-error"><?= e($error) ?></div>
    <?php endif; ?>

    <form method="post" action="settings.php" class="settings-form">
        <?= csrf_field() ?>
        <label>
            QAR to PHP rate
            <input name="qar_to_php_rate" inputmode="decimal" required value="<?= e($postedRate) ?>" placeholder="17.56">
        </label>
        <p class="hint">Enter how many Philippine Pesos equal 1 QAR. Example: if 1 QAR = 17.56 PHP, enter 17.56. Do not enter the inverse rate such as 0.05672.</p>
        <?php if ($previewRate !== null): ?>
            <p class="rate-preview"><?= e(format_money($previewPhp)) ?> = <?= e(format_qar(convert_php_to_qar($previewPhp, $previewRate))) ?></p>
        <?php elseif ($rate !== null): ?>
            <p class="rate-preview">Current rate: 1 QAR = <?= e(format_rate($rate)) ?> PHP</p>
        <?php endif; ?>
        <p class="hint">Saved invoices keep the rate they were stored with. Re-save an invoice to apply a new rate.</p>
        <div class="save-row">
            <button class="btn btn-primary" type="submit">Save rate</button>
            <a class="btn" href="index.php">Back to invoices</a>
        </div>
    </form>
</section>
<?php
page_footer();
