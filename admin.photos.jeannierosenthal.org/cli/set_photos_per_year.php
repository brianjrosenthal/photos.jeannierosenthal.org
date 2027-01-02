<?php
declare(strict_types=1);
// Usage: php cli/set_photos_per_year.php <number|all|default> "<name>" ["<name>" ...]
// How many photos a year a scan for updates picks for someone's page under "By person"
// (docs/scan_for_updates.md): a number, "all" (every distinct moment: one per burst, no near-duplicates),
// or "default" (tools/scan_updates.py's PER_YEAR, 10). Gives the person a page first if they have none.
// Kept in their section's rule_json as "per_year".
require __DIR__ . '/../lib/bootstrap.php';

$limit = $argv[1] ?? '';
$names = array_slice($argv, 2);
if (!($limit === 'all' || $limit === 'default' || ctype_digit($limit)) || !$names) {
    fwrite(STDERR, "usage: php cli/set_photos_per_year.php <number|all|default> \"<name>\" [\"<name>\" ...]\n");
    exit(1);
}
$pdo = Database::getConnection();
$find = $pdo->prepare("SELECT id, rule_json FROM categories WHERE type = 'name' AND JSON_UNQUOTE(JSON_EXTRACT(rule_json, '$.name')) = ?");
$add = $pdo->prepare("INSERT INTO categories (slug, name, type, rule_json, sort_order) VALUES (?, ?, 'name', ?, 900)");
$update = $pdo->prepare('UPDATE categories SET rule_json = ? WHERE id = ?');
$undecline = $pdo->prepare('DELETE FROM declined_names WHERE name = ?');
foreach ($names as $name) {
    $find->execute([$name]);
    $row = $find->fetch();
    $rule = $row ? (json_decode((string) $row['rule_json'], true) ?: []) : ['name' => $name];
    if ($limit === 'default') {
        unset($rule['per_year']);
    } else {
        $rule['per_year'] = $limit === 'all' ? 'all' : (int) $limit;
    }
    $json = json_encode($rule, JSON_UNESCAPED_UNICODE);
    if ($row) {
        $update->execute([$json, $row['id']]);
        echo "$name: $limit\n";
    } else {
        $slug = 'person-' . trim((string) preg_replace('/[^a-z0-9]+/', '-', strtolower(
            (string) preg_replace('/\p{Mn}/u', '', Normalizer::normalize($name, Normalizer::FORM_KD)))), '-');
        $add->execute([$slug, mb_substr($name, 0, 100), $json]);
        $undecline->execute([$name]);
        echo "$name: $limit (page added)\n";
    }
}
AppServices::activityLog()->record(UserContext::forCommandLine(), 'people.photos_per_year', null, null, ['limit' => $limit, 'names' => $names]);
