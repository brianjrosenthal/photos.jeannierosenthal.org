<?php
declare(strict_types=1);
// Replaces one category's selection for a year with the automatic "best of" pick.
require __DIR__ . '/../lib/web_bootstrap.php';
$ctx = require_logged_in_admin();
require_post_request();

if (!Csrf::isValidRequest()) {
    set_flash_message('error', 'The form expired. Please try again.');
    redirect_to('/selections/index.php');
}

try {
    $selections = AppServices::selectionManagement();
    $request = SelectionRequest::fromInput($_POST, $selections);
    $count = $selections->replaceSelectionWithBestCandidates($ctx, $request->year, $request->category);
    set_flash_message('notice', "Auto-picked $count items for {$request->category['name']} {$request->year}.");
    redirect_to($request->pageUrl());
} catch (Throwable $error) {
    set_flash_message('error', 'Could not auto-pick: ' . $error->getMessage());
    redirect_to('/selections/index.php');
}
