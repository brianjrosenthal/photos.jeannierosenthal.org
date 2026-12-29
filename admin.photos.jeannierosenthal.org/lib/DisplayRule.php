<?php
declare(strict_types=1);

/**
 * How a photo is fitted into the public site's full-screen stage:
 *   fit      'cover' fills the screen (cropping), 'contain' shows the whole photo
 *   scale    extra zoom on top of the fit (1 = none)
 *   centerX / centerY   the point of the photo kept at the middle of the screen, in percent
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
            'landscape' => ['fit' => 'cover', 'scale' => 1.0, 'centerX' => 50.0, 'centerY' => 35.0],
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
     * Checks a rule typed in the admin. All four values are required.
     *
     * @return array{fit:string,scale:float,centerX:float,centerY:float}
     * @throws InvalidArgumentException
     */
    public static function fromInput(mixed $fit, mixed $scale, mixed $centerX, mixed $centerY): array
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
        return ['fit' => $fit, 'scale' => round((float) $scale, 2), 'centerX' => round((float) $centerX, 2), 'centerY' => round((float) $centerY, 2)];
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
        return [
            'fit' => $row[$viewport . '_fit'],
            'scale' => (float) $row[$viewport . '_scale'],
            'centerX' => (float) $row[$viewport . '_center_x'],
            'centerY' => (float) $row[$viewport . '_center_y'],
        ];
    }
}
