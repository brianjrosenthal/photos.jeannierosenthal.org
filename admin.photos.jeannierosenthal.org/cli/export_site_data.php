<?php
declare(strict_types=1);
// Usage: php cli/export_site_data.php /path/to/www/src/data/site-data.json
// Writes the current selections in the shape the public Astro site reads at build time.
require __DIR__ . '/../lib/bootstrap.php';

$path = $argv[1] ?? '';
if ($path === '') {
    fwrite(STDERR, "usage: php cli/export_site_data.php <site-data.json>\n");
    exit(1);
}
try {
    $data = AppServices::selectionManagement()->buildPublicSiteData();
    $json = json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
    if (file_put_contents($path . '.tmp', $json . "\n") === false || !rename($path . '.tmp', $path)) {
        throw new RuntimeException("could not write $path");
    }
    $total = 0;
    foreach ($data['years'] as $year) {
        foreach ($year['categories'] as $items) {
            $total += count($items);
        }
    }
    echo 'wrote ' . $path . ': ' . count($data['years']) . " year(s), $total selected items\n";
} catch (Throwable $error) {
    fwrite(STDERR, 'export failed: ' . $error->getMessage() . "\n");
    exit(1);
}
