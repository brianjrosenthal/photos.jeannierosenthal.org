<?php
declare(strict_types=1);
require __DIR__ . '/lib/web_bootstrap.php';
require_post_request();

if (Csrf::isValidRequest()) {
    $ctx = UserContext::getLoggedInUserContext();
    if ($ctx !== null) {
        AppServices::activityLog()->record($ctx, 'logout', 'user', $ctx->userId);
    }
    if (isset($_COOKIE[RememberedLogin::COOKIE_NAME])) {
        AppServices::rememberedLogin()->forget((string) $_COOKIE[RememberedLogin::COOKIE_NAME]);
        set_remember_cookie(null);
    }
    $_SESSION = [];
    session_destroy();
}
redirect_to('/login.php');
