<?php
declare(strict_types=1);
// AJAX: undoes a removal — puts one item back into the selection at its old place,
// with its old positioning. Returns the refreshed selection board fragment.
require __DIR__ . '/../lib/web_bootstrap.php';
$ctx = require_logged_in_admin_for_ajax();
require_post_request();
if (!Csrf::isValidRequest()) {
    send_ajax_error('The page expired. Reload it and try again.', 403);
}

try {
    $selections = AppServices::selectionManagement();
    $request = SelectionRequest::fromInput($_POST, $selections);
    $rules = [];
    foreach (DisplayRule::VIEWPORTS as $viewport) {
        $fit = (string) ($_POST[$viewport . '_fit'] ?? '');
        $rules[$viewport] = $fit === '' ? null : DisplayRule::fromInput(
            $fit,
            $_POST[$viewport . '_scale'] ?? null,
            $_POST[$viewport . '_center_x'] ?? null,
            $_POST[$viewport . '_center_y'] ?? null
        );
    }
    $selections->restoreRemovedMedia(
        $ctx, $request->year, (int) $request->category['id'], (int) ($_POST['media_id'] ?? 0),
        max(1, (int) ($_POST['position'] ?? 1)), $rules['wide'], $rules['narrow']
    );
    header('Content-Type: text/html; charset=utf-8');
    echo AppServices::selectionUIManager()->renderBoard($request->year, $request->category, $request->pool);
} catch (InvalidArgumentException $error) {
    send_ajax_error($error->getMessage(), 400);
} catch (Throwable $error) {
    send_ajax_error('Could not undo: ' . $error->getMessage(), 500);
}
