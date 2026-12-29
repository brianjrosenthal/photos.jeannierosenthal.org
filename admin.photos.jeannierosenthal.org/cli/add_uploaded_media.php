<?php
declare(strict_types=1);
// Usage: php cli/add_uploaded_media.php <added.json>
// Records media that did not come from the Photos library (written by
// tools/add_videos.py; the files must already be in the bucket), tags the
// people, and puts each item in the sections named in "place_in": {"lilly": 1} = first in
// Lilly; {"lilly": "date"} = by date among Lilly's items, after her first (opening) item.
// Items already recorded are left as they are, so the file can be run again.
require __DIR__ . '/../lib/bootstrap.php';

$path = $argv[1] ?? '';
if (!is_file($path)) {
    fwrite(STDERR, "usage: php cli/add_uploaded_media.php <added.json>\n");
    exit(1);
}
try {
    $items = json_decode((string) file_get_contents($path), true, 512, JSON_THROW_ON_ERROR)['items'] ?? [];
    $ctx = UserContext::forCommandLine();
    $media = AppServices::mediaManagement();
    $selections = AppServices::selectionManagement();
    foreach ($items as $item) {
        if ($media->findMediaIdByUuid((string) $item['uuid']) !== null) {
            echo "{$item['original_filename']}: already recorded, skipped\n";
            continue;
        }
        $mediaId = $media->createUploadedMedia($ctx, [
            'uuid' => (string) $item['uuid'],
            'year' => (int) $item['year'],
            'kind' => (string) $item['kind'],
            'duration_seconds' => $item['duration'] ?? null,
            'taken_at' => str_replace('T', ' ', (string) $item['taken_at']),
            'width' => (int) $item['width'],
            'height' => (int) $item['height'],
            'original_key' => (string) $item['original'],
            'original_bytes' => (int) ($item['original_bytes'] ?? 0),
            'original_filename' => (string) ($item['original_filename'] ?? ''),
            'site_title' => (string) ($item['title'] ?? ''),
            'aesthetic_score' => $item['aesthetic_score'] ?? 0,
            'curation_score' => $item['curation_score'] ?? 0,
        ], (array) ($item['people'] ?? []));
        $sections = [];
        $placeIn = (array) ($item['place_in'] ?? array_fill_keys((array) ($item['put_first_in'] ?? []), 1));
        foreach ($placeIn as $slug => $position) {
            $category = $selections->getCategoryBySlug((string) $slug, (int) $item['year']);
            if ($position === 'end') {
                $position = ($selections->countSelectedByCategory((int) $item['year'])[(int) $category['id']] ?? 0) + 1;
            }
            if ($position === 'date') {
                $position = $selections->positionByDate((int) $item['year'], (int) $category['id'],
                    str_replace('T', ' ', (string) $item['taken_at']), (string) $item['kind']);
            }
            $selections->addMediaToSelectionAt($ctx, (int) $item['year'], (int) $category['id'], $mediaId, max(1, (int) $position));
            $sections[] = "{$category['name']} #" . max(1, (int) $position);
        }
        echo "{$item['original_filename']}: recorded as media $mediaId" . ($sections ? ', placed at ' . implode(', ', $sections) : '') . "\n";
    }
} catch (Throwable $error) {
    fwrite(STDERR, 'failed: ' . $error->getMessage() . "\n");
    exit(1);
}
