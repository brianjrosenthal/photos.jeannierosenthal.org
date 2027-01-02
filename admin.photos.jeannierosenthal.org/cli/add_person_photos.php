<?php
declare(strict_types=1);
// Usage: php cli/add_person_photos.php <picks.json> [--apply]
// picks.json: [{"name": "<name>", "uuid": "<photos uuid>"}, ...], written by tools/scan_updates.py.
// Puts each photo on that person's page (their 'name' section, in its own year) unless:
//   - it is already live in some section (their page shows it anyway),
//   - Photos does not name them on it (media_names), or
//   - it is a near-duplicate of a photo already on their page that year.
// Only adds. Without --apply it only counts.
require __DIR__ . '/../lib/bootstrap.php';

$picks = is_file($argv[1] ?? '') ? json_decode((string) file_get_contents($argv[1]), true) : null;
if (!is_array($picks)) {
    fwrite(STDERR, "usage: php cli/add_person_photos.php <picks.json> [--apply]\n");
    exit(1);
}
$apply = in_array('--apply', $argv, true);
$pdo = Database::getConnection();
$selections = AppServices::selectionManagement();
$ctx = UserContext::forCommandLine();
$sectionOf = [];
foreach ($selections->listNameCategories() as $category) {
    $sectionOf[SelectionManagement::nameOfNameCategory($category)] = (int) $category['id'];
}
$find = $pdo->prepare('SELECT id, year, image_hash, EXISTS (SELECT 1 FROM selections s WHERE s.media_id = m.id) AS live
    FROM media m WHERE photos_uuid = ?');
$isNamed = $pdo->prepare('SELECT 1 FROM media_names WHERE media_id = ? AND name = ?');
$onPage = $pdo->prepare('SELECT DISTINCT m.id, m.image_hash FROM media m
    JOIN selections s ON s.media_id = m.id AND s.year = ?
    JOIN media_names n ON n.media_id = m.id AND n.name = ?
    WHERE m.image_hash IS NOT NULL');
$counts = ['added' => 0, 'already live' => 0, 'near-duplicate' => 0, 'not imported' => 0, 'no page' => 0, 'not named' => 0];
$problems = [];
$hashesOnPage = [];
foreach ($picks as $pick) {
    $name = (string) ($pick['name'] ?? '');
    $find->execute([(string) ($pick['uuid'] ?? '')]);
    $media = $find->fetch();
    if (!$media) { $counts['not imported']++; continue; }
    if ((int) $media['live'] > 0) { $counts['already live']++; continue; }
    if (!isset($sectionOf[$name])) { $counts['no page']++; continue; }
    $isNamed->execute([$media['id'], $name]);
    if (!$isNamed->fetchColumn()) { $counts['not named']++; continue; }
    $year = (int) $media['year'];
    $key = "$name|$year";
    if (!isset($hashesOnPage[$key])) {
        $onPage->execute([$year, $name]);
        $hashesOnPage[$key] = array_column($onPage->fetchAll(), 'image_hash', 'id');
    }
    $hash = $media['image_hash'];
    if ($hash !== null && ImageHash::nearestDuplicate($hash, array_diff_key($hashesOnPage[$key], [(int) $media['id'] => true])) !== null) {
        $counts['near-duplicate']++;
        continue;
    }
    if ($apply) {
        try {
            $selections->addMediaToSelection($ctx, $year, $sectionOf[$name], (int) $media['id']);
        } catch (Throwable $error) {
            $problems[] = "$name {$pick['uuid']}: " . $error->getMessage();
            continue;
        }
    }
    $counts['added']++;
    if ($hash !== null) {
        $hashesOnPage[$key][(int) $media['id']] = $hash;
    }
}
foreach ($counts as $label => $n) {
    echo "$label: $n\n";
}
echo $apply ? "applied\n" : "dry run (add --apply to add them)\n";
foreach (array_slice($problems, 0, 20) as $problem) {
    echo "$problem\n";
}
