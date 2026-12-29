<?php
declare(strict_types=1);
// Form post: uploads one picture and adds it to the current selection.
require __DIR__ . '/../lib/web_bootstrap.php';
$ctx = require_logged_in_admin();
require_post_request();

// A post larger than PHP accepts arrives with no fields at all.
if (!$_POST && (int) ($_SERVER['CONTENT_LENGTH'] ?? 0) > 0) {
    set_flash_message('error', 'That file is too large. The limit is ' . (int) (PhotoUploadService::MAXIMUM_UPLOAD_BYTES / 1048576) . ' MB.');
    redirect_to('/selections/index.php');
}

$returnTo = '/selections/index.php?' . http_build_query([
    'year' => (int) ($_POST['year'] ?? 0),
    'category' => (string) ($_POST['category'] ?? 'family'),
]);

if (!Csrf::isValidRequest()) {
    set_flash_message('error', 'The form expired. Please try again.');
    redirect_to($returnTo);
}

try {
    $request = SelectionRequest::fromInput($_POST, AppServices::selectionManagement());
    $result = AppServices::photoUploadService()->addUploadedPhoto(
        $ctx,
        $request->year,
        $request->category,
        $_FILES['photo'] ?? [],
        array_map('strval', (array) ($_POST['people'] ?? [])),
        (string) ($_POST['date_taken'] ?? ''),
        (string) ($_POST['title'] ?? '')
    );
    set_flash_message('notice', $result['addedToSelection']
        ? 'The picture was uploaded and added to the end of this selection.'
        : 'The picture was uploaded, but not added here: ' . $result['notAddedReason'] . ' Find it under “Show all ' . $request->year . ' favorites”.');
} catch (InvalidArgumentException $error) {
    set_flash_message('error', $error->getMessage());
} catch (Throwable $error) {
    set_flash_message('error', 'Could not upload: ' . $error->getMessage());
}
redirect_to($returnTo);
