<?php
declare(strict_types=1);

class SelectionPickerTest
{
    private function candidate(int $id, string $takenAt, float $score, string $kind = 'photo'): array
    {
        return ['id' => $id, 'taken_at' => $takenAt, 'score' => $score, 'kind' => $kind];
    }

    public function testPicksHighestScoresAndReturnsThemOldestFirst(): void
    {
        $picked = SelectionPicker::pickBestSpreadOverTime([
            $this->candidate(1, '2026-03-01 10:00:00', 0.2),
            $this->candidate(2, '2026-08-01 10:00:00', 0.9),
            $this->candidate(3, '2026-01-01 10:00:00', 0.8),
            $this->candidate(4, '2026-05-01 10:00:00', 0.1),
        ], 2, 120);
        assert_same([3, 2], $picked);
    }

    public function testSkipsNearDuplicatesFromTheSameMoment(): void
    {
        $picked = SelectionPicker::pickBestSpreadOverTime([
            $this->candidate(1, '2026-03-01 10:00:00', 0.9),
            $this->candidate(2, '2026-03-01 10:00:30', 0.8), // 30s after #1: dropped
            $this->candidate(3, '2026-03-01 10:05:00', 0.7),
        ], 3, 120);
        assert_same([1, 3], $picked);
    }

    public function testReturnsEverythingWhenFewerCandidatesThanTheLimit(): void
    {
        $picked = SelectionPicker::pickBestSpreadOverTime([
            $this->candidate(7, '2026-02-01 00:00:00', 0.5),
        ], 30, 120);
        assert_same([7], $picked);
        assert_same([], SelectionPicker::pickBestSpreadOverTime([], 30, 120));
    }

    public function testVideosGetTheMedianPhotoScore(): void
    {
        $scored = SelectionPicker::giveVideosMedianPhotoScore([
            $this->candidate(1, '2026-01-01 00:00:00', 0.1),
            $this->candidate(2, '2026-01-02 00:00:00', 0.5),
            $this->candidate(3, '2026-01-03 00:00:00', 0.9),
            $this->candidate(4, '2026-01-04 00:00:00', 0.0, 'video'),
        ]);
        assert_same(0.5, $scored[3]['score']);
        assert_same(0.1, $scored[0]['score']);
    }

    public function testVideosKeepTheirScoreWhenThereAreNoPhotos(): void
    {
        $scored = SelectionPicker::giveVideosMedianPhotoScore([$this->candidate(4, '2026-01-04 00:00:00', 0.0, 'video')]);
        assert_same(0.0, $scored[0]['score']);
    }

    public function testAutoPickTakesEveryVideoFirstThenPhotos(): void
    {
        $candidates = [
            ['id' => 1, 'kind' => 'photo', 'taken_at' => '2026-03-21 10:00:00', 'score' => 0.9],
            ['id' => 2, 'kind' => 'video', 'taken_at' => '2026-03-25 10:00:00', 'score' => 0.0],
            ['id' => 3, 'kind' => 'video', 'taken_at' => '2026-03-21 10:00:30', 'score' => 0.0],
            ['id' => 4, 'kind' => 'photo', 'taken_at' => '2026-03-22 10:00:00', 'score' => 0.5],
            ['id' => 5, 'kind' => 'photo', 'taken_at' => '2026-03-23 10:00:00', 'score' => 0.1],
        ];
        // Videos 3 and 2 by date (3 is only 30 s from photo 1, which no longer matters), then the best 2 photos.
        assert_same([3, 2, 1, 4], SelectionPicker::pickVideosThenBestPhotos($candidates, 4, 120));
    }

    private function placed(int $id, string $takenAt, float $score, string $place, int $tier = 0): array
    {
        return ['id' => $id, 'taken_at' => $takenAt, 'score' => $score, 'kind' => 'photo', 'place' => $place, 'tier' => $tier];
    }

