<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/bootstrap.php';
require_once dirname(__DIR__) . '/vendor/autoload.php';

use Dompdf\Dompdf;
use Dompdf\Options;

$id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);
if ($id === false || $id === null || $id < 1) {
    http_response_code(400);
    header('Content-Type: text/plain; charset=utf-8');
    echo 'Invalid invoice ID.';
    exit;
}

$invoice = fetch_invoice(db(), $id);
if ($invoice === null) {
    http_response_code(404);
    header('Content-Type: text/plain; charset=utf-8');
    echo 'Invoice not found.';
    exit;
}

$root = dirname(__DIR__);
$tmpDir = $root . '/storage/tmp';
$fontDir = $root . '/storage/fonts';
foreach ([$tmpDir, $fontDir] as $dir) {
    if (!is_dir($dir) && !mkdir($dir, 0777, true) && !is_dir($dir)) {
        http_response_code(500);
        header('Content-Type: text/plain; charset=utf-8');
        echo 'PDF storage is not available.';
        exit;
    }
}

$options = new Options();
$options->set('defaultFont', 'DejaVu Sans');
$options->set('isRemoteEnabled', true);
$options->set('isHtml5ParserEnabled', true);
$options->setTempDir($tmpDir);
$options->setFontCache($fontDir);
$options->setChroot($root);

$dompdf = new Dompdf($options);
$dompdf->loadHtml(invoice_pdf_html($invoice), 'UTF-8');
$dompdf->setPaper('A4', 'portrait');
$dompdf->render();

$filename = pdf_filename((string) $invoice['invoice_number']);
$pdf = $dompdf->output();

header('Content-Type: application/pdf');
header('Content-Disposition: attachment; filename="' . $filename . '"');
header('Content-Length: ' . strlen($pdf));
header('Cache-Control: private, max-age=0, must-revalidate');
header('Pragma: public');
header('X-Content-Type-Options: nosniff');

echo $pdf;
exit;
