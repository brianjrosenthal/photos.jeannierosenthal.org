<?php
declare(strict_types=1);

/**
 * Which media a tag (a per-year theme such as "India") picks up automatically.
 * Stored as JSON on the category:
 *   {"dates": [["2026-03-20", "2026-04-03"], ...],   taken on any of these days (inclusive, local time)
 *    "filenames": ["cello", ...],                    or the original file name contains one of these words
 *    "places": ["Brant Lake", ...],                  or the place name contains one of these
 *    "uuids": ["0073FECD-...", ...]}                 or it is one of these Photos items (e.g. the
 *                                                    photos of grandparents, who are not in people)
 * An item matches when it meets any one condition. Anything can still be added
 * or removed by hand in the admin.
 */
class TagRule
{
    /**
     * @return array{dates: array<array{0:string,1:string}>, filenames: string[], places: string[], uuids: string[]}
     * @throws InvalidArgumentException
     */
    public static function parse(?string $json): array
    {
        $rule = $json === null || trim($json) === '' ? [] : json_decode($json, true);
        if (!is_array($rule)) {
            throw new InvalidArgumentException('The tag rule is not valid JSON.');
        }
        $dates = [];
        foreach ((array) ($rule['dates'] ?? []) as $range) {
            if (!is_array($range) || count($range) !== 2 || !self::isDate($range[0]) || !self::isDate($range[1]) || $range[0] > $range[1]) {
                throw new InvalidArgumentException('Each date range must be ["YYYY-MM-DD", "YYYY-MM-DD"], first date first.');
            }
            $dates[] = [$range[0], $range[1]];
        }
        $filenames = array_values(array_filter(array_map(fn ($w) => strtolower(trim((string) $w)), (array) ($rule['filenames'] ?? []))));
        $places = array_values(array_filter(array_map(fn ($w) => strtolower(trim((string) $w)), (array) ($rule['places'] ?? []))));
        $uuids = array_values(array_filter(array_map(fn ($u) => strtoupper(trim((string) $u)), (array) ($rule['uuids'] ?? []))));
        return ['dates' => $dates, 'filenames' => $filenames, 'places' => $places, 'uuids' => $uuids];
    }

    /**
     * SQL condition (on alias m) for the rule; adds its parameters with the given prefix.
     * A rule with no conditions matches nothing.
     */
    public static function toSql(array $rule, array &$parameters, string $prefix = 'tag'): string
    {
        $conditions = [];
        foreach ($rule['dates'] as $index => [$from, $to]) {
            $parameters["{$prefix}_from_$index"] = "$from 00:00:00";
            $parameters["{$prefix}_to_$index"] = "$to 23:59:59";
            $conditions[] = "m.taken_at BETWEEN :{$prefix}_from_$index AND :{$prefix}_to_$index";
        }
        foreach ($rule['filenames'] as $index => $word) {
            $parameters["{$prefix}_name_$index"] = '%' . addcslashes($word, '%_\\') . '%';
            $conditions[] = "LOWER(m.original_filename) LIKE :{$prefix}_name_$index";
        }
        foreach ($rule['places'] ?? [] as $index => $place) {
            $parameters["{$prefix}_place_$index"] = '%' . addcslashes($place, '%_\\') . '%';
            $conditions[] = "LOWER(COALESCE(m.place, '')) LIKE :{$prefix}_place_$index";
        }
        if ($rule['uuids'] ?? []) {
            $placeholders = [];
            foreach ($rule['uuids'] as $index => $uuid) {
                $parameters["{$prefix}_uuid_$index"] = $uuid;
                $placeholders[] = ":{$prefix}_uuid_$index";
            }
            $conditions[] = 'm.photos_uuid IN (' . implode(', ', $placeholders) . ')';
        }
        return $conditions ? '(' . implode(' OR ', $conditions) . ')' : '0 = 1';
    }

    /** Whether one item matches (same logic as toSql, for tests and tools). */
    public static function matches(array $rule, string $takenAt, string $originalFilename, string $place = '', string $uuid = ''): bool
    {
        if ($uuid !== '' && in_array(strtoupper($uuid), $rule['uuids'] ?? [], true)) {
            return true;
        }
        foreach ($rule['places'] ?? [] as $word) {
            if (str_contains(strtolower($place), $word)) {
                return true;
            }
        }
        $day = substr($takenAt, 0, 10);
        foreach ($rule['dates'] as [$from, $to]) {
            if ($day >= $from && $day <= $to) {
                return true;
            }
        }
        foreach ($rule['filenames'] as $word) {
            if (str_contains(strtolower($originalFilename), $word)) {
                return true;
            }
        }
        return false;
    }

    private static function isDate(mixed $text): bool
    {
        return is_string($text) && preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $text, $m) === 1 && checkdate((int) $m[2], (int) $m[3], (int) $m[1]);
    }
}
