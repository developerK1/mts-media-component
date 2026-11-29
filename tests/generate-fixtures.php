<?php

declare(strict_types=1);

if (!extension_loaded('gd')) {
    fwrite(STDERR, "GD is required to generate integration-test fixtures.\n");
    exit(1);
}

if (!function_exists('imagewebp')) {
    fwrite(STDERR, "GD must be compiled with WebP support.\n");
    exit(1);
}

$directory = $argv[1] ?? sys_get_temp_dir() . '/mts-media-fixtures';
if (!is_dir($directory) && !mkdir($directory, 0750, true) && !is_dir($directory)) {
    throw new RuntimeException('Could not create the fixture directory.');
}

$image = imagecreatetruecolor(240, 160);
if (!$image instanceof GdImage) {
    throw new RuntimeException('Could not create GD fixture image.');
}

$background = imagecolorallocate($image, 35, 105, 170);
$foreground = imagecolorallocate($image, 255, 255, 255);
imagefilledrectangle($image, 0, 0, 239, 159, $background);
imagestring($image, 5, 12, 65, 'MTS MEDIA TEST', $foreground);

if (!imagejpeg($image, $directory . '/test.jpg', 85)) {
    throw new RuntimeException('Could not create JPEG test fixture.');
}
if (!imagepng($image, $directory . '/test.png', 6)) {
    throw new RuntimeException('Could not create PNG test fixture.');
}
if (!imagewebp($image, $directory . '/test.webp', 82)) {
    throw new RuntimeException('Could not create WebP test fixture.');
}
imagedestroy($image);

file_put_contents($directory . '/unsupported.txt', 'This is not an image.');
$oversized = $directory . '/oversized.jpg';
copy($directory . '/test.jpg', $oversized);
file_put_contents($oversized, str_repeat('x', 5 * 1024 * 1024 + 1), FILE_APPEND);

echo $directory . PHP_EOL;
