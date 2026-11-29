<?php

declare(strict_types=1);

require __DIR__ . '/_bootstrap.php';

header('Content-Type: application/json; charset=utf-8');

$uploader = new \MTS\Media\Upload\MediaUploadService($pdo, $mediaConfig);

if (isset($_FILES['image'])) {
    $result = $uploader->upload($_FILES['image']);
    echo json_encode($result, JSON_THROW_ON_ERROR);
    exit;
}

if (isset($_FILES['images'])) {
    $results = $uploader->uploadMany($_FILES['images']);
    echo json_encode($results, JSON_THROW_ON_ERROR);
    exit;
}

http_response_code(400);
echo json_encode(['success' => false, 'error' => 'No test upload field received.']);
