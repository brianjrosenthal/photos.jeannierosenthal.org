<?php
declare(strict_types=1);

// Loaded by every web page: autoloading, session, and small page helpers.
require __DIR__ . '/bootstrap.php';

session_set_cookie_params([
    'httponly' => true,
    'samesite' => 'Lax',
    'secure' => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
]);
session_name('photos_admin');
session_start();

function h(?string $text): string
{
    return htmlspecialchars((string) $text, ENT_QUOTES, 'UTF-8');
}

function redirect_to(string $url): never
{
    header('Location: ' . $url);
    exit;
}

/** A message shown once on the next page load. $type: 'error' or 'notice'. */
function set_flash_message(string $type, string $message): void
{
    $_SESSION['flash'] = ['type' => $type, 'message' => $message];
}

function take_flash_message(): ?array
{
    $flash = $_SESSION['flash'] ?? null;
    unset($_SESSION['flash']);
    return $flash;
}

/** For full pages: sends visitors who are not logged in to the login page. */
function require_logged_in_admin(): UserContext
{
    $ctx = UserContext::getLoggedInUserContext();
    if ($ctx === null || !$ctx->isAdmin) {
        redirect_to('/login.php');
    }
    return $ctx;
}

/** For AJAX endpoints: answers 401 with a message instead of redirecting. */
function require_logged_in_admin_for_ajax(): UserContext
{
    $ctx = UserContext::getLoggedInUserContext();
    if ($ctx === null || !$ctx->isAdmin) {
        send_ajax_error('You are logged out. Reload the page and log in again.', 401);
    }
    return $ctx;
}

function send_ajax_error(string $message, int $status = 400): never
{
    http_response_code($status);
    header('Content-Type: text/plain; charset=utf-8');
    echo $message;
    exit;
}

function require_post_request(): void
{
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
        http_response_code(405);
        header('Allow: POST');
        exit('POST required');
    }
}

/** URL of a file under assets/ with its modification time appended, so updates are not cached. */
function asset_url(string $file): string
{
    $path = __DIR__ . '/../assets/' . $file;
    return '/assets/' . $file . '?v=' . (is_file($path) ? filemtime($path) : 0);
}
