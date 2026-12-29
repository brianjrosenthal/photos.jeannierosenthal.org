<?php
declare(strict_types=1);
// Usage: php cli/top_up_family.php <year> <count>
// Appends to the END of the year's Family section the best <count> photos that show
// at least two family members and are not in Family yet (best score first, at most one
// per 2 minutes, ordered for variety). Only adds: nothing already in Family moves.
// Adding to Family takes the photo out of the people's sections, as in the admin.
require __DIR__ . '/../lib/bootstrap.php';

$year = (int) ($argv[1] ?? 0);
$count = (int) ($argv[2] ?? 0);
if ($year < 1900 || $count < 1) {
    fwrite(STDERR, "usage: php cli/top_up_family.php <year> <count>\n");
    exit(1);
}
try {
    $selections = AppServices::selectionManagement();
    $family = $selections->getCategoryBySlug('family');
    $pdo = Database::getConnection();
    $statement = $pdo->prepare(
        "SELECT m.id, m.kind, m.taken_at, (m.aesthetic_score + 0.5 * m.curation_score) AS score
         FROM media m
         WHERE m.year = ? AND m.kind = 'photo'
           AND (SELECT COUNT(*) FROM media_people mp WHERE mp.media_id = m.id) >= 2
           AND NOT EXISTS (SELECT 1 FROM selections s WHERE s.media_id = m.id AND s.year = m.year AND s.category_id = ?)"
    );
    $statement->execute([$year, (int) $family['id']]);
    $candidates = SelectionPicker::giveUnscoredTheMedianScore($statement->fetchAll());
    $chosen = array_flip(SelectionPicker::pickBestSpreadOverTime($candidates, $count, SelectionManagement::AUTO_PICK_MINIMUM_GAP_SECONDS));
    $chosenRows = array_values(array_filter($candidates, fn (array $c) => isset($chosen[(int) $c['id']])));
    $ordered = SelectionPicker::orderForVariety($chosenRows, SelectionManagement::AUTO_PICK_MOMENT_GAP_SECONDS);
    $ctx = UserContext::forCommandLine();
    foreach ($ordered as $mediaId) {
        $position = ($selections->countSelectedByCategory($year)[(int) $family['id']] ?? 0) + 1;
        $selections->addMediaToSelectionAt($ctx, $year, (int) $family['id'], $mediaId, $position);
    }
    echo 'family: appended ' . count($ordered) . ", now " . ($selections->countSelectedByCategory($year)[(int) $family['id']] ?? 0) . "\n";
} catch (Throwable $error) {
    fwrite(STDERR, 'top-up failed: ' . $error->getMessage() . "\n");
    exit(1);
}
