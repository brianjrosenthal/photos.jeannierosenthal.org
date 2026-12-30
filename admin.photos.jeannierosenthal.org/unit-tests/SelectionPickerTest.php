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

    public function testOrderForVarietyLeadsWithTheBestOfEachMoment(): void
    {
        $ordered = SelectionPicker::orderForVariety([
            $this->candidate(1, '2025-01-02 10:00:00', 0.9), // Disney morning
            $this->candidate(2, '2025-01-02 10:20:00', 0.8), // same moment
            $this->candidate(3, '2025-01-02 10:40:00', 0.7), // same moment
            $this->candidate(4, '2025-07-11 15:00:00', 0.6), // Maine
            $this->candidate(5, '2025-07-11 19:00:00', 0.5), // Maine, later: new moment
            $this->candidate(6, '2025-07-12 09:00:00', 0.85), // next day: new moment
        ], 5400);
        assert_same([1, 6, 4, 5, 2, 3], $ordered);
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
        ], 6, 120, 5400);
        assert_same([5, 6, 4, 7, 1, 2], $picked);
    }
}
