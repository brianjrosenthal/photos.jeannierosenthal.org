<?php
declare(strict_types=1);
// Usage: php cli/add_to_sections.php <picks.json> [--apply]
// picks.json: [{"uuid": "<photos uuid>", "section": "family" | "lilly" | ...}, ...], e.g. the favorite videos
// chosen on the video picker (docs/scan_for_updates.md). Selects each item in that section of its own year:
// it goes in after the section's last video (videos stay ahead of the photos). Only adds; an item already
// in the section is left where it is. Without --apply it only counts.
require __DIR__ . '/../lib/bootstrap.php';

$picks = is_file($argv[1] ?? '') ? json_decode((string) file_get_contents($argv[1]), true) : null;
if (!is_array($picks)) {
    fwrite(STDERR, "usage: php cli/add_to_sections.php <picks.json> [--apply]\n");
    exit(1);
}
$apply = in_array('--apply', $argv, true);
$pdo = Database::getConnection();
$selections = AppServices::selectionManagement();
$ctx = UserContext::forCommandLine();
$find = $pdo->prepare('SELECT id, year FROM media WHERE photos_uuid = ?');
$isIn = $pdo->prepare('SELECT 1 FROM selections WHERE year = ? AND category_id = ? AND media_id = ?');
$counts = ['added' => 0, 'already there' => 0, 'not imported' => 0];
$problems = [];
$perSection = [];
foreach ($picks as $pick) {
    $find->execute([(string) ($pick['uuid'] ?? '')]);
    $media = $find->fetch();
    if (!$media) { $counts['not imported']++; continue; }
    $year = (int) $media['year'];
    try {
        $category = $selections->getCategoryBySlug((string) $pick['section'], $year);
    } catch (Throwable $error) {
        $problems[] = "{$pick['uuid']}: no section '{$pick['section']}' in $year";
        continue;
    }
    $isIn->execute([$year, $category['id'], $media['id']]);
    if ($isIn->fetchColumn()) { $counts['already there']++; continue; }
    if ($apply) {
        try {
            // Added at the end, then moved ahead of the photos: right after the section's last video.
            $selections->addMediaToSelection($ctx, $year, (int) $category['id'], (int) $media['id']);
        } catch (Throwable $error) {
            $problems[] = "{$pick['uuid']} ($year {$pick['section']}): " . $error->getMessage();
            continue;
        }
    }
    $counts['added']++;
    $key = "$year {$category['name']}";
    $perSection[$key] = ($perSection[$key] ?? 0) + 1;
}
ksort($perSection);
foreach ($perSection as $key => $n) {
    echo "  $key: +$n\n";
}
foreach ($counts as $label => $n) {
    echo "$label: $n\n";
}
echo $apply ? "applied\n" : "dry run (add --apply to add them)\n";
foreach ($problems as $problem) {
    echo "$problem\n";
}
