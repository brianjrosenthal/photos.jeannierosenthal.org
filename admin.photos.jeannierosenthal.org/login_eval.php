<?php
declare(strict_types=1);
require __DIR__ . '/lib/web_bootstrap.php';
require_post_request();

$email = trim((string) ($_POST['email'] ?? ''));
$_SESSION['login_email'] = $email; // so the form comes back filled in on error

if (!Csrf::isValidRequest()) {
    set_flash_message('error', 'The form expired. Please try again.');
    redirect_to('/login.php');
}

try {
    $ctx = AppServices::userManagement()->logInWithPassword(
        $email,
        (string) ($_POST['password'] ?? ''),
        (string) Config::get('super_password', '')
    );
} catch (InvalidArgumentException $error) {
    set_flash_message('error', $error->getMessage());
    redirect_to('/login.php');
} catch (Throwable $error) {
    set_flash_message('error', 'Could not log in: ' . $error->getMessage());
    redirect_to('/login.php');
}

session_regenerate_id(true);
unset($_SESSION['login_email'], $_SESSION['csrf_token']);
$_SESSION['user_id'] = $ctx->userId;
$_SESSION['user_name'] = $ctx->displayName;
$_SESSION['is_admin'] = $ctx->isAdmin;
$_SESSION['is_super_login'] = $ctx->isSuperLogin;
redirect_to('/selections/index.php');
