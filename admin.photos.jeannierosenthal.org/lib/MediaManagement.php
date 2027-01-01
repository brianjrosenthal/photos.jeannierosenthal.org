<?php
declare(strict_types=1);

/** The catalogue of favorites exported from Photos. */
class MediaManagement
{
    public function __construct(private PDO $pdo, private ActivityLog $activityLog)
    {
    }

    /**
     * Inserts or updates one row per manifest item (matched on the Photos UUID)
     * and replaces each item's list of people.
     *
     * @param array $items the "items" array of export/<year>/manifest.json
     * @return array{created:int, updated:int}
     */
    public function importManifestItems(UserContext $ctx, array $items): array
    {
        $personIdBySlug = $this->getPersonIdsBySlug();
        $find = $this->pdo->prepare('SELECT id FROM media WHERE photos_uuid = ?');
        $insert = $this->pdo->prepare(
            'INSERT INTO media (photos_uuid, year, kind, taken_at, width, height, duration_seconds, original_key,
                original_bytes, original_filename, title, description, place, aesthetic_score, curation_score, face_count, tag_only, folder)
             VALUES (:photos_uuid, :year, :kind, :taken_at, :width, :height, :duration_seconds, :original_key,
                :original_bytes, :original_filename, :title, :description, :place, :aesthetic_score, :curation_score, :face_count, :tag_only, :folder)'
        );
        $update = $this->pdo->prepare(
            'UPDATE media SET year = :year, kind = :kind, taken_at = :taken_at, width = :width, height = :height,
                duration_seconds = :duration_seconds, original_key = :original_key, original_bytes = :original_bytes,
                original_filename = :original_filename, title = :title, description = :description, place = :place,
                aesthetic_score = :aesthetic_score, curation_score = :curation_score, face_count = :face_count, tag_only = :tag_only, folder = :folder
             WHERE photos_uuid = :photos_uuid'
        );
        $deletePeople = $this->pdo->prepare('DELETE FROM media_people WHERE media_id = ?');
        $insertPerson = $this->pdo->prepare('INSERT INTO media_people (media_id, person_id, face_x, face_y) VALUES (?, ?, ?, ?)');
        // Other people named in Photos are only ever added: names recorded another way (e.g. from Judy's site) stay.
        $insertName = $this->pdo->prepare('INSERT IGNORE INTO media_names (media_id, name, is_guess) VALUES (?, ?, 0)');

