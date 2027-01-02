<?php
declare(strict_types=1);

/** The ordered "best of" list for each year and category. */
class SelectionManagement
{
    /** A candidate must be this far (in time) from every other auto-picked item. */
    public const AUTO_PICK_MINIMUM_GAP_SECONDS = 120;
    /** How many items a section may hold, and how many of them auto-pick chooses. */
    public const MAXIMUM_SELECTED_PER_CATEGORY = 400;
    public const AUTO_PICK_LIMIT = 100;

    /** How candidates are ranked: Apple's aesthetic score plus half its curation score. */
    private const RANK_SCORE_SQL = '(m.aesthetic_score + 0.5 * m.curation_score)';

    /**
     * SQL condition (on alias m): the item is in the Family selection of its year.
     * Such an item is never shown again in a person's category.
     */
    private const IN_FAMILY_SELECTION_SQL =
        'EXISTS (SELECT 1 FROM selections fs JOIN categories fc ON fc.id = fs.category_id
                  WHERE fs.media_id = m.id AND fs.year = m.year AND fc.type = \'family\')';

    /**
     * SQL condition (on alias m): a video from Photos that was also added by hand
     * as a named copy (same recording time and length). The named copy is used instead.
     */
    private const HAS_NAMED_COPY_SQL =
        "(m.kind = 'video' AND m.source = 'photos' AND EXISTS (SELECT 1 FROM media d
            WHERE d.source = 'upload' AND d.kind = 'video' AND d.year = m.year AND d.taken_at = m.taken_at
              AND ABS(COALESCE(d.duration_seconds, 0) - COALESCE(m.duration_seconds, 0)) < 1))";

    /** SQL (on alias m): 1 when every family member of that year (born by then) is tagged. Family items with everyone go first. */
    private const HAS_EVERYONE_SQL = '((SELECT COUNT(*) FROM media_people mp WHERE mp.media_id = m.id)
        >= (SELECT COUNT(*) FROM people p WHERE p.first_year IS NULL OR p.first_year <= m.year))';

    private const MEDIA_COLUMNS_SQL =
        "m.id, m.photos_uuid, m.year, m.kind, m.taken_at, m.width, m.height, m.duration_seconds, m.place, m.folder, m.original_key, m.site_title, m.play_start, m.play_end, m.image_hash,
         m.aesthetic_score, m.curation_score,
         (SELECT GROUP_CONCAT(p.slug ORDER BY p.sort_order) FROM media_people mp JOIN people p ON p.id = mp.person_id
           WHERE mp.media_id = m.id) AS people_slugs,
         (SELECT GROUP_CONCAT(n.name ORDER BY n.is_guess, n.name SEPARATOR ', ') FROM media_names n WHERE n.media_id = m.id) AS other_names,
         (SELECT GROUP_CONCAT(CONCAT(p.slug, ':', mp.face_x, ':', mp.face_y)) FROM media_people mp JOIN people p ON p.id = mp.person_id
           WHERE mp.media_id = m.id AND mp.face_x IS NOT NULL AND mp.face_y IS NOT NULL) AS face_positions";

    public function __construct(private PDO $pdo, private ActivityLog $activityLog)
    {
    }

    /**
     * The sections of a year, in menu order: Family, the people, then that year's tags.
     * Without a year: Family and the people only. A person's section starts in their first year.
     */
    public function listCategories(?int $year = null): array
    {
        $statement = $this->pdo->prepare(
            'SELECT c.id, c.slug, c.name, c.person_id, c.type, c.year, c.rule_json FROM categories c
             LEFT JOIN people p ON p.id = c.person_id
             WHERE (c.year IS NULL OR c.year = ?) AND (? IS NULL OR p.first_year IS NULL OR p.first_year <= ?)
               AND c.type <> \'name\'
             ORDER BY c.sort_order, c.id'
        );
        $statement->execute([$year ?? 0, $year, $year]);
        return $statement->fetchAll();
    }

    /** The sections of people who are not one of the five ('name'): their picks for "By person". */
    public function listNameCategories(): array
    {
        return $this->pdo->query(
            "SELECT id, slug, name, person_id, type, year, rule_json FROM categories WHERE type = 'name' ORDER BY name"
        )->fetchAll();
    }

    /** The Photos name a 'name' section is for. */
    public static function nameOfNameCategory(array $category): string
    {
        $rule = json_decode((string) ($category['rule_json'] ?? ''), true);
        return is_array($rule) && is_string($rule['name'] ?? null) ? $rule['name'] : (string) $category['name'];
    }

    public function listPeople(): array
    {
        return $this->pdo->query('SELECT id, slug, name FROM people ORDER BY sort_order')->fetchAll();
    }

    /** A section by its slug; tags are looked up within the given year. */
    public function getCategoryBySlug(string $slug, ?int $year = null): array
    {
        $statement = $this->pdo->prepare(
            'SELECT id, slug, name, person_id, type, year, rule_json FROM categories
             WHERE slug = ? AND (year IS NULL OR year = ?) ORDER BY year IS NULL LIMIT 1'
        );
        $statement->execute([$slug, $year ?? 0]);
        $category = $statement->fetch();
        if (!$category) {
            throw new InvalidArgumentException("Unknown category '$slug'");
        }
        return $category;
    }

    /** @return array<int,int> category id => number of selected items, for one year */
    public function countSelectedByCategory(int $year): array
    {
        $statement = $this->pdo->prepare('SELECT category_id, COUNT(*) FROM selections WHERE year = ? GROUP BY category_id');
        $statement->execute([$year]);
        return array_map('intval', $statement->fetchAll(PDO::FETCH_KEY_PAIR));
    }

    /** Every selected item of the year: media_id, image_hash, category_id, category_name, position. */
    public function listSelectedImageHashes(int $year): array
    {
        $statement = $this->pdo->prepare(
            'SELECT s.media_id, m.image_hash, s.category_id, c.name AS category_name, s.position
             FROM selections s JOIN media m ON m.id = s.media_id JOIN categories c ON c.id = s.category_id
             WHERE s.year = ?
             ORDER BY c.sort_order, s.position'
        );
        $statement->execute([$year]);
        return $statement->fetchAll();
    }

    /** Near-duplicate shots of the year (tools/find_twins.py): media id => the ids of its twins. */
    public function listTwins(int $year): array
    {
        $statement = $this->pdo->prepare('SELECT t.media_id, t.twin_id FROM media_twins t JOIN media m ON m.id = t.media_id WHERE m.year = ?');
        $statement->execute([$year]);
        $twins = [];
        foreach ($statement->fetchAll() as $row) {
            $twins[(int) $row['media_id']][] = (int) $row['twin_id'];
        }
        return $twins;
    }

    /**
     * Photos of the year that the public site may show as "similar photos": those with a near-duplicate,
     * except any that someone took out of a section in the admin and that is in no section now.
     *
     * @return array<int,array> media id => media
     */
    private function listShowableTwins(int $year): array
    {
        $statement = $this->pdo->prepare(
            'SELECT ' . self::MEDIA_COLUMNS_SQL . " FROM media m
             WHERE m.year = ? AND m.kind = 'photo' AND EXISTS (SELECT 1 FROM media_twins t WHERE t.media_id = m.id)
               AND (EXISTS (SELECT 1 FROM selections s WHERE s.media_id = m.id)
                    OR m.id NOT IN (SELECT a.entity_id FROM activity_log a
                                    WHERE a.action = 'selection.remove' AND a.user_id IS NOT NULL AND a.entity_id IS NOT NULL))"
        );
        $statement->execute([$year]);
        return array_column($statement->fetchAll(), null, 'id');
    }

    /** Selected media for a year + category, in display order. */
    public function listSelectedMedia(int $year, int $categoryId): array
    {
        $statement = $this->pdo->prepare(
            'SELECT ' . self::MEDIA_COLUMNS_SQL . ', s.position,
                    s.wide_fit, s.wide_scale, s.wide_center_x, s.wide_center_y, s.wide_max_crop,
                    s.narrow_fit, s.narrow_scale, s.narrow_center_x, s.narrow_center_y, s.narrow_max_crop
             FROM selections s JOIN media m ON m.id = s.media_id
             WHERE s.year = ? AND s.category_id = ?
             ORDER BY s.position, s.id'
        );
        $statement->execute([$year, $categoryId]);
        return $statement->fetchAll();
    }

    /**
     * Media of the year that is not selected for the category. Media showing
     * the category's person (for the family category: every person) comes
     * first, then everything else; best first within each group.
     * $eligibleOnly drops the "everything else" group. For a person's category,
     * items in the Family selection are left out.
     */
    /** Candidates for a category: eligible ones first; $videosOnly lists every video of the year, eligible or not. */
    public function listCandidateMedia(int $year, array $category, bool $eligibleOnly, bool $videosOnly = false): array
    {
        $parameters = ['year' => $year, 'category_id' => $category['id'], 'eligible_only' => $eligibleOnly ? 1 : 0];
        $eligibility = $this->eligibilitySql($category, $parameters);
        $statement = $this->pdo->prepare(
            'SELECT * FROM (
                SELECT ' . self::MEDIA_COLUMNS_SQL . ', ' . self::RANK_SCORE_SQL . ' AS score, (' . $eligibility . ') AS is_eligible, ' . self::HAS_EVERYONE_SQL . ' AS has_everyone
                FROM media m
                WHERE m.year = :year AND NOT ' . self::HAS_NAMED_COPY_SQL . ($videosOnly ? " AND m.kind = 'video'" : '')
                  . ($category['type'] !== 'tag' ? ' AND m.tag_only = 0' : '') . '
                  AND NOT EXISTS (SELECT 1 FROM selections s WHERE s.media_id = m.id AND s.year = m.year AND s.category_id = :category_id)
                  ' . ($category['type'] === 'person' ? 'AND NOT ' . self::IN_FAMILY_SELECTION_SQL : '') . '
             ) candidates
             WHERE is_eligible = 1 OR :eligible_only = 0
             ORDER BY is_eligible DESC, has_everyone DESC, score DESC, taken_at'
        );
        $statement->execute($parameters);
        return $statement->fetchAll();
    }

    public function addMediaToSelection(UserContext $ctx, int $year, int $categoryId, int $mediaId): void
    {
        $this->assertMediaBelongsToYear($mediaId, $year);
        $selectedCount = $this->countSelectedByCategory($year)[$categoryId] ?? 0;
        if ($selectedCount >= self::MAXIMUM_SELECTED_PER_CATEGORY && !$this->isMediaSelected($year, $categoryId, $mediaId)) {
            throw new InvalidArgumentException('This category already has ' . self::MAXIMUM_SELECTED_PER_CATEGORY . ' items for ' . $year . '. Remove one before adding another.');
        }
        $categoryType = $this->getCategoryType($categoryId);
        $isFamilyCategory = $categoryType === 'family';
        // Only a person's section skips Family items; tags may share them.
        if ($categoryType === 'person' && $this->isMediaInFamilySelection($year, $mediaId)) {
            throw new InvalidArgumentException('This item is already in the Family selection, so it is not repeated in a person\'s section.');
        }
        $next = $this->pdo->prepare('SELECT COALESCE(MAX(position), 0) + 1 FROM selections WHERE year = ? AND category_id = ?');
        $next->execute([$year, $categoryId]);
        $statement = $this->pdo->prepare('INSERT IGNORE INTO selections (year, category_id, media_id, position) VALUES (?, ?, ?, ?)');
        $this->pdo->beginTransaction();
        try {
            $statement->execute([$year, $categoryId, $mediaId, (int) $next->fetchColumn()]);
            $this->putVideosBeforePhotos($year, $categoryId);
            $removedFromPeople = $isFamilyCategory ? $this->removeFromPersonCategories($year, [$mediaId]) : 0;
            $this->activityLog->record($ctx, 'selection.add', 'media', $mediaId,
                ['year' => $year, 'category_id' => $categoryId, 'removed_from_person_categories' => $removedFromPeople]);
            $this->pdo->commit();
        } catch (Throwable $error) {
            $this->pdo->rollBack();
            throw $error;
        }
    }

    public function removeMediaFromSelection(UserContext $ctx, int $year, int $categoryId, int $mediaId): void
    {
        $statement = $this->pdo->prepare('DELETE FROM selections WHERE year = ? AND category_id = ? AND media_id = ?');
        $statement->execute([$year, $categoryId, $mediaId]);
        $this->activityLog->record($ctx, 'selection.remove', 'media', $mediaId, ['year' => $year, 'category_id' => $categoryId]);
    }

    /**
     * Where an item taken at $takenAt belongs by date. A video goes among the
     * section's videos (which come before its photos): just before the first video
     * taken later, or else just before the first photo. A photo goes among the
     * photos: just before the first photo taken later, or else at the end. Never
     * before the second place: the first item is the section's chosen opener.
     */
    public function positionByDate(int $year, int $categoryId, string $takenAt, string $kind = 'video'): int
    {
        $selected = $this->listSelectedMedia($year, $categoryId);
        foreach ($selected as $index => $media) {
            if ($index === 0) {
                continue;
            }
            $isLater = $media['taken_at'] > $takenAt;
            if ($kind === 'video' ? ($media['kind'] !== 'video' || $isLater) : ($media['kind'] !== 'video' && $isLater)) {
                return $index + 1;
            }
        }
        return count($selected) + 1;
    }

    /**
     * Videos are shown before photos (they are more engaging). Moves every
     * selected video ahead of the photos, keeping each group's own order.
     *
     * @return bool whether anything moved
     */
    public function putVideosBeforePhotos(int $year, int $categoryId): bool
    {
        $selected = $this->listSelectedMedia($year, $categoryId);
        $videos = array_values(array_filter($selected, fn (array $m) => $m['kind'] === 'video'));
        $photos = array_values(array_filter($selected, fn (array $m) => $m['kind'] !== 'video'));
        $order = array_merge($videos, $photos);
        if (array_column($order, 'id') === array_column($selected, 'id')) {
            return false;
        }
        $update = $this->pdo->prepare('UPDATE selections SET position = ? WHERE year = ? AND category_id = ? AND media_id = ?');
        foreach ($order as $index => $media) {
            $update->execute([$index + 1, $year, $categoryId, (int) $media['id']]);
        }
        return true;
    }

    /** Adds the item (if it is not selected yet) and moves it to the given place (1 = first). */
    public function addMediaToSelectionAt(UserContext $ctx, int $year, int $categoryId, int $mediaId, int $position): void
    {
        $this->addMediaToSelection($ctx, $year, $categoryId, $mediaId);   // lands at the end when new
        $order = array_map('intval', array_column($this->listSelectedMedia($year, $categoryId), 'id'));
        $order = array_values(array_diff($order, [$mediaId]));
        array_splice($order, max(0, min($position - 1, count($order))), 0, [$mediaId]);
        $this->reorderSelection($ctx, $year, $categoryId, $order);
    }

    /**
     * Undoes a removal: puts the item back at the place it had (1 = first),
     * with the positioning it had.
     *
     * @param array{fit:string,scale:float,centerX:float,centerY:float}|null $wide
     * @param array{fit:string,scale:float,centerX:float,centerY:float}|null $narrow
     */
    public function restoreRemovedMedia(UserContext $ctx, int $year, int $categoryId, int $mediaId, int $position, ?array $wide, ?array $narrow): void
    {
        if ($this->isMediaSelected($year, $categoryId, $mediaId)) {
            return; // already back (e.g. undone twice)
        }
        $this->addMediaToSelectionAt($ctx, $year, $categoryId, $mediaId, $position);
        if ($wide !== null || $narrow !== null) {
            $this->setDisplayRules($ctx, $year, $categoryId, $mediaId, $wide, $narrow);
        }
    }

    /**
     * Sets, or with null clears (back to automatic), how a selected item is
     * positioned on wide and on narrow screens. Rules come from DisplayRule::fromInput().
     *
     * @param array{fit:string,scale:float,centerX:float,centerY:float}|null $wide
     * @param array{fit:string,scale:float,centerX:float,centerY:float}|null $narrow
     */
    public function setDisplayRules(UserContext $ctx, int $year, int $categoryId, int $mediaId, ?array $wide, ?array $narrow): void
    {
        if (!$this->isMediaSelected($year, $categoryId, $mediaId)) {
            throw new InvalidArgumentException('That item is no longer in this selection. Reload the page.');
        }
        $statement = $this->pdo->prepare(
            'UPDATE selections SET
                wide_fit = ?, wide_scale = ?, wide_center_x = ?, wide_center_y = ?, wide_max_crop = ?,
                narrow_fit = ?, narrow_scale = ?, narrow_center_x = ?, narrow_center_y = ?, narrow_max_crop = ?
             WHERE year = ? AND category_id = ? AND media_id = ?'
        );
        $statement->execute([
            $wide['fit'] ?? null, $wide['scale'] ?? null, $wide['centerX'] ?? null, $wide['centerY'] ?? null, $wide['maxCrop'] ?? null,
            $narrow['fit'] ?? null, $narrow['scale'] ?? null, $narrow['centerX'] ?? null, $narrow['centerY'] ?? null, $narrow['maxCrop'] ?? null,
            $year, $categoryId, $mediaId,
        ]);
        $this->activityLog->record($ctx, 'selection.set_display', 'media', $mediaId,
            ['year' => $year, 'category_id' => $categoryId, 'wide' => $wide, 'narrow' => $narrow]);
    }

    /**
     * Sets the display order. $orderedMediaIds must be exactly the currently
     * selected media, in the new order.
     *
     * @param int[] $orderedMediaIds
     */
    public function reorderSelection(UserContext $ctx, int $year, int $categoryId, array $orderedMediaIds): void
    {
        $current = array_map('intval', array_column($this->listSelectedMedia($year, $categoryId), 'id'));
        $requested = array_values(array_map('intval', $orderedMediaIds));
        $sortedCurrent = $current;
        $sortedRequested = $requested;
        sort($sortedCurrent);
        sort($sortedRequested);
        if ($sortedCurrent !== $sortedRequested) {
            throw new InvalidArgumentException('The selection changed in another window. Reload the page and try again.');
        }
        $update = $this->pdo->prepare('UPDATE selections SET position = ? WHERE year = ? AND category_id = ? AND media_id = ?');
        $this->pdo->beginTransaction();
        try {
            foreach ($requested as $index => $mediaId) {
                $update->execute([$index + 1, $year, $categoryId, $mediaId]);
            }
            $this->activityLog->record($ctx, 'selection.reorder', 'category', $categoryId, ['year' => $year, 'count' => count($requested)]);
            $this->pdo->commit();
        } catch (Throwable $error) {
            $this->pdo->rollBack();
            throw $error;
        }
    }

    /**
     * Whether someone changed this section in the admin (added, removed, reordered,
     * repositioned) since its last automatic pick or restore.
     */
    public function hasHandEditsSinceAutoPick(int $year, int $categoryId): bool
    {
        $last = $this->pdo->prepare(
            "SELECT COALESCE(MAX(id), 0) FROM activity_log
             WHERE action IN ('selection.auto_pick', 'selection.restore') AND entity_id = ?"
        );
        $last->execute([$categoryId]);
        $statement = $this->pdo->prepare(
            "SELECT 1 FROM activity_log
             WHERE id > ? AND user_id IS NOT NULL AND action LIKE 'selection.%'
               AND (entity_id = ? AND action = 'selection.reorder'
                    OR details LIKE ? OR details LIKE ?)
             LIMIT 1"
        );
        $statement->execute([(int) $last->fetchColumn(), $categoryId,
            '%"category_id":' . $categoryId . ',%', '%"category_id":' . $categoryId . '}%']);
        return (bool) $statement->fetchColumn();
    }

    /**
     * Throws away the category's current selection for the year and replaces it
     * with every eligible video (by date), then the best eligible photos (by date). A person's category
     * skips items in the Family selection; picking Family removes its items from
     * every person's category.
     *
     * @return int how many items were selected
     */
    public function replaceSelectionWithBestCandidates(UserContext $ctx, int $year, array $category, int $limit = self::AUTO_PICK_LIMIT): int
    {
        $parameters = ['year' => $year];
        $statement = $this->pdo->prepare(
            'SELECT m.id, m.kind, m.taken_at, m.place, m.source, m.original_filename, ' . self::RANK_SCORE_SQL . ' AS score, '
            . ($category['type'] === 'family' ? self::HAS_EVERYONE_SQL : '0') . ' AS tier
             FROM media m WHERE m.year = :year AND ' . $this->eligibilitySql($category, $parameters)
            . ($category['type'] === 'person' ? ' AND NOT ' . self::IN_FAMILY_SELECTION_SQL : '')
            . ' AND NOT ' . self::HAS_NAMED_COPY_SQL
        );
        $statement->execute($parameters);
        $chosenIds = SelectionPicker::pickVideosThenBestPhotosForVariety($statement->fetchAll(), $limit, self::AUTO_PICK_MINIMUM_GAP_SECONDS);

        $delete = $this->pdo->prepare('DELETE FROM selections WHERE year = ? AND category_id = ?');
        $insert = $this->pdo->prepare('INSERT INTO selections (year, category_id, media_id, position) VALUES (?, ?, ?, ?)');
        $this->pdo->beginTransaction();
        try {
            $delete->execute([$year, $category['id']]);
            foreach ($chosenIds as $index => $mediaId) {
                $insert->execute([$year, $category['id'], $mediaId, $index + 1]);
            }
            $removedFromPeople = $category['type'] === 'family' ? $this->removeFromPersonCategories($year, $chosenIds) : 0;
            $this->activityLog->record($ctx, 'selection.auto_pick', 'category', (int) $category['id'],
                ['year' => $year, 'count' => count($chosenIds), 'removed_from_person_categories' => $removedFromPeople]);
            $this->pdo->commit();
        } catch (Throwable $error) {
            $this->pdo->rollBack();
            throw $error;
        }
        return count($chosenIds);
    }

    /**
     * Everything the public Astro site needs, in the shape of www/src/data/site-data.json.
     */
    public function buildPublicSiteData(): array
    {
        $years = array_map('intval', $this->pdo->query('SELECT DISTINCT year FROM selections ORDER BY year DESC')->fetchAll(PDO::FETCH_COLUMN));
        $yearEntries = [];
        foreach ($years as $year) {
            $twins = $this->listTwins($year);
            $showableTwins = $this->listShowableTwins($year);
            $familyIds = [];
            $byCategory = [];
            $sections = [];
            $namesByMedia = $this->listOtherNamesOfSelectedMedia($year);
            $namedItems = [];   // media id => its public item, the first time it turns up in a section
            $scoreOf = [];      // media id => Apple's score (RANK_SCORE_SQL), for ordering a person's page
            foreach ($this->listCategories($year) as $category) {
                $personSlug = $category['type'] === 'person' ? $category['slug'] : null;
                $selected = $this->listSelectedMedia($year, (int) $category['id']);
                if ($category['type'] === 'family') {
                    $familyIds = array_fill_keys(array_column($selected, 'id'), true);
                }
                // What is in Family is not repeated in a person's section, not even as a similar photo.
                $others = $personSlug === null ? $showableTwins : array_diff_key($showableTwins, $familyIds);
                $similar = SimilarPhotos::group($selected, $others, $twins);
                $items = [];
                foreach ($selected as $media) {
                    $item = self::toPublicMediaItem($media, $personSlug);
                    foreach ($similar[(int) $media['id']] ?? [] as $twinId) {
                        $item['similar'][] = self::toPublicMediaItem($showableTwins[$twinId], $personSlug);
                    }
                    $items[] = $item;
                    if (isset($namesByMedia[(int) $media['id']]) && !isset($namedItems[(int) $media['id']])) {
                        $namedItems[(int) $media['id']] = $item;
                        $scoreOf[(int) $media['id']] = self::rankScore($media);
                    }
                }
                $byCategory[$category['slug']] = $items;
                // The menu lists only sections that have something in them (Family always).
                if ($items || $category['type'] === 'family') {
                    $sections[] = ['slug' => $category['slug'], 'name' => $category['name'], 'type' => $category['type']];
                }
            }
            // Photos picked for someone's own page ('name' sections) join the ones of them already in a section.
            foreach ($this->listNameCategories() as $nameCategory) {
                $name = self::nameOfNameCategory($nameCategory);
                foreach ($this->listSelectedMedia($year, (int) $nameCategory['id']) as $media) {
                    $mediaId = (int) $media['id'];
                    if (!isset($namesByMedia[$mediaId])) {
                        continue;   // not with one of the five, or no longer named
                    }
                    if (!isset($namedItems[$mediaId])) {
                        $namedItems[$mediaId] = self::toPublicMediaItem($media, null);
                        $scoreOf[$mediaId] = self::rankScore($media);
                    }
                    if (!in_array($name, $namesByMedia[$mediaId], true)) {
                        $namesByMedia[$mediaId][] = $name;
                    }
                }
            }
            // Everyone else named in the year's photos (see media_names): name => their photos,
            // videos first, then best first by Apple's scores (the site sorts the same way across years).
            $named = [];
            foreach ($namedItems as $mediaId => $item) {
                $item['score'] = $scoreOf[$mediaId] ?? 0.0;
                foreach ($namesByMedia[$mediaId] as $name) {
                    $named[$name][] = $item;
                }
            }
            foreach ($named as &$list) {
                usort($list, [self::class, 'compareForPersonPage']);
            }
            unset($list);
            ksort($named);
            $yearEntries[] = ['year' => $year, 'sections' => $sections, 'categories' => $byCategory, 'named' => $named];
        }
        return [
            'generatedAt' => gmdate('Y-m-d\TH:i:s\Z'),
            'people' => array_map(fn (array $p) => ['slug' => $p['slug'], 'name' => $p['name']], $this->listPeople()),
            'years' => $yearEntries,
            // The people besides the five listed under "By person": the ones with a 'name' section.
            'byPerson' => array_map(fn (array $c) => self::nameOfNameCategory($c), $this->listNameCategories()),
        ];
    }

    /** media id => the other people named in it (media_names), for the year's selected media that show one of the five. */
    private function listOtherNamesOfSelectedMedia(int $year): array
    {
        $statement = $this->pdo->prepare(
            'SELECT DISTINCT mn.media_id, mn.name FROM media_names mn
             JOIN selections s ON s.media_id = mn.media_id AND s.year = ?
             WHERE EXISTS (SELECT 1 FROM media_people mp WHERE mp.media_id = mn.media_id)   -- with one of the five
             ORDER BY mn.name'
        );
        $statement->execute([$year]);
        $names = [];
        foreach ($statement->fetchAll() as $row) {
            $names[(int) $row['media_id']][] = $row['name'];
        }
        return $names;
    }

    /** Apple's score of a media row, as RANK_SCORE_SQL computes it, rounded for the site data. */
    private static function rankScore(array $media): float
    {
        return round((float) ($media['aesthetic_score'] ?? 0) + 0.5 * (float) ($media['curation_score'] ?? 0), 4);
    }

    /** A person's page: videos first, then the best photos by score, then the earlier one. */
    private static function compareForPersonPage(array $a, array $b): int
    {
        return [$b['kind'] === 'video', $b['score'] ?? 0, (string) ($a['takenAt'] ?? '')]
            <=> [$a['kind'] === 'video', $a['score'] ?? 0, (string) ($b['takenAt'] ?? '')];
    }

    private static function toPublicMediaItem(array $media, ?string $personSlug): array
    {
        $year = (int) $media['year'];
        $uuid = $media['photos_uuid'];
        $folder = MediaPaths::folderOf($media);
        $item = [
            'uuid' => $uuid,
            'kind' => $media['kind'],
            'width' => (int) $media['width'],
            'height' => (int) $media['height'],
            'src' => MediaPaths::displayPath($folder, $uuid, $media['kind']),
            'thumb' => MediaPaths::thumbnailPath($folder, $uuid),
            'original' => $media['original_key'],
            'title' => $media['site_title'],
            'takenAt' => str_replace(' ', 'T', $media['taken_at']),
            'people' => $media['people_slugs'] ? explode(',', $media['people_slugs']) : [],
        ];
        $faces = FocalPoint::parseFacePositions($media['face_positions'] ?? null);
        $focus = FocalPoint::forCategory($faces, $personSlug);
        if ($focus !== null) {
            $item['focus'] = $focus;
            $item['keep'] = FocalPoint::keepBoxForCategory($faces, $personSlug);
        }
        // Positioning set by hand in the admin wins over the automatic centering.
        foreach (DisplayRule::VIEWPORTS as $viewport) {
            $rule = DisplayRule::fromSelectionRow($media, $viewport);
            if ($rule !== null) {
                $item['display'][$viewport] = $rule;
            }
        }
        if ($media['kind'] === 'video') {
            if ($media['play_start'] !== null) {
                $item['start'] = (float) $media['play_start'];
            }
            if ($media['play_end'] !== null) {
                $item['end'] = (float) $media['play_end'];
            }
            $item['poster'] = MediaPaths::posterPath($folder, $uuid);
            $item['duration'] = (float) $media['duration_seconds'];
        }
        return $item;
    }

    /** SQL condition (on alias m) for "this media belongs in this category"; adds its parameters. */
    private function eligibilitySql(array $category, array &$parameters): string
    {
        // Tag-only media (e.g. every photo of a trip, not just favorites) belong to tags alone.
        if ($category['type'] === 'family') {
            return '(m.tag_only = 0 AND (SELECT COUNT(*) FROM media_people mp WHERE mp.media_id = m.id) >= 2)';
        }
        if ($category['type'] === 'tag') {
            return TagRule::toSql(TagRule::parse($category['rule_json'] ?? null), $parameters);
        }
        if ($category['type'] === 'name') {
            // Their page shows them with at least one of the five.
            $parameters['name'] = self::nameOfNameCategory($category);
            return '(EXISTS (SELECT 1 FROM media_names mn WHERE mn.media_id = m.id AND mn.name = :name)
                AND EXISTS (SELECT 1 FROM media_people mp WHERE mp.media_id = m.id))';
        }
        $parameters['person_id'] = (int) $category['person_id'];
        return '(m.tag_only = 0 AND EXISTS (SELECT 1 FROM media_people mp WHERE mp.media_id = m.id AND mp.person_id = :person_id))';
    }

    private function isFamilyCategory(int $categoryId): bool
    {
        return $this->getCategoryType($categoryId) === 'family';
    }

    private function getCategoryType(int $categoryId): string
    {
        $statement = $this->pdo->prepare('SELECT type FROM categories WHERE id = ?');
        $statement->execute([$categoryId]);
        $row = $statement->fetch();
        if (!$row) {
            throw new InvalidArgumentException("Unknown category $categoryId");
        }
        return $row['type'];
    }

    private function isMediaInFamilySelection(int $year, int $mediaId): bool
    {
        $statement = $this->pdo->prepare(
            'SELECT 1 FROM selections s JOIN categories c ON c.id = s.category_id
             WHERE s.year = ? AND s.media_id = ? AND c.type = \'family\''
        );
        $statement->execute([$year, $mediaId]);
        return (bool) $statement->fetchColumn();
    }

    /**
     * Takes the items out of every person's category for the year.
     *
     * @param int[] $mediaIds
     * @return int how many selections were removed
     */
    private function removeFromPersonCategories(int $year, array $mediaIds): int
    {
        if (!$mediaIds) {
            return 0;
        }
        $placeholders = implode(',', array_fill(0, count($mediaIds), '?'));
        $statement = $this->pdo->prepare(
            "DELETE s FROM selections s JOIN categories c ON c.id = s.category_id
             WHERE s.year = ? AND c.type = 'person' AND s.media_id IN ($placeholders)"
        );
        $statement->execute([$year, ...array_map('intval', $mediaIds)]);
        return $statement->rowCount();
    }

    private function isMediaSelected(int $year, int $categoryId, int $mediaId): bool
    {
        $statement = $this->pdo->prepare('SELECT 1 FROM selections WHERE year = ? AND category_id = ? AND media_id = ?');
        $statement->execute([$year, $categoryId, $mediaId]);
        return (bool) $statement->fetchColumn();
    }

    private function assertMediaBelongsToYear(int $mediaId, int $year): void
    {
        $statement = $this->pdo->prepare('SELECT 1 FROM media WHERE id = ? AND year = ?');
        $statement->execute([$mediaId, $year]);
        if (!$statement->fetchColumn()) {
            throw new InvalidArgumentException("Media $mediaId is not a $year item.");
        }
    }
}
