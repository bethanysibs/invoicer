<?php

declare(strict_types=1);

function invoice_image_src(string $filename, bool $embed): string
{
    $path = dirname(__DIR__) . '/assets/img/' . $filename;
    if (!$embed) {
        return '../assets/img/' . rawurlencode($filename);
    }

    if (!is_file($path)) {
        return '';
    }

    $contents = file_get_contents($path);
    if ($contents === false) {
        return '';
    }

    return 'data:image/png;base64,' . base64_encode($contents);
}

function invoice_styles(): string
{
    return <<<'CSS'
.inv {
    color: #1b1b1b;
    font-family: "DejaVu Sans", Arial, sans-serif;
    font-size: 10.5pt;
    line-height: 1.35;
}
.inv table { border-collapse: collapse; }
.inv .sheet { height: 748pt; width: 100%; }
.inv .head td { vertical-align: middle; }
.inv .logo { width: 210pt; height: auto; }
.inv .invoice-word {
    color: #3871C1;
    font-size: 28pt;
    font-weight: bold;
    letter-spacing: 1.2pt;
    line-height: 1;
    margin: 0;
    text-align: right;
}
.inv .issuer {
    font-size: 9.5pt;
    letter-spacing: 1.1pt;
    margin-top: 6pt;
    text-align: right;
}
.inv .hairline {
    border-top: 1.4pt solid #8d8d8d;
    margin: 8pt 0 14pt;
}
.inv .muted { color: #3a3a3a; font-size: 10pt; }
.inv .client-name {
    font-size: 13pt;
    font-weight: bold;
    letter-spacing: 0.2pt;
    margin: 2pt 0 6pt;
}
.inv .client-phone { color: #4b4b4b; font-size: 10pt; margin: 0 0 2pt; }
.inv .client-email {
    color: #1b1b1b;
    font-size: 10pt;
    margin: 0 0 4pt;
    text-decoration: underline;
}
.inv .client-address { font-size: 10.5pt; line-height: 1.35; }
.inv .inv-no { font-size: 12pt; font-weight: bold; text-align: right; }
.inv .inv-date { font-size: 11pt; margin-top: 3pt; text-align: right; }
.inv .items { margin-top: 14pt; width: 100%; }
.inv .items th {
    background: #3871C1;
    color: #ffffff;
    font-size: 9.5pt;
    font-weight: bold;
    letter-spacing: 0.4pt;
    padding: 6pt 7pt;
    text-align: left;
}
.inv .items td {
    background: #D7EBF9;
    border-bottom: 2pt solid #ffffff;
    font-size: 10pt;
    padding: 6pt 7pt;
    vertical-align: middle;
}
.inv .c-no { text-align: center; width: 7%; }
.inv .c-desc { width: 35%; }
.inv .c-qty { text-align: center; white-space: nowrap; width: 13%; }
.inv .c-price, .inv .c-total { text-align: right; white-space: nowrap; width: 22.5%; }
.inv .fx {
    color: #2c5ea8;
    font-size: 7.5pt;
    font-weight: normal;
}
.inv .fx-note {
    color: #4b4b4b;
    font-size: 8pt;
    margin-top: 3pt;
    text-align: right;
}
.inv .subtotal-label, .inv .subtotal-value {
    font-size: 11pt;
    padding: 8pt 8pt 0;
    text-align: right;
}
.inv .subtotal-value { white-space: nowrap; }
.inv .subtotal-value .fx { font-size: 8.5pt; }
.inv .badge {
    background: #3871C1;
    color: #ffffff;
    font-size: 10pt;
    font-weight: bold;
    letter-spacing: 0.3pt;
    padding: 7pt 10pt;
}
.inv .grand {
    background: #3871C1;
    color: #ffffff;
    font-size: 11pt;
    font-weight: bold;
    margin-top: 8pt;
    width: 100%;
}
.inv .grand td { padding: 7pt 10pt; }
.inv .grand .fx {
    color: #d7ebf9;
    font-size: 8.5pt;
    font-weight: normal;
}
.inv .bank { font-size: 11pt; line-height: 1.45; margin-top: 16pt; }
.inv .bank strong { font-weight: bold; }
.inv .thanks-rule {
    border-top: 1.2pt solid #8d8d8d;
    margin: 0 0 10pt;
    width: 78pt;
}
.inv .thanks { font-size: 12pt; font-weight: bold; margin: 0 0 14pt; }
.inv .terms-title { font-size: 11pt; font-weight: bold; margin: 0 0 4pt; }
.inv .terms { font-size: 10pt; line-height: 1.45; width: 250pt; }
.inv .signature { text-align: right; }
.inv .signature img { width: 160pt; height: auto; }
.inv .footer-rule { margin-top: 12pt; width: 100%; }
.inv .footer-rule td { font-size: 0; height: 3.5pt; line-height: 0; padding: 0; }
.inv .rule-gray { background: #b5b5b5; width: 72%; }
.inv .rule-blue { background: #3871C1; width: 28%; }
.inv .contacts { margin-top: 8pt; width: 100%; }
.inv .contacts td { color: #222222; font-size: 9.5pt; vertical-align: middle; }
.inv .icon { color: #3871C1; font-weight: bold; }
CSS;
}

function invoice_markup(array $invoice, bool $embedImages): string
{
    $company = config('company');
    $logo = invoice_image_src('logo.png', $embedImages);
    $signature = invoice_image_src('signature.png', $embedImages);
    $items = $invoice['items'] ?? [];
    $rate = invoice_qar_to_php_rate($invoice);

    ob_start();
    ?>
<div class="inv">
    <table class="sheet">
        <tr>
            <td style="vertical-align:top;">
                <table class="head" style="width:100%;">
                    <tr>
                        <td style="width:62%;">
                            <img class="logo" src="<?= e($logo) ?>" alt="Bethany Sibala Web Developer">
                        </td>
                        <td style="width:38%;">
                            <div class="invoice-word">INVOICE</div>
                            <div class="issuer"><?= e($company['name']) ?></div>
                        </td>
                    </tr>
                </table>
                <div class="hairline"></div>

                <table style="width:100%;">
                    <tr>
                        <td style="width:60%; vertical-align:top;">
                            <div class="muted">Invoice to :</div>
                            <div class="client-name"><?= e((string) $invoice['client_name']) ?></div>
                            <?php if (!empty($invoice['client_phone'])): ?>
                                <div class="client-phone"><?= e((string) $invoice['client_phone']) ?></div>
                            <?php endif; ?>
                            <?php if (!empty($invoice['client_email'])): ?>
                                <div class="client-email"><?= e((string) $invoice['client_email']) ?></div>
                            <?php endif; ?>
                            <?php if (!empty($invoice['client_address'])): ?>
                                <div class="client-address"><?= e_multiline((string) $invoice['client_address']) ?></div>
                            <?php endif; ?>
                        </td>
                        <td style="width:40%; vertical-align:top;">
                            <div class="inv-no">Invoice no : <?= e((string) $invoice['invoice_number']) ?></div>
                            <div class="inv-date"><?= e(format_invoice_date((string) $invoice['invoice_date'])) ?></div>
                        </td>
                    </tr>
                </table>

                <table class="items">
                    <thead>
                        <tr>
                            <th class="c-no">NO</th>
                            <th class="c-desc">DESCRIPTION</th>
                            <th class="c-qty">QTY</th>
                            <th class="c-price">PRICE</th>
                            <th class="c-total">TOTAL</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($items as $item): ?>
                            <tr>
                                <td class="c-no"><?= (int) $item['sort_order'] ?></td>
                                <td class="c-desc"><?= e((string) $item['description']) ?></td>
                                <td class="c-qty"><?= e(format_quantity($item['quantity'], (string) $item['unit'])) ?></td>
                                <td class="c-price"><?= money_with_qar($item['unit_price'], $rate) ?></td>
                                <td class="c-total"><?= money_with_qar($item['line_total'], $rate) ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>

                <table style="width:100%;">
                    <tr>
                        <td style="width:46%;">&nbsp;</td>
                        <td class="subtotal-label" style="width:18%;">Sub Total :</td>
                        <td class="subtotal-value" style="width:36%;"><?= money_with_qar($invoice['subtotal'], $rate) ?></td>
                    </tr>
                </table>
                <?php if ($rate !== null): ?>
                    <div class="fx-note">Converted at 1 QAR = <?= e(format_rate($rate)) ?> PHP</div>
                <?php endif; ?>

                <table style="margin-top:8pt; width:100%;">
                    <tr>
                        <td style="vertical-align:middle; width:46%;">
                            <table style="width:168pt;">
                                <tr>
                                    <td class="badge">PAYMENT METHOD :</td>
                                </tr>
                            </table>
                        </td>
                        <td style="vertical-align:middle; width:54%;">
                            <table class="grand">
                                <tr>
                                    <td>GRAND TOTAL :</td>
                                    <td style="text-align:right; white-space:nowrap;"><?= money_with_qar($invoice['grand_total'], $rate) ?></td>
                                </tr>
                            </table>
                        </td>
                    </tr>
                </table>

                <div class="bank">
                    <div><strong>Bank Name:</strong> <?= e($company['bank_name']) ?></div>
                    <div><strong>Account Name:</strong> <?= e($company['account_name']) ?></div>
                    <div><strong>Account Number:</strong> <?= e($company['account_number']) ?></div>
                </div>
            </td>
        </tr>
        <tr>
            <td style="vertical-align:bottom;">
                <div class="thanks-rule"></div>
                <div class="thanks"><?= e($company['thanks']) ?></div>
                <table style="width:100%;">
                    <tr>
                        <td style="vertical-align:bottom; width:58%;">
                            <div class="terms-title"><?= e($company['terms_title']) ?></div>
                            <div class="terms"><?= e($company['terms']) ?></div>
                        </td>
                        <td class="signature" style="vertical-align:bottom; width:42%;">
                            <?php if ($signature !== ''): ?>
                                <img src="<?= e($signature) ?>" alt="Bethany Joyce Sibala, Web Developer">
                            <?php endif; ?>
                        </td>
                    </tr>
                </table>
                <table class="footer-rule">
                    <tr>
                        <td class="rule-gray">&nbsp;</td>
                        <td class="rule-blue">&nbsp;</td>
                    </tr>
                </table>
                <table class="contacts">
                    <tr>
                        <td style="width:30%;"><span class="icon">☎</span> <?= e($company['phone']) ?></td>
                        <td style="width:42%;"><span class="icon">✉</span> <?= e($company['email']) ?></td>
                        <td style="text-align:right; width:28%;"><?= e($company['city_line_1']) ?><br><?= e($company['city_line_2']) ?></td>
                    </tr>
                </table>
            </td>
        </tr>
    </table>
</div>
    <?php

    return (string) ob_get_clean();
}

function invoice_pdf_html(array $invoice): string
{
    $styles = invoice_styles();
    $body = invoice_markup($invoice, true);

    return <<<HTML
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <style>
        @page { size: A4 portrait; margin: 24pt 28pt 18pt 28pt; }
        body { margin: 0; }
        {$styles}
    </style>
</head>
<body>
{$body}
</body>
</html>
HTML;
}
