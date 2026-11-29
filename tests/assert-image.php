<?php

declare(strict_types=1);

$path = $argv[1] ?? '';
$info = is_file($path) ? @getimagesize($path) : false;
if ($info === false) {
    fwrite(STDERR, "Delivered response is not a valid image.\n");
    exit(1);
}
echo $info[0] . 'x' . $info[1] . ' ' . $info['mime'] . PHP_EOL;
