<?php
declare(strict_types=1);
// Usage: php cli/make_candidates.php <uuids.json>
// uuids.json: ["<photos uuid>", ...]. Photos first brought in only for someone's page (tag_only) that
// have since become favorites: from now on they are candidates in the admin like any other favorite.
require __DIR__ . '/../lib/bootstrap.php';

$uuids = is_file($argv[1] ?? '') ? json_decode((string) file_get_contents($argv[1]), true) : null;
if (!is_array($uuids)) {
    fwrite(STDERR, "usage: php cli/make_candidates.php <uuids.json>\n");
    exit(1);
}
$pdo = Database::getConnection();
$update = $pdo->prepare('UPDATE media SET tag_only = 0 WHERE photos_uuid = ? AND tag_only = 1');
$changed = 0;
foreach ($uuids as $uuid) {
    $update->execute([(string) $uuid]);
    $changed += $update->rowCount();
}
AppServices::activityLog()->record(UserContext::forCommandLine(), 'media.make_candidates', 'media', null, ['count' => $changed]);
echo "now candidates: $changed\n";
