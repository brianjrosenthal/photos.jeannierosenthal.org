<?php
declare(strict_types=1);
require __DIR__ . '/lib/web_bootstrap.php';
$ctx = require_logged_in_admin();

echo PageLayout::renderHeader('Change password', $ctx);
?>
<form class="login-form" method="post" action="/change_password_eval.php">
  <h1>Change password</h1>
  <?= Csrf::hiddenInput() ?>
  <?php if (!$ctx->isSuperLogin): ?>
  <label>Current password <input type="password" name="current_password" required autofocus autocomplete="current-password"></label>
  <?php endif; ?>
  <label>New password <input type="password" name="new_password" required minlength="<?= UserManagement::MINIMUM_PASSWORD_LENGTH ?>" autocomplete="new-password"></label>
  <label>New password again <input type="password" name="new_password_again" required autocomplete="new-password"></label>
  <p class="hint">At least <?= UserManagement::MINIMUM_PASSWORD_LENGTH ?> characters, with letters and at least one digit or symbol.</p>
  <button type="submit">Change password</button>
</form>
<?php
echo PageLayout::renderFooter();