    public function testOrderForVarietyDealsOneItemPerEventFirst(): void
    {
        $home = 'Scarsdale, New York Metropolitan Area, United States';
        $ordered = SelectionPicker::orderForVariety([
            $this->placed(1, '2024-03-08 19:00:00', 0.9, $home),
            $this->placed(2, '2024-03-08 21:00:00', 0.8, $home),          // same day: same event
            $this->placed(3, '2024-06-23 10:00:00', 0.85, 'London, England, United Kingdom'),
            $this->placed(4, '2024-06-24 10:00:00', 0.7, 'London, England, United Kingdom'), // same trip
            $this->placed(5, '2024-10-01 10:00:00', 0.6, $home),
            $this->placed(6, '2024-10-02 10:00:00', 0.5, $home),          // next day at home: new event
            $this->placed(7, '2024-11-01 10:00:00', 0.4, $home),
        ]);
        assert_same([1, 3, 5, 6, 7, 2, 4], $ordered);
    }

    public function testHigherTierComesFirst(): void
    {
        $home = 'Scarsdale, New York, United States';
        $ordered = SelectionPicker::orderForVariety([
            $this->placed(1, '2024-01-01 10:00:00', 0.9, $home, 0),
            $this->placed(2, '2024-02-01 10:00:00', 0.3, $home, 1),
        ]);
        assert_same([2, 1], $ordered);
        $picked = SelectionPicker::pickBestSpreadOverTime([
            $this->placed(1, '2024-01-01 10:00:00', 0.9, $home, 0),
            $this->placed(2, '2024-02-01 10:00:00', 0.3, $home, 1),
        ], 1, 120);
        assert_same([2], $picked);
    }

    public function testVarietyPickPutsVideosFirstAndScoresUnscoredAtTheMedian(): void
    {
        $picked = SelectionPicker::pickVideosThenBestPhotosForVariety([
            $this->candidate(1, '2025-01-02 10:00:00', 0.9),
            $this->candidate(2, '2025-03-01 10:00:00', 0.5),
            $this->candidate(3, '2025-05-01 10:00:00', 0.1),
            $this->candidate(4, '2025-12-06 12:00:00', 0.0, 'video'), // unscored: median of the videos, 0.3
            $this->candidate(5, '2025-08-01 12:00:00', 0.7, 'video'),
            $this->candidate(6, '2025-09-01 12:00:00', 0.3, 'video'),
            $this->candidate(7, '2025-10-01 12:00:00', 0.2, 'video'),
        ], 6, 120);
        assert_same([5, 6, 4, 7, 1, 2], $picked);
    }

    public function testNamedClipsOfTheSameShowOnTwoDaysAreOneEvent(): void
    {
        $clip = fn (int $id, string $at, float $score, string $name) => ['id' => $id, 'taken_at' => $at, 'score' => $score, 'kind' => 'video', 'source' => 'upload', 'original_filename' => $name];
        $ordered = SelectionPicker::orderForVariety([
            $clip(1, '2024-03-07 17:18:40', 0.9, 'lilly_snoopy_red_baron.mp4'),
            $clip(2, '2024-03-08 19:07:03', 0.8, 'lilly_snoopy_good_man_charlie_brown.mp4'),
            $clip(3, '2024-05-01 12:00:00', 0.5, 'lilly_flip.mov'),
        ]);
        assert_same([1, 3, 2], $ordered);
        assert_same('vahafta', SelectionPicker::topicOf('charlie_vahafta_2.mov'));
        assert_same('flip', SelectionPicker::topicOf('family_flip_into_leaf_pile.mp4'));
        assert_same(null, SelectionPicker::topicOf('IMG_1234.HEIC'));
    }

    public function testSameTopicMonthsApartIsOneEvent(): void
    {
        $clip = fn (int $id, string $at, float $score, string $name) => ['id' => $id, 'taken_at' => $at, 'score' => $score, 'kind' => 'video', 'source' => 'upload', 'original_filename' => $name];
        $ordered = SelectionPicker::orderForVariety([
            $clip(1, '2024-03-09 10:00:00', 0.9, 'charlie_vahafta.mov'),
            $clip(2, '2024-09-28 10:00:00', 0.8, 'charlie_vahafta_2.mov'),
            $clip(3, '2024-10-26 10:00:00', 0.7, 'charlie_vahafta_3.mov'),
            $clip(4, '2024-05-09 10:00:00', 0.5, 'charlie_smoothie_bike.mov'),
        ]);
        assert_same([1, 4, 2, 3], $ordered);
    }

