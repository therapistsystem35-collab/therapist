<?php

declare(strict_types=1);

/**
 * Regenerate favicon PNG derivatives from the canonical favicon.ico artwork.
 *
 * Usage (inside app container):
 *   php scripts/regenerate-favicons.php              # derivatives only (default)
 *   php scripts/regenerate-favicons.php --full       # also rewrite a lean favicon.ico (legacy)
 */

$root = dirname(__DIR__);
$canonicalIco = $root . '/public/favicon.ico';
$outputDir = $root . '/public';
$derivativesOnly = ! in_array('--full', $argv ?? [], true);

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

/** @return array{index: int, side: int, offset: int, size: int} */
function findLargestIcoFrame(string $path): array
{
    $data = file_get_contents($path);
    if ($data === false) {
        throw new RuntimeException("Cannot read ICO: {$path}");
    }

    $count = unpack('v', substr($data, 4, 2))[1];
    $best = null;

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
        $size = unpack('V', substr($entry, 8, 4))[1];
        $offset = unpack('V', substr($entry, 12, 4))[1];
        $side = min($w, $h);

        if ($best === null || $side > $best['side']) {
            $best = [
                'index' => $i,
                'side' => $side,
                'offset' => $offset,
                'size' => $size,
            ];
        }
    }

    if ($best === null) {
        throw new RuntimeException('No ICO frames found.');
    }

    return $best;
}

function loadIcoFrameAsImage(string $path, int $frameIndex): GdImage
{
    $data = file_get_contents($path);
    if ($data === false) {
        throw new RuntimeException("Cannot read ICO: {$path}");
    }

    $entry = substr($data, 6 + ($frameIndex * 16), 16);
    $size = unpack('V', substr($entry, 8, 4))[1];
    $offset = unpack('V', substr($entry, 12, 4))[1];
    $bmp = substr($data, $offset, $size);

    if (str_starts_with($bmp, "\x89PNG\r\n\x1a\n")) {
        $image = imagecreatefromstring($bmp);
        if ($image === false) {
            throw new RuntimeException("Failed to decode PNG frame {$frameIndex}.");
        }

        return $image;
    }

    $width = unpack('V', substr($bmp, 4, 4))[1];
    $height = (int) (unpack('V', substr($bmp, 8, 4))[1] / 2);
    $headerSize = unpack('V', substr($bmp, 0, 4))[1];
    $bpp = unpack('v', substr($bmp, 14, 2))[1];

    if ($bpp !== 32) {
        throw new RuntimeException("Unsupported ICO BMP bpp={$bpp} in frame {$frameIndex}.");
    }

    $pixelOffset = $headerSize;
    $rowSize = $width * 4;

    $image = imagecreatetruecolor($width, $height);
    if ($image === false) {
        throw new RuntimeException('Failed to create canvas from ICO frame.');
    }

    imagealphablending($image, false);
    imagesavealpha($image, true);

    for ($y = 0; $y < $height; $y++) {
        $sourceY = $height - 1 - $y;

        for ($x = 0; $x < $width; $x++) {
            $pos = $pixelOffset + ($sourceY * $rowSize) + ($x * 4);
            $blue = ord($bmp[$pos]);
            $green = ord($bmp[$pos + 1]);
            $red = ord($bmp[$pos + 2]);
            $alpha = ord($bmp[$pos + 3]);
            $gdAlpha = 127 - (int) round($alpha * 127 / 255);
            $color = imagecolorallocatealpha($image, $red, $green, $blue, $gdAlpha);
            imagesetpixel($image, $x, $y, $color);
        }
    }

    return $image;
}

function loadSquareSourceFromIco(string $icoPath): GdImage
{
    $frame = findLargestIcoFrame($icoPath);
    echo "Source frame {$frame['index']} at {$frame['side']}px from favicon.ico\n";

    return loadIcoFrameAsImage($icoPath, $frame['index']);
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
    if (! is_file($canonicalIco)) {
        throw new RuntimeException("Missing canonical ICO: {$canonicalIco}");
    }

    $frames = inspectIco($canonicalIco);
    echo 'Canonical ICO frames: ' . implode(', ', array_map(
        fn (int $i, int $s): string => "{$s}px",
        array_keys($frames),
        array_values($frames),
    )) . PHP_EOL;

    $source = loadSquareSourceFromIco($canonicalIco);
    $derivativeSizes = [32, 180];
    $pngBySize = [];

    foreach ($derivativeSizes as $size) {
        $image = resizeImage($source, $size);
        $pngBySize[$size] = pngBytes($image);
        imagedestroy($image);
    }
    imagedestroy($source);

    writeFile($outputDir . '/favicon-32x32.png', $pngBySize[32]);
    writeFile($outputDir . '/apple-touch-icon.png', $pngBySize[180]);

    echo "Wrote derivatives:\n";
    foreach (['favicon-32x32.png', 'apple-touch-icon.png'] as $file) {
        $path = $outputDir . '/' . $file;
        $info = getimagesize($path);
        $dims = is_array($info) ? "{$info[0]}x{$info[1]}" : 'unknown';
        echo "  {$file}: {$dims}, " . filesize($path) . " bytes, md5=" . md5_file($path) . PHP_EOL;
    }

    if (! $derivativesOnly) {
        $icoSizes = [16, 32, 48];
        $icoPngBySize = [];
        $source = loadSquareSourceFromIco($canonicalIco);

        foreach ($icoSizes as $size) {
            $image = resizeImage($source, $size);
            $icoPngBySize[$size] = pngBytes($image);
            imagedestroy($image);
        }
        imagedestroy($source);

        writeFile($outputDir . '/favicon.ico', buildIco($icoPngBySize));
        echo "Rewrote lean favicon.ico (" . filesize($outputDir . '/favicon.ico') . " bytes).\n";
    } else {
        echo "Skipped favicon.ico rewrite (derivatives-only mode).\n";
    }

    if (is_file($outputDir . '/favicon.svg')) {
        unlink($outputDir . '/favicon.svg');
        echo "Removed stale public/favicon.svg (no clean vector source).\n";
    }
} catch (Throwable $e) {
    fwrite(STDERR, $e->getMessage() . PHP_EOL);
    exit(1);
}
