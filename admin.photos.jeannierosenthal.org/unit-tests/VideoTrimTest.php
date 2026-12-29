<?php
declare(strict_types=1);

class VideoTrimTest
{
    public function testParsesTimes(): void
    {
        assert_same(65.5, MediaManagement::parseTime('1:05.5'));
        assert_same(12.0, MediaManagement::parseTime('12'));
        assert_same(null, MediaManagement::parseTime(' '));
        assert_throws(InvalidArgumentException::class, fn () => MediaManagement::parseTime('soon'));
    }

    public function testValidTrimIsKept(): void
    {
        assert_same([5.0, 32.5], MediaManagement::checkTrim(5.0, 32.5, 60.0));
    }

    public function testStartAtZeroAndEndAtTheEndMeanNoTrim(): void
    {
        assert_same([null, null], MediaManagement::checkTrim(0.0, 60.0, 60.0));
        assert_same([null, 20.0], MediaManagement::checkTrim(null, 20.0, 60.0));
    }

    public function testRejectsImpossibleTrims(): void
    {
        assert_throws(InvalidArgumentException::class, fn () => MediaManagement::checkTrim(30.0, 29.5, 60.0));
        assert_throws(InvalidArgumentException::class, fn () => MediaManagement::checkTrim(70.0, null, 60.0));
        assert_throws(InvalidArgumentException::class, fn () => MediaManagement::checkTrim(-1.0, null, 60.0));
    }

    public function testVideosComeBeforePhotosKeepingOrder(): void
    {
        assert_same([2, 4, 1, 3, 5], SelectionPicker::videosFirst([1, 2, 3, 4, 5], [1 => 'photo', 2 => 'video', 3 => 'photo', 4 => 'video', 5 => 'photo']));
    }
}
