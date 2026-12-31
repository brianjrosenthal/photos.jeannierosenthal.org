<?php
declare(strict_types=1);

// Loaded by every web page: autoloading, session, and small page helpers.
require __DIR__ . '/bootstrap.php';

// Sessions live in the admin's own folder for 30 days of inactivity. PHP's shared
// folder is emptied of sessions idle for 24 minutes by the system's session cleaner.
const SESSION_LIFETIME_SECONDS = 30 * 86400;
$sessionDirectory = (string) Config::get('session_dir', dirname(__DIR__, 2) . '/photos_admin_sessions');
if (is_dir($sessionDirectory) || @mkdir($sessionDirectory, 0700, true)) {
    session_save_path($sessionDirectory);
    ini_set('session.gc_maxlifetime', (string) SESSION_LIFETIME_SECONDS);
    ini_set('session.gc_probability', '1');
    ini_set('session.gc_divisor', '100');
}
session_set_cookie_params([
    'httponly' => true,
    'samesite' => 'Lax',
    'secure' => is_https_request(),
]);
session_name('photos_admin');
session_start();

// A browser that chose to stay logged in comes back logged in when its session is gone.
if (empty($_SESSION['user_id']) && isset($_COOKIE[RememberedLogin::COOKIE_NAME])) {
    $remembered = null;
    try {
        $remembered = AppServices::rememberedLogin()->logInFromCookie((string) $_COOKIE[RememberedLogin::COOKIE_NAME]);
    } catch (Throwable $error) {
        error_log('remembered login failed: ' . $error->getMessage());
    }
    if ($remembered === null) {
        set_remember_cookie(null);
    } else {
        [$rememberedCtx, $cookieValue] = $remembered;
        session_regenerate_id(true);
        log_in_session($rememberedCtx);
        set_remember_cookie($cookieValue);
    }
}

function is_https_request(): bool
{
    return !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';
}

/** Stores the logged-in user in the session. */
function log_in_session(UserContext $ctx): void
{
    $_SESSION['user_id'] = $ctx->userId;
    $_SESSION['user_name'] = $ctx->displayName;
    $_SESSION['is_admin'] = $ctx->isAdmin;
    $_SESSION['is_super_login'] = $ctx->isSuperLogin;
}

/** Sets the stay-logged-in cookie, or deletes it when $value is null. */
function set_remember_cookie(?string $value): void
{
    setcookie(RememberedLogin::COOKIE_NAME, (string) $value, [
        'expires' => $value === null ? time() - 3600 : time() + RememberedLogin::LIFETIME_DAYS * 86400,
        'path' => '/',
        'httponly' => true,
        'samesite' => 'Lax',
        'secure' => is_https_request(),
    ]);
    if ($value === null) {
        unset($_COOKIE[RememberedLogin::COOKIE_NAME]);
    } else {
        $_COOKIE[RememberedLogin::COOKIE_NAME] = $value;
    }
}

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
