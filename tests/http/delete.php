<?php

declare(strict_types=1);

require __DIR__ . '/_bootstrap.php';

header('Content-Type: application/json; charset=utf-8');

$mediaId = is_string($_POST['id'] ?? null) ? $_POST['id'] : '';
$library = new \MTS\Media\MediaLibrary($pdo, $mediaConfig);

try {
    echo json_encode(['deleted' => $library->delete($mediaId)], JSON_THROW_ON_ERROR);
} catch (Throwable) {
    http_response_code(500);
    echo json_encode(['deleted' => false, 'error' => 'Test deletion failed.']);
}
