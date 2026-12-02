<?php

// Deterministic application artwork, generated with PHP GD.
foreach ([192, 512] as $size) {
    $im = imagecreatetruecolor($size, $size);
    imageantialias($im, true);
    $green = imagecolorallocate($im, 36, 118, 78);
    $white = imagecolorallocate($im, 255, 255, 255);
    imagefill($im, 0, 0, $green);
    $s = $size / 192;
    imagesetthickness($im, (int) (8 * $s));
    $points = [145, 45, 106, 42, 74, 52, 53, 76, 48, 102, 56, 124, 78, 137, 105, 130, 126, 112, 139, 87, 145, 45];
    $points = array_map(fn ($v) => (int) round($v * $s), $points);
    imagepolygon($im, $points, $white);
    imageline($im, (int) (43 * $s), (int) (151 * $s), (int) (119 * $s), (int) (74 * $s), $white);
    imageline($im, (int) (73 * $s), (int) (121 * $s), (int) (73 * $s), (int) (89 * $s), $white);
    imageline($im, (int) (97 * $s), (int) (98 * $s), (int) (132 * $s), (int) (98 * $s), $white);
    imagepng($im,__DIR__.'/../public/icons/app-'.$size.'.png');
}
