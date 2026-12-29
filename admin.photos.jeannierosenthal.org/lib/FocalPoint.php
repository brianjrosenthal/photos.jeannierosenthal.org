<?php
declare(strict_types=1);

/**
 * The point of a photo the public site keeps in view when it has to crop.
 * Positions are percentages of the upright image: x from the left, y from the top.
 */
class FocalPoint
{
    /**
     * In a person's category: that person's face. In Family (or when the
     * person's face is unknown): the middle of the box around all known
     * family faces, so the group as a whole stays in frame.
     *
     * @param array<string,array{0:float,1:float}> $faces person slug => [x, y] as fractions 0..1
     * @return array{x:float,y:float}|null null when no face position is known
     */
    public static function forCategory(array $faces, ?string $personSlug): ?array
    {
        if (!$faces) {
            return null;
        }
        if ($personSlug !== null && isset($faces[$personSlug])) {
            [$x, $y] = $faces[$personSlug];
        } else {
            $xs = array_column($faces, 0);
            $ys = array_column($faces, 1);
            $x = (min($xs) + max($xs)) / 2;
            $y = (min($ys) + max($ys)) / 2;
        }
        return ['x' => round($x * 100, 1), 'y' => round($y * 100, 1)];
    }

    /** Room left around the faces (percent of the picture) for hair, shoulders and a little air. */
    private const KEEP_MARGIN_SIDES = 10.0;
    private const KEEP_MARGIN_ABOVE = 12.0;
    private const KEEP_MARGIN_BELOW = 18.0;

    /**
     * The part of the picture that must stay in view when the site zooms in:
     * the faces that matter in the category (see forCategory) plus a margin.
     *
     * @param array<string,array{0:float,1:float}> $faces person slug => [x, y] as fractions 0..1
     * @return array{0:float,1:float,2:float,3:float}|null [left, top, right, bottom] in percent; null when no face is known
     */
    public static function keepBoxForCategory(array $faces, ?string $personSlug): ?array
    {
        if (!$faces) {
            return null;
        }
        if ($personSlug !== null && isset($faces[$personSlug])) {
            $faces = [$faces[$personSlug]];
        }
        $xs = array_map(fn (array $face) => $face[0] * 100, array_values($faces));
        $ys = array_map(fn (array $face) => $face[1] * 100, array_values($faces));
        return [
            round(max(0.0, min($xs) - self::KEEP_MARGIN_SIDES), 1),
            round(max(0.0, min($ys) - self::KEEP_MARGIN_ABOVE), 1),
            round(min(100.0, max($xs) + self::KEEP_MARGIN_SIDES), 1),
            round(min(100.0, max($ys) + self::KEEP_MARGIN_BELOW), 1),
        ];
    }

    /**
     * Parses "brian:0.2500:0.4000,eve:0.6000:0.5000" (as built in SQL).
     *
     * @return array<string,array{0:float,1:float}>
     */
    public static function parseFacePositions(?string $text): array
    {
        $faces = [];
        foreach (array_filter(explode(',', (string) $text)) as $entry) {
            $parts = explode(':', $entry);
            if (count($parts) === 3 && is_numeric($parts[1]) && is_numeric($parts[2])) {
                $faces[$parts[0]] = [(float) $parts[1], (float) $parts[2]];
            }
        }
        return $faces;
    }
}
