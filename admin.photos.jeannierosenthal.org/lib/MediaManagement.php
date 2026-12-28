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
