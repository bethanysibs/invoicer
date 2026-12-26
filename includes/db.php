<?php

declare(strict_types=1);

function db(): PDO
{
    static $pdo = null;
    if ($pdo instanceof PDO) {
        return $pdo;
    }

    $db = config('db');
    $dsn = sprintf(
        'mysql:host=%s;dbname=%s;charset=utf8mb4',
        $db['host'],
        $db['name']
    );
    if (!empty($db['socket'])) {
        $dsn .= ';unix_socket=' . $db['socket'];
    }

    try {
        $pdo = new PDO($dsn, $db['user'], $db['pass'], [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]);
        ensure_schema($pdo);
    } catch (PDOException $e) {
        http_response_code(500);
        echo 'Database connection failed. Start MySQL in XAMPP and import schema.sql.';
        exit;
    }

    return $pdo;
}

function ensure_schema(PDO $pdo): void
{
    $pdo->exec(
        'CREATE TABLE IF NOT EXISTS settings (
            setting_key VARCHAR(64) NOT NULL,
            setting_value TEXT,
            updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (setting_key)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
    );

    $newColumn = $pdo->query("SHOW COLUMNS FROM invoices LIKE 'qar_to_php_rate'")->fetch();
    $oldColumn = $pdo->query("SHOW COLUMNS FROM invoices LIKE 'php_to_qar_rate'")->fetch();
    if (!$newColumn && $oldColumn) {
        $pdo->exec('ALTER TABLE invoices CHANGE php_to_qar_rate qar_to_php_rate DECIMAL(16,8) DEFAULT NULL');
        $pdo->exec('UPDATE invoices SET qar_to_php_rate = ROUND(1 / qar_to_php_rate, 8) WHERE qar_to_php_rate > 0 AND qar_to_php_rate < 1');
    } elseif (!$newColumn) {
        $pdo->exec('ALTER TABLE invoices ADD COLUMN qar_to_php_rate DECIMAL(16,8) DEFAULT NULL AFTER grand_total');
    }

    $paymentColumns = [
        'status' => "ALTER TABLE invoices ADD COLUMN status ENUM('unpaid','paid') NOT NULL DEFAULT 'unpaid' AFTER qar_to_php_rate",
        'paid_at' => 'ALTER TABLE invoices ADD COLUMN paid_at DATE DEFAULT NULL AFTER status',
        'receipt_filename' => 'ALTER TABLE invoices ADD COLUMN receipt_filename VARCHAR(255) DEFAULT NULL AFTER paid_at',
        'receipt_original_name' => 'ALTER TABLE invoices ADD COLUMN receipt_original_name VARCHAR(255) DEFAULT NULL AFTER receipt_filename',
        'unpaid_reason' => 'ALTER TABLE invoices ADD COLUMN unpaid_reason TEXT DEFAULT NULL AFTER receipt_original_name',
        'unpaid_at' => 'ALTER TABLE invoices ADD COLUMN unpaid_at DATETIME DEFAULT NULL AFTER unpaid_reason',
    ];
    foreach ($paymentColumns as $column => $sql) {
        $exists = $pdo->query("SHOW COLUMNS FROM invoices LIKE " . $pdo->quote($column))->fetch();
        if (!$exists) {
            $pdo->exec($sql);
        }
    }

    $receiptsDir = dirname(__DIR__) . '/storage/receipts';
    if (!is_dir($receiptsDir)) {
        mkdir($receiptsDir, 0777, true);
    }
    @chmod($receiptsDir, 0777);

    $oldSetting = $pdo->prepare('SELECT setting_value FROM settings WHERE setting_key = ? LIMIT 1');
    $oldSetting->execute(['php_to_qar_rate']);
    $oldRate = $oldSetting->fetchColumn();
    $newSetting = $pdo->prepare('SELECT setting_value FROM settings WHERE setting_key = ? LIMIT 1');
    $newSetting->execute(['qar_to_php_rate']);
    if ($oldRate !== false && $newSetting->fetchColumn() === false && is_numeric($oldRate) && (float) $oldRate > 0) {
        $converted = (float) $oldRate < 1 ? (1 / (float) $oldRate) : (float) $oldRate;
        $insert = $pdo->prepare('INSERT INTO settings (setting_key, setting_value) VALUES (?, ?)');
        $insert->execute(['qar_to_php_rate', rtrim(rtrim(number_format($converted, 8, '.', ''), '0'), '.')]);
        $pdo->prepare('DELETE FROM settings WHERE setting_key = ?')->execute(['php_to_qar_rate']);
    }
}
