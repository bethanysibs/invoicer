<?php

declare(strict_types=1);

require_once __DIR__ . '/includes/env.php';
load_env(__DIR__ . '/.env');

return [
    'db' => [
        'host' => env('DB_HOST', 'localhost'),
        'name' => env('DB_NAME', 'invoicer'),
        'user' => env('DB_USER', 'root'),
        'pass' => env('DB_PASS', ''),
        'socket' => env('DB_SOCKET', '/Applications/XAMPP/xamppfiles/var/mysql/mysql.sock'),
    ],
    'company' => [
        'name' => env('COMPANY_NAME', 'BETHANY SIBALA'),
        'bank_name' => env('COMPANY_BANK_NAME', ''),
        'account_name' => env('COMPANY_ACCOUNT_NAME', ''),
        'account_number' => env('COMPANY_ACCOUNT_NUMBER', ''),
        'phone' => env('COMPANY_PHONE', ''),
        'email' => env('COMPANY_EMAIL', ''),
        'city_line_1' => env('COMPANY_CITY_LINE_1', 'Dumaguete City,'),
        'city_line_2' => env('COMPANY_CITY_LINE_2', 'Philippines 6200'),
        'thanks' => 'Thank you for business with us!',
        'terms_title' => 'Term and Conditions :',
        'terms' => 'Please send payment within 10 days of receiving this invoice. There will be 10% interest charge per month on late invoice.',
    ],
];
