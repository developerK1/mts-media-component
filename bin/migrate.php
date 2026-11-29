<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit("Not found\n");
}

$root = dirname(__DIR__);
$configPath = $root . '/config/database.php';

if (PHP_VERSION_ID < 80400) {
    fwrite(STDERR, "PHP 8.4 or newer is required.\n");
    exit(1);
}

if (!in_array('mysql', PDO::getAvailableDrivers(), true)) {
    fwrite(STDERR, "The PDO MySQL driver is required.\n");
    exit(1);
}

if (!is_file($configPath)) {
    fwrite(STDERR, "Missing config/database.php. Create it from config/database.example.php.\n");
    exit(1);
}

$db = require $configPath;
if (!is_array($db)) {
    fwrite(STDERR, "Database configuration must return an array.\n");
    exit(1);
}

$required = ['host', 'database', 'username', 'password'];
foreach ($required as $key) {
    if (!array_key_exists($key, $db) || !is_string($db[$key]) || ($key !== 'password' && trim($db[$key]) === '')) {
        fwrite(STDERR, "Missing or invalid database configuration key: {$key}\n");
        exit(1);
    }
}

$port = (int) ($db['port'] ?? 3306);
$charset = (string) ($db['charset'] ?? 'utf8mb4');
$dsn = sprintf(
    'mysql:host=%s;port=%d;dbname=%s;charset=%s',
    $db['host'],
    $port,
    $db['database'],
    $charset
);

try {
    $options = [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_EMULATE_PREPARES => false,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    ];
    if (defined('PDO::MYSQL_ATTR_MULTI_STATEMENTS')) {
        $options[PDO::MYSQL_ATTR_MULTI_STATEMENTS] = false;
    }

    $pdo = new PDO($dsn, $db['username'], $db['password'], $options);
    $pdo->exec(
        "CREATE TABLE IF NOT EXISTS media_schema_migrations (
            migration VARCHAR(190) NOT NULL,
            applied_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (migration)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
    );

    $migrationFiles = glob($root . '/database/migrations/*.sql') ?: [];
    sort($migrationFiles, SORT_STRING);

    if ($migrationFiles === []) {
        fwrite(STDOUT, "No migrations found.\n");
        exit(0);
    }

    foreach ($migrationFiles as $file) {
        $migration = basename($file);
        $check = $pdo->prepare(
            'SELECT 1 FROM media_schema_migrations WHERE migration = :migration LIMIT 1'
        );
        $check->execute(['migration' => $migration]);

        if ($check->fetchColumn()) {
            fwrite(STDOUT, "Already applied: {$migration}\n");
            continue;
        }

        $sql = file_get_contents($file);
        if ($sql === false || trim($sql) === '') {
            throw new RuntimeException("Migration is empty or unreadable: {$migration}");
        }

        // Migration files use simple SQL statements and must not place semicolons
        // inside quoted strings or stored-program bodies.
        $sql = preg_replace('/^\s*--.*$/m', '', $sql) ?? $sql;
        $statements = array_filter(array_map('trim', explode(';', $sql)));

        if ($statements === []) {
            throw new RuntimeException("Migration contains no executable SQL: {$migration}");
        }

        fwrite(STDOUT, "Applying: {$migration}\n");
        foreach ($statements as $statement) {
            $pdo->exec($statement);
        }

        $record = $pdo->prepare(
            'INSERT INTO media_schema_migrations (migration) VALUES (:migration)'
        );
        $record->execute(['migration' => $migration]);

        fwrite(STDOUT, "Applied: {$migration}\n");
    }

    fwrite(STDOUT, "Migration run completed.\n");
} catch (Throwable $exception) {
    fwrite(STDERR, "Migration failed: " . $exception->getMessage() . "\n");
    exit(1);
}
