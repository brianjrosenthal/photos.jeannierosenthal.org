<?php
declare(strict_types=1);

/**
 * Renders the selection board (selected items + candidates). Used by the page
 * and by the AJAX endpoints, which return this same fragment after each change.
 */
class SelectionUIManager
{
    public const POOL_ELIGIBLE = 'eligible';
    public const POOL_ALL = 'all';
    /** Every video of the year, whoever is in it (e.g. to add a video with only one of you to Family). */
    public const POOL_VIDEOS = 'videos';

    public function __construct(private SelectionManagement $selections, private string $mediaBaseUrl)
    {
    }

    public static function normalizePool(?string $pool): string
    {
        // Candidates are those showing the category's people, unless all favorites are asked for.
        return in_array($pool, [self::POOL_ALL, self::POOL_VIDEOS], true) ? $pool : self::POOL_ELIGIBLE;
    }

    public function renderBoard(int $year, array $category, string $pool): string
    {
        $selected = $this->selections->listSelectedMedia($year, (int) $category['id']);
        $candidates = $this->selections->listCandidateMedia($year, $category, $pool === self::POOL_ELIGIBLE, $pool === self::POOL_VIDEOS);
        $eligibleDescription = match ($category['type']) {
            'family' => 'with at least two of you (all five first)',
            'tag' => 'that match the ' . $category['name'] . ' rule (' . self::describeTagRule($category) . ')',
            default => 'with ' . $category['name'],
        };
        $duplicates = self::findNearDuplicates($candidates, $this->selections->listSelectedImageHashes($year), (int) $category['id'], $this->selections->listTwins($year));
        $poolUrl = fn (string $p) => '/selections/index.php?' . http_build_query(['year' => $year, 'category' => $category['slug'], 'pool' => $p]);

        ob_start(); ?>
<section class="board-section">
  <h2>Selected <span class="count"><?= count($selected) ?></span></h2>
  <p class="hint">Shown on the site in this order. Drag to reorder; × removes. Click a picture to enlarge, its title to edit it, “Position” to change how it is cropped, or “Trim” to cut the start or end of a video. Videos are always shown before photos.</p>
  <?php if (!$selected): ?>
    <p class="empty">Nothing selected yet. Add from the candidates below, or use “Auto-pick the best”.</p>
  <?php endif; ?>
  <ol class="media-grid selected-grid" id="selected-grid">
    <?php foreach ($selected as $index => $media): ?>
      <?= $this->renderTile($media, 'remove', $index + 1, $category) ?>
    <?php endforeach; ?>
  </ol>
</section>

<section class="board-section">
  <h2>Candidates <span class="count"><?= count($candidates) ?></span></h2>
  <p class="hint">
    <?php if ($pool === self::POOL_ELIGIBLE): ?>
      Only favorites <?= h($eligibleDescription) ?>, best first (Apple’s photo scores). Missing one that Photos did not recognize? <a href="<?= h($poolUrl(self::POOL_ALL)) ?>">Show all <?= $year ?> favorites</a>
      · <a href="<?= h($poolUrl(self::POOL_VIDEOS)) ?>">show all <?= $year ?> videos</a>
    <?php elseif ($pool === self::POOL_VIDEOS): ?>
      All <?= $year ?> videos, whoever is in them: those <?= h($eligibleDescription) ?> first, then the rest, best first within each
      · <a href="<?= h($poolUrl(self::POOL_ELIGIBLE)) ?>">show only favorites <?= h($eligibleDescription) ?></a>
      · <a href="<?= h($poolUrl(self::POOL_ALL)) ?>">show all <?= $year ?> favorites</a>
    <?php else: ?>
      All <?= $year ?> favorites: those <?= h($eligibleDescription) ?> first, then the rest, best first within each (Apple’s photo scores) · <a href="<?= h($poolUrl(self::POOL_ELIGIBLE)) ?>">show only those <?= h($eligibleDescription) ?></a>
      · <a href="<?= h($poolUrl(self::POOL_VIDEOS)) ?>">show only videos</a>
    <?php endif; ?>
    <?php if ($category['type'] === 'person'): ?>
      <br>Items in the Family selection are not listed here: they are not repeated in a person’s section.
    <?php elseif ($category['type'] === 'family'): ?>
      <br>Adding an item to Family takes it out of each person’s section.
    <?php else: ?>
      <br>A tag can share items with Family and the people’s sections.
    <?php endif; ?>
  </p>
  <?php if (!$candidates): ?>
    <p class="empty">No more candidates.</p>
  <?php endif; ?>
  <ul class="media-grid candidate-grid">
    <?php foreach ($candidates as $media): ?>
      <?= $this->renderTile($media, 'add', null, $category, $duplicates[(int) $media['id']] ?? null) ?>
    <?php endforeach; ?>
  </ul>
</section>
<?php
        return ob_get_clean();
    }

