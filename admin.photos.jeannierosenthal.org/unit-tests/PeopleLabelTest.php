<?php
declare(strict_types=1);

class PeopleLabelTest
{
    public function testListsTheFamilyThenEveryoneElse(): void
    {
        assert_same('Lilly, Eve, Judy Rosenthal', SelectionUIManager::describePeople(['people_slugs' => 'lilly,eve', 'other_names' => 'Judy Rosenthal']));
        assert_same('Judy Rosenthal', SelectionUIManager::describePeople(['people_slugs' => null, 'other_names' => 'Judy Rosenthal']));
        assert_same('Lilly', SelectionUIManager::describePeople(['people_slugs' => 'lilly', 'other_names' => null]));
        assert_same('no family tagged', SelectionUIManager::describePeople(['people_slugs' => null, 'other_names' => null]));
    }
}
