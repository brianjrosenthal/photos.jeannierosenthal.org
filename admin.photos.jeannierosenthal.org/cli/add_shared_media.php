<?php
declare(strict_types=1);
// Usage: php cli/add_shared_media.php <file.json> [--dry-run]
// Adds photos and videos that belong to photos.judyrosenthal.com and puts them in this site's sections.
// The files stay in Judy's folder of the shared bucket (media.folder). The file, written by
// tools/picker/export_family.py in the photos.judyrosenthal.com project, holds:
//   items     as in a manifest (see import_manifest.php), each with "folder", e.g. "judy/2010"
//   sections  {year: {section slug: [photos uuid, ...]}}
//   names     {photos uuid: [[name, whether it is a guess from the face], ...]}: who else is in it (media_names)
// New photos go after the photos already there, new videos after the videos. "other-family" is created for
// the years that need it. An item in Family is not repeated in a person's section. Safe to run again.
require __DIR__ . '/../lib/bootstrap.php';

$plan = json_decode((string) @file_get_contents($argv[1] ?? ''), true);
if (!is_array($plan) || !isset($plan['items'], $plan['sections'])) {
    fwrite(STDERR, "usage: php cli/add_shared_media.php <file.json> [--dry-run]\n");
    exit(1);
}
$dryRun = in_array('--dry-run', $argv, true);
$ctx = UserContext::forCommandLine();
$pdo = Database::getConnection();
$selections = AppServices::selectionManagement();
foreach ($plan['items'] as $item) {
    if (!preg_match('#^judy/\d{4}$#', $item['folder'] ?? '') || !str_starts_with((string) $item['original'], $item['folder'] . '/')) {
        throw new RuntimeException("{$item['uuid']}: its files must be in judy/<year>/");
    }
}
if (!$dryRun && $plan['items']) {
    $result = AppServices::mediaManagement()->importManifestItems($ctx, $plan['items']);
    echo "imported: {$result['created']} new, {$result['updated']} updated\n";
}
if (!$dryRun && !empty($plan['names'])) {
    echo 'names: ' . AppServices::mediaManagement()->setOtherNames($ctx, $plan['names']) . ' on ' . count($plan['names']) . " photos and videos\n";
}
$find = $pdo->prepare('SELECT id, year FROM media WHERE photos_uuid = ?');
foreach ($plan['sections'] as $year => $sections) {
    $year = (int) $year;
    if (isset($sections['other-family'])) {
        $find2 = $pdo->prepare("SELECT id, rule_json FROM categories WHERE slug = 'other-family' AND year = ?");
        $find2->execute([$year]);
        $row = $find2->fetch();
        $rule = json_decode($row['rule_json'] ?? '{}', true);
        $rule['uuids'] = array_values(array_unique([...($rule['uuids'] ?? []), ...$sections['other-family']]));
        if (!$dryRun && $row) {
            $pdo->prepare('UPDATE categories SET rule_json = ? WHERE id = ?')->execute([json_encode($rule), $row['id']]);
        } elseif (!$dryRun) {
            $pdo->prepare("INSERT INTO categories (slug, name, type, year, rule_json, sort_order) VALUES ('other-family', 'Other Family', 'tag', ?, ?, 105)")
                ->execute([$year, json_encode($rule)]);
        }
    }
    $inFamily = array_fill_keys(array_column($selections->listSelectedMedia($year, (int) $selections->getCategoryBySlug('family')['id']), 'photos_uuid'), true);
    foreach ($sections as $slug => $uuids) {
        $category = $dryRun && $slug === 'other-family' ? ['id' => 0, 'type' => 'tag'] : $selections->getCategoryBySlug($slug, $year);
        $before = $selections->listSelectedMedia($year, (int) $category['id']);
        $there = array_fill_keys(array_column($before, 'photos_uuid'), true);
        $added = $skipped = 0;
        foreach ($uuids as $uuid) {
            if (isset($there[$uuid]) || ($category['type'] === 'person' && isset($inFamily[$uuid]))) {
                $skipped++;
                continue;
            }
            if (!$dryRun) {
                $find->execute([$uuid]);
                $media = $find->fetch() ?: throw new RuntimeException("$uuid has not been imported");
                $selections->addMediaToSelection($ctx, $year, (int) $category['id'], (int) $media['id']);
            }
            $added++;
        }
        echo "$year $slug: " . count($before) . " there, $added added" . ($skipped ? ", $skipped already in place" : '') . "\n";
    }
}