    /**
     * For each candidate that looks like an item already selected this year:
     * media id => "Same photo as #3" / "Near-duplicate of #3" (this section) or
     * "… of one in Family" (another section). Matches in this section come first.
     * $twins (media id => ids) are other shots of the same moment, which the image hash does not catch.
     */
    public static function findNearDuplicates(array $candidates, array $selectedHashes, int $categoryId, array $twins = []): array
    {
        $here = $elsewhere = [];
        foreach ($selectedHashes as $row) {
            if ((int) $row['category_id'] === $categoryId) {
                $here['#' . $row['position']] = ['id' => (int) $row['media_id'], 'hash' => $row['image_hash']];
            } else {
                $elsewhere['one in ' . $row['category_name'] . ' #' . $row['position']] = ['id' => (int) $row['media_id'], 'hash' => $row['image_hash']];
            }
        }
        $labels = [];
        foreach ($candidates as $media) {
            $id = (int) $media['id'];
            // The very same item selected in another section is not a duplicate.
            $hashesOf = fn (array $group) => array_map(fn ($item) => $item['id'] === $id ? null : $item['hash'], $group);
            $match = null;
            foreach ([$here, $elsewhere] as $group) {
                $match ??= ImageHash::nearestDuplicate($media['image_hash'] ?? null, $hashesOf($group));
                foreach ($match === null ? $group : [] as $name => $item) {
                    if (in_array($item['id'], $twins[$id] ?? [], true)) {
                        $match = [$name, ImageHash::NEAR_DUPLICATE_DISTANCE];
                        break;
                    }
                }
            }
            if ($match !== null) {
                [$what, $distance] = $match;
                $what = preg_replace('/^(one in .*) #\d+$/', '$1', (string) $what);
                $labels[$id] = ($distance <= 3 ? 'Same photo as ' : 'Near-duplicate of ') . $what;
            }
        }
        return $labels;
    }

    /**
     * For the position editor: the item's size, and per viewport the automatic
     * rule and the rule set by hand (null when automatic).
     */
    private function describePositioning(array $media, array $category): array
    {
        $faces = FocalPoint::parseFacePositions($media['face_positions'] ?? null);
        $personSlug = $category['type'] === 'person' ? $category['slug'] : null;
        $focus = FocalPoint::forCategory($faces, $personSlug);
        $keepBox = FocalPoint::keepBoxForCategory($faces, $personSlug);
        $positioning = ['width' => (int) $media['width'], 'height' => (int) $media['height'], 'isCustom' => false];
        foreach (DisplayRule::VIEWPORTS as $viewport) {
            $custom = DisplayRule::fromSelectionRow($media, $viewport);
            $positioning[$viewport] = [
                'automatic' => DisplayRule::automatic($viewport, (int) $media['width'], (int) $media['height'], $focus, $keepBox),
                'custom' => $custom,
            ];
            $positioning['isCustom'] = $positioning['isCustom'] || $custom !== null;
        }
        return $positioning;
    }

    /** "Mar 20 – Apr 3, Mar 12 – 14; names containing cello" */
    public static function describeTagRule(array $category): string
    {
        try {
            $rule = TagRule::parse($category['rule_json'] ?? null);
        } catch (InvalidArgumentException) {
            return 'rule not readable';
        }
        $parts = array_map(function (array $range) {
            [$from, $to] = array_map('strtotime', $range);
            return $range[0] === $range[1] ? date('M j', $from)
                : (date('M', $from) === date('M', $to) ? date('M j', $from) . '–' . date('j', $to) : date('M j', $from) . ' – ' . date('M j', $to));
        }, $rule['dates']);
        if ($rule['filenames']) {
            $parts[] = 'file names containing ' . implode(', ', $rule['filenames']);
        }
        if ($rule['places']) {
            $parts[] = 'taken at ' . implode(', ', $rule['places']);
        }
        if ($rule['uuids']) {
            $parts[] = count($rule['uuids']) . ' chosen photos';
        }
        return $parts ? implode('; ', $parts) : 'no rule';
    }

