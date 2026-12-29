<?php
declare(strict_types=1);

/**
 * Chooses the "best of" items from a pool of candidates. Pure logic, no database.
 */
class SelectionPicker
{
    /**
     * Takes the highest-scoring candidates, skipping any taken within
     * $minimumGapSeconds of one already chosen (near-duplicates from the same
     * moment), and returns the chosen ids in chronological order.
     *
     * @param array<int, array{id:int, taken_at:string, score:float}> $candidates
     * @return int[] media ids, oldest first
     */
    public static function pickBestSpreadOverTime(array $candidates, int $limit, int $minimumGapSeconds): array
    {
        usort($candidates, fn (array $a, array $b) => [$b['score'], $a['id']] <=> [$a['score'], $b['id']]);

        $chosen = [];
        foreach ($candidates as $candidate) {
            if (count($chosen) >= $limit) {
                break;
            }
            $time = strtotime($candidate['taken_at']);
            foreach ($chosen as $kept) {
                if (abs($kept['time'] - $time) < $minimumGapSeconds) {
                    continue 2;
                }
            }
            $chosen[] = ['id' => (int) $candidate['id'], 'time' => $time];
        }

        usort($chosen, fn (array $a, array $b) => [$a['time'], $a['id']] <=> [$b['time'], $b['id']]);
        return array_column($chosen, 'id');
    }

    /**
     * Photos has no aesthetic score for videos, so give each video the median
     * photo score: videos then compete in the middle of the pack instead of last.
     *
     * @param array<int, array{id:int, kind:string, taken_at:string, score:float}> $candidates
     */
    public static function giveVideosMedianPhotoScore(array $candidates): array
    {
        $photoScores = [];
        foreach ($candidates as $candidate) {
            if ($candidate['kind'] === 'photo') {
                $photoScores[] = (float) $candidate['score'];
            }
        }
        if (!$photoScores) {
            return $candidates;
        }
        sort($photoScores);
        $median = $photoScores[intdiv(count($photoScores), 2)];
        foreach ($candidates as &$candidate) {
            if ($candidate['kind'] === 'video') {
                $candidate['score'] = $median;
            }
        }
        return $candidates;
    }

    /**
     * Puts the videos ahead of the photos, keeping each group's order.
     *
     * @param int[] $ids
     * @param array<int,string> $kindById media id => 'photo' | 'video'
     * @return int[]
     */
    public static function videosFirst(array $ids, array $kindById): array
    {
        $videos = array_values(array_filter($ids, fn ($id) => ($kindById[$id] ?? '') === 'video'));
        $photos = array_values(array_filter($ids, fn ($id) => ($kindById[$id] ?? '') !== 'video'));
        return array_merge($videos, $photos);
    }

    /**
     * Auto-pick: every video (they are the most engaging), in date order, then the
     * best photos spread over time (pickBestSpreadOverTime) for the places left.
     *
     * @param array<array{id:int|string,kind:string,taken_at:string,score:float|string}> $candidates
     * @return int[]
     */
    public static function pickVideosThenBestPhotos(array $candidates, int $limit, int $minimumGapSeconds): array
    {
        $videos = array_values(array_filter($candidates, fn (array $c) => $c['kind'] === 'video'));
        usort($videos, fn (array $a, array $b) => strcmp($a['taken_at'], $b['taken_at']));
        $videoIds = array_slice(array_map(fn (array $c) => (int) $c['id'], $videos), 0, $limit);
        $photos = array_values(array_filter($candidates, fn (array $c) => $c['kind'] !== 'video'));
        $photoIds = self::pickBestSpreadOverTime($photos, $limit - count($videoIds), $minimumGapSeconds);
        return array_merge($videoIds, $photoIds);
    }
}
