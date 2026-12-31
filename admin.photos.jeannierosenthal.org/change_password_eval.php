<?php
declare(strict_types=1);
require __DIR__ . '/lib/web_bootstrap.php';
require_post_request();
$ctx = require_logged_in_admin();

if (!Csrf::isValidRequest()) {
    set_flash_message('error', 'The form expired. Please try again.');
    redirect_to('/change_password.php');
}

$newPassword = (string) ($_POST['new_password'] ?? '');
if ($newPassword !== (string) ($_POST['new_password_again'] ?? '')) {
    set_flash_message('error', 'The two new passwords do not match.');
    redirect_to('/change_password.php');
}

try {
    AppServices::userManagement()->changeOwnPassword($ctx, (string) ($_POST['current_password'] ?? ''), $newPassword);
} catch (InvalidArgumentException $error) {
    set_flash_message('error', $error->getMessage());
    redirect_to('/change_password.php');
} catch (Throwable $error) {
    set_flash_message('error', 'Could not change the password: ' . $error->getMessage());
    redirect_to('/change_password.php');
}

// Other browsers that stayed logged in must log in with the new password.
AppServices::rememberedLogin()->forgetAllOtherBrowsers((int) $ctx->userId, $_COOKIE[RememberedLogin::COOKIE_NAME] ?? null);
session_regenerate_id(true);
set_flash_message('notice', 'Your password has been changed.');
redirect_to('/selections/index.php');
