<?php
declare(strict_types=1);

/**
 * Where a media item's files live, relative to the media base URL / R2 bucket root.
 * Must match the folder layout written by tools/build_media.py.
 * $folder is the year, or media.folder for files that belong to photos.judyrosenthal.com ("judy/2010"):
 * those are shared, never copied, and must not be changed or deleted from here.
 */
class MediaPaths
{
    /** The folder a media row's files are in. */
    public static function folderOf(array $media): string
    {
        return ($media['folder'] ?? null) ?: (string) (int) $media['year'];
    }

    public static function thumbnailPath(int|string $folder, string $uuid): string
    {
        return "$folder/thumb/$uuid.jpg";
    }

    /** The file the public slideshow displays: web-sized JPEG or MP4. */
    public static function displayPath(int|string $folder, string $uuid, string $kind): string
    {
        return $kind === 'video' ? "$folder/video/$uuid.mp4" : "$folder/web/$uuid.jpg";
    }

    /** The full-resolution file as it came in; $extension without the dot. */
    public static function originalPath(int|string $folder, string $uuid, string $extension): string
    {
        return "$folder/originals/$uuid.$extension";
    }

    public static function posterPath(int|string $folder, string $uuid): string
    {
        return "$folder/poster/$uuid.jpg";
    }
}
