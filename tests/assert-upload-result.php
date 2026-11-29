<?php

declare(strict_types=1);

$path = $argv[1] ?? '';
$mode = $argv[2] ?? 'single';
$json = is_file($path) ? file_get_contents($path) : false;
if (!is_string($json)) {
    fwrite(STDERR, "Upload response file is missing.\n");
    exit(1);
}

$data = json_decode($json, true, 512, JSON_THROW_ON_ERROR);

if ($mode === 'single') {
    if (($data['success'] ?? false) !== true || !is_array($data['media'] ?? null)) {
        fwrite(STDERR, "Expected a successful single upload.\n" . $json . PHP_EOL);
        exit(1);
    }

    $media = $data['media'];
    foreach (['media_id', 'original_name', 'mime_type', 'width', 'height', 'variants'] as $key) {
        if (!array_key_exists($key, $media)) {
            throw new RuntimeException('Upload response is missing: ' . $key);
        }
    }

    foreach (['small', 'medium', 'large'] as $variant) {
        if (!isset($media['variants'][$variant])) {
            throw new RuntimeException('Upload response is missing variant: ' . $variant);
        }
    }

    $encoded = json_encode($data, JSON_THROW_ON_ERROR);
    if (str_contains($encoded, 'storage_key') || str_contains($encoded, 'private-media-storage')) {
        throw new RuntimeException('Private storage information leaked in the upload response.');
    }

    echo $media['media_id'] . PHP_EOL;
    exit(0);
}

if ($mode === 'failure') {
    if (($data['success'] ?? true) !== false) {
        fwrite(STDERR, "Expected this upload to be rejected.\n");
        exit(1);
    }
    echo "rejected\n";
    exit(0);
}

if ($mode === 'multiple') {
    if (!is_array($data) || count($data) !== 2) {
        throw new RuntimeException('Expected two individual results from multiple upload.');
    }
    foreach ($data as $item) {
        if (($item['success'] ?? false) !== true || !is_array($item['media'] ?? null)) {
            throw new RuntimeException('A file in the multiple upload failed unexpectedly.');
        }
    }
    echo "multiple upload passed\n";
    exit(0);
}

throw new InvalidArgumentException('Unknown upload response assertion mode.');
