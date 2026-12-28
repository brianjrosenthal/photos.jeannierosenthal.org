<?php
declare(strict_types=1);
// Usage: php cli/import_manifest.php /path/to/export/2026/manifest.json
// Inserts or updates the media catalogue from a manifest written by tools/build_media.py.
require __DIR__ . '/../lib/bootstrap.php';

$path = $argv[1] ?? '';
if ($path === '' || !is_file($path)) {
    fwrite(STDERR, "usage: php cli/import_manifest.php <manifest.json>\n");
    exit(1);
}
$manifest = json_decode((string) file_get_contents($path), true);
if (!is_array($manifest) || !isset($manifest['items']) || !is_array($manifest['items'])) {
    fwrite(STDERR, "$path is not a manifest (no \"items\" array)\n");
    exit(1);
}
try {
    $result = AppServices::mediaManagement()->importManifestItems(UserContext::forCommandLine(), $manifest['items']);
    echo "imported: {$result['created']} new, {$result['updated']} updated\n";
} catch (Throwable $error) {
    fwrite(STDERR, 'import failed: ' . $error->getMessage() . "\n");
    exit(1);
}
