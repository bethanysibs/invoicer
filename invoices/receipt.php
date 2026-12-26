<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/bootstrap.php';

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

$path = receipt_absolute_path($invoice['receipt_filename'] ?? null);
if ($path === null) {
    http_response_code(404);
    header('Content-Type: text/plain; charset=utf-8');
    echo 'No receipt is stored for this invoice.';
    exit;
}

$filename = (string) ($invoice['receipt_original_name'] ?: basename($path));
$safeName = preg_replace('/[^A-Za-z0-9._-]/', '_', $filename) ?: 'receipt';
$mime = receipt_content_type($path);
$size = filesize($path);

header('Content-Type: ' . $mime);
header('Content-Disposition: inline; filename="' . $safeName . '"');
if ($size !== false) {
    header('Content-Length: ' . $size);
}
header('X-Content-Type-Options: nosniff');
header('Cache-Control: private, max-age=0, must-revalidate');

readfile($path);
exit;