    /** "Trim: whole video" or "Trim: 0:05 – 0:32". */
    private static function describeTrim(array $media): string
    {
        if ($media['play_start'] === null && $media['play_end'] === null) {
            return 'Trim: whole video';
        }
        $format = fn (float $s) => sprintf('%d:%02d', intdiv((int) floor($s), 60), (int) floor($s) % 60);
        return 'Trim: ' . $format((float) ($media['play_start'] ?? 0)) . ' – ' . $format((float) ($media['play_end'] ?? $media['duration_seconds']));
    }

    /** "Lilly, Judy Rosenthal": the five of the family, then everyone else who is named. */
    public static function describePeople(array $media): string
    {
        $names = array_filter([str_replace(',', ', ', ucwords((string) $media['people_slugs'], ',')), (string) ($media['other_names'] ?? '')]);
        return implode(', ', $names) ?: 'no family tagged';
    }

    private function renderTile(array $media, string $action, ?int $position, array $category, ?string $duplicateOf = null): string
    {
        $uuid = $media['photos_uuid'];
        $folder = MediaPaths::folderOf($media);
        $thumb = $this->mediaBaseUrl . '/' . MediaPaths::thumbnailPath($folder, $uuid);
        $full = $this->mediaBaseUrl . '/' . MediaPaths::displayPath($folder, $uuid, $media['kind']);
        $people = self::describePeople($media);
        $date = date('M j', strtotime($media['taken_at']));
        $isVideo = $media['kind'] === 'video';
        $positioning = $action === 'remove' ? $this->describePositioning($media, $category) : null;

        ob_start(); ?>
<li class="tile<?= $duplicateOf !== null ? ' is-duplicate' : '' ?>" data-media-id="<?= (int) $media['id'] ?>" <?= $action === 'remove' ? 'draggable="true"' : '' ?>>
  <button type="button" class="tile-image" data-preview="<?= h($full) ?>" data-kind="<?= h($media['kind']) ?>" data-original="<?= h($this->mediaBaseUrl . '/' . $media['original_key']) ?>" title="<?= h($people) ?>">
    <img src="<?= h($thumb) ?>" alt="" loading="lazy" draggable="false">
    <?php if ($duplicateOf !== null): ?><span class="duplicate-badge"><?= h($duplicateOf) ?></span><?php endif; ?>
    <?php if ($isVideo): ?><span class="badge">▶ <?= (int) round((float) $media['duration_seconds']) ?>s</span><?php endif; ?>
  </button>
  <?php if ($position !== null): ?><button type="button" class="position" data-position="<?= $position ?>" title="Move to another position">#<?= $position ?></button><?php endif; ?>
  <button type="button" class="tile-title<?= $media['site_title'] === '' ? ' is-empty' : '' ?>" data-title="<?= h($media['site_title']) ?>"
          title="Title shown with this photo on the site (same in every category)"><?= $media['site_title'] === '' ? 'Add title' : h($media['site_title']) ?></button>
  <?php if ($isVideo): ?>
  <button type="button" class="tile-trim<?= $media['play_start'] !== null || $media['play_end'] !== null ? ' is-custom' : '' ?>"
          data-video="<?= h($full) ?>" data-start="<?= h((string) ($media['play_start'] ?? '')) ?>" data-end="<?= h((string) ($media['play_end'] ?? '')) ?>"
          data-duration="<?= h((string) (float) $media['duration_seconds']) ?>"
          title="Where the site starts and stops playing this video (all sections)"><?= h(self::describeTrim($media)) ?></button>
  <?php endif; ?>
  <?php if ($positioning !== null): ?>
  <button type="button" class="tile-position<?= $positioning['isCustom'] ? ' is-custom' : '' ?>"
          data-positioning="<?= h(json_encode($positioning)) ?>" data-image="<?= h($isVideo ? $this->mediaBaseUrl . '/' . MediaPaths::posterPath($folder, $uuid) : $full) ?>"
          title="How this is cropped and centered on computers and on phones"><?= $positioning['isCustom'] ? 'Position: custom' : 'Position: automatic' ?></button>
  <?php endif; ?>
  <div class="tile-meta">
    <span><?= h($date) ?> · <?= h($people) ?></span>
    <button type="button" class="tile-action tile-<?= $action ?>" data-action="<?= $action ?>"
            aria-label="<?= $action === 'add' ? 'Add to selection' : 'Remove from selection' ?>"><?= $action === 'add' ? '+' : '×' ?></button>
  </div>
</li>
<?php
        return ob_get_clean();
    }
}
