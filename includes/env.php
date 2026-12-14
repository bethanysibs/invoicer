<?php

declare(strict_types=1);

function load_env(string $path): void
{
    if (!is_file($path)) {
        return;
    }

    $lines = file($path, FILE_IGNORE_NEW_LINES);
    if ($lines === false) {
        return;
    }

    foreach ($lines as $line) {
        $line = trim($line);
        if ($line === '' || str_starts_with($line, '#')) {
            continue;
        }

        $separator = strpos($line, '=');
        if ($separator === false) {
            continue;
        }

        $key = trim(substr($line, 0, $separator));
        $value = trim(substr($line, $separator + 1));
        if ($key === '') {
            continue;
        }

        $quoted = strlen($value) >= 2 && (
            ($value[0] === '"' && str_ends_with($value, '"'))
            || ($value[0] === "'" && str_ends_with($value, "'"))
        );
        if ($quoted) {
            $value = substr($value, 1, -1);
            $value = str_replace(['\\n', '\\r', '\\"'], ["\n", "\r", '"'], $value);
        }

        if (!array_key_exists($key, $_ENV)) {
            $_ENV[$key] = $value;
            putenv($key . '=' . $value);
        }
    }
}

function env(string $key, ?string $default = null): ?string
{
    if (!array_key_exists($key, $_ENV)) {
        $fromProcess = getenv($key);
        if ($fromProcess === false) {
            return $default;
        }
        $_ENV[$key] = $fromProcess;
    }

    $value = $_ENV[$key];
    if ($value === '') {
        return $default;
    }

    return $value;
}
