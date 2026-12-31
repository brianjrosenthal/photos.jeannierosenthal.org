<?php
declare(strict_types=1);

class NearDuplicateLabelTest
{
    public function testLabelsCandidatesLikeSelectedItemsHereFirstThenElsewhere(): void
    {
        $selected = [
            ['media_id' => 1, 'image_hash' => '2b2b539a88aa8989', 'category_id' => 5, 'category_name' => 'Family', 'position' => 1],
            ['media_id' => 2, 'image_hash' => 'ff00ff00ff00ff00', 'category_id' => 9, 'category_name' => 'Lilly', 'position' => 4],
            ['media_id' => 3, 'image_hash' => '0f0f0f0f0f0f0f0f', 'category_id' => 9, 'category_name' => 'Lilly', 'position' => 7],
        ];
        $candidates = [
            ['id' => 10, 'image_hash' => '2b2b539a88aa8989'],   // the same picture as Family #1
            ['id' => 11, 'image_hash' => 'ff00ff00ff00f0f0'],   // 8 bits from Lilly #4
            ['id' => 12, 'image_hash' => '123456789abcdef0'],   // unlike anything
            ['id' => 3, 'image_hash' => '0f0f0f0f0f0f0f0f'],    // the very item selected in Lilly
            ['id' => 13, 'image_hash' => null],
        ];
        $labels = SelectionUIManager::findNearDuplicates($candidates, $selected, 5);
        assert_same(['10' => 'Same photo as #1', '11' => 'Near-duplicate of one in Lilly'], array_combine(array_map('strval', array_keys($labels)), $labels));
    }
}
