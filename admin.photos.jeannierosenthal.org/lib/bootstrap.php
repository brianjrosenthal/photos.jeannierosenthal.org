<?php
declare(strict_types=1);

// Loaded by every entry point (web and command line): class autoloading only.
spl_autoload_register(function (string $class): void {
    $path = __DIR__ . '/' . $class . '.php';
    if (is_file($path)) {
        require $path;
    }
});
