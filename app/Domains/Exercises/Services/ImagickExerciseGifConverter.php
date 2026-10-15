<?php

declare(strict_types=1);

namespace App\Domains\Exercises\Services;

use App\Domains\Exercises\Interface\Services\IExerciseGifConverter;
use Illuminate\Support\Facades\Log;
use Imagick;
use Throwable;

/**
 * Animated WebP to animated GIF with Imagick. Frames are coalesced into whole
 * pictures and written with "none" disposal, so every frame keeps the full
 * canvas; "background" disposal would leave the unchanged areas transparent.
 */
final class ImagickExerciseGifConverter implements IExerciseGifConverter
{
    /** Phones show the GIF at screen width; larger sources are scaled down, frame count unchanged. */
    public const int MAX_SIDE = 600;

    /** More frames than this is not an exercise demo; skip rather than coalesce into memory. */
    private const int MAX_FRAMES = 300;

    public function toGif(string $bytes): ?string
    {
        if (! extension_loaded('imagick')) {
            Log::warning('Exercise share: imagick is not installed, no GIF made.');

            return null;
        }

        $source = null;
        $frames = null;
        $optimized = null;

        try {
            $source = new Imagick;
            $source->readImageBlob($bytes);
            $count = $source->getNumberImages();

            if ($count < 1 || $count > self::MAX_FRAMES) {
                return null;
            }

            $frames = $source->coalesceImages();
            $width = $frames->getImageWidth();
            $height = $frames->getImageHeight();
            $resize = max($width, $height) > self::MAX_SIDE;

            foreach ($frames as $frame) {
                if ($resize) {
                    $frame->thumbnailImage(self::MAX_SIDE, self::MAX_SIDE, true);
                    $frame->setImagePage(0, 0, 0, 0);
                }

                $frame->setImageFormat('gif');
                $frame->setImageDispose(Imagick::DISPOSE_NONE);
            }

            $frames->setImageIterations(0);
            $optimized = $frames->deconstructImages();
            $optimized->setImageFormat('gif');
            $optimized->setImageIterations(0);

            return $optimized->getImagesBlob();
        } catch (Throwable $exception) {
            Log::warning('Exercise share: GIF conversion failed.', ['reason' => $exception::class]);

            return null;
        } finally {
            $optimized?->clear();
            $frames?->clear();
            $source?->clear();
        }
    }
}
