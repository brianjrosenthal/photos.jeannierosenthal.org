<?php
declare(strict_types=1);
require __DIR__ . '/lib/web_bootstrap.php';

if (UserContext::getLoggedInUserContext() !== null) {
    redirect_to('/selections/index.php');
}
$email = (string) ($_SESSION['login_email'] ?? '');
unset($_SESSION['login_email']);

echo PageLayout::renderHeader('Log in', null);
?>
<form class="login-form" method="post" action="/login_eval.php">
  <h1>Log in</h1>
  <?= Csrf::hiddenInput() ?>
  <label>Email <input type="email" name="email" value="<?= h($email) ?>" required autofocus autocomplete="username"></label>
  <label>Password <input type="password" name="password" required autocomplete="current-password"></label>
  <label class="checkbox"><input type="checkbox" name="public_computer" value="1"> This is a public computer (log me out when the browser closes)</label>
  <button type="submit">Log in</button>
</form>
<?php
echo PageLayout::renderFooter();
