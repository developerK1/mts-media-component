<?php

declare(strict_types=1);

require __DIR__ . '/_bootstrap.php';

header('Content-Type: application/json; charset=utf-8');

$oldMediaId = is_string($_POST['old_media_id'] ?? null) ? $_POST['old_media_id'] : '';
$library = new \MTS\Media\MediaLibrary($pdo, $mediaConfig);

$result = $library->replace($oldMediaId, $_FILES['image'] ?? []);
echo json_encode($result, JSON_THROW_ON_ERROR);
