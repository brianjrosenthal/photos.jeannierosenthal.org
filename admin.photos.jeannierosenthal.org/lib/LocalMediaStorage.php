<?php
declare(strict_types=1);

/** Local development: media files live in a folder (the export/ directory). */
class LocalMediaStorage implements MediaStorage
{
    public function __construct(private string $directory)
    {
    }

    public function storeFile(string $key, string $localPath, string $contentType, ?string $downloadFilename = null): void
    {
        $target = rtrim($this->directory, '/') . '/' . $key;
        if (!is_dir(dirname($target)) && !mkdir(dirname($target), 0775, true) && !is_dir(dirname($target))) {
            throw new RuntimeException('Could not create ' . dirname($target));
        }
        if (!copy($localPath, $target)) {
            throw new RuntimeException("Could not write $target");
        }
    }
}
