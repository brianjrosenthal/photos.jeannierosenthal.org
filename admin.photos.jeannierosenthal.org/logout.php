<?php
declare(strict_types=1);
require __DIR__ . '/lib/web_bootstrap.php';
require_post_request();

if (Csrf::isValidRequest()) {
    $ctx = UserContext::getLoggedInUserContext();
    if ($ctx !== null) {
        AppServices::activityLog()->record($ctx, 'logout', 'user', $ctx->userId);
    }
    $_SESSION = [];
    session_destroy();
}
redirect_to('/login.php');
