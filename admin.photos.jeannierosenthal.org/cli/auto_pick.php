<?php
declare(strict_types=1);
// Usage: php cli/auto_pick.php <year> [category-slug ...] [--force]
// Auto-picks the best media for each category of the year (all categories when none named).
// Categories that already have a selection are skipped unless --force is given.
require __DIR__ . '/../lib/bootstrap.php';

$arguments = array_slice($argv, 1);
$force = in_array('--force', $arguments, true);
$arguments = array_values(array_diff($arguments, ['--force']));
$year = (int) ($arguments[0] ?? 0);
if ($year < 1900) {
    fwrite(STDERR, "usage: php cli/auto_pick.php <year> [category-slug ...] [--force]\n");
    exit(1);
}
try {
    $selections = AppServices::selectionManagement();
    $wanted = array_slice($arguments, 1);
    $existing = $selections->countSelectedByCategory($year);
    foreach ($selections->listCategories($year) as $category) {
        if ($wanted && !in_array($category['slug'], $wanted, true)) {
            continue;
        }
        if (!$force && !empty($existing[(int) $category['id']])) {
            echo "{$category['slug']}: already has {$existing[(int) $category['id']]} selected, skipped (use --force to replace)\n";
            continue;
        }
        $count = $selections->replaceSelectionWithBestCandidates(UserContext::forCommandLine(), $year, $category);
        echo "{$category['slug']}: picked $count\n";
    }
} catch (Throwable $error) {
    fwrite(STDERR, 'auto-pick failed: ' . $error->getMessage() . "\n");
    exit(1);
}
