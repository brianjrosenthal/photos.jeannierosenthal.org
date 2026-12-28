<?php
declare(strict_types=1);
// Usage: php cli/create_admin_user.php <email> "<name>"
// Creates an admin (or resets an existing user's password). Prompts for the password.
require __DIR__ . '/../lib/bootstrap.php';

[$email, $name] = [$argv[1] ?? '', $argv[2] ?? ''];
if ($email === '' || $name === '') {
    fwrite(STDERR, "usage: php cli/create_admin_user.php <email> \"<name>\"\n");
    exit(1);
}
$password = getenv('ADMIN_PASSWORD') ?: '';
if ($password === '') {
    fwrite(STDOUT, 'Password: ');
    system('stty -echo');
    $password = rtrim((string) fgets(STDIN), "\r\n");
    system('stty echo');
    fwrite(STDOUT, "\n");
}
try {
    $userId = AppServices::userManagement()->createOrUpdateAdminUser(UserContext::forCommandLine(), $email, $name, $password);
    echo "admin user $userId saved for $email\n";
} catch (Throwable $error) {
    fwrite(STDERR, 'failed: ' . $error->getMessage() . "\n");
    exit(1);
}
