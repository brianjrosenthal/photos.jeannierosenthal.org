<?php
declare(strict_types=1);
require __DIR__ . '/../lib/web_bootstrap.php';
$ctx = require_logged_in_admin();

$selections = AppServices::selectionManagement();
$years = AppServices::mediaManagement()->listYearsWithMedia();
$categories = null; // per year, below

if (!$years) {
    echo PageLayout::renderHeader('Selections', $ctx);
    echo '<p class="empty">No media has been imported yet. Run <code>php cli/import_manifest.php</code> first.</p>';
    echo PageLayout::renderFooter();
    exit;
}

try {
    $request = SelectionRequest::fromInput([
        'year' => $_GET['year'] ?? $years[0],
        'category' => $_GET['category'] ?? 'family',
        'pool' => $_GET['pool'] ?? null,
    ], $selections);
} catch (InvalidArgumentException $error) {
    set_flash_message('error', $error->getMessage());
    redirect_to('/selections/index.php');
}

$categories = $selections->listCategories($request->year);
$selectedCounts = $selections->countSelectedByCategory($request->year);
$linkTo = fn (int $year, string $slug) => '/selections/index.php?' . http_build_query(['year' => $year, 'category' => $slug]);

echo PageLayout::renderHeader($request->category['name'] . ' ' . $request->year, $ctx);
?>
<div class="selection-toolbar">
  <nav class="year-tabs" aria-label="Year">
    <?php foreach ($years as $year): ?>
      <a href="<?= h($linkTo($year, $request->category['type'] === 'tag' ? 'family' : $request->category['slug'])) ?>" class="<?= $year === $request->year ? 'current' : '' ?>"><?= $year ?></a>
    <?php endforeach; ?>
  </nav>
  <nav class="category-tabs" aria-label="Category">
    <?php foreach ($categories as $category): ?>
      <a href="<?= h($linkTo($request->year, $category['slug'])) ?>" class="<?= $category['slug'] === $request->category['slug'] ? 'current' : '' ?>">
        <?= h($category['name']) ?> <span class="count"><?= $selectedCounts[(int) $category['id']] ?? 0 ?></span>
      </a>
    <?php endforeach; ?>
  </nav>
  <div class="toolbar-actions">
    <form method="post" action="/selections/auto_pick_eval.php"
          data-confirm="Replace the current <?= h($request->category['name']) ?> <?= $request->year ?> selection with an automatic pick? Your manual choices and order for this category will be lost.">
      <?= Csrf::hiddenInput() ?>
      <input type="hidden" name="year" value="<?= $request->year ?>">
      <input type="hidden" name="category" value="<?= h($request->category['slug']) ?>">
      <button type="submit" class="secondary">Auto-pick the best</button>
    </form>
    <form method="post" action="/publish_eval.php" data-confirm="Publish all current selections to the public site?">
      <?= Csrf::hiddenInput() ?>
      <input type="hidden" name="year" value="<?= $request->year ?>">
      <input type="hidden" name="category" value="<?= h($request->category['slug']) ?>">
      <button type="submit">Publish to site</button>
    </form>
  </div>
</div>

<?php // Upload a picture that is not in the Photos favorites. Handled by /selections/upload_eval.php. ?>
<details class="upload-panel">
  <summary>Upload a picture</summary>
  <form method="post" action="/selections/upload_eval.php" enctype="multipart/form-data" class="upload-form">
    <?= Csrf::hiddenInput() ?>
    <input type="hidden" name="year" value="<?= $request->year ?>">
    <input type="hidden" name="category" value="<?= h($request->category['slug']) ?>">
    <p class="hint">For a picture that is not among the <?= $request->year ?> favorites in Photos. It is added to the end of
      <?= h($request->category['name']) ?> <?= $request->year ?>. JPEG, PNG or WebP, up to <?= (int) (PhotoUploadService::MAXIMUM_UPLOAD_BYTES / 1048576) ?> MB.</p>
    <label>Picture <input type="file" name="photo" accept="image/jpeg,image/png,image/webp" required></label>
    <fieldset>
      <legend>Who is in it?</legend>
      <?php foreach ($selections->listPeople() as $person):
          $checked = $request->category['type'] === 'family' || (int) $request->category['person_id'] === (int) $person['id']; ?>
        <label><input type="checkbox" name="people[]" value="<?= h($person['slug']) ?>" <?= $checked ? 'checked' : '' ?>> <?= h($person['name']) ?></label>
      <?php endforeach; ?>
    </fieldset>
    <label>Date taken <input type="date" name="date_taken" min="<?= $request->year ?>-01-01" max="<?= $request->year ?>-12-31">
      <span class="hint">Only needed when the picture itself does not carry its date.</span></label>
    <label>Title (optional) <input type="text" name="title" maxlength="<?= MediaManagement::MAXIMUM_SITE_TITLE_LENGTH ?>" autocomplete="off"></label>
    <button type="submit">Upload</button>
  </form>
</details>

<p class="flash flash-error" id="board-error" hidden></p>

