<?php
declare(strict_types=1);

/** Read-only access to config.local.php. */
class Config
{
    private static ?array $values = null;

    public static function get(string $key, mixed $default = null): mixed
    {
        if (self::$values === null) {
            $path = __DIR__ . '/../config.local.php';
            if (!is_file($path)) {
                throw new RuntimeException('config.local.php is missing; copy config.local.php.example and fill it in.');
            }
            self::$values = require $path;
        }
        return self::$values[$key] ?? $default;
    }
}
