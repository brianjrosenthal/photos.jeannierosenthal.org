<?php
declare(strict_types=1);
// Runs every *Test.php in this directory: php unit-tests/run.php
// A test is any public method starting with "test"; it fails by throwing.
require __DIR__ . '/../lib/bootstrap.php';

function assert_same(mixed $expected, mixed $actual, string $what = ''): void
{
    if ($expected !== $actual) {
        throw new RuntimeException(trim("$what expected " . json_encode($expected) . ' but got ' . json_encode($actual)));
    }
}

function assert_throws(string $exceptionClass, callable $code): void
{
    try {
        $code();
    } catch (Throwable $error) {
        if ($error instanceof $exceptionClass) {
            return;
        }
        throw new RuntimeException("expected $exceptionClass but got " . get_class($error) . ': ' . $error->getMessage());
    }
    throw new RuntimeException("expected $exceptionClass but nothing was thrown");
}

$failures = 0;
$passed = 0;
foreach (glob(__DIR__ . '/*Test.php') as $file) {
    require $file;
    $class = basename($file, '.php');
    foreach (get_class_methods($class) as $method) {
        if (!str_starts_with($method, 'test')) {
            continue;
        }
        try {
            (new $class())->$method();
            $passed++;
        } catch (Throwable $error) {
            $failures++;
            echo "FAIL $class::$method — {$error->getMessage()}\n";
        }
    }
}
echo "$passed passed, $failures failed\n";
exit($failures ? 1 : 0);
