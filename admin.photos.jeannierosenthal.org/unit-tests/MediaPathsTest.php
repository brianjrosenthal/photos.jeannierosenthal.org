<?php
declare(strict_types=1);

class MediaPathsTest
{
    public function testPhotoPaths(): void
    {
        assert_same('2026/web/ABC.jpg', MediaPaths::displayPath(2026, 'ABC', 'photo'));
        assert_same('2026/thumb/ABC.jpg', MediaPaths::thumbnailPath(2026, 'ABC'));
    }

    public function testVideoPaths(): void
    {
        assert_same('2026/video/ABC.mp4', MediaPaths::displayPath(2026, 'ABC', 'video'));
        assert_same('2026/poster/ABC.jpg', MediaPaths::posterPath(2026, 'ABC'));
    }
}
