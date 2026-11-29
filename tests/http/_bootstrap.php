<?php

declare(strict_types=1);

// Test-only bootstrap. These endpoints are used by the CI workflow and must
// never be deployed as production routes.
$projectRoot = dirname(__DIR__, 2);
require_once $projectRoot . '/bootstrap.php';

$database = require $projectRoot . '/config/database.php';
$pdo = new PDO(
    sprintf(
        'mysql:host=%s;port=%d;dbname=%s;charset=%s',
        $database['host'],
        (int) ($database['port'] ?? 3306),
        $database['database'],
        $database['charset'] ?? 'utf8mb4'
    ),
    $database['username'],
    $database['password'],
    [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_EMULATE_PREPARES => false,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    ]
);

$mediaConfig = mts_media_config($projectRoot . '/config/media.php');
