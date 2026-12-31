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
        $photoIds = self::orderForVariety($chosenPhotos);
        return self::openWithoutRepeats($videoIds, $photoIds, array_merge($videos, $chosenPhotos));
    }

    /** How many opening items must all come from different events. */
    public const OPENING_WITHOUT_REPEATS = 10;

    /**
     * Videos first, except that the opening never repeats an event: when the videos run out
     * of new events before OPENING_WITHOUT_REPEATS, photos from events not yet shown fill
     * the opening, and the remaining videos follow it, then the remaining photos.
     *
     * @param int[] $videoIds in order
     * @param int[] $photoIds in order
     * @return int[]
     */
    public static function openWithoutRepeats(array $videoIds, array $photoIds, array $items): array
    {
        $eventOf = [];
        foreach (self::groupIntoEvents($items) as $index => $event) {
            foreach ($event as $item) {
                $eventOf[(int) $item['id']] = $index;
            }
        }
        $opening = [];
        $seen = [];
        foreach ([$videoIds, $photoIds] as $ids) {
            foreach ($ids as $id) {
                if (count($opening) >= self::OPENING_WITHOUT_REPEATS) {
                    break 2;
                }
                $event = $eventOf[$id] ?? "solo$id";
                if (!isset($seen[$event])) {
                    $seen[$event] = true;
                    $opening[] = $id;
                }
            }
        }
        $inOpening = array_flip($opening);
        $rest = array_filter(array_merge($videoIds, $photoIds), fn (int $id) => !isset($inOpening[$id]));
        return array_merge($opening, array_values($rest));
    }

    /**
     * Groups items into events (groupIntoEvents) and deals them out in rounds: the best
     * item of every event first, then every event's second best, and so on, so no event
     * repeats until all have appeared. Within a round, a higher "tier" (all five of you,
     * for Family) goes first, then the better score.
     *
     * @param array<array{id:int|string,taken_at:string,score:float|string,place?:?string,tier?:int|string}> $items
     * @return int[]
     */
    public static function orderForVariety(array $items): array
    {
        $rank = fn (array $a, array $b) => [(int) ($b['tier'] ?? 0), (float) $b['score'], $a['taken_at'], (int) $a['id']]
            <=> [(int) ($a['tier'] ?? 0), (float) $a['score'], $b['taken_at'], (int) $b['id']];
        $events = self::groupIntoEvents($items);
        foreach ($events as &$event) {
            usort($event, $rank);
        }
        unset($event);
        $ordered = [];
        for ($round = 0; $events; $round++) {
            $dealt = [];
            foreach ($events as $index => $event) {
                if (isset($event[$round])) {
                    $dealt[] = $event[$round];
                } else {
                    unset($events[$index]);
                }
            }
            usort($dealt, $rank);
            foreach ($dealt as $item) {
                $ordered[] = (int) $item['id'];
            }
        }
        return $ordered;
    }

    /**
     * Events: each day is one event, and days away from home close together (a trip,
     * see below) are one event (home: HOME_REGIONS). Then events whose named files share their first
     * topic word ("charlie_vahafta", "charlie_vahafta_3"; "lilly_happy_birthday_with_family",
     * "lilly_birthday_karaoke") are merged, however far apart.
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
                $region = self::regionOf($item['place'] ?? null, $day);
                if ($region !== null) {
                    $counts[$region] = ($counts[$region] ?? 0) + 1;
                    $regionCounts[$region] = ($regionCounts[$region] ?? 0) + 1;
                }
            }
            arsort($counts);
            $regionOfDay[$day] = $counts ? array_key_first($counts) : null;
        }

        // A trip: days away from home with at most TRIP_GAP_DAYS days between them and no day
        // at home in between, wherever they are (a cruise from Mexico to Costa Rica is one trip).
        // A day with no place at all joins a trip still under way (photos on a trip without a
        // location), or one that starts within TRIP_GAP_DAYS after it with no day at home between;
        // otherwise it is its own event. It never breaks a trip.
        $events = [];
        $tripEvent = null;
        $lastAwayDay = null;
        $placelessSinceHome = [];   // event index => day, of placeless days not in a trip
        foreach ($byDay as $day => $dayItems) {
            $region = $regionOfDay[$day];
            $withinTrip = $tripEvent !== null && (strtotime($day) - strtotime($lastAwayDay)) <= (self::TRIP_GAP_DAYS + 1) * 86400 + 3600;
            if ($region === null) {
                if ($withinTrip) {
                    $events[$tripEvent] = array_merge($events[$tripEvent], $dayItems);
                    $lastAwayDay = $day;   // no day at home yet: the trip goes on
                } else {
                    $events[] = $dayItems;
                    $placelessSinceHome[array_key_last($events)] = $day;
                }
                continue;
            }
            if (in_array($region, self::HOME_REGIONS, true) || $region === self::EARLIER_HOME) {
                $events[] = $dayItems;
                $tripEvent = $lastAwayDay = null;
                $placelessSinceHome = [];
                continue;
            }
            if ($withinTrip) {
                $events[$tripEvent] = array_merge($events[$tripEvent], $dayItems);
            } else {
                // A new trip: the placeless days just before it (no home day between) are its start.
                $start = $dayItems;
                $firstDay = $day;
                foreach (array_reverse($placelessSinceHome, true) as $index => $placelessDay) {
                    if (strtotime($firstDay) - strtotime($placelessDay) > (self::TRIP_GAP_DAYS + 1) * 86400 + 3600) {
                        break;
                    }
                    $start = array_merge($events[$index], $start);
                    unset($events[$index], $placelessSinceHome[$index]);
                    $firstDay = $placelessDay;
                }
                $events[] = $start;
                $tripEvent = array_key_last($events);
            }
            $lastAwayDay = $day;
        }
        return self::mergeEventsSharingATopic(array_values($events));
    }

    /** Days without photos a trip may have between its days (travel days, days at sea). */
    private const TRIP_GAP_DAYS = 3;

    /** Home, by the last two parts of a Photos place name (Scarsdale and around; Manhattan). */
    private const HOME_REGIONS = ['new york metropolitan area, united states', 'north hudson, united states'];
    private const NOT_TOPICS = ['brian', 'jeannie', 'lilly', 'charlie', 'eve', 'evie', 'family', 'and', 'with', 'the', 'her', 'his',
        'she', 'for', 'more', 'img', 'mov', 'mp4', 'trimmed', 'cropped', 'better', 'part', 'happy', 'practicing'];

    /** Words of a named file that are not people or filler: "lilly_practicing_suppertime" -> practicing, suppertime. */
    public static function topicsOf(?string $filename): array
    {
        $stem = strtolower(pathinfo((string) $filename, PATHINFO_FILENAME));
        $topics = [];
        foreach (preg_split('/[^a-z0-9]+/', $stem) as $word) {
            $word = preg_replace('/\d+$/', '', $word);   // juggling2 -> juggling
            if (strlen($word) > 2 && !in_array($word, self::NOT_TOPICS, true)) {
                $topics[] = $word;
            }
        }
        return array_values(array_unique($topics));
    }

    /** The first topic word: "charlie_vahafta_2.mov" -> "vahafta". */
    public static function topicOf(?string $filename): ?string
    {
        return self::topicsOf($filename)[0] ?? null;
    }

    private static function mergeEventsSharingATopic(array $events): array
    {
        $eventOfTopic = [];
        $parent = array_keys($events);
        $find = function (int $i) use (&$parent, &$find): int { return $parent[$i] === $i ? $i : ($parent[$i] = $find($parent[$i])); };
        foreach ($events as $index => $event) {
            foreach ($event as $item) {
                if (($item['source'] ?? '') !== 'upload') {
                    continue;
                }
                // Only the first topic word: merging on every shared word ("singing", "piano")
                // chains unrelated events together.
                $topic = self::topicOf($item['original_filename'] ?? null);
                if ($topic === null) {
                    continue;
                }
                if (isset($eventOfTopic[$topic])) {
                    $parent[$find($index)] = $find($eventOfTopic[$topic]);
                } else {
                    $eventOfTopic[$topic] = $index;
                }
            }
        }
        $merged = [];
        foreach ($events as $index => $event) {
            $root = $find($index);
            $merged[$root] = array_merge($merged[$root] ?? [], $event);
        }
        return array_values($merged);
    }

    /** "Disney Springs, Lake Buena Vista, Florida, United States" -> "florida, united states". */
    /**
     * Where we lived before Scarsdale: there and then, those towns are home. Elsewhere in the
     * same state or country is still a trip, and so is the same town at another time.
     * [first day, last day, last two parts of the place, towns (third part from the end)]
     */
    private const EARLIER_HOME = 'earlier home';
    private const EARLIER_HOMES = [
        ['2000-01-01', '2014-07-31', 'california, united states',
            ['mountain view', 'palo alto', 'san jose', 'los altos', 'sunnyvale', 'menlo park', 'cupertino',
             'santa clara', 'redwood city', 'los altos hills', 'stanford', 'san francisco']],
        ['2014-08-01', '2017-12-31', 'england, united kingdom',
            ['london', 'richmond', 'twickenham', 'hounslow', 'croydon', 'kingston upon thames']],
    ];

    private static function regionOf(?string $place, ?string $day = null): ?string
    {
        $parts = array_values(array_filter(array_map('trim', explode(',', (string) $place))));
        if ($day !== null && count($parts) >= 3) {
            $region = strtolower(implode(', ', array_slice($parts, -2)));
            $town = strtolower($parts[count($parts) - 3]);
            foreach (self::EARLIER_HOMES as [$from, $to, $homeRegion, $towns]) {
                if ($day >= $from && $day <= $to && $region === $homeRegion && in_array($town, $towns, true)) {
                    return self::EARLIER_HOME;
                }
            }
        }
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
