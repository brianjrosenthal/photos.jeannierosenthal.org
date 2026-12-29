<?php
declare(strict_types=1);
// Usage: php cli/videos_first.php <year>
// Moves the videos ahead of the photos in every section of the year, keeping each group's order.
require __DIR__ . '/../lib/bootstrap.php';

$year = (int) ($argv[1] ?? 0);
if ($year < 1900) {
    fwrite(STDERR, "usage: php cli/videos_first.php <year>\n");
    exit(1);
}
$selections = AppServices::selectionManagement();
foreach ($selections->listCategories($year) as $category) {
    $moved = $selections->putVideosBeforePhotos($year, (int) $category['id']);
    echo $category['slug'] . ': ' . ($moved ? 'videos moved ahead of the photos' : 'already in order') . "\n";
}
AppServices::activityLog()->record(UserContext::forCommandLine(), 'selection.videos_first', null, null, ['year' => $year]);
