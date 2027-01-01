<?php
declare(strict_types=1);
// Usage: php cli/add_other_names.php <names.json>
// names.json: {"<photos uuid>": ["Judy Rosenthal", "Haskell Rosenthal"], ...} — the people Photos names
// besides the five in `people`. Only adds: names already recorded stay, photos not in the database are skipped.
require __DIR__ . '/../lib/bootstrap.php';

$path = $argv[1] ?? '';
if (!is_file($path)) {
    fwrite(STDERR, "usage: php cli/add_other_names.php <names.json>\n");
    exit(1);
}
try {
    $names = json_decode((string) file_get_contents($path), true, 512, JSON_THROW_ON_ERROR);
    $added = AppServices::mediaManagement()->addOtherNames(UserContext::forCommandLine(), $names);
    echo "added $added names\n";
} catch (Throwable $error) {
    fwrite(STDERR, 'failed: ' . $error->getMessage() . "\n");
    exit(1);
}
