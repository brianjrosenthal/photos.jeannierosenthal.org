<?php
declare(strict_types=1);
// Usage: php cli/hash_images.php [year]
// Works out the image hash (lib/ImageHash.php) of every item that has none yet, from its thumbnail.
// Run after importing new media; it skips items already hashed.
require __DIR__ . '/../lib/bootstrap.php';

$year = isset($argv[1]) ? (int) $argv[1] : null;
$pdo = Database::getConnection();
$base = rtrim((string) Config::get('media_base_url', ''), '/');
$statement = $pdo->prepare('SELECT id, year, folder, photos_uuid FROM media WHERE image_hash IS NULL' . ($year ? ' AND year = ?' : '') . ' ORDER BY id');
$statement->execute($year ? [$year] : []);
$update = $pdo->prepare('UPDATE media SET image_hash = ? WHERE id = ?');
$done = $failed = 0;
foreach ($statement->fetchAll() as $media) {
    $path = MediaPaths::thumbnailPath(MediaPaths::folderOf($media), $media['photos_uuid']);
    // An absolute URL (R2) is fetched; a path like /media is a folder under the admin's web root.
    $source = preg_match('#^https?://#', $base) ? "$base/$path" : dirname(__DIR__) . "$base/$path";
    $data = @file_get_contents($source);
    $hash = $data === false ? null : ImageHash::ofImageData($data);
    if ($hash === null) {
        $failed++;
        fwrite(STDERR, "could not read $source\n");
        continue;
    }
    $update->execute([$hash, $media['id']]);
    if (++$done % 500 === 0) {
        echo "$done hashed ...\n";
    }
}
echo "hashed: $done" . ($failed ? ", $failed could not be read" : '') . "\n";
