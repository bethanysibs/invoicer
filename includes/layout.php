<?php

declare(strict_types=1);

require_once __DIR__ . '/bootstrap.php';

seed_client_from_env(db());

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

function csrf_token(): string
{
    if (empty($_SESSION['csrf']) || !is_string($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
    }

    return $_SESSION['csrf'];
}

function csrf_field(): string
{
    return '<input type="hidden" name="csrf" value="' . e(csrf_token()) . '">';
}

function csrf_check(): void
{
    $sent = (string) ($_POST['csrf'] ?? '');
    $known = (string) ($_SESSION['csrf'] ?? '');
    if ($known === '' || !hash_equals($known, $sent)) {
        http_response_code(400);
        exit('Invalid request. Go back and try again.');
    }
}

function flash(?string $type = null, ?string $message = null): ?array
{
    if ($type !== null) {
        $_SESSION['flash'] = ['type' => $type, 'message' => $message];
        return null;
    }
    if (empty($_SESSION['flash']) || !is_array($_SESSION['flash'])) {
        return null;
    }
    $flash = $_SESSION['flash'];
    unset($_SESSION['flash']);

    return $flash;
}

function set_form_state(string $error, array $old): void
{
    $_SESSION['form_error'] = $error;
    $_SESSION['form_old'] = $old;
}

function take_form_state(): array
{
    $error = $_SESSION['form_error'] ?? null;
    $old = $_SESSION['form_old'] ?? null;
    unset($_SESSION['form_error'], $_SESSION['form_old']);

    return [$error, is_array($old) ? $old : null];
}

function redirect_to(string $path): void
{
    header('Location: ' . $path);
    exit;
}

function page_header(string $title): void
{
    $flash = flash();
    ?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= e($title) ?> · Bethany Sibala</title>
    <link rel="stylesheet" href="../assets/css/app.css?v=4">
</head>
<body>
<header class="top">
    <a class="brand" href="index.php">
        <img src="../assets/img/logo.png" alt="Bethany Sibala Web Developer">
    </a>
    <nav class="top-nav">
        <a class="nav-link" href="index.php">Manage Invoices</a>
        <a class="nav-link" href="settings.php">Settings</a>
        <a class="btn btn-primary" href="edit.php">New invoice</a>
    </nav>
</header>
<main class="wrap">
    <?php if ($flash): ?>
        <div class="alert alert-<?= e((string) ($flash['type'] ?? 'success')) ?>"><?= e((string) ($flash['message'] ?? '')) ?></div>
    <?php endif; ?>
    <?php
}

function page_footer(): void
{
    ?>
</main>
</body>
</html>
    <?php
}

function invoice_actions(int $id, bool $includeView = true): void
{
    ?>
    <div class="actions">
        <?php if ($includeView): ?>
            <a class="btn" href="view.php?id=<?= $id ?>">View</a>
        <?php endif; ?>
        <a class="btn" href="edit.php?id=<?= $id ?>">Edit</a>
        <a class="btn btn-primary" href="generate-pdf.php?id=<?= $id ?>">Download PDF</a>
        <form method="post" action="duplicate.php" onsubmit="return confirm('Create a new invoice using this one as a template?');">
            <?= csrf_field() ?>
            <input type="hidden" name="id" value="<?= $id ?>">
            <button class="btn" type="submit">Duplicate</button>
        </form>
    </div>
    <?php
}

function require_invoice_id(): int
{
    $id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);
    if ($id === false || $id === null || $id < 1) {
        http_response_code(400);
        page_header('Invalid invoice');
        echo '<section class="panel"><h1>Invalid invoice</h1><p>The invoice id is missing or not a valid number.</p><p><a class="btn" href="index.php">Back to invoices</a></p></section>';
        page_footer();
        exit;
    }

    return $id;
}