<?php // Shown after a removal. Undo is handled by /selections/restore_ajax.php. ?>
<p class="undo-bar" id="undo-bar" hidden>
  <span id="undo-text"></span>
  <button type="button" class="link-button" id="undo-button">Undo</button>
  <span class="hint">or press Ctrl-Z (⌘Z on a Mac)</span>
</p>

<div id="selection-board"
     data-year="<?= $request->year ?>"
     data-category="<?= h($request->category['slug']) ?>"
     data-pool="<?= h($request->pool) ?>"
     data-csrf="<?= h(Csrf::getToken()) ?>">
<?= AppServices::selectionUIManager()->renderBoard($request->year, $request->category, $request->pool) ?>
</div>

<?php // Title editor. Saved by /selections/save_title_ajax.php, which returns the refreshed board. ?>
<dialog id="title-dialog">
  <form id="title-form">
    <h2>Photo title</h2>
    <p class="hint">Shown at the bottom left of the photo on the site. Leave empty for no title.</p>
    <input type="text" id="title-input" maxlength="<?= MediaManagement::MAXIMUM_SITE_TITLE_LENGTH ?>" autocomplete="off">
    <p class="flash flash-error" id="title-error" hidden></p>
    <div class="dialog-actions">
      <button type="button" class="secondary" id="title-cancel">Cancel</button>
      <button type="submit">Save</button>
    </div>
  </form>
</dialog>

<?php // Position editor. Saved by /selections/save_position_ajax.php, which returns the refreshed board. ?>
<dialog id="position-dialog">
  <form id="position-form">
    <h2>Position on the site</h2>
    <p class="hint">Each frame shows what a visitor sees. Drag the picture to choose what stays in view. “Automatic” centers on the faces,
      and on computers fills the screen but crops at most 15% of a landscape picture.</p>
    <div class="position-panes">
      <?php foreach (['wide' => 'Computer (wide screen)', 'narrow' => 'Phone (narrow screen)'] as $viewport => $label): ?>
      <fieldset class="position-pane" data-viewport="<?= $viewport ?>">
        <legend><?= h($label) ?> <span class="position-state"></span></legend>
        <?php if ($viewport === 'wide'): ?>
        <label class="position-shape">Preview as
          <select>
            <option value="1.6">laptop (16:10)</option>
            <option value="1.778" selected>monitor (16:9)</option>
            <option value="2.333">very wide window (21:9)</option>
            <option value="1.333">narrow window (4:3)</option>
          </select></label>
        <?php endif; ?>
        <div class="position-stage"><img alt="" draggable="false"></div>
        <label><input type="radio" name="<?= $viewport ?>_fit_choice" value="cover"> Fill the screen</label>
        <label><input type="radio" name="<?= $viewport ?>_fit_choice" value="contain"> Show the whole picture</label>
        <label class="position-crop">Crop at most <input type="range" min="0" max="100" step="5"> <output></output>
          <span class="hint">of the picture; past that the screen shows bars. 100% = fill whatever it takes.</span></label>
        <label class="position-zoom">Zoom <input type="range" min="<?= DisplayRule::MINIMUM_SCALE ?>" max="<?= DisplayRule::MAXIMUM_SCALE ?>" step="0.05"> <output></output></label>
        <button type="button" class="secondary position-reset">Back to automatic</button>
      </fieldset>
      <?php endforeach; ?>
    </div>
    <p class="flash flash-error" id="position-error" hidden></p>
    <div class="dialog-actions">
      <button type="button" class="secondary" id="position-cancel">Cancel</button>
      <button type="submit">Save</button>
    </div>
  </form>
</dialog>

<?php // Video trim editor. Saved by /selections/save_trim_ajax.php, which returns the refreshed board. ?>
<dialog id="trim-dialog">
  <form id="trim-form">
    <h2>Trim video</h2>
    <p class="hint">The site plays only the part between the start and the end, in every section. Play the video, pause where you want, and press a “Set” button, or type a time (seconds, or minutes:seconds).</p>
    <video id="trim-video" controls playsinline preload="metadata"></video>
    <div class="trim-fields">
      <label>Start <input type="text" id="trim-start" placeholder="beginning" autocomplete="off"></label>
      <button type="button" class="secondary" id="trim-set-start">Set start to now</button>
      <label>End <input type="text" id="trim-end" placeholder="end" autocomplete="off"></label>
      <button type="button" class="secondary" id="trim-set-end">Set end to now</button>
    </div>
    <p class="hint" id="trim-summary"></p>
    <p class="flash flash-error" id="trim-error" hidden></p>
    <div class="dialog-actions">
      <button type="button" class="secondary" id="trim-preview">Play the trimmed part</button>
      <button type="button" class="secondary" id="trim-clear">Whole video</button>
      <button type="button" class="secondary" id="trim-cancel">Cancel</button>
      <button type="submit">Save</button>
    </div>
  </form>
</dialog>

<dialog id="preview-dialog"><div id="preview-content"></div></dialog>
<?php
echo PageLayout::renderFooter(['admin.js']);
