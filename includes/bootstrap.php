<?php

declare(strict_types=1);

$config = require dirname(__DIR__) . '/config.php';

function config(?string $key = null, mixed $default = null): mixed
{
    global $config;
    if ($key === null) {
        return $config;
    }

    return $config[$key] ?? $default;
}

require_once __DIR__ . '/db.php';
require_once __DIR__ . '/helpers.php';
require_once __DIR__ . '/invoice_template.php';
