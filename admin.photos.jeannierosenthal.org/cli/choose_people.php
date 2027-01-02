<?php
declare(strict_types=1);
// Usage: php cli/choose_people.php <offered.json> <chosen.json>
// offered.json: {"<name>": photos with one of the five, ...}, the people on the scan's picker page.
// chosen.json:  ["<name>", ...], what the picker page saved (people_chosen_<date>.json).
// Each chosen person gets a page under "By person" (a 'name' section); everyone else offered is
// remembered as declined, so the next scan does not offer them again unless they are in many more photos.
require __DIR__ . '/../lib/bootstrap.php';

[$offeredPath, $chosenPath] = [$argv[1] ?? '', $argv[2] ?? ''];
$offered = is_file($offeredPath) ? json_decode((string) file_get_contents($offeredPath), true) : null;
$chosen = is_file($chosenPath) ? json_decode((string) file_get_contents($chosenPath), true) : null;
if (!is_array($offered) || !is_array($chosen)) {
    fwrite(STDERR, "usage: php cli/choose_people.php <offered.json> <chosen.json>\n");
    exit(1);
}
$pdo = Database::getConnection();
$ctx = UserContext::forCommandLine();
$addSection = $pdo->prepare("INSERT IGNORE INTO categories (slug, name, type, rule_json, sort_order) VALUES (?, ?, 'name', ?, 900)");
$undecline = $pdo->prepare('DELETE FROM declined_names WHERE name = ?');
$decline = $pdo->prepare('INSERT INTO declined_names (name, photo_count) VALUES (?, ?)
    ON DUPLICATE KEY UPDATE photo_count = VALUES(photo_count), declined_at = CURRENT_TIMESTAMP');
$added = 0;
foreach ($chosen as $name) {
    $name = trim((string) $name);
    if ($name === '') {
        continue;
    }
    $slug = 'person-' . trim((string) preg_replace('/[^a-z0-9]+/', '-', strtolower(
        (string) preg_replace('/\p{Mn}/u', '', Normalizer::normalize($name, Normalizer::FORM_KD)))), '-');
    $addSection->execute([$slug, mb_substr($name, 0, 100), json_encode(['name' => $name], JSON_UNESCAPED_UNICODE)]);
    $added += $addSection->rowCount();
    $undecline->execute([$name]);
}
$declined = 0;
foreach ($offered as $name => $count) {
    if (!in_array($name, $chosen, true)) {
        $decline->execute([mb_substr((string) $name, 0, 100), (int) $count]);
        $declined++;
    }
}
AppServices::activityLog()->record($ctx, 'people.choose', null, null, ['added' => $added, 'declined' => $declined]);
echo "pages added: $added, declined: $declined\n";
