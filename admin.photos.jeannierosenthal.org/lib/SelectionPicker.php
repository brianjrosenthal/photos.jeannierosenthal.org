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
        // Higher tier first (e.g. all five of you, for Family), then the best score.
        usort($candidates, fn (array $a, array $b) => [(int) ($b['tier'] ?? 0), (float) $b['score'], (int) $a['id']] <=> [(int) ($a['tier'] ?? 0), (float) $a['score'], (int) $b['id']]);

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

    /**
     * Auto-pick for variety: every video, then the best photos (pickBestSpreadOverTime)
     * for the places left, each group ordered by orderForVariety so the opening
     * items come from many different events. Items with no score (0, e.g. a clip with
     * no Photos original) get the median of their own kind (videos score lower than
     * photos, so a shared median would put them first). A higher "tier" (e.g. all five
     * of you in a Family item) goes first, in both the choice and the order.
     *
     * @param array<array{id:int|string,kind:string,taken_at:string,score:float|string,place?:?string,tier?:int|string}> $candidates
     * @return int[]
     */
    public static function pickVideosThenBestPhotosForVariety(array $candidates, int $limit, int $minimumGapSeconds): array
    {
        $videos = self::giveUnscoredTheMedianScore(array_values(array_filter($candidates, fn (array $c) => $c['kind'] === 'video')));
        $photos = self::giveUnscoredTheMedianScore(array_values(array_filter($candidates, fn (array $c) => $c['kind'] !== 'video')));
        $videoIds = array_slice(self::orderForVariety($videos), 0, $limit);
        $chosenPhotoIds = array_flip(self::pickBestSpreadOverTime($photos, $limit - count($videoIds), $minimumGapSeconds));
        $chosenPhotos = array_values(array_filter($photos, fn (array $c) => isset($chosenPhotoIds[(int) $c['id']])));
        return array_merge($videoIds, self::orderForVariety($chosenPhotos));
    }

    /**
     * Higher tiers first; within a tier, items are grouped into events (groupIntoEvents)
     * and dealt out in rounds: the best item of every event, best events first, then
     * every event's second best, and so on. So no event repeats until all have appeared.
     *
     * @param array<array{id:int|string,taken_at:string,score:float|string,place?:?string,tier?:int|string}> $items
     * @return int[]
     */
    public static function orderForVariety(array $items): array
    {
        $byTier = [];
        foreach ($items as $item) {
            $byTier[(int) ($item['tier'] ?? 0)][] = $item;
        }
        krsort($byTier);
        $ordered = [];
        foreach ($byTier as $tierItems) {
            $events = self::groupIntoEvents($tierItems);
            foreach ($events as &$event) {
                usort($event, fn (array $a, array $b) => [(float) $b['score'], (int) $a['id']] <=> [(float) $a['score'], (int) $b['id']]);
            }
            unset($event);
            for ($round = 0; $events; $round++) {
                $dealt = [];
                foreach ($events as $index => $event) {
                    if (isset($event[$round])) {
                        $dealt[] = $event[$round];
                    } else {
                        unset($events[$index]);
                    }
                }
                usort($dealt, fn (array $a, array $b) => [(float) $b['score'], $a['taken_at']] <=> [(float) $a['score'], $b['taken_at']]);
                foreach ($dealt as $item) {
                    $ordered[] = (int) $item['id'];
                }
            }
        }
        return $ordered;
    }

    /**
     * Events: each day is one event, and consecutive days spent in the same place away
     * from home (a trip: same state/country, by the last two parts of the place name)
     * are one event. Home is the most common place of the items. Then events that share
     * a topic word in a named file ("lilly_snoopy_red_baron" -> snoopy) within two weeks
     * of each other are merged: two nights of the same show are one event.
     *
     * @return array<int, array<int, array>> events, each a list of items
     */
    public static function groupIntoEvents(array $items): array
    {
        $byDay = [];
        foreach ($items as $item) {
            $byDay[substr($item['taken_at'], 0, 10)][] = $item;
        }
        ksort($byDay);
        $regionOfDay = [];
        $regionCounts = [];
        foreach ($byDay as $day => $dayItems) {
            $counts = [];
            foreach ($dayItems as $item) {
                $region = self::regionOf($item['place'] ?? null);
                if ($region !== null) {
                    $counts[$region] = ($counts[$region] ?? 0) + 1;
                    $regionCounts[$region] = ($regionCounts[$region] ?? 0) + 1;
                }
            }
            arsort($counts);
            $regionOfDay[$day] = $counts ? array_key_first($counts) : null;
        }
        arsort($regionCounts);
        $home = $regionCounts ? array_key_first($regionCounts) : null;

        $events = [];
        $previousDay = null;
        foreach ($byDay as $day => $dayItems) {
            $region = $regionOfDay[$day];
            $continuesTrip = $previousDay !== null && $region !== null && $region !== $home
                && $regionOfDay[$previousDay] === $region
                && (strtotime($day) - strtotime($previousDay)) <= 86400 + 3600;
            if ($continuesTrip) {
                $events[count($events) - 1] = array_merge($events[count($events) - 1], $dayItems);
            } else {
                $events[] = $dayItems;
            }
            $previousDay = $day;
        }
        return self::mergeEventsSharingATopic($events);
    }

    private const TOPIC_WINDOW_SECONDS = 14 * 86400;
    private const NOT_TOPICS = ['brian', 'jeannie', 'lilly', 'charlie', 'eve', 'evie', 'family', 'and', 'with', 'the', 'a', 'img', 'mov'];

    /** First word of a named file that is not a person or a filler word: "charlie_vahafta_2.mov" -> "vahafta". */
    public static function topicOf(?string $filename): ?string
    {
        $stem = strtolower(pathinfo((string) $filename, PATHINFO_FILENAME));
        foreach (preg_split('/[^a-z0-9]+/', $stem) as $word) {
            if ($word !== '' && !ctype_digit($word) && strlen($word) > 2 && !in_array($word, self::NOT_TOPICS, true)) {
                return $word;
            }
        }
        return null;
    }

    private static function mergeEventsSharingATopic(array $events): array
    {
        $merged = true;
        while ($merged) {
            $merged = false;
            $info = [];
            foreach ($events as $index => $event) {
                $topics = [];
                foreach ($event as $item) {
                    if (($item['source'] ?? '') === 'upload' && ($topic = self::topicOf($item['original_filename'] ?? null)) !== null) {
                        $topics[$topic] = true;
                    }
                }
                $times = array_map(fn (array $item) => strtotime($item['taken_at']), $event);
                $info[$index] = [$topics, min($times), max($times)];
            }
            foreach ($info as $a => [$topicsA, $fromA, $toA]) {
                foreach ($info as $b => [$topicsB, $fromB, $toB]) {
                    if ($b <= $a || !array_intersect_key($topicsA, $topicsB)) {
                        continue;
                    }
                    if ($fromB - $toA <= self::TOPIC_WINDOW_SECONDS && $fromA - $toB <= self::TOPIC_WINDOW_SECONDS) {
                        $events[$a] = array_merge($events[$a], $events[$b]);
                        unset($events[$b]);
                        $events = array_values($events);
                        $merged = true;
                        continue 3;
                    }
                }
            }
        }
        return $events;
    }

    /** "Disney Springs, Lake Buena Vista, Florida, United States" -> "florida, united states". */
    private static function regionOf(?string $place): ?string
    {
        $parts = array_values(array_filter(array_map('trim', explode(',', (string) $place))));
        return count($parts) >= 2 ? strtolower(implode(', ', array_slice($parts, -2))) : null;
    }

    /**
     * @param array<array{score:float|string}> $candidates
     */
    public static function giveUnscoredTheMedianScore(array $candidates): array
    {
        $scores = [];
        foreach ($candidates as $candidate) {
            if ((float) $candidate['score'] > 0) {
                $scores[] = (float) $candidate['score'];
            }
        }
        if (!$scores) {
            return $candidates;
        }
        sort($scores);
        $median = $scores[intdiv(count($scores), 2)];
        foreach ($candidates as &$candidate) {
            if ((float) $candidate['score'] <= 0) {
                $candidate['score'] = $median;
            }
        }
        return $candidates;
    }
}
