<?php
declare(strict_types=1);

/**
 * "Stay logged in until I log out": a long-lived cookie that logs the browser back in
 * when its session is gone. The cookie is selector:validator; the database keeps only
 * sha256(validator). The validator changes each time the cookie is used.
 */
class RememberedLogin
{
    public const COOKIE_NAME = 'photos_admin_remember';
    public const LIFETIME_DAYS = 365;

    public function __construct(private PDO $pdo, private ActivityLog $activityLog)
    {
    }

    /** Starts remembering this user; returns the cookie value to set. */
    public function remember(int $userId): string
    {
        $selector = bin2hex(random_bytes(12));
        $validator = bin2hex(random_bytes(32));
        $this->pdo->prepare(
            'INSERT INTO remembered_logins (user_id, selector, validator_hash, expires_at)
             VALUES (?, ?, ?, DATE_ADD(NOW(), INTERVAL ' . self::LIFETIME_DAYS . ' DAY))'
        )->execute([$userId, $selector, hash('sha256', $validator)]);
        return "$selector:$validator";
    }

    /**
     * The user a cookie value stands for, with the cookie value that replaces it,
     * or null when the cookie is unknown, expired or forged (a forged validator
     * ends that remembered login).
     *
     * @return array{0: UserContext, 1: string}|null
     */
    public function logInFromCookie(string $cookieValue): ?array
    {
        [$selector, $validator] = array_pad(explode(':', $cookieValue, 2), 2, '');
        if (!preg_match('/^[0-9a-f]{24}$/', $selector) || !preg_match('/^[0-9a-f]{64}$/', $validator)) {
            return null;
        }
        $statement = $this->pdo->prepare(
            'SELECT r.id, r.validator_hash, r.expires_at < NOW() AS expired, u.id AS user_id, u.name, u.is_admin
             FROM remembered_logins r JOIN users u ON u.id = r.user_id WHERE r.selector = ?'
        );
        $statement->execute([$selector]);
        $row = $statement->fetch();
        if (!$row) {
            return null;
        }
        if ($row['expired'] || !hash_equals($row['validator_hash'], hash('sha256', $validator))) {
            $this->pdo->prepare('DELETE FROM remembered_logins WHERE id = ?')->execute([$row['id']]);
            return null;
        }
        $newValidator = bin2hex(random_bytes(32));
        $this->pdo->prepare(
            'UPDATE remembered_logins SET validator_hash = ?, last_used_at = NOW(),
                    expires_at = DATE_ADD(NOW(), INTERVAL ' . self::LIFETIME_DAYS . ' DAY) WHERE id = ?'
        )->execute([hash('sha256', $newValidator), $row['id']]);
        $ctx = new UserContext((int) $row['user_id'], (bool) $row['is_admin'], false, (string) $row['name']);
        $this->pdo->prepare('UPDATE users SET last_login_at = NOW() WHERE id = ?')->execute([$ctx->userId]);
        $this->activityLog->record($ctx, 'login.remembered', 'user', $ctx->userId);
        return [$ctx, "$selector:$newValidator"];
    }

    /** Ends the remembered login a cookie value stands for (log out). */
    public function forget(string $cookieValue): void
    {
        $selector = explode(':', $cookieValue, 2)[0];
        $this->pdo->prepare('DELETE FROM remembered_logins WHERE selector = ?')->execute([$selector]);
    }

    /** Ends every remembered login of a user (after a password change), except the given cookie's. */
    public function forgetAllOtherBrowsers(int $userId, ?string $keepCookieValue): void
    {
        $keep = $keepCookieValue === null ? '' : explode(':', $keepCookieValue, 2)[0];
        $this->pdo->prepare('DELETE FROM remembered_logins WHERE user_id = ? AND selector <> ?')->execute([$userId, $keep]);
    }
}
