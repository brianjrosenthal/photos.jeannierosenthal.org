<?php
declare(strict_types=1);

class DisplayRuleTest
{
    public function testAutomaticRuleCentersOnTheFaces(): void
    {
        assert_same(
            ['fit' => 'cover', 'scale' => 1.0, 'centerX' => 29.1, 'centerY' => 61.6, 'maxCrop' => 0.15],
            DisplayRule::automatic('wide', 4032, 3024, ['x' => 29.1, 'y' => 61.6])
        );
    }

    public function testAutomaticRuleWithoutFacesUsesTheDefaultCenter(): void
    {
        assert_same(['fit' => 'cover', 'scale' => 1.0, 'centerX' => 50.0, 'centerY' => 35.0], DisplayRule::automatic('narrow', 3024, 4032, null));
        assert_same('contain', DisplayRule::automatic('narrow', 4032, 3024, null)['fit']);
        assert_same('contain', DisplayRule::automatic('wide', 3024, 4032, null)['fit']);
    }

    public function testAcceptsAValidRule(): void
    {
        assert_same(['fit' => 'contain', 'scale' => 1.8, 'centerX' => 50.0, 'centerY' => 45.0], DisplayRule::fromInput('contain', '1.8', '50', '45'));
    }

    public function testRejectsBadRules(): void
    {
        assert_throws(InvalidArgumentException::class, fn () => DisplayRule::fromInput('stretch', '1', '50', '50'));
        assert_throws(InvalidArgumentException::class, fn () => DisplayRule::fromInput('cover', '9', '50', '50'));
        assert_throws(InvalidArgumentException::class, fn () => DisplayRule::fromInput('cover', '1', '150', '50'));
        assert_throws(InvalidArgumentException::class, fn () => DisplayRule::fromInput('cover', '1', 'left', '50'));
    }

    public function testReadsAStoredRuleOrNullWhenAutomatic(): void
    {
        $row = ['wide_fit' => 'cover', 'wide_scale' => '1.50', 'wide_center_x' => '40.00', 'wide_center_y' => '25.00', 'narrow_fit' => null];
        assert_same(['fit' => 'cover', 'scale' => 1.5, 'centerX' => 40.0, 'centerY' => 25.0], DisplayRule::fromSelectionRow($row, 'wide'));
        assert_same(null, DisplayRule::fromSelectionRow($row, 'narrow'));
    }

    public function testAutomaticContainRuleCarriesTheKeepBoxForAutoZoom(): void
    {
        $rule = DisplayRule::automatic('narrow', 4032, 3024, ['x' => 30.0, 'y' => 40.0], [10.0, 20.0, 60.0, 80.0]);
        assert_same(['contain', [10.0, 20.0, 60.0, 80.0], 1.5], [$rule['fit'], $rule['keep'], $rule['maxScale']]);
        // A picture that already fills the screen is not zoomed.
        assert_same(false, isset(DisplayRule::automatic('wide', 4032, 3024, ['x' => 30.0, 'y' => 40.0], [10.0, 20.0, 60.0, 80.0])['keep']));
    }

    public function testMaxCropIsKeptOnlyWithFillTheScreen(): void
    {
        assert_same(0.15, DisplayRule::fromInput('cover', '1', '50', '50', '0.15')['maxCrop']);
        assert_same(false, isset(DisplayRule::fromInput('cover', '1', '50', '50', '')['maxCrop']));
        assert_same(false, isset(DisplayRule::fromInput('cover', '1', '50', '50', '1')['maxCrop']));
        assert_same(false, isset(DisplayRule::fromInput('contain', '1', '50', '50', '0.15')['maxCrop']));
        assert_throws(InvalidArgumentException::class, fn () => DisplayRule::fromInput('cover', '1', '50', '50', '1.5'));
    }

    public function testReadsMaxCropFromPostAndRow(): void
    {
        $post = ['wide_fit' => 'cover', 'wide_scale' => '1', 'wide_center_x' => '50', 'wide_center_y' => '40', 'wide_max_crop' => '0.2', 'narrow_fit' => ''];
        assert_same(0.2, DisplayRule::fromPost($post, 'wide')['maxCrop']);
        assert_same(null, DisplayRule::fromPost($post, 'narrow'));
        $row = ['wide_fit' => 'cover', 'wide_scale' => '1.00', 'wide_center_x' => '50.00', 'wide_center_y' => '40.00', 'wide_max_crop' => '0.200'];
        assert_same(0.2, DisplayRule::fromSelectionRow($row, 'wide')['maxCrop']);
    }
}
