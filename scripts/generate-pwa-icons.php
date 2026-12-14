<?php

/**
 * Generate the PWA / home-screen icons (C8) from the local FedEx logo.
 *
 * Usage: php scripts/generate-pwa-icons.php
 * Output: public/portal-assets/icons/{icon-192,icon-512,icon-maskable-512,apple-touch-icon}.png
 *
 * FedEx purple (#4d148c) background with the white/orange FedEx logo centred.
 * Maskable icons keep the logo inside the 80% safe zone.
 */
$root = dirname(__DIR__);
$logoPath = $root . '/public/portal-assets/fedex-logo.png';
$outDir = $root . '/public/portal-assets/icons';

if (! is_file($logoPath)) {
    fwrite(STDERR, "Logo not found: {$logoPath}\n");
    exit(1);
}
if (! function_exists('imagecreatetruecolor')) {
    fwrite(STDERR, "PHP GD extension is required.\n");
    exit(1);
}
if (! is_dir($outDir) && ! @mkdir($outDir, 0775, true)) {
    fwrite(STDERR, "Could not create {$outDir}\n");
    exit(1);
}

$logo = imagecreatefrompng($logoPath);
if (! $logo) {
    fwrite(STDERR, "Could not read the FedEx logo PNG.\n");
    exit(1);
}
$logoW = imagesx($logo);
$logoH = imagesy($logo);

/**
 * Compose a square icon: purple canvas + centred logo scaled to $logoRatio of the width.
 */
$make = function (int $size, float $logoRatio, string $filename) use ($logo, $logoW, $logoH, $outDir): void {
    $canvas = imagecreatetruecolor($size, $size);
    imagesavealpha($canvas, false);
    $purple = imagecolorallocate($canvas, 0x4d, 0x14, 0x8c);
    imagefilledrectangle($canvas, 0, 0, $size, $size, $purple);

    $targetW = (int) round($size * $logoRatio);
    $targetH = (int) round($targetW * $logoH / $logoW);
    $dstX = (int) round(($size - $targetW) / 2);
    $dstY = (int) round(($size - $targetH) / 2);

    imagealphablending($canvas, true);
    imagesavealpha($canvas, false);
    imagecopyresampled($canvas, $logo, $dstX, $dstY, 0, 0, $targetW, $targetH, $logoW, $logoH);

    $path = $outDir . '/' . $filename;
    imagepng($canvas, $path, 9);
    imagedestroy($canvas);
    echo 'wrote ' . $filename . ' (' . $size . 'x' . $size . ')' . PHP_EOL;
};

$make(192, 0.72, 'icon-192.png');
$make(512, 0.72, 'icon-512.png');
$make(512, 0.58, 'icon-maskable-512.png'); // logo inside the maskable safe zone
$make(180, 0.74, 'apple-touch-icon.png');

imagedestroy($logo);
echo "Done.\n";
