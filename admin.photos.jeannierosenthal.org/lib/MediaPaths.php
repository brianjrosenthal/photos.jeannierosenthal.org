<?php
declare(strict_types=1);

/**
 * Where a media item's files live, relative to the media base URL / R2 bucket root.
 * Must match the folder layout written by tools/build_media.py.
 */
class MediaPaths
{
    public static function thumbnailPath(int $year, string $uuid): string
    {
        return "$year/thumb/$uuid.jpg";
    }

    /** The file the public slideshow displays: web-sized JPEG or MP4. */
    public static function displayPath(int $year, string $uuid, string $kind): string
    {
        return $kind === 'video' ? "$year/video/$uuid.mp4" : "$year/web/$uuid.jpg";
    }

    /** The full-resolution file as it came in; $extension without the dot. */
    public static function originalPath(int $year, string $uuid, string $extension): string
    {
        return "$year/originals/$uuid.$extension";
    }

    public static function posterPath(int $year, string $uuid): string
    {
        return "$year/poster/$uuid.jpg";
    }
}
