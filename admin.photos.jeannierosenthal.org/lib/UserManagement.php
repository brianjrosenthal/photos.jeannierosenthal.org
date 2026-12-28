<?php
declare(strict_types=1);

class UserManagement
{
    public const MINIMUM_PASSWORD_LENGTH = 10;

    public function __construct(private PDO $pdo, private ActivityLog $activityLog)
    {
    }

    /**
     * Checks an email + password (or the configured super password) and records
     * the login. Returns the UserContext for the session.
     *
     * @throws InvalidArgumentException when the credentials are wrong
     */
    public function logInWithPassword(string $email, string $password, string $superPassword): UserContext
    {
        $statement = $this->pdo->prepare('SELECT id, name, password_hash, is_admin FROM users WHERE email = ?');
        $statement->execute([strtolower(trim($email))]);
        $user = $statement->fetch();

        $isSuperLogin = $user && $superPassword !== '' && hash_equals($superPassword, $password);
        if (!$user || !($isSuperLogin || password_verify($password, $user['password_hash']))) {
            $this->activityLog->record(null, 'login.failed', 'user', $user ? (int) $user['id'] : null, ['email' => $email]);
            throw new InvalidArgumentException('That email and password do not match.');
        }

        $ctx = new UserContext((int) $user['id'], (bool) $user['is_admin'], $isSuperLogin, $user['name']);
        $this->pdo->prepare('UPDATE users SET last_login_at = NOW() WHERE id = ?')->execute([$ctx->userId]);
        $this->activityLog->record($ctx, 'login', 'user', $ctx->userId);
        return $ctx;
    }

    /** Creates the user, or resets the password and name if the email exists. */
    public function createOrUpdateAdminUser(UserContext $ctx, string $email, string $name, string $password): int
    {
        self::assertPasswordIsStrong($password);
        $email = strtolower(trim($email));
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            throw new InvalidArgumentException("'$email' is not an email address.");
        }
        $statement = $this->pdo->prepare(
            'INSERT INTO users (email, name, password_hash, is_admin) VALUES (?, ?, ?, 1)
             ON DUPLICATE KEY UPDATE name = VALUES(name), password_hash = VALUES(password_hash), is_admin = 1'
        );
        $statement->execute([$email, $name, password_hash($password, PASSWORD_DEFAULT)]);
        $find = $this->pdo->prepare('SELECT id FROM users WHERE email = ?');
        $find->execute([$email]);
        $userId = (int) $find->fetchColumn();
        $this->activityLog->record($ctx, 'user.create_or_update', 'user', $userId, ['email' => $email]);
        return $userId;
    }

    /**
     * Lets the logged-in user replace their own password. The current password
     * must be given, except in a super login (which never knew it).
     *
     * @throws InvalidArgumentException when the current password is wrong or the new one is weak
     */
    public function changeOwnPassword(UserContext $ctx, string $currentPassword, string $newPassword): void
    {
        if ($ctx->userId === null) {
            throw new InvalidArgumentException('Only a logged-in user can change a password.');
        }
        $statement = $this->pdo->prepare('SELECT password_hash FROM users WHERE id = ?');
        $statement->execute([$ctx->userId]);
        $currentHash = $statement->fetchColumn();
        if ($currentHash === false) {
            throw new InvalidArgumentException('That user no longer exists.');
        }
        if (!$ctx->isSuperLogin && !password_verify($currentPassword, (string) $currentHash)) {
            $this->activityLog->record($ctx, 'user.change_password_failed', 'user', $ctx->userId);
            throw new InvalidArgumentException('The current password is not right.');
        }
        self::assertPasswordIsStrong($newPassword);
        $this->pdo->prepare('UPDATE users SET password_hash = ? WHERE id = ?')
            ->execute([password_hash($newPassword, PASSWORD_DEFAULT), $ctx->userId]);
        $this->activityLog->record($ctx, 'user.change_password', 'user', $ctx->userId);
    }

    public static function assertPasswordIsStrong(string $password): void
    {
        if (strlen($password) < self::MINIMUM_PASSWORD_LENGTH) {
            throw new InvalidArgumentException('The password must be at least ' . self::MINIMUM_PASSWORD_LENGTH . ' characters.');
        }
        if (!preg_match('/[A-Za-z]/', $password) || !preg_match('/[^A-Za-z]/', $password)) {
            throw new InvalidArgumentException('The password must contain letters and at least one digit or symbol.');
        }
    }
}
