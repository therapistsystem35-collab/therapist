<?php

declare(strict_types=1);

namespace App\Domains\Therapists\Support;

use GdImage;
use Illuminate\Validation\ValidationException;

/**
 * Turns an uploaded photo into the square WebP images the app shows. The EXIF orientation is applied
 * first, then the image is cropped to its centre square and re-encoded from pixels, so no EXIF or other
 * metadata (location, camera) survives.
 */
final class TherapistPhotoProcessor
{
    /** Sizes made from every upload: the booking pages use 512, the panel avatar 128. */
    public const array SIZES = [512, 128];

    /** Larger images are refused before decoding, so a crafted file cannot exhaust memory. */
    private const int MAX_SIDE = 8000;

    private const int MIN_SIDE = 128;

    private const int WEBP_QUALITY = 82;

    /**
     * @return array<int, string> size => WebP bytes
     */
    public function process(string $bytes): array
    {
        $info = @getimagesizefromstring($bytes);

        if ($info === false || ! in_array($info[2], [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_WEBP], true)) {
            throw ValidationException::withMessages(['photo' => 'Upload a JPEG, PNG or WebP photo.']);
        }

        [$width, $height] = $info;

        if ($width > self::MAX_SIDE || $height > self::MAX_SIDE) {
            throw ValidationException::withMessages(['photo' => 'This photo is too large. Use one under 8000 pixels on each side.']);
        }

        if ($width < self::MIN_SIDE || $height < self::MIN_SIDE) {
            throw ValidationException::withMessages(['photo' => 'This photo is too small. Use one at least 128 pixels on each side.']);
        }

        $image = @imagecreatefromstring($bytes);

        if (! $image instanceof GdImage) {
            throw ValidationException::withMessages(['photo' => 'This photo could not be read. Try another one.']);
        }

        if ($info[2] === IMAGETYPE_JPEG) {
            $image = $this->orient($image, $this->exifOrientation($bytes));
        }

        $square = $this->centreSquare($image);
        $out = [];

        foreach (self::SIZES as $size) {
            $out[$size] = $this->webp($this->resize($square, $size));
        }

        return $out;
    }

    private function exifOrientation(string $bytes): int
    {
        if (! function_exists('exif_read_data')) {
            return 1;
        }

        $exif = @exif_read_data('data://image/jpeg;base64,'.base64_encode($bytes));

        return is_array($exif) && isset($exif['Orientation']) ? (int) $exif['Orientation'] : 1;
    }

    /**
     * EXIF orientations 2 to 8: mirror and/or rotate so the photo stands the way it was taken.
     */
    private function orient(GdImage $image, int $orientation): GdImage
    {
        if (in_array($orientation, [2, 4, 5, 7], true)) {
            imageflip($image, IMG_FLIP_HORIZONTAL);
        }

        $angle = match ($orientation) {
            3, 4 => 180,
            5, 6 => 270,
            7, 8 => 90,
            default => 0,
        };

        if ($angle === 0) {
            return $image;
        }

        $rotated = imagerotate($image, $angle, 0);

        return $rotated instanceof GdImage ? $rotated : $image;
    }

    private function centreSquare(GdImage $image): GdImage
    {
        $width = imagesx($image);
        $height = imagesy($image);
        $side = min($width, $height);

        $square = $this->canvas($side);
        imagecopy($square, $image, 0, 0, intdiv($width - $side, 2), intdiv($height - $side, 2), $side, $side);

        return $square;
    }

    private function resize(GdImage $square, int $size): GdImage
    {
        $out = $this->canvas($size);
        imagecopyresampled($out, $square, 0, 0, 0, 0, $size, $size, imagesx($square), imagesy($square));

        return $out;
    }

    /**
     * A transparent true colour canvas, so a PNG with transparency keeps it.
     */
    private function canvas(int $side): GdImage
    {
        $canvas = imagecreatetruecolor($side, $side);
        imagealphablending($canvas, false);
        imagesavealpha($canvas, true);
        imagefill($canvas, 0, 0, (int) imagecolorallocatealpha($canvas, 0, 0, 0, 127));

        return $canvas;
    }

    private function webp(GdImage $image): string
    {
        ob_start();
        imagewebp($image, null, self::WEBP_QUALITY);

        return (string) ob_get_clean();
    }
}
