<?php
declare(strict_types=1);
// AJAX: sets where the site starts and stops playing a video (both optional).
// Returns the refreshed selection board fragment.
require __DIR__ . '/../lib/web_bootstrap.php';
$ctx = require_logged_in_admin_for_ajax();
require_post_request();
if (!Csrf::isValidRequest()) {
    send_ajax_error('The page expired. Reload it and try again.', 403);
}

try {
    $selections = AppServices::selectionManagement();
    $request = SelectionRequest::fromInput($_POST, $selections);
    AppServices::mediaManagement()->setVideoTrim(
        $ctx,
        (int) ($_POST['media_id'] ?? 0),
        MediaManagement::parseTime((string) ($_POST['start'] ?? '')),
        MediaManagement::parseTime((string) ($_POST['end'] ?? ''))
    );
    header('Content-Type: text/html; charset=utf-8');
    echo AppServices::selectionUIManager()->renderBoard($request->year, $request->category, $request->pool);
} catch (InvalidArgumentException $error) {
    send_ajax_error($error->getMessage(), 400);
} catch (Throwable $error) {
    send_ajax_error('Could not save: ' . $error->getMessage(), 500);
}
