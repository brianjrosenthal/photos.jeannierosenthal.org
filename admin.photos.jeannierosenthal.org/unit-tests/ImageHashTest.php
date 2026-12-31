<?php
declare(strict_types=1);

class ImageHashTest
{
    /** A picture with a diagonal gradient and a dark block, so its hash is not all zeros. */
    private static function picture(int $width, int $height, bool $blockOnLeft = true): GdImage
    {
        $image = imagecreatetruecolor($width, $height);
        for ($x = 0; $x < $width; $x++) {
            for ($y = 0; $y < $height; $y++) {
                $v = (int) (255 * ($x / $width + $y / $height) / 2);
                imagesetpixel($image, $x, $y, imagecolorallocate($image, $v, $v, $v));
            }
        }
        $left = $blockOnLeft ? (int) ($width * 0.2) : (int) ($width * 0.6);
        imagefilledrectangle($image, $left, (int) ($height * 0.3), $left + (int) ($width * 0.2), (int) ($height * 0.7), 0);
        return $image;
    }

    public function testTheSamePictureAtAnotherSizeAndQualityIsANearDuplicate(): void
    {
        $large = self::picture(600, 450);
        ob_start();
        imagejpeg(imagescale($large, 200, 150), null, 40);
        $smallJpeg = ob_get_clean();
        $distance = ImageHash::distance(ImageHash::ofImage($large), ImageHash::ofImageData($smallJpeg));
        assert_same(true, $distance <= ImageHash::NEAR_DUPLICATE_DISTANCE, "distance $distance");
    }

    public function testADifferentPictureIsNot(): void
    {
        $distance = ImageHash::distance(ImageHash::ofImage(self::picture(600, 450)), ImageHash::ofImage(self::picture(600, 450, false)));
        assert_same(true, $distance > ImageHash::NEAR_DUPLICATE_DISTANCE, "distance $distance");
    }

    public function testDistanceCountsDifferingBits(): void
    {
        assert_same(0, ImageHash::distance('ffffffff00000000', 'ffffffff00000000'));
        assert_same(64, ImageHash::distance('ffffffffffffffff', '0000000000000000'));
        assert_same(2, ImageHash::distance('8000000000000001', '0000000000000000'));
    }

    public function testNearestDuplicatePicksTheClosestWithinTheLimit(): void
    {
        $others = [7 => '00000000000000ff', 8 => '0000000000000003', 9 => null];
        assert_same([8, 1], ImageHash::nearestDuplicate('0000000000000001', $others));
        assert_same(null, ImageHash::nearestDuplicate('ffffffffffff0000', $others));
        assert_same(null, ImageHash::nearestDuplicate(null, $others));
    }
}
