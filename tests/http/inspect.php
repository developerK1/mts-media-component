<?php

declare(strict_types=1);

require __DIR__ . '/_bootstrap.php';

header('Content-Type: application/json; charset=utf-8');

$mediaId = is_string($_GET['id'] ?? null) ? $_GET['id'] : '';
$library = new \MTS\Media\MediaLibrary($pdo, $mediaConfig);

echo json_encode([
    'media' => $library->get($mediaId),
    'list' => $library->list(10, 0),
], JSON_THROW_ON_ERROR);
