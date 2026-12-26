<?php

declare(strict_types=1);

error_reporting(E_ALL);
ini_set('display_errors', '1');

$rootDir = dirname(__DIR__);
$envFile = $rootDir . DIRECTORY_SEPARATOR . 'config' . DIRECTORY_SEPARATOR . 'env.php';
$testDbName = 'iro_komik_test';

if (is_file($envFile)) {
    $envConfig = require $envFile;
    if (is_array($envConfig) && !empty($envConfig['db_test_name'])) {
        $testDbName = (string) $envConfig['db_test_name'];
    }
}

putenv('IRO_DB_NAME=' . $testDbName);
$_ENV['IRO_DB_NAME'] = $testDbName;

final class AssertionFailure extends RuntimeException
{
}

function assert_true(bool $condition, string $message = 'Expected true'): void
{
    if (!$condition) {
        throw new AssertionFailure($message);
    }
}

function assert_false(bool $condition, string $message = 'Expected false'): void
{
    if ($condition) {
        throw new AssertionFailure($message);
    }
}

function assert_same($expected, $actual, string $message = ''): void
{
    if ($expected !== $actual) {
        $prefix = $message !== '' ? $message . ' | ' : '';
        throw new AssertionFailure(
            $prefix . 'Expected ' . var_export($expected, true) . ', got ' . var_export($actual, true)
        );
    }
}

function assert_equals($expected, $actual, string $message = ''): void
{
    if ($expected != $actual) {
        $prefix = $message !== '' ? $message . ' | ' : '';
        throw new AssertionFailure(
            $prefix . 'Expected ' . var_export($expected, true) . ', got ' . var_export($actual, true)
        );
    }
}

function assert_null($actual, string $message = ''): void
{
    if ($actual !== null) {
        $prefix = $message !== '' ? $message . ' | ' : '';
        throw new AssertionFailure($prefix . 'Expected null, got ' . var_export($actual, true));
    }
}

function assert_not_null($actual, string $message = 'Expected non-null value'): void
{
    if ($actual === null) {
        throw new AssertionFailure($message);
    }
}

function assert_contains(string $needle, string $haystack, string $message = ''): void
{
    if (strpos($haystack, $needle) === false) {
        $prefix = $message !== '' ? $message . ' | ' : '';
        throw new AssertionFailure(
            $prefix . 'Expected string to contain ' . var_export($needle, true) . ', got ' . var_export($haystack, true)
        );
    }
}

function assert_throws(string $exceptionClass, callable $fn, string $message = ''): void
{
    try {
        $fn();
    } catch (Throwable $e) {
        if ($e instanceof $exceptionClass) {
            return;
        }
        $prefix = $message !== '' ? $message . ' | ' : '';
        throw new AssertionFailure(
            $prefix . 'Expected exception ' . $exceptionClass . ', got ' . get_class($e) . ': ' . $e->getMessage()
        );
    }

    $prefix = $message !== '' ? $message . ' | ' : '';
    throw new AssertionFailure($prefix . 'Expected exception ' . $exceptionClass . ' was not thrown');
}

$warnings = array();
set_error_handler(static function (int $severity, string $message, string $file, int $line) use (&$warnings): bool {
    if (!(error_reporting() & $severity)) {
        return false;
    }
    $warnings[] = $message . ' in ' . $file . ':' . $line;
    throw new ErrorException($message, 0, $severity, $file, $line);
});

$filter = isset($argv[1]) ? strtolower(trim((string) $argv[1])) : 'all';
$testsDir = __DIR__;
$files = glob($testsDir . DIRECTORY_SEPARATOR . 'test_*.php');
if ($files === false) {
    $files = array();
}
sort($files);

$selectedFiles = array();
foreach ($files as $file) {
    $base = strtolower(basename($file));
    if ($filter === 'all' || strpos($base, 'test_' . $filter) === 0) {
        $selectedFiles[] = $file;
    }
}

if (count($selectedFiles) === 0) {
    fwrite(STDERR, 'No test files matched filter: ' . $filter . PHP_EOL);
    exit(1);
}

$passed = 0;
$failed = 0;
$lines = array();
$errors = array();

ob_start();
foreach ($selectedFiles as $file) {
    $before = get_defined_functions();
    $beforeUser = $before['user'];

    try {
        require_once $file;
    } catch (Throwable $e) {
        $failed++;
        $lines[] = '[FAIL] ' . basename($file) . ' (load error)';
        $errors[] = basename($file) . ': ' . $e->getMessage() . ' (' . $e->getFile() . ':' . $e->getLine() . ')';
        continue;
    }

    $after = get_defined_functions();
    $newFuncs = array_diff($after['user'], $beforeUser);
    foreach ($newFuncs as $funcName) {
        if (strpos($funcName, 'test_') !== 0) {
            continue;
        }
        try {
            $funcName();
            $passed++;
            $lines[] = '[PASS] ' . basename($file) . ' :: ' . $funcName;
        } catch (Throwable $e) {
            $failed++;
            $lines[] = '[FAIL] ' . basename($file) . ' :: ' . $funcName;
            $errors[] = basename($file) . ' :: ' . $funcName . ' -> ' . $e->getMessage();
        }
    }
}
$strayOutput = ob_get_clean();

echo 'Iro Komik Test Runner (DB: ' . $testDbName . ', filter: ' . $filter . ')' . PHP_EOL;
echo str_repeat('-', 60) . PHP_EOL;
foreach ($lines as $line) {
    echo $line . PHP_EOL;
}

if ($strayOutput !== false && $strayOutput !== '') {
    echo PHP_EOL . 'Stray output captured:' . PHP_EOL . $strayOutput . PHP_EOL;
}

if (count($errors) > 0) {
    echo PHP_EOL . 'Failures:' . PHP_EOL;
    foreach ($errors as $error) {
        echo '  - ' . $error . PHP_EOL;
    }
}

if (count($warnings) > 0) {
    echo PHP_EOL . 'PHP Warnings/Notices:' . PHP_EOL;
    foreach ($warnings as $warning) {
        echo '  - ' . $warning . PHP_EOL;
    }
}

echo str_repeat('-', 60) . PHP_EOL;
echo sprintf('Summary: %d passed, %d failed, %d warnings', $passed, $failed, count($warnings)) . PHP_EOL;

exit(($failed > 0 || count($warnings) > 0 || $passed === 0) ? 1 : 0);
