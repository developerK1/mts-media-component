<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit("Not found\n");
}

$failed = false;

$report = static function (string $label, bool $passed, string $detail = '') use (&$failed): void {
    echo ($passed ? '[PASS] ' : '[FAIL] ') . $label;
    if ($detail !== '') {
        echo ' — ' . $detail;
    }
    echo PHP_EOL;

    if (!$passed) {
        $failed = true;
    }
};

$report(
    'PHP version',
    version_compare(PHP_VERSION, '8.4.0', '>='),
    PHP_VERSION . ' (required: 8.4 or newer)'
);

foreach (['fileinfo', 'gd', 'pdo_mysql'] as $extension) {
    $report(
        'PHP extension: ' . $extension,
        extension_loaded($extension),
        extension_loaded($extension) ? 'loaded' : 'not loaded'
    );
}

if (extension_loaded('gd')) {
    $gd = gd_info();
    foreach (['JPEG Support', 'PNG Support', 'WebP Support'] as $feature) {
        $supported = (bool) ($gd[$feature] ?? false);
        $report('GD feature: ' . $feature, $supported, $supported ? 'supported' : 'not supported');
    }
}

$databaseConfigPath = dirname(__DIR__) . '/config/database.php';

if (!class_exists(PDO::class)) {
    $report('PDO extension', false, 'PDO is not available in this PHP runtime');
} elseif (!is_file($databaseConfigPath)) {
    $report('Database configuration', false, 'Create config/database.php from config/database.example.php');
} elseif (in_array('mysql', PDO::getAvailableDrivers(), true)) {
    try {
        $database = require $databaseConfigPath;
        if (!is_array($database)) {
            throw new RuntimeException('Database configuration must return an array.');
        }

        $dsn = sprintf(
            'mysql:host=%s;port=%d;dbname=%s;charset=%s',
            (string) ($database['host'] ?? ''),
            (int) ($database['port'] ?? 3306),
            (string) ($database['database'] ?? ''),
            (string) ($database['charset'] ?? 'utf8mb4')
        );

        $pdo = new PDO(
            $dsn,
            (string) ($database['username'] ?? ''),
            (string) ($database['password'] ?? ''),
            [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_EMULATE_PREPARES => false,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            ]
        );
        $version = (string) $pdo->query('SELECT VERSION()')->fetchColumn();
        $report('MySQL connection', true, 'connected to ' . $version);
    } catch (Throwable) {
        $report('MySQL connection', false, 'connection failed; check the private database configuration and server status');
    }
} else {
    $report('MySQL connection', false, 'PDO MySQL driver is not available');
}

$mediaConfigPath = dirname(__DIR__) . '/config/media.php';
if (!is_file($mediaConfigPath)) {
    $report('Media configuration', false, 'Create config/media.php from config/media.example.php');
} else {
    try {
        $mediaConfig = require $mediaConfigPath;
        $storageRoot = $mediaConfig['storage']['root'] ?? null;

        $isAbsolute = is_string($storageRoot) && (
            str_starts_with($storageRoot, DIRECTORY_SEPARATOR) ||
            preg_match('/^[A-Za-z]:[\\\\\/]/', $storageRoot) === 1
        );

        $report('Private storage path', $isAbsolute, $isAbsolute ? $storageRoot : 'configure an absolute path outside the public web root');

        if ($isAbsolute) {
            $ancestor = $storageRoot;
            while (!file_exists($ancestor) && dirname($ancestor) !== $ancestor) {
                $ancestor = dirname($ancestor);
            }

            $writable = is_dir($ancestor) && is_writable($ancestor);
            $report(
                'Private storage permissions',
                $writable,
                $writable ? 'storage directory exists or can be created' : 'the storage directory or its nearest existing parent is not writable'
            );
        }
    } catch (Throwable) {
        $report('Media configuration', false, 'configuration could not be loaded or is invalid');
    }
}

if ($failed) {
    fwrite(STDERR, "Environment check failed. Resolve the failed checks before installing the component.\n");
    exit(1);
}

echo "Environment check passed.\n";
