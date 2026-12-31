<?php
declare(strict_types=1);

/**
 * A 64-bit "difference hash" of a picture: shrink it to 9×8 grey pixels and
 * note, for each row, whether each pixel is brighter than its right neighbor.
 * The same photo at another size, format or compression gets (almost) the same
 * hash; a different photo differs in many of the 64 bits. Stored as 16 hex digits.
 */
class ImageHash
{
    /** Hashes this many bits apart or fewer are treated as the same picture. */
    public const NEAR_DUPLICATE_DISTANCE = 10;

    public static function ofImage(GdImage $image): string
    {
        $small = imagecreatetruecolor(9, 8);
        imagecopyresampled($small, $image, 0, 0, 0, 0, 9, 8, imagesx($image), imagesy($image));
        $bits = '';
        for ($y = 0; $y < 8; $y++) {
            $previous = null;
            for ($x = 0; $x < 9; $x++) {
                $rgb = imagecolorat($small, $x, $y);
                $grey = 0.299 * (($rgb >> 16) & 0xFF) + 0.587 * (($rgb >> 8) & 0xFF) + 0.114 * ($rgb & 0xFF);
                if ($previous !== null) {
                    $bits .= $previous > $grey ? '1' : '0';
                }
                $previous = $grey;
            }
        }
        $hex = '';
        foreach (str_split($bits, 4) as $nibble) {
            $hex .= dechex(bindec($nibble));
        }
        return $hex;
    }

    public static function ofImageData(string $data): ?string
    {
        $image = @imagecreatefromstring($data);
        return $image === false ? null : self::ofImage($image);
    }

    /** How many of the 64 bits differ. */
    public static function distance(string $a, string $b): int
    {
        $count = 0;
        foreach ([0, 8] as $offset) {
            $count += substr_count(decbin(hexdec(substr($a, $offset, 8)) ^ hexdec(substr($b, $offset, 8))), '1');
        }
        return $count;
    }

    /**
     * The closest of $others (key => hash) to $hash if it is near enough to be
     * the same picture: [key, distance], or null.
     */
    public static function nearestDuplicate(?string $hash, array $others, int $maximum = self::NEAR_DUPLICATE_DISTANCE): ?array
    {
        if ($hash === null || $hash === '') {
            return null;
        }
        $best = null;
        foreach ($others as $key => $other) {
            if ($other === null || $other === '') {
                continue;
            }
            $distance = self::distance($hash, $other);
            if ($distance <= $maximum && ($best === null || $distance < $best[1])) {
                $best = [$key, $distance];
            }
        }
        return $best;
    }
}
