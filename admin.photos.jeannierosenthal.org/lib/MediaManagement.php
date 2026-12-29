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
                original_bytes, original_filename, title, description, place, aesthetic_score, curation_score, face_count)
             VALUES (:photos_uuid, :year, :kind, :taken_at, :width, :height, :duration_seconds, :original_key,
                :original_bytes, :original_filename, :title, :description, :place, :aesthetic_score, :curation_score, :face_count)'
        );
        $update = $this->pdo->prepare(
            'UPDATE media SET year = :year, kind = :kind, taken_at = :taken_at, width = :width, height = :height,
                duration_seconds = :duration_seconds, original_key = :original_key, original_bytes = :original_bytes,
                original_filename = :original_filename, title = :title, description = :description, place = :place,
                aesthetic_score = :aesthetic_score, curation_score = :curation_score, face_count = :face_count
             WHERE photos_uuid = :photos_uuid'
        );
        $deletePeople = $this->pdo->prepare('DELETE FROM media_people WHERE media_id = ?');
        $insertPerson = $this->pdo->prepare('INSERT INTO media_people (media_id, person_id, face_x, face_y) VALUES (?, ?, ?, ?)');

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
            }
            $this->activityLog->record($ctx, 'media.import_manifest', 'media', null, ['created' => $created, 'updated' => $updated]);
            $this->pdo->commit();
        } catch (Throwable $error) {
            $this->pdo->rollBack();
            throw $error;
        }
        return ['created' => $created, 'updated' => $updated];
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
                original_key, original_bytes, original_filename, site_title, face_count)
             VALUES (?, ?, ?, 'upload', ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)"
        );
        $insertPerson = $this->pdo->prepare('INSERT INTO media_people (media_id, person_id) VALUES (?, ?)');
        $this->pdo->beginTransaction();
        try {
            $insert->execute([
                $photo['uuid'], $photo['year'], $photo['kind'], $ctx->userId, $photo['taken_at'], $photo['width'], $photo['height'],
                $photo['duration_seconds'] ?? null, $photo['original_key'], $photo['original_bytes'], mb_substr($photo['original_filename'], 0, 255), $title, count($peopleSlugs),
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
