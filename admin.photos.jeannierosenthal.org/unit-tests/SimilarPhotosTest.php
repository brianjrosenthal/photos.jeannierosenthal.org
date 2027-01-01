<?php
declare(strict_types=1);

class SimilarPhotosTest
{
    private static function media(int $id, string $time, ?string $hash = null, string $kind = 'photo'): array
    {
        return ['id' => $id, 'kind' => $kind, 'taken_at' => "2012-07-04 $time", 'image_hash' => $hash];
    }

    public function testEachSimilarPhotoGoesToTheClosestSelectedPhotoOnly(): void
    {
        $selected = [self::media(1, '10:00:00'), self::media(2, '10:01:00'), self::media(3, '12:00:00')];
        $others = [10 => self::media(10, '10:00:50'), 11 => self::media(11, '10:00:05'), 12 => self::media(12, '09:59:58')];
        $twins = [1 => [10, 11, 12, 2], 2 => [1, 10], 3 => [99]];
        assert_same([1 => [12, 11], 2 => [10]], SimilarPhotos::group($selected, $others, $twins));
    }

    public function testLeavesOutTheSamePictureAndVideos(): void
    {
        $selected = [self::media(1, '10:00:00', 'ff00ff00ff00ff00')];
        $others = [10 => self::media(10, '10:00:01', 'ff00ff00ff00ff00'), 11 => self::media(11, '10:00:02', 'ff00ff00ff00ffff'),
            12 => self::media(12, '10:00:03', 'ff00ff00ff00ffff'), 13 => self::media(13, '10:00:04', null, 'video')];
        assert_same([1 => [11]], SimilarPhotos::group($selected, $others, [1 => [10, 11, 12, 13]]));
    }

    public function testShowsAtMostTheClosestTwelve(): void
    {
        $others = [];
        foreach (range(10, 29) as $i) {
            $others[$i] = self::media($i, '10:00:' . $i);
        }
        assert_same([1 => range(10, 21)], SimilarPhotos::group([self::media(1, '10:00:00')], $others, [1 => array_keys($others)]));
    }
}
