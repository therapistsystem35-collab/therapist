<?php

declare(strict_types=1);

namespace App\Domains\Exercises\Services;

use App\Domains\Exercises\Interface\Services\IExerciseFrameExtractor;
use Illuminate\Support\Facades\Log;
use Imagick;
use ImagickPixel;
use Throwable;

/**
 * Pulls JPEG frames out of an exercise picture with Imagick. Animations are
 * coalesced first, because animated WebP stores delta frames (sub-rectangles
 * blended onto the previous one); only coalesced frames are whole pictures.
 */
final class ImagickExerciseFrameExtractor implements IExerciseFrameExtractor
{
    public const int STILL_MAX_SIDE = 900;

    public const int ANIMATION_MAX_SIDE = 400;

    public const int JPEG_QUALITY = 82;

    /** More frames than this is not an exercise demo; skip rather than coalesce into memory. */
    private const int MAX_FRAMES = 300;

    public function extract(string $bytes): ?array
    {
        if (! extension_loaded('imagick')) {
            Log::warning('Exercise program PDF: imagick is not installed, picture left out.');

            return null;
        }

        $source = null;
        $coalesced = null;

        try {
            $source = new Imagick;
            $source->readImageBlob($bytes);
            $count = $source->getNumberImages();

            if ($count < 1 || $count > self::MAX_FRAMES) {
                return null;
            }

            if ($count === 1) {
                return [$this->jpeg($source, self::STILL_MAX_SIDE)];
            }

            $coalesced = $source->coalesceImages();
            $jpegs = [];

            foreach ($this->frameIndexes($count) as $index) {
                $coalesced->setIteratorIndex($index);
                $jpegs[] = $this->jpeg($coalesced->getImage(), self::ANIMATION_MAX_SIDE);
            }

            return $jpegs;
        } catch (Throwable $exception) {
            Log::warning('Exercise program PDF: frame extraction failed.', ['reason' => $exception::class]);

            return null;
        } finally {
            $coalesced?->clear();
            $source?->clear();
        }
    }

    /**
     * First, middle and last; fewer when the animation is shorter.
     *
     * @return list<int>
     */
    private function frameIndexes(int $count): array
    {
        return array_values(array_unique([0, intdiv($count - 1, 2), $count - 1]));
    }

    private function jpeg(Imagick $frame, int $maxSide): string
    {
        $frame->setImagePage(0, 0, 0, 0);

        if (method_exists($frame, 'autoOrient')) {
            $frame->autoOrient();
        }

        $width = $frame->getImageWidth();
        $height = $frame->getImageHeight();

        if (max($width, $height) > $maxSide) {
            $frame->thumbnailImage($maxSide, $maxSide, true);
        }

        // JPEG has no alpha: flatten transparent areas onto white.
        $canvas = new Imagick;
        $canvas->newImage($frame->getImageWidth(), $frame->getImageHeight(), new ImagickPixel('white'));
        $canvas->compositeImage($frame, Imagick::COMPOSITE_OVER, 0, 0);
        $canvas->setImageFormat('jpeg');
        $canvas->setImageCompressionQuality(self::JPEG_QUALITY);
        $canvas->stripImage();

        $blob = $canvas->getImageBlob();
        $canvas->clear();
        $frame->clear();

        return $blob;
    }
}
