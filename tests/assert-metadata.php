<?php

declare(strict_types=1);

$path = $argv[1] ?? '';
$data = json_decode((string) file_get_contents($path), true, 512, JSON_THROW_ON_ERROR);

if (!is_array($data['media'] ?? null) || !is_array($data['list'] ?? null)) {
    throw new RuntimeException('Media metadata lookup did not return a media record and list.');
}

$encoded = json_encode($data, JSON_THROW_ON_ERROR);
if (str_contains($encoded, 'storage_key') || str_contains($encoded, 'private-media-storage')) {
    throw new RuntimeException('Private storage information leaked from metadata lookup.');
}

echo "metadata passed\n";
