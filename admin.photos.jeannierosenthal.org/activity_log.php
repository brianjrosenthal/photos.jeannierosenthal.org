<?php
declare(strict_types=1);
require __DIR__ . '/lib/web_bootstrap.php';
$ctx = require_logged_in_admin();

$entries = AppServices::activityLog()->listRecentEntries(200);

echo PageLayout::renderHeader('Activity', $ctx);
?>
<h1>Recent activity</h1>
<table class="log-table">
  <thead><tr><th>When</th><th>Who</th><th>Action</th><th>Details</th></tr></thead>
  <tbody>
  <?php foreach ($entries as $entry): ?>
    <tr>
      <td><?= h($entry['created_at']) ?></td>
      <td><?= h($entry['user_name'] ?? 'system') ?><?= $entry['is_super_login'] ? ' (super)' : '' ?></td>
      <td><?= h($entry['action']) ?></td>
      <td><?= h(trim(($entry['entity_type'] ?? '') . ' ' . ($entry['entity_id'] ?? '') . ' ' . ($entry['details'] ?? ''))) ?></td>
    </tr>
  <?php endforeach; ?>
  </tbody>
</table>
<?php
echo PageLayout::renderFooter();