        $created = 0;
        $updated = 0;
        $this->pdo->beginTransaction();
        try {
            foreach ($items as $item) {
                foreach (['uuid', 'year', 'kind', 'taken_at', 'width', 'height', 'original'] as $required) {
                    if (empty($item[$required])) {
                        throw new InvalidArgumentException("Manifest item is missing '$required': " . json_encode($item));
                    }
                }
                $row = [
                    'photos_uuid' => $item['uuid'],
                    'year' => (int) $item['year'],
                    'kind' => $item['kind'],
                    'taken_at' => str_replace('T', ' ', $item['taken_at']),
                    'width' => (int) $item['width'],
                    'height' => (int) $item['height'],
                    'duration_seconds' => $item['duration'] ?? null,
                    'original_key' => $item['original'],
                    'original_bytes' => (int) ($item['original_bytes'] ?? 0),
                    'original_filename' => (string) ($item['original_filename'] ?? ''),
                    'title' => mb_substr((string) ($item['title'] ?? ''), 0, 500),
                    'description' => (string) ($item['description'] ?? ''),
                    'place' => mb_substr((string) ($item['place'] ?? ''), 0, 500),
                    'aesthetic_score' => (float) ($item['aesthetic_score'] ?? 0),
                    'curation_score' => (float) ($item['curation_score'] ?? 0),
                    'face_count' => (int) ($item['face_count'] ?? 0),
                    'tag_only' => empty($item['tag_only']) ? 0 : 1,
                    'folder' => $item['folder'] ?? null,
                ];
                $find->execute([$item['uuid']]);
                $mediaId = $find->fetchColumn();
                if ($mediaId === false) {
                    $insert->execute($row);
                    $mediaId = (int) $this->pdo->lastInsertId();
                    $created++;
                } else {
                    $update->execute($row);
                    $updated++;
                }
                $deletePeople->execute([$mediaId]);
                foreach ($item['people'] ?? [] as $slug) {
                    if (!isset($personIdBySlug[$slug])) {
                        throw new InvalidArgumentException("Unknown person '$slug' on {$item['uuid']}");
                    }
                    $face = $item['faces'][$slug] ?? null;
                    $hasFace = is_array($face) && count($face) === 2;
                    $insertPerson->execute([
                        $mediaId,
                        $personIdBySlug[$slug],
                        $hasFace ? min(max((float) $face[0], 0.0), 1.0) : null,
                        $hasFace ? min(max((float) $face[1], 0.0), 1.0) : null,
                    ]);
                }
                foreach ($item['names'] ?? [] as $name) {
                    if (is_string($name) && trim($name) !== '') {
                        $insertName->execute([$mediaId, mb_substr(trim($name), 0, 100)]);
                    }
                }
            }
            $this->activityLog->record($ctx, 'media.import_manifest', 'media', null, ['created' => $created, 'updated' => $updated]);
            $this->pdo->commit();
        } catch (Throwable $error) {
            $this->pdo->rollBack();
            throw $error;
        }
        return ['created' => $created, 'updated' => $updated];
    }

    /**
     * Adds other people named on each photo (see media_names), keeping every name already there.
     * Photos not in the database are skipped.
     *
     * @param array<string, string[]> $namesByUuid Photos UUID => names
     * @return int how many names were added
     */
    public function addOtherNames(UserContext $ctx, array $namesByUuid): int
    {
        $find = $this->pdo->prepare('SELECT id FROM media WHERE photos_uuid = ?');
        $insert = $this->pdo->prepare('INSERT IGNORE INTO media_names (media_id, name, is_guess) VALUES (?, ?, 0)');
        $added = 0;
        $photos = 0;
        $this->pdo->beginTransaction();
        try {
            foreach ($namesByUuid as $uuid => $names) {
                $find->execute([$uuid]);
                $mediaId = $find->fetchColumn();
                if ($mediaId === false) {
                    continue;
                }
                $photos++;
                foreach ($names as $name) {
                    if (is_string($name) && trim($name) !== '') {
                        $insert->execute([$mediaId, mb_substr(trim($name), 0, 100)]);
                        $added += $insert->rowCount();
                    }
                }
            }
            $this->activityLog->record($ctx, 'media.add_other_names', 'media', null, ['photos' => $photos, 'added' => $added]);
            $this->pdo->commit();
        } catch (Throwable $error) {
            $this->pdo->rollBack();
            throw $error;
        }
        return $added;
    }

    /**
     * Replaces the other people named on each photo (see media_names); photos not listed keep theirs.
     *
     * @param array<string, array{0:string, 1:bool}[]> $namesByUuid Photos UUID => [[name, whether it is a guess], ...]
     * @return int how many names were recorded
     */
    public function setOtherNames(UserContext $ctx, array $namesByUuid): int
    {
        $find = $this->pdo->prepare('SELECT id FROM media WHERE photos_uuid = ?');
        $delete = $this->pdo->prepare('DELETE FROM media_names WHERE media_id = ?');
        $insert = $this->pdo->prepare('INSERT INTO media_names (media_id, name, is_guess) VALUES (?, ?, ?)');
        $count = 0;
        $this->pdo->beginTransaction();
        try {
            foreach ($namesByUuid as $uuid => $names) {
                $find->execute([$uuid]);
                $mediaId = $find->fetchColumn() ?: throw new InvalidArgumentException("Media $uuid does not exist.");
                $delete->execute([$mediaId]);
                foreach ($names as [$name, $isGuess]) {
                    $insert->execute([$mediaId, $name, $isGuess ? 1 : 0]);
                    $count++;
                }
            }
            $this->activityLog->record($ctx, 'media.set_other_names', 'media', null, ['photos' => count($namesByUuid), 'names' => $count]);
            $this->pdo->commit();
        } catch (Throwable $error) {
            $this->pdo->rollBack();
            throw $error;
        }
        return $count;
    }

    public const MAXIMUM_SITE_TITLE_LENGTH = 200;

    /** Sets (or, with an empty string, clears) the title shown with this photo on the public site. */
    public function setSiteTitle(UserContext $ctx, int $mediaId, string $title): void
    {
        $title = trim(preg_replace('/\s+/u', ' ', $title) ?? '');
        if (mb_strlen($title) > self::MAXIMUM_SITE_TITLE_LENGTH) {
            throw new InvalidArgumentException('The title can be at most ' . self::MAXIMUM_SITE_TITLE_LENGTH . ' characters.');
        }
        $find = $this->pdo->prepare('SELECT 1 FROM media WHERE id = ?');
        $find->execute([$mediaId]);
        if (!$find->fetchColumn()) {
            throw new InvalidArgumentException("Media $mediaId does not exist.");
        }
        $this->pdo->prepare('UPDATE media SET site_title = ? WHERE id = ?')->execute([$title, $mediaId]);
        $this->activityLog->record($ctx, 'media.set_site_title', 'media', $mediaId, ['title' => $title]);
    }

    /**
     * Records a picture uploaded in the admin (its files are already stored).
     *
     * @param array{uuid:string,year:int,taken_at:string,width:int,height:int,original_key:string,original_bytes:int,original_filename:string,site_title:string} $photo
     * @param string[] $peopleSlugs the family members in the picture
     * @return int the new media id
     */
    public function createUploadedPhoto(UserContext $ctx, array $photo, array $peopleSlugs): int
    {
        return $this->createUploadedMedia($ctx, $photo + ['kind' => 'photo', 'duration_seconds' => null], $peopleSlugs);
    }

    /**
     * Records a photo or video that did not come from the Photos library (its
     * files are already stored). $media is as for createUploadedPhoto(), plus
     * 'kind' ('photo' or 'video') and 'duration_seconds' (videos).
     *
     * @param string[] $peopleSlugs the family members in it
     * @return int the new media id
     */
    public function createUploadedMedia(UserContext $ctx, array $media, array $peopleSlugs): int
    {
        $photo = $media;
        if (!in_array($photo['kind'], ['photo', 'video'], true)) {
            throw new InvalidArgumentException("Unknown kind '{$photo['kind']}'.");
        }
        $title = trim(preg_replace('/\s+/u', ' ', $photo['site_title']) ?? '');
        if (mb_strlen($title) > self::MAXIMUM_SITE_TITLE_LENGTH) {
            throw new InvalidArgumentException('The title can be at most ' . self::MAXIMUM_SITE_TITLE_LENGTH . ' characters.');
        }
        $personIdBySlug = $this->getPersonIdsBySlug();
        $peopleSlugs = array_values(array_unique($peopleSlugs));
        foreach ($peopleSlugs as $slug) {
            if (!isset($personIdBySlug[$slug])) {
                throw new InvalidArgumentException("Unknown person '$slug'.");
            }
        }
        $insert = $this->pdo->prepare(
            "INSERT INTO media (photos_uuid, year, kind, source, uploaded_by_user_id, taken_at, width, height, duration_seconds,
                original_key, original_bytes, original_filename, site_title, face_count, aesthetic_score, curation_score)
             VALUES (?, ?, ?, 'upload', ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)"
        );
        $insertPerson = $this->pdo->prepare('INSERT INTO media_people (media_id, person_id) VALUES (?, ?)');
        $this->pdo->beginTransaction();
        try {
            $insert->execute([
                $photo['uuid'], $photo['year'], $photo['kind'], $ctx->userId, $photo['taken_at'], $photo['width'], $photo['height'],
                $photo['duration_seconds'] ?? null, $photo['original_key'], $photo['original_bytes'], mb_substr($photo['original_filename'], 0, 255), $title, count($peopleSlugs),
                (float) ($photo['aesthetic_score'] ?? 0), (float) ($photo['curation_score'] ?? 0),
            ]);
            $mediaId = (int) $this->pdo->lastInsertId();
            foreach ($peopleSlugs as $slug) {
                $insertPerson->execute([$mediaId, $personIdBySlug[$slug]]);
            }
            $this->activityLog->record($ctx, 'media.upload', 'media', $mediaId,
                ['year' => $photo['year'], 'filename' => $photo['original_filename'], 'people' => $peopleSlugs]);
            $this->pdo->commit();
        } catch (Throwable $error) {
            $this->pdo->rollBack();
            throw $error;
        }
        return $mediaId;
    }

    /** The shortest part of a video that can be kept, in seconds. */
    public const MINIMUM_TRIMMED_SECONDS = 1.0;

    /**
     * Sets where the site starts and stops playing a video (seconds from the
     * beginning; null = the beginning / the end). Applies in every section.
     */
    public function setVideoTrim(UserContext $ctx, int $mediaId, ?float $start, ?float $end): void
    {
        $find = $this->pdo->prepare('SELECT kind, duration_seconds FROM media WHERE id = ?');
        $find->execute([$mediaId]);
        $media = $find->fetch();
        if (!$media) {
            throw new InvalidArgumentException("Media $mediaId does not exist.");
        }
        if ($media['kind'] !== 'video') {
            throw new InvalidArgumentException('Only videos can be trimmed.');
        }
        [$start, $end] = self::checkTrim($start, $end, (float) $media['duration_seconds']);
        $this->pdo->prepare('UPDATE media SET play_start = ?, play_end = ? WHERE id = ?')->execute([$start, $end, $mediaId]);
        $this->activityLog->record($ctx, 'media.set_trim', 'media', $mediaId, ['start' => $start, 'end' => $end]);
    }

    /**
     * Validates a trim against the video's length. A start of 0 and an end at
     * the very end mean "no trim" and come back as null.
     *
     * @return array{0:?float,1:?float}
     * @throws InvalidArgumentException
     */
    public static function checkTrim(?float $start, ?float $end, float $duration): array
    {
        if (($start !== null && $start < 0) || ($end !== null && $end < 0)) {
            throw new InvalidArgumentException('Times cannot be negative.');
        }
        if ($start !== null && $start <= 0.05) {
            $start = null;
        }
        if ($end !== null && $duration > 0 && $end >= $duration - 0.05) {
            $end = null;
        }
        if ($duration > 0 && $start !== null && $start >= $duration) {
            throw new InvalidArgumentException('The start is after the end of the video (' . round($duration, 1) . ' s).');
        }
        if (($end ?? $duration) - ($start ?? 0) < self::MINIMUM_TRIMMED_SECONDS) {
            throw new InvalidArgumentException('Keep at least ' . self::MINIMUM_TRIMMED_SECONDS . ' second between the start and the end.');
        }
        return [$start === null ? null : round($start, 2), $end === null ? null : round($end, 2)];
    }

    /** "1:05.5", "65.5" or "" → seconds (null for empty). */
    public static function parseTime(string $text): ?float
    {
        $text = trim($text);
        if ($text === '') {
            return null;
        }
        if (preg_match('/^(\d+):([0-5]?\d(?:\.\d+)?)$/', $text, $m)) {
            return (int) $m[1] * 60 + (float) $m[2];
        }
        if (is_numeric($text)) {
            return (float) $text;
        }
        throw new InvalidArgumentException("'$text' is not a time. Use seconds (e.g. 12.5) or minutes:seconds (e.g. 1:05).");
    }

    public function findMediaIdByUuid(string $uuid): ?int
    {
        $find = $this->pdo->prepare('SELECT id FROM media WHERE photos_uuid = ?');
        $find->execute([$uuid]);
        $id = $find->fetchColumn();
        return $id === false ? null : (int) $id;
    }

    /** @return int[] years that have media, newest first */
    public function listYearsWithMedia(): array
    {
        return array_map('intval', $this->pdo->query('SELECT DISTINCT year FROM media ORDER BY year DESC')->fetchAll(PDO::FETCH_COLUMN));
    }

    /** @return array<string,int> */
    private function getPersonIdsBySlug(): array
    {
        return array_map('intval', $this->pdo->query('SELECT slug, id FROM people')->fetchAll(PDO::FETCH_KEY_PAIR));
    }
}
