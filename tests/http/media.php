<?php

declare(strict_types=1);

require __DIR__ . '/_bootstrap.php';

$mediaId = is_string($_GET['id'] ?? null) ? $_GET['id'] : '';
$variant = is_string($_GET['variant'] ?? null) ? $_GET['variant'] : 'original';

$delivery = new \MTS\Media\Delivery\MediaDeliveryService($pdo, $mediaConfig);
$file = $delivery->resolve($mediaId, $variant);

if ($file === null) {
    http_response_code(404);
    exit;
}

$file->send();
