<?php
declare(strict_types=1);

class TagRuleTest
{
    private const PERFORMING = '{"dates": [["2026-03-12", "2026-03-14"], ["2026-07-17", "2026-07-19"]], "filenames": ["Cello"]}';

    public function testMatchesByDateRangeInclusive(): void
    {
        $rule = TagRule::parse(self::PERFORMING);
        assert_same(true, TagRule::matches($rule, '2026-03-14 23:10:00', 'IMG_1.HEIC'));
        assert_same(true, TagRule::matches($rule, '2026-07-17 00:00:01', 'IMG_2.HEIC'));
        assert_same(false, TagRule::matches($rule, '2026-03-15 08:00:00', 'IMG_3.HEIC'));
    }

    public function testMatchesByFileNameIgnoringCase(): void
    {
        $rule = TagRule::parse(self::PERFORMING);
        assert_same(true, TagRule::matches($rule, '2026-12-05 15:43:20', 'eve_cello.mov'));
        assert_same(false, TagRule::matches($rule, '2026-12-05 15:43:20', 'eve_fire.mov'));
    }

    public function testBuildsSqlWithParameters(): void
    {
        $parameters = [];
        $sql = TagRule::toSql(TagRule::parse(self::PERFORMING), $parameters);
        assert_same('(m.taken_at BETWEEN :tag_from_0 AND :tag_to_0 OR m.taken_at BETWEEN :tag_from_1 AND :tag_to_1 OR LOWER(m.original_filename) LIKE :tag_name_0)', $sql);
        assert_same('2026-07-19 23:59:59', $parameters['tag_to_1']);
        assert_same('%cello%', $parameters['tag_name_0']);
    }

    public function testEmptyRuleMatchesNothing(): void
    {
        $parameters = [];
        assert_same('0 = 1', TagRule::toSql(TagRule::parse(null), $parameters));
    }

    public function testRejectsBadRules(): void
    {
        assert_throws(InvalidArgumentException::class, fn () => TagRule::parse('{"dates": [["2026-04-03", "2026-03-20"]]}'));
        assert_throws(InvalidArgumentException::class, fn () => TagRule::parse('{"dates": [["March", "April"]]}'));
        assert_throws(InvalidArgumentException::class, fn () => TagRule::parse('not json'));
    }

    public function testPlacesMatchPartOfThePlaceName(): void
    {
        $rule = TagRule::parse('{"places": ["Highland Park, Illinois"]}');
        assert_same(true, TagRule::matches($rule, '2024-08-20 10:00:00', 'IMG_1.HEIC', 'Ravinia, Highland Park, Illinois, United States'));
        assert_same(false, TagRule::matches($rule, '2024-08-20 10:00:00', 'IMG_1.HEIC', 'Scarsdale, New York, United States'));
        $parameters = [];
        assert_same(true, str_contains(TagRule::toSql($rule, $parameters), 'm.place'));
        assert_same('%highland park, illinois%', $parameters['tag_place_0']);
    }

    public function testMatchesListedPhotosItems(): void
    {
        $rule = TagRule::parse('{"uuids": ["abc-1"]}');
        assert_same(true, TagRule::matches($rule, '2010-05-01 10:00:00', 'IMG_1.JPG', '', 'ABC-1'));
        assert_same(false, TagRule::matches($rule, '2010-05-01 10:00:00', 'IMG_1.JPG', '', 'ABC-2'));
        $parameters = [];
        assert_same('(m.photos_uuid IN (:tag_uuid_0))', TagRule::toSql($rule, $parameters));
        assert_same(['tag_uuid_0' => 'ABC-1'], $parameters);
    }
}
