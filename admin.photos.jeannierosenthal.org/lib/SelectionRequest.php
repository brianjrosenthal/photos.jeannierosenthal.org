<?php
declare(strict_types=1);

/** The year / category / pool that every selection request names. */
class SelectionRequest
{
    private function __construct(public readonly int $year, public readonly array $category, public readonly string $pool)
    {
    }

    /** @throws InvalidArgumentException when the year or category is missing or unknown */
    public static function fromInput(array $input, SelectionManagement $selections): SelectionRequest
    {
        $year = (int) ($input['year'] ?? 0);
        if ($year < 1900 || $year > 2200) {
            throw new InvalidArgumentException('A year is required.');
        }
        $category = $selections->getCategoryBySlug((string) ($input['category'] ?? ''), $year);
        return new SelectionRequest($year, $category, SelectionUIManager::normalizePool($input['pool'] ?? null));
    }

    public function pageUrl(): string
    {
        return '/selections/index.php?' . http_build_query(['year' => $this->year, 'category' => $this->category['slug'], 'pool' => $this->pool]);
    }
}
