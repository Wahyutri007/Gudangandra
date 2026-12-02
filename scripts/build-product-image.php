<?php

// Convert a generated catalog image into a small, local WebP asset.
$key = $argv[1] ?? '';
$source = $argv[2] ?? '';
if (! preg_match('/^[a-z-]+$/D', $key) || ! is_file($source)) {
    throw new RuntimeException('Usage: php scripts/build-product-image.php vegetable-key source.png');
}
$directory = __DIR__.'/../public/images/products';
if (! is_dir($directory)) mkdir($directory, 0755, true);
$input = imagecreatefromstring(file_get_contents($source));
if (! $input) throw new RuntimeException('Unable to read image.');
$width = 480;
$height = (int) round(imagesy($input) * $width / imagesx($input));
$output = imagecreatetruecolor($width, $height);
imagecopyresampled($output, $input, 0, 0, 0, 0, $width, $height, imagesx($input), imagesy($input));
if (! imagewebp($output, $directory.'/'.$key.'.webp', 86)) throw new RuntimeException('Unable to save image.');
echo $key.'.webp ('.filesize($directory.'/'.$key.'.webp')." bytes)\n";
