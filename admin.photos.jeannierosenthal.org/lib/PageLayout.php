<?php
declare(strict_types=1);

/** The shared page frame (head, header bar, flash message). */
class PageLayout
{
    public static function renderHeader(string $title, ?UserContext $ctx): string
    {
        $flash = take_flash_message();
        ob_start(); ?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="robots" content="noindex, nofollow">
  <title><?= h($title) ?> · Photos Admin</title>
  <link rel="stylesheet" href="<?= h(asset_url('admin.css')) ?>">
</head>
<body>
<header class="top-bar">
  <a class="brand" href="/">Rosenthal Family Photos <span>admin</span></a>
  <?php if ($ctx): ?>
  <nav>
    <a href="/selections/index.php">Selections</a>
    <a href="/activity_log.php">Activity</a>
    <a href="<?= h((string) Config::get('public_site_url', '#')) ?>" target="_blank" rel="noopener">View site</a>
    <a class="who" href="/change_password.php" title="Change password"><?= h($ctx->displayName) ?><?= $ctx->isSuperLogin ? ' (super)' : '' ?></a>
    <form method="post" action="/logout.php"><?= Csrf::hiddenInput() ?><button class="link-button">Log out</button></form>
  </nav>
  <?php endif; ?>
</header>
<main>
<?php if ($flash): ?>
  <p class="flash flash-<?= h($flash['type']) ?>"><?= h($flash['message']) ?></p>
<?php endif;
        return ob_get_clean();
    }

    public static function renderFooter(array $scripts = []): string
    {
        $html = "</main>\n";
        foreach ($scripts as $script) {
            $html .= '<script src="' . h(asset_url($script)) . '"></script>' . "\n";
        }
        return $html . "</body>\n</html>\n";
    }
}
