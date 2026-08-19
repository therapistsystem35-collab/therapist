<?php

declare(strict_types=1);

/**
 * Regenerate favicon assets from the canonical favicon.ico source artwork.
 *
 * Usage (inside app container):
 *   php scripts/regenerate-favicons.php
 */

$root = dirname(__DIR__);
$canonicalIco = $root . '/public/favicon.ico';
$sourcePng = $root . '/public/Images/icon.png';
$outputDir = $root . '/public';

if (! extension_loaded('gd')) {
    fwrite(STDERR, "GD extension required.\n");
    exit(1);
}

/** @return array<int, int> frame index => pixel size */
function inspectIco(string $path): array
{
    $data = file_get_contents($path);
    if ($data === false || strlen($data) < 6) {
        throw new RuntimeException("Cannot read ICO: {$path}");
    }

    $type = unpack('v', substr($data, 2, 2))[1];
    $count = unpack('v', substr($data, 4, 2))[1];

    if ($type !== 1) {
        throw new RuntimeException('Not a valid ICO (type != 1).');
    }

    $frames = [];
    for ($i = 0; $i < $count; $i++) {
        $entry = substr($data, 6 + ($i * 16), 16);
        $w = ord($entry[0]);
        $h = ord($entry[1]);
        if ($w === 0) {
            $w = 256;
        }
        if ($h === 0) {
            $h = 256;
        }
        $frames[$i] = min($w, $h);
    }

    return $frames;
}

function loadSquareSource(string $iconPng): GdImage
{
    $src = imagecreatefrompng($iconPng);
    if ($src === false) {
        throw new RuntimeException("Cannot load PNG: {$iconPng}");
    }

    $width = imagesx($src);
    $height = imagesy($src);
    $side = min($width, $height);

    $square = imagecreatetruecolor($side, $side);
    if ($square === false) {
        throw new RuntimeException('Failed to create square canvas.');
    }

    $black = imagecolorallocate($square, 0, 0, 0);
    imagefill($square, 0, 0, $black);
    imagecopy(
        $square,
        $src,
        (int) (($side - $width) / 2),
        (int) (($side - $height) / 2),
        0,
        0,
        $width,
        $height,
    );
    imagedestroy($src);

    return $square;
}

function resizeImage(GdImage $source, int $size): GdImage
{
    $target = imagecreatetruecolor($size, $size);
    if ($target === false) {
        throw new RuntimeException("Failed to create {$size}x{$size} canvas.");
    }

    imagealphablending($target, false);
    imagesavealpha($target, true);
    $transparent = imagecolorallocatealpha($target, 0, 0, 0, 127);
    imagefill($target, 0, 0, $transparent);
    imagealphablending($target, true);

    imagecopyresampled(
        $target,
        $source,
        0,
        0,
        0,
        0,
        $size,
        $size,
        imagesx($source),
        imagesy($source),
    );

    return $target;
}

function pngBytes(GdImage $image): string
{
    ob_start();
    imagepng($image);
    $bytes = ob_get_clean();

    if ($bytes === false || $bytes === '') {
        throw new RuntimeException('PNG encoding failed.');
    }

    return $bytes;
}

/** @param array<int, string> $pngBySize PNG bytes keyed by square pixel size */
function buildIco(array $pngBySize): string
{
    ksort($pngBySize);
    $count = count($pngBySize);
    $header = pack('vvv', 0, 1, $count);
    $entries = '';
    $data = '';
    $offset = 6 + ($count * 16);

    foreach ($pngBySize as $size => $png) {
        $dim = $size >= 256 ? 0 : $size;
        $bytes = strlen($png);
        $entries .= pack('CCCCvvVV', $dim, $dim, 0, 0, 1, 32, $bytes, $offset);
        $data .= $png;
        $offset += $bytes;
    }

    return $header . $entries . $data;
}

function writeFile(string $path, string $contents): void
{
    if (file_put_contents($path, $contents) === false) {
        throw new RuntimeException("Failed to write: {$path}");
    }
}

try {
    $frames = inspectIco($canonicalIco);
    echo 'Canonical ICO frames: ' . implode(', ', array_map(
        fn (int $i, int $s): string => "{$s}px",
        array_keys($frames),
        array_values($frames),
    )) . PHP_EOL;

    $hasRequired = array_intersect([16, 32, 48], array_values($frames)) === [16, 32, 48];
    echo $hasRequired
        ? "Canonical ICO contains 16/32/48 frames.\n"
        : "Canonical ICO missing some 16/32/48 frames — regenerating lean set from artwork.\n";

    $source = loadSquareSource($sourcePng);
    $sizes = [16, 32, 48, 180];
    $pngBySize = [];

    foreach ($sizes as $size) {
        $image = resizeImage($source, $size);
        $pngBySize[$size] = pngBytes($image);
        imagedestroy($image);
    }
    imagedestroy($source);

    $icoSizes = [16, 32, 48];
    $icoBytes = buildIco(array_intersect_key($pngBySize, array_flip($icoSizes)));

    writeFile($outputDir . '/favicon.ico', $icoBytes);
    writeFile($outputDir . '/favicon-32x32.png', $pngBySize[32]);
    writeFile($outputDir . '/apple-touch-icon.png', $pngBySize[180]);

    echo "Wrote:\n";
    foreach (['favicon.ico', 'favicon-32x32.png', 'apple-touch-icon.png'] as $file) {
        $path = $outputDir . '/' . $file;
        echo "  {$file}: " . filesize($path) . " bytes, md5=" . md5_file($path) . PHP_EOL;
    }

    if (is_file($outputDir . '/favicon.svg')) {
        unlink($outputDir . '/favicon.svg');
        echo "Removed stale public/favicon.svg (no clean vector source).\n";
    }
} catch (Throwable $e) {
    fwrite(STDERR, $e->getMessage() . PHP_EOL);
    exit(1);
}
