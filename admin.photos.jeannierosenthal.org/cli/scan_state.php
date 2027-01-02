<?php
declare(strict_types=1);
// Usage: php cli/scan_state.php > state.json
// What a scan for updates (docs/scan_for_updates.md) needs to know about the site, as JSON:
//   media:    {"<photos uuid>": [year, live (selected somewhere: 1/0), tag_only (1/0)]}
//   people:   the people besides the five with a page under "By person" (their 'name' sections)
//   limits:   {"<name>": photos a year for their page, or "all"}, for the ones not at the default
//   declined: {"<name>": photos with one of the five when they were left unticked}
require __DIR__ . '/../lib/bootstrap.php';

$pdo = Database::getConnection();
$media = [];
$rows = $pdo->query(
    'SELECT m.photos_uuid, m.year, m.tag_only, EXISTS (SELECT 1 FROM selections s WHERE s.media_id = m.id) AS live
     FROM media m WHERE m.photos_uuid IS NOT NULL'
);
foreach ($rows as $row) {
    $media[$row['photos_uuid']] = [(int) $row['year'], (int) $row['live'], (int) $row['tag_only']];
}
$people = [];
$limits = [];
foreach (AppServices::selectionManagement()->listNameCategories() as $category) {
    $name = SelectionManagement::nameOfNameCategory($category);
    $people[] = $name;
    $rule = json_decode((string) ($category['rule_json'] ?? ''), true);
    if (is_array($rule) && isset($rule['per_year'])) {
        $limits[$name] = $rule['per_year'];
    }
}
$declined = [];
foreach ($pdo->query('SELECT name, photo_count FROM declined_names') as $row) {
    $declined[$row['name']] = (int) $row['photo_count'];
}
echo json_encode(['media' => $media, 'people' => $people, 'limits' => (object) $limits, 'declined' => (object) $declined], JSON_UNESCAPED_UNICODE), "\n";
