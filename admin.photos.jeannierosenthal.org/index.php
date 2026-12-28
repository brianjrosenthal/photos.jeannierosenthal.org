<?php
declare(strict_types=1);
require __DIR__ . '/lib/web_bootstrap.php';
require_logged_in_admin();
redirect_to('/selections/index.php');
