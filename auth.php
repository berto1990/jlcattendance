<?php
// auth.php
require_once __DIR__ . '/db.php';

function require_login(): void {
    if (empty($_SESSION['emp_id'])) {
        header('Location: index.php');
        exit;
    }
}

function require_role(array $roles): void {
    require_login();
    if (!in_array($_SESSION['role'] ?? '', $roles, true)) {
        http_response_code(403);
        exit('Forbidden: kailangan ng ' . implode(' o ', $roles) . ' role.');
    }
}

function require_admin(): void {
    require_role(['admin']);
}

function require_accounting(): void {
    require_role(['accounting', 'admin']);
}

function csrf_token(): string {
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf'];
}

function csrf_check(): void {
    $t = $_POST['csrf'] ?? '';
    if (!hash_equals($_SESSION['csrf'] ?? '', $t)) {
        http_response_code(419);
        exit('CSRF token mismatch.');
    }
}