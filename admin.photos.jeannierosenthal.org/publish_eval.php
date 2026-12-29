<?php
declare(strict_types=1);
require __DIR__ . '/lib/web_bootstrap.php';
$ctx = require_logged_in_admin();
require_post_request();

$returnTo = '/selections/index.php?' . http_build_query([
    'year' => (int) ($_POST['year'] ?? 0),
    'category' => (string) ($_POST['category'] ?? 'family'),
]);

if (!Csrf::isValidRequest()) {
    set_flash_message('error', 'The form expired. Please try again.');
    redirect_to($returnTo);
}

try {
    $publisher = new SitePublisher(
        AppServices::activityLog(),
        (string) Config::get('publish_command', ''),
        (string) Config::get('publish_log_file', '')
    );
    $publisher->startPublishing($ctx);
    set_flash_message('notice', 'Publishing started. The site updates in about 15 seconds; reload the public page to see it.');
} catch (Throwable $error) {
    set_flash_message('error', 'Could not publish: ' . $error->getMessage());
}
redirect_to($returnTo);
