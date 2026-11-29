<?php

declare(strict_types=1);

$path = $argv[1] ?? '';
$oldId = $argv[2] ?? '';
$data = json_decode((string) file_get_contents($path), true, 512, JSON_THROW_ON_ERROR);

if (($data['success'] ?? false) !== true || !is_array($data['media'] ?? null)) {
    throw new RuntimeException('Replacement did not create a new media asset.');
}

$media = $data['media'];
if (($media['replaces_media_id'] ?? null) !== $oldId) {
    throw new RuntimeException('Replacement did not preserve the old media ID in its result.');
}

if (!isset($media['media_id']) || $media['media_id'] === $oldId) {
    throw new RuntimeException('Replacement must have a new distinct media ID.');
}

echo $media['media_id'] . PHP_EOL;
