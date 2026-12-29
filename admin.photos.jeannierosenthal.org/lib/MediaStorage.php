<?php
declare(strict_types=1);

/** Where media files are kept (the R2 bucket; a folder in local development). */
interface MediaStorage
{
    /**
     * Stores a local file under the given key (e.g. "2026/web/<uuid>.jpg").
     *
     * @param string|null $downloadFilename when set, browsers save the file under this name instead of showing it
     * @throws RuntimeException when the file could not be stored
     */
    public function storeFile(string $key, string $localPath, string $contentType, ?string $downloadFilename = null): void;
}
