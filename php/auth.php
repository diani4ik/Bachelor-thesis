<?php
// Session-based administrator authentication and CSRF protection.
// Include this file at the very top of every admin page (before any HTML output).

require_once __DIR__ . '/helpers.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

/** True when an administrator is logged in */
function isAdmin(): bool
{
    return !empty($_SESSION['admin_id']);
}

/** Redirects to the login page when nobody is logged in */
function requireAdmin(): void
{
    if (!isAdmin()) {
        header('Location: admin_login.php');
        exit;
    }
}

/** Returns the CSRF token of this session (created on first use) */
function csrfToken(): string
{
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

/** Hidden form field that every admin POST form must contain */
function csrfField(): string
{
    return '<input type="hidden" name="csrf_token" value="' . csrfToken() . '">';
}

/** Stops the request if the submitted CSRF token is missing or wrong */
function verifyCsrf(): void
{
    $sent = $_POST['csrf_token'] ?? '';
    if (!is_string($sent) || !hash_equals(csrfToken(), $sent)) {
        http_response_code(403);
        exit('Invalid request (CSRF token). Please reload the page and try again.');
    }
}

/** One-time status message shown after a redirect ("flash message") */
function flash(?string $message = null): ?string
{
    if ($message !== null) {
        $_SESSION['flash'] = $message;
        return null;
    }
    $msg = $_SESSION['flash'] ?? null;
    unset($_SESSION['flash']);
    return $msg;
}
