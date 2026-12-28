<?php
declare(strict_types=1);

class FocalPointTest
{
    private const FACES = ['brian' => [0.2, 0.4], 'eve' => [0.6, 0.5], 'lilly' => [0.7, 0.3]];

    public function testPersonCategoryCentersOnThatPersonsFace(): void
    {
        assert_same(['x' => 60.0, 'y' => 50.0], FocalPoint::forCategory(self::FACES, 'eve'));
    }

    public function testFamilyCentersOnTheMiddleOfAllFaces(): void
    {
        assert_same(['x' => 45.0, 'y' => 40.0], FocalPoint::forCategory(self::FACES, null));
    }

    public function testPersonWithoutAKnownFaceFallsBackToAllFaces(): void
    {
        assert_same(['x' => 45.0, 'y' => 40.0], FocalPoint::forCategory(self::FACES, 'charlie'));
    }

    public function testNoFacesGivesNoFocalPoint(): void
    {
        assert_same(null, FocalPoint::forCategory([], 'eve'));
    }

    public function testParsesFacePositionsFromSql(): void
    {
        assert_same(['brian' => [0.25, 0.4], 'eve' => [0.6, 0.5]], FocalPoint::parseFacePositions('brian:0.2500:0.4000,eve:0.6000:0.5000'));
        assert_same([], FocalPoint::parseFacePositions(null));
    }
}
