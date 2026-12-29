<?php
declare(strict_types=1);

/**
 * How a photo is fitted into the public site's full-screen stage:
 *   fit      'cover' fills the screen (cropping), 'contain' shows the whole photo
 *   scale    extra zoom on top of the fit (1 = none)
 *   centerX / centerY   the point of the photo kept at the middle of the screen, in percent
 *   maxCrop  with 'cover' only: crop at most this share of the picture's height (or width),
 *            0..1; past that the screen shows bars instead. Absent = crop as much as needed.
 * There is one rule for wide screens (computers) and one for narrow screens (phones).
 */
class DisplayRule
{
    public const VIEWPORTS = ['wide', 'narrow'];
    public const MINIMUM_SCALE = 1.0;
    public const MAXIMUM_SCALE = 4.0;
    /**
     * When the whole picture is shown and the faces are known, the site zooms in
     * automatically, at most this much, and never so far that a face leaves the
     * screen. Keep in step with `autoZoomMax` in www/src/data/siteConfig.ts.
     */
    public const AUTOMATIC_MAXIMUM_ZOOM = 1.5;

    /**
     * The site's defaults. Keep in step with `display` in www/src/data/siteConfig.ts,
     * which the public site uses for items that carry no rule of their own.
     */
    private const DEFAULTS = [
        'wide' => [
            // Fill the screen, but on a very wide window crop at most 15% of the height.
            'landscape' => ['fit' => 'cover', 'scale' => 1.0, 'centerX' => 50.0, 'centerY' => 35.0, 'maxCrop' => 0.15],
            'portrait' => ['fit' => 'contain', 'scale' => 1.0, 'centerX' => 50.0, 'centerY' => 50.0],
        ],
        'narrow' => [
            'landscape' => ['fit' => 'contain', 'scale' => 1.0, 'centerX' => 50.0, 'centerY' => 50.0],
            'portrait' => ['fit' => 'cover', 'scale' => 1.0, 'centerX' => 50.0, 'centerY' => 35.0],
        ],
    ];

    /**
     * The rule the site uses when nothing was set by hand: the default fit for
     * the photo's shape, centered on the faces when their position is known.
     *
     * A "contain" rule also carries `keep` (the box that must stay in view) and
     * `maxScale`, from which the screen works out how far it can zoom in.
     *
     * @param array{x:float,y:float}|null $focus
     * @param array{0:float,1:float,2:float,3:float}|null $keepBox [left, top, right, bottom] in percent
     * @return array{fit:string,scale:float,centerX:float,centerY:float,keep?:array,maxScale?:float}
     */
    public static function automatic(string $viewport, int $width, int $height, ?array $focus, ?array $keepBox = null): array
    {
        $rule = self::DEFAULTS[$viewport][$height > $width ? 'portrait' : 'landscape'];
        if ($focus !== null) {
            $rule['centerX'] = (float) $focus['x'];
            $rule['centerY'] = (float) $focus['y'];
        }
        if ($keepBox !== null && $rule['fit'] === 'contain') {
            $rule['keep'] = $keepBox;
            $rule['maxScale'] = self::AUTOMATIC_MAXIMUM_ZOOM;
        }
        return $rule;
    }

    /**
     * Checks a rule typed in the admin. Fit, zoom and center are required;
     * maxCrop (0..1) is optional and only kept with 'cover' ('' or null = no limit).
     *
     * @return array{fit:string,scale:float,centerX:float,centerY:float,maxCrop?:float}
     * @throws InvalidArgumentException
     */
    public static function fromInput(mixed $fit, mixed $scale, mixed $centerX, mixed $centerY, mixed $maxCrop = null): array
    {
        if (!in_array($fit, ['cover', 'contain'], true)) {
            throw new InvalidArgumentException('The fit must be "cover" or "contain".');
        }
        foreach ([$scale, $centerX, $centerY] as $number) {
            if (!is_numeric($number)) {
                throw new InvalidArgumentException('The zoom and center must be numbers.');
            }
        }
        if ((float) $scale < self::MINIMUM_SCALE || (float) $scale > self::MAXIMUM_SCALE) {
            throw new InvalidArgumentException('The zoom must be between ' . self::MINIMUM_SCALE . ' and ' . self::MAXIMUM_SCALE . '.');
        }
        if ((float) $centerX < 0 || (float) $centerX > 100 || (float) $centerY < 0 || (float) $centerY > 100) {
            throw new InvalidArgumentException('The center must be between 0 and 100 percent.');
        }
        $rule = ['fit' => $fit, 'scale' => round((float) $scale, 2), 'centerX' => round((float) $centerX, 2), 'centerY' => round((float) $centerY, 2)];
        if ($fit === 'cover' && $maxCrop !== null && $maxCrop !== '') {
            if (!is_numeric($maxCrop) || (float) $maxCrop < 0 || (float) $maxCrop > 1) {
                throw new InvalidArgumentException('The most that may be cropped must be between 0% and 100%.');
            }
            if ((float) $maxCrop < 1) {   // 100% is the same as no limit
                $rule['maxCrop'] = round((float) $maxCrop, 3);
            }
        }
        return $rule;
    }

    /** Reads a rule posted by the admin's position editor as "<viewport>_fit" etc.; null when automatic. */
    public static function fromPost(array $post, string $viewport): ?array
    {
        $fit = (string) ($post[$viewport . '_fit'] ?? '');
        if ($fit === '') {
            return null;
        }
        return self::fromInput($fit, $post[$viewport . '_scale'] ?? null, $post[$viewport . '_center_x'] ?? null,
            $post[$viewport . '_center_y'] ?? null, $post[$viewport . '_max_crop'] ?? null);
    }

    /**
     * The rule stored on a selections row for one viewport, or null when it is automatic.
     *
     * @return array{fit:string,scale:float,centerX:float,centerY:float}|null
     */
    public static function fromSelectionRow(array $row, string $viewport): ?array
    {
        if (($row[$viewport . '_fit'] ?? null) === null) {
            return null;
        }
        $rule = [
            'fit' => $row[$viewport . '_fit'],
            'scale' => (float) $row[$viewport . '_scale'],
            'centerX' => (float) $row[$viewport . '_center_x'],
            'centerY' => (float) $row[$viewport . '_center_y'],
        ];
        if (($row[$viewport . '_max_crop'] ?? null) !== null) {
            $rule['maxCrop'] = (float) $row[$viewport . '_max_crop'];
        }
        return $rule;
    }
}
