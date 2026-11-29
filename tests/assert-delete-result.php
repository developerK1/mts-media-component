<?php

declare(strict_types=1);

$path = $argv[1] ?? '';
$data = json_decode((string) file_get_contents($path), true, 512, JSON_THROW_ON_ERROR);
if (($data['deleted'] ?? false) !== true) {
    fwrite(STDERR, "Media deletion did not succeed.\n");
    exit(1);
}
echo "delete passed\n";
