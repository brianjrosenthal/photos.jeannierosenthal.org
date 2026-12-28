<?php
declare(strict_types=1);
require __DIR__ . '/../lib/web_bootstrap.php';
$ctx = require_logged_in_admin();

$selections = AppServices::selectionManagement();
$years = AppServices::mediaManagement()->listYearsWithMedia();
$categories = $selections->listCategories();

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

$selectedCounts = $selections->countSelectedByCategory($request->year);
$linkTo = fn (int $year, string $slug) => '/selections/index.php?' . http_build_query(['year' => $year, 'category' => $slug]);

echo PageLayout::renderHeader($request->category['name'] . ' ' . $request->year, $ctx);
?>
<div class="selection-toolbar">
  <nav class="year-tabs" aria-label="Year">
    <?php foreach ($years as $year): ?>
      <a href="<?= h($linkTo($year, $request->category['slug'])) ?>" class="<?= $year === $request->year ? 'current' : '' ?>"><?= $year ?></a>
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

<p class="flash flash-error" id="board-error" hidden></p>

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

<dialog id="preview-dialog"><div id="preview-content"></div></dialog>
<?php
echo PageLayout::renderFooter(['admin.js']);
