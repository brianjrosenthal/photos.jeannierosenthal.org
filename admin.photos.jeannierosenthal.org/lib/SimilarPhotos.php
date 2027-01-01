<?php
declare(strict_types=1);

/** The "3 similar photos" of each selected photo on the public site: near-duplicate shots that were not selected. */
class SimilarPhotos
{
    /** The closest few are enough; some bursts have 25. */
    public const MAXIMUM_PER_PHOTO = 12;

    /** At or under this image-hash distance two files are the same picture, so showing both adds nothing. */
    private const SAME_PICTURE_DISTANCE = 1;

    /**
     * Each similar photo goes to one selected photo only, the one taken closest in time.
     *
     * @param array $selected the section's selected media (id, kind, taken_at, image_hash)
     * @param array<int,array> $others media id => media that may be shown as similar (same fields)
     * @param array<int,int[]> $twins media id => ids of its near-duplicates
     * @return array<int,int[]> selected media id => ids of its similar photos, by time taken
     */
    public static function group(array $selected, array $others, array $twins): array
    {
        $isSelected = array_fill_keys(array_map(fn ($media) => (int) $media['id'], $selected), true);
        $closest = [];   // similar id => [seconds apart, selected id]
        foreach ($selected as $media) {
            $id = (int) $media['id'];
            foreach ($media['kind'] === 'photo' ? $twins[$id] ?? [] : [] as $twinId) {
                $twin = $others[$twinId] ?? null;
                if ($twin === null || $twin['kind'] !== 'photo' || isset($isSelected[$twinId])) {
                    continue;
                }
                $gap = abs(strtotime($twin['taken_at']) - strtotime($media['taken_at']));
                if (!isset($closest[$twinId]) || $gap < $closest[$twinId][0]) {
                    $closest[$twinId] = [$gap, $id];
                }
            }
        }
        $groups = [];
        foreach ($selected as $media) {
            $id = (int) $media['id'];
            $mine = array_filter($closest, fn ($match) => $match[1] === $id);
            uasort($mine, fn ($a, $b) => $a[0] <=> $b[0]);
            $shown = [$media];
            $ids = [];
            foreach (array_keys($mine) as $twinId) {
                if (count($ids) < self::MAXIMUM_PER_PHOTO && !self::isSamePictureAsAny($others[$twinId], $shown)) {
                    $shown[] = $others[$twinId];
                    $ids[] = $twinId;
                }
            }
            if ($ids) {
                usort($ids, fn ($a, $b) => [$others[$a]['taken_at'], $a] <=> [$others[$b]['taken_at'], $b]);
                $groups[$id] = $ids;
            }
        }
        return $groups;
    }

    private static function isSamePictureAsAny(array $media, array $shown): bool
    {
        foreach ($shown as $other) {
            if ($media['image_hash'] !== null && $other['image_hash'] !== null
                && ImageHash::distance($media['image_hash'], $other['image_hash']) <= self::SAME_PICTURE_DISTANCE) {
                return true;
            }
        }
        return false;
    }
}
