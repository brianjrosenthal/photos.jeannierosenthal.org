<?php
declare(strict_types=1);

/**
 * Turns an uploaded picture into what the site needs: an upright web-sized
 * JPEG and a thumbnail, plus its size and the date it was taken.
 * Sizes match tools/build_media.py.
 */
class PhotoUploadProcessor
{
    public const WEB_LONG_EDGE = 2560;
    public const THUMBNAIL_LONG_EDGE = 600;
    /** Larger pictures would need more memory than the server gives PHP. */
    public const MAXIMUM_MEGAPIXELS = 60;
    /** Image types PHP can read here, and the extension the original is stored under. */
    private const EXTENSION_BY_TYPE = [IMAGETYPE_JPEG => 'jpg', IMAGETYPE_PNG => 'png', IMAGETYPE_WEBP => 'webp'];

    /**
     * @param string $workDirectory where the two JPEGs are written (the caller deletes them)
     * @return array{width:int,height:int,extension:string,contentType:string,webPath:string,thumbnailPath:string,takenAt:?string}
     *         width/height are those of the upright web JPEG; takenAt is "Y-m-d H:i:s" from the camera, or null
     * @throws InvalidArgumentException when the file is not a picture this can handle
     */
    public function process(string $uploadedPath, string $workDirectory): array
    {
        $info = @getimagesize($uploadedPath);
        if ($info === false || !isset(self::EXTENSION_BY_TYPE[$info[2]])) {
            throw new InvalidArgumentException('That file is not a JPEG, PNG or WebP picture. (HEIC from an iPhone: export it as JPEG first.)');
        }
        if ($info[0] * $info[1] > self::MAXIMUM_MEGAPIXELS * 1_000_000) {
            throw new InvalidArgumentException('That picture is too large (more than ' . self::MAXIMUM_MEGAPIXELS . ' megapixels).');
        }
        $image = match ($info[2]) {
            IMAGETYPE_JPEG => @imagecreatefromjpeg($uploadedPath),
            IMAGETYPE_PNG => @imagecreatefrompng($uploadedPath),
            IMAGETYPE_WEBP => @imagecreatefromwebp($uploadedPath),
        };
        if ($image === false) {
            throw new InvalidArgumentException('That picture could not be read; the file may be damaged.');
        }
        $exif = $info[2] === IMAGETYPE_JPEG && function_exists('exif_read_data') ? (@exif_read_data($uploadedPath) ?: []) : [];
        $image = self::turnUpright($image, (int) ($exif['Orientation'] ?? 1));

        $webPath = rtrim($workDirectory, '/') . '/web.jpg';
        $thumbnailPath = rtrim($workDirectory, '/') . '/thumb.jpg';
        [$width, $height] = self::saveResizedJpeg($image, $webPath, self::WEB_LONG_EDGE, 86);
        self::saveResizedJpeg($image, $thumbnailPath, self::THUMBNAIL_LONG_EDGE, 80);

        return [
            'width' => $width,
            'height' => $height,
            'extension' => self::EXTENSION_BY_TYPE[$info[2]],
            'contentType' => $info['mime'],
            'webPath' => $webPath,
            'thumbnailPath' => $thumbnailPath,
            'takenAt' => self::parseExifDate($exif['DateTimeOriginal'] ?? $exif['DateTime'] ?? null),
        ];
    }

    /** The size a picture is scaled to so that its long edge is at most $longEdge (never enlarged). */
    public static function fitWithin(int $width, int $height, int $longEdge): array
    {
        $scale = min(1.0, $longEdge / max($width, $height));
        return [max(1, (int) round($width * $scale)), max(1, (int) round($height * $scale))];
    }

    /** "2026:07:04 15:21:00" (EXIF) → "2026-07-04 15:21:00"; null when missing or nonsense. */
    public static function parseExifDate(mixed $text): ?string
    {
        if (!is_string($text) || !preg_match('/^(\d{4}):(\d{2}):(\d{2}) (\d{2}):(\d{2}):(\d{2})/', $text, $m)) {
            return null;
        }
        if (!checkdate((int) $m[2], (int) $m[3], (int) $m[1]) || (int) $m[1] < 1900) {
            return null;
        }
        return "$m[1]-$m[2]-$m[3] $m[4]:$m[5]:$m[6]";
    }

    /** Applies the camera's EXIF orientation (1–8) so the pixels are upright. */
    private static function turnUpright(GdImage $image, int $orientation): GdImage
    {
        if (in_array($orientation, [2, 4, 5, 7], true)) {
            imageflip($image, $orientation === 4 ? IMG_FLIP_VERTICAL : IMG_FLIP_HORIZONTAL);
        }
        $degrees = match ($orientation) { 3 => 180, 5, 6 => 270, 7, 8 => 90, default => 0 };  // counter-clockwise, as imagerotate() turns
        if ($degrees === 0) {
            return $image;
        }
        $rotated = imagerotate($image, $degrees, 0);
        return $rotated === false ? $image : $rotated;
    }

    /** @return array{0:int,1:int} the saved size */
    private static function saveResizedJpeg(GdImage $image, string $path, int $longEdge, int $quality): array
    {
        [$width, $height] = self::fitWithin(imagesx($image), imagesy($image), $longEdge);
        $resized = imagecreatetruecolor($width, $height);
        imagefill($resized, 0, 0, imagecolorallocate($resized, 255, 255, 255));   // behind transparent PNGs
        imagecopyresampled($resized, $image, 0, 0, 0, 0, $width, $height, imagesx($image), imagesy($image));
        imageinterlace($resized, true);
        if (!imagejpeg($resized, $path, $quality)) {
            throw new RuntimeException("Could not write $path");
        }
        return [$width, $height];
    }
}
