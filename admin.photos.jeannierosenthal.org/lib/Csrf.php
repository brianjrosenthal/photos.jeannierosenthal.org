<?php
declare(strict_types=1);

class Csrf
{
    public static function getToken(): string
    {
        if (empty($_SESSION['csrf_token'])) {
            $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
        }
        return $_SESSION['csrf_token'];
    }

    public static function hiddenInput(): string
    {
        return '<input type="hidden" name="csrf_token" value="' . htmlspecialchars(self::getToken(), ENT_QUOTES) . '">';
    }

    public static function isValidRequest(): bool
    {
        $sent = (string) ($_POST['csrf_token'] ?? '');
        return $sent !== '' && hash_equals(self::getToken(), $sent);
    }
}