    public function testATripAwayIsOneEventEvenWhenItIsMostOfThePool(): void
    {
        $chicago = 'Larry Fink Memorial Park, Highland Park, Chicagoland, United States';
        $ordered = SelectionPicker::orderForVariety([
            $this->placed(1, '2024-08-20 10:00:00', 0.9, $chicago),
            $this->placed(2, '2024-08-21 10:00:00', 0.8, $chicago),
            $this->placed(3, '2024-12-27 10:00:00', 0.5, $chicago),
        ]);
        assert_same([1, 3, 2], $ordered);
    }

    public function testAllFiveFirstWithinEachRoundWithoutRepeatingAnEvent(): void
    {
        $clip = fn (int $id, string $at, float $score, string $name, int $tier) => ['id' => $id, 'taken_at' => $at, 'score' => $score, 'kind' => 'video', 'source' => 'upload', 'original_filename' => $name, 'tier' => $tier];
        $ordered = SelectionPicker::orderForVariety([
            $clip(1, '2024-06-07 18:00:00', 0.9, 'family_hamotzi.mov', 1),
            $clip(2, '2024-07-19 18:00:00', 0.8, 'family_hamotzi_2.mov', 1),
            $clip(3, '2024-07-20 21:00:00', 0.5, 'family_fireworks.mov', 1),
            $clip(4, '2024-08-11 12:00:00', 0.95, 'charlie_eve_playing.mov', 0),
        ]);
        assert_same([1, 3, 4, 2], $ordered);
        assert_same('suppertime', SelectionPicker::topicOf('lilly_practicing_suppertime.mov'));
        assert_same('birthday', SelectionPicker::topicOf('lilly_happy_birthday_with_family.mov'));
        assert_same(['juggling'], SelectionPicker::topicsOf('charlie_juggling2.mov'));
    }

    public function testOpeningUsesPhotosOfNewEventsBeforeRepeatingAVideoEvent(): void
    {
        $clip = fn (int $id, string $at, float $score, string $name) => ['id' => $id, 'taken_at' => $at, 'score' => $score, 'kind' => 'video', 'source' => 'upload', 'original_filename' => $name];
        $photo = fn (int $id, string $at, float $score) => ['id' => $id, 'taken_at' => $at, 'score' => $score, 'kind' => 'photo'];
        $picked = SelectionPicker::pickVideosThenBestPhotosForVariety([
            $clip(1, '2024-09-13 20:00:00', 0.9, 'lilly_birthday_karaoke_1.mov'),
            $clip(2, '2024-09-13 21:00:00', 0.8, 'lilly_birthday_karaoke_more.mov'),
            $photo(3, '2024-05-01 12:00:00', 0.7),
            $photo(4, '2024-09-13 20:30:00', 0.95),
        ], 10, 120);
        // opening: the karaoke video, then a photo from another day; then the second karaoke video, then the rest
        assert_same([1, 3, 2, 4], $picked);
    }

    public function testATripAcrossCountriesWithGapsIsOneEvent(): void
    {
        $home = 'Scarsdale, New York Metropolitan Area, United States';
        $ordered = SelectionPicker::orderForVariety([
            $this->placed(1, '2023-12-19 10:00:00', 0.9, 'Cozumel, Quintana Roo, Mexico'),
            $this->placed(2, '2023-12-23 10:00:00', 0.8, 'Jaco, Puntarenas, Costa Rica'),   // 3 days at sea between
            $this->placed(3, '2023-12-30 10:00:00', 0.7, 'Orotina, Alajuela, Costa Rica'),  // 6 days later, but 12-26..29 below
            $this->placed(4, '2023-12-27 10:00:00', 0.6, 'Playa Biesanz, Puntarenas, Costa Rica'),
            $this->placed(5, '2024-01-02 10:00:00', 0.5, $home),
            $this->placed(6, '2024-01-04 10:00:00', 0.4, 'Somewhere, Puntarenas, Costa Rica'), // after a day home: new trip
        ]);
        assert_same([1, 5, 6, 2, 3, 4], $ordered);
    }

