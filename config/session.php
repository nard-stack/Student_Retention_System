<?php
// ============================================================
//  config/session.php  —  secure session bootstrap
// ============================================================

// Harden session cookies and support HTTPS deployments behind a proxy.
$forwardedProto = $_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '';
$isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
    || strtolower(trim((string)$forwardedProto)) === 'https';

ini_set('session.cookie_httponly', '1');
ini_set('session.use_strict_mode', '1');
ini_set('session.cookie_samesite', 'Lax');
ini_set('session.cookie_secure', $isHttps ? '1' : '0');

if (session_status() === PHP_SESSION_NONE) {
    session_set_cookie_params([
        'lifetime' => 0,
        'path' => '/',
        'secure' => $isHttps,
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_start();
}

// Regenerate ID on every new login (call after writing $_SESSION)
function session_regenerate_safe(): void {
    session_regenerate_id(true);
}

// ── Role guards ──────────────────────────────────────────────

function require_login(string $redirect = '../auth/login.php'): void {
    if (empty($_SESSION['user_id'])) {
        header("Location: $redirect");
        exit();
    }
}

function require_role(string $role, string $redirect = '../auth/login.php'): void {
    require_login($redirect);
    if (($_SESSION['user_role'] ?? '') !== $role) {
        header("Location: $redirect");
        exit();
    }
}

function require_any_role(array $roles, string $redirect = '../auth/login.php'): void {
    require_login($redirect);
    if (!in_array($_SESSION['user_role'] ?? '', $roles, true)) {
        header("Location: $redirect");
        exit();
    }
}

function require_admin(): void {
    if (empty($_SESSION['user_id']) || ($_SESSION['user_role'] ?? '') !== 'admin') {
        header("Location: ../admin/login.php");
        exit();
    }
}

// ── CSRF helpers ─────────────────────────────────────────────

function csrf_token(): string {
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

function csrf_field(): string {
    return '<input type="hidden" name="csrf_token" value="' . csrf_token() . '">';
}

function csrf_verify(): void {
    $token = $_POST['csrf_token'] ?? '';
    if (!hash_equals(csrf_token(), $token)) {
        http_response_code(403);
        die("Invalid CSRF token.");
    }
}

// ── Input sanitizer ──────────────────────────────────────────

function clean(string $value): string {
    return htmlspecialchars(strip_tags(trim($value)), ENT_QUOTES, 'UTF-8');
}