<?php
declare(strict_types=1);

/** Who is performing an action. Passed to every method that writes to the database. */
class UserContext
{
    public function __construct(
        public readonly ?int $userId,
        public readonly bool $isAdmin,
        public readonly bool $isSuperLogin,
        public readonly string $displayName = '',
    ) {
    }

    /** The logged-in web user, or null when nobody is logged in. */
    public static function getLoggedInUserContext(): ?UserContext
    {
        if (empty($_SESSION['user_id'])) {
            return null;
        }
        return new UserContext(
            (int) $_SESSION['user_id'],
            !empty($_SESSION['is_admin']),
            !empty($_SESSION['is_super_login']),
            (string) ($_SESSION['user_name'] ?? ''),
        );
    }

    /** Command-line scripts (import, auto-select) act as the system. */
    public static function forCommandLine(): UserContext
    {
        return new UserContext(null, true, false, 'command line');
    }
}
