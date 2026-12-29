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
}
