<?php
declare(strict_types=1);

class MediaPathsTest
{
    public function testPhotoPaths(): void
    {
        assert_same('2026/web/ABC.jpg', MediaPaths::displayPath(2026, 'ABC', 'photo'));
        assert_same('2026/thumb/ABC.jpg', MediaPaths::thumbnailPath(2026, 'ABC'));
        assert_same('2026', MediaPaths::folderOf(['year' => 2026, 'folder' => null]));
        assert_same('judy/2010/web/ABC.jpg', MediaPaths::displayPath(MediaPaths::folderOf(['year' => 2008, 'folder' => 'judy/2010']), 'ABC', 'photo'));
    }

    public function testVideoPaths(): void
    {
        assert_same('2026/video/ABC.mp4', MediaPaths::displayPath(2026, 'ABC', 'video'));
        assert_same('2026/poster/ABC.jpg', MediaPaths::posterPath(2026, 'ABC'));
    }
}
