<?php
declare(strict_types=1);

/**
 * Adds a picture uploaded in the admin: makes the web and thumbnail copies,
 * stores all three files, records the media item and puts it in the selection.
 */
class PhotoUploadService
{
    public const MAXIMUM_UPLOAD_BYTES = 40 * 1024 * 1024;   // keep in step with .user.ini

    public function __construct(
        private PhotoUploadProcessor $processor,
        private MediaStorage $storage,
        private MediaManagement $media,
        private SelectionManagement $selections,
    ) {
    }

    /**
     * @param array $upload one entry of $_FILES
     * @param string[] $peopleSlugs the family members in the picture
     * @param string $dateTaken "Y-m-d" typed in the form; used when the file carries no camera date
     * @return array{mediaId:int,addedToSelection:bool,notAddedReason:string}
     * @throws InvalidArgumentException for anything the person uploading can fix
     */
    public function addUploadedPhoto(UserContext $ctx, int $year, array $category, array $upload, array $peopleSlugs, string $dateTaken, string $title): array
    {
        $error = (int) ($upload['error'] ?? UPLOAD_ERR_NO_FILE);
        if ($error === UPLOAD_ERR_NO_FILE) {
            throw new InvalidArgumentException('Choose a picture to upload.');
        }
        if ($error === UPLOAD_ERR_INI_SIZE || $error === UPLOAD_ERR_FORM_SIZE || (int) ($upload['size'] ?? 0) > self::MAXIMUM_UPLOAD_BYTES) {
            throw new InvalidArgumentException('That file is too large. The limit is ' . (int) (self::MAXIMUM_UPLOAD_BYTES / 1048576) . ' MB.');
        }
        if ($error !== UPLOAD_ERR_OK || !is_file((string) ($upload['tmp_name'] ?? ''))) {
            throw new InvalidArgumentException('The upload did not arrive completely. Please try again.');
        }

        $workDirectory = sys_get_temp_dir() . '/photo-upload-' . bin2hex(random_bytes(8));
        if (!mkdir($workDirectory, 0700)) {
            throw new RuntimeException('Could not create a work folder.');
        }
        try {
            $processed = $this->processor->process($upload['tmp_name'], $workDirectory);
            $takenAt = $processed['takenAt'] ?? self::dateFromForm($dateTaken);
            if ($takenAt === null) {
                throw new InvalidArgumentException('This picture does not say when it was taken. Fill in “Date taken” and upload it again.');
            }
            $uuid = self::newUuid();
            $originalKey = MediaPaths::originalPath($year, $uuid, $processed['extension']);
            $this->storage->storeFile(MediaPaths::displayPath($year, $uuid, 'photo'), $processed['webPath'], 'image/jpeg');
            $this->storage->storeFile(MediaPaths::thumbnailPath($year, $uuid), $processed['thumbnailPath'], 'image/jpeg');
            $this->storage->storeFile($originalKey, $upload['tmp_name'], $processed['contentType'], (string) ($upload['name'] ?? ''));

            $mediaId = $this->media->createUploadedPhoto($ctx, [
                'uuid' => $uuid,
                'year' => $year,
                'taken_at' => $takenAt,
                'width' => $processed['width'],
                'height' => $processed['height'],
                'original_key' => $originalKey,
                'original_bytes' => (int) filesize($upload['tmp_name']),
                'original_filename' => (string) ($upload['name'] ?? ''),
                'site_title' => $title,
            ], $peopleSlugs);
        } finally {
            array_map('unlink', glob($workDirectory . '/*') ?: []);
            @rmdir($workDirectory);
        }

        // The picture is saved either way; when it cannot join the selection it stays a candidate.
        try {
            $this->selections->addMediaToSelection($ctx, $year, (int) $category['id'], $mediaId);
            return ['mediaId' => $mediaId, 'addedToSelection' => true, 'notAddedReason' => ''];
        } catch (InvalidArgumentException $notAdded) {
            return ['mediaId' => $mediaId, 'addedToSelection' => false, 'notAddedReason' => $notAdded->getMessage()];
        }
    }

    /** "2026-07-04" → "2026-07-04 12:00:00"; null when empty or not a date. */
    public static function dateFromForm(string $date): ?string
    {
        if (!preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', trim($date), $m) || !checkdate((int) $m[2], (int) $m[3], (int) $m[1])) {
            return null;
        }
        return "$m[1]-$m[2]-$m[3] 12:00:00";
    }

    /** A random identifier in the same form as the ones Photos gives its items. */
    public static function newUuid(): string
    {
        $bytes = random_bytes(16);
        $bytes[6] = chr((ord($bytes[6]) & 0x0f) | 0x40);
        $bytes[8] = chr((ord($bytes[8]) & 0x3f) | 0x80);
        return strtoupper(vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($bytes), 4)));
    }
}