    public function testADayWithoutAPlaceDuringATripBelongsToTheTrip(): void
    {
        $ordered = SelectionPicker::orderForVariety([
            $this->placed(1, '2022-02-22 10:00:00', 0.9, 'J. N. Ding Darling, Sanibel, Florida, United States'),
            $this->placed(2, '2022-02-23 10:00:00', 0.8, ''),
            $this->placed(3, '2022-05-01 10:00:00', 0.5, ''),
        ]);
        assert_same([1, 3, 2], $ordered);
    }

    public function testADayWithoutAPlaceJustBeforeATripStartsTheTrip(): void
    {
        $home = 'Scarsdale, New York Metropolitan Area, United States';
        $ordered = SelectionPicker::orderForVariety([
            $this->placed(1, '2019-12-27 10:00:00', 0.9, ''),                                   // Israel, no place
            $this->placed(2, '2019-12-30 10:00:00', 0.8, 'Masada, Ein Bokek, Southern District, Israel'),
            $this->placed(3, '2019-11-01 10:00:00', 0.5, $home),
            $this->placed(4, '2019-10-01 10:00:00', 0.4, ''),                                   // a day home after it
            $this->placed(5, '2019-11-03 10:00:00', 0.3, 'Kent, Connecticut, United States'),
        ]);
        assert_same([1, 3, 4, 5, 2], $ordered);
    }

    public function testDaysWithoutAPlaceKeepATripGoing(): void
    {
        $ordered = SelectionPicker::orderForVariety([
            $this->placed(1, '2019-12-25 10:00:00', 0.9, 'Shilat, Central District, Israel'),
            $this->placed(2, '2019-12-27 10:00:00', 0.8, ''),
            $this->placed(3, '2019-12-29 10:00:00', 0.7, 'Old City Jerusalem'),               // no region
            $this->placed(4, '2019-12-31 10:00:00', 0.6, 'Masada, Ein Bokek, Southern District, Israel'),
            $this->placed(5, '2019-11-01 10:00:00', 0.5, 'Scarsdale, New York Metropolitan Area, United States'),
        ]);
        assert_same([1, 5, 2, 3, 4], $ordered);
    }

    public function testTheBayAreaIsHomeUntilAugust2014ButTahoeIsATrip(): void
    {
        $ordered = SelectionPicker::orderForVariety([
            $this->placed(1, '2013-08-01 10:00:00', 0.9, 'South Lake Tahoe, California, United States'),
            $this->placed(2, '2013-08-02 10:00:00', 0.8, 'South Lake Tahoe, California, United States'),
            $this->placed(3, '2013-05-01 10:00:00', 0.7, 'Rengstorff Park, Mountain View, California, United States'),
            $this->placed(4, '2013-05-02 10:00:00', 0.6, 'Palo Alto, California, United States'),
        ]);
        // Tahoe is one trip (its second day waits); the two days at home are two events.
        assert_same([1, 3, 4, 2], $ordered);
    }

    public function testLondonIsHomeFromAugust2014Through2017(): void
    {
        $london = 'Hampstead Heath, London, England, United Kingdom';
        // 2016: two London days are two events (home); two Oxford days are one trip.
        $ordered = SelectionPicker::orderForVariety([
            $this->placed(1, '2016-05-01 10:00:00', 0.9, $london),
            $this->placed(2, '2016-05-02 10:00:00', 0.8, $london),
            $this->placed(3, '2016-06-01 10:00:00', 0.7, 'Oxford, England, United Kingdom'),
            $this->placed(4, '2016-06-02 10:00:00', 0.6, 'Oxford, England, United Kingdom'),
        ]);
        assert_same([1, 2, 3, 4], $ordered);
        // 2018: London days are a trip again.
        $ordered = SelectionPicker::orderForVariety([
            $this->placed(1, '2018-07-01 10:00:00', 0.9, $london),
            $this->placed(2, '2018-07-02 10:00:00', 0.8, $london),
            $this->placed(3, '2018-09-01 10:00:00', 0.7, 'Scarsdale, New York Metropolitan Area, United States'),
        ]);
        assert_same([1, 3, 2], $ordered);
    }
}
