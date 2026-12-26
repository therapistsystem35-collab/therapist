<?php

declare(strict_types=1);

namespace App\Domains\Exercises\Services;

use App\Domains\Exercises\DTO\ExerciseProgramMedia;
use App\Domains\Exercises\Interface\Services\IExerciseFrameExtractor;
use App\Domains\Exercises\Models\Exercise;
use App\Domains\Exercises\Models\ExerciseDocument;
use App\Domains\Exercises\Repositories\ExerciseProgramRepository;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use League\Flysystem\UnableToReadFile;
use Throwable;

/**
 * Builds the picture block of a card. Extracted frames are cached per
 * document id and updated_at, so repeated exports skip the decoding; the
 * stored file itself is only ever read.
 */
class ExerciseProgramMediaService
{
    /** Larger source files are not decoded (memory guard). */
    public const int MAX_SOURCE_BYTES = 10_000_000;

    private const int CACHE_DAYS = 30;

    /** The media slot is the left cell of the card's top row: about 150 pt (200 px) wide, a still at most as high. */
    public const int STILL_MAX_WIDTH_PX = 200;

    public const int STILL_MAX_HEIGHT_PX = 200;

    /** Three frames of about 46 pt (62 px) each, with their gaps, fill the slot. */
    public const int STRIP_FRAME_MAX_PX = 62;

    /** @var array<int, ExerciseProgramMedia|null> */
    private array $memo = [];

    public function __construct(
        private readonly ExerciseProgramRepository $repository,
        private readonly IExerciseFrameExtractor $extractor,
    ) {}

    /**
     * Picture block for one exercise card, or null when there is no usable
     * media. Never throws: any failure is logged and the card goes without media.
     */
    public function mediaFor(Exercise $exercise): ?ExerciseProgramMedia
    {
        $exerciseId = (int) $exercise->getKey();

        if (! array_key_exists($exerciseId, $this->memo)) {
            $this->memo[$exerciseId] = $this->resolve($exercise);
        }

        return $this->memo[$exerciseId];
    }

    private function resolve(Exercise $exercise): ?ExerciseProgramMedia
    {
        $document = null;

        try {
            $document = $exercise->coverImageDocument;

            if (! $document instanceof ExerciseDocument || ! $document->isImage()) {
                return null;
            }

            $uris = $this->frameUris($document);

            if ($uris === null) {
                Log::warning('Exercise program PDF: picture left out.', ['exercise_id' => $exercise->getKey()]);

                return null;
            }

            return $this->block($uris);
        } catch (UnableToReadFile $exception) {
            // The row exists but its object is gone from the bucket: a data problem, not a decoding one.
            Log::warning('Exercise program PDF: picture file is missing from storage.', [
                'exercise_id' => $exercise->getKey(),
                'document_id' => $document?->getKey(),
                'file_path' => $document?->file_path,
                'reason' => $exception::class,
            ]);

            return null;
        } catch (Throwable $exception) {
            Log::warning('Exercise program PDF: picture left out.', [
                'exercise_id' => $exercise->getKey(),
                'reason' => $exception::class,
            ]);

            return null;
        }
    }

    /**
     * @return list<string>|null JPEG data URIs
     */
    private function frameUris(ExerciseDocument $document): ?array
    {
        $key = sprintf('exercise-program-frames:%d:%d', $document->getKey(), $document->updated_at?->getTimestamp() ?? 0);

        try {
            $cached = Cache::get($key);

            if (is_array($cached) && $cached !== []) {
                return array_values($cached);
            }
        } catch (Throwable) {
            // A cache outage only costs the decoding time.
        }

        $bytes = $this->repository->documentBytes($document, self::MAX_SOURCE_BYTES);
        $jpegs = $bytes === null ? null : $this->extractor->extract($bytes);

        if ($jpegs === null || $jpegs === []) {
            return null;
        }

        $uris = array_map(static fn (string $jpeg): string => 'data:image/jpeg;base64,'.base64_encode($jpeg), $jpegs);

        try {
            Cache::put($key, $uris, now()->addDays(self::CACHE_DAYS));
        } catch (Throwable) {
            // Not cached; the next export decodes again.
        }

        return $uris;
    }

    /**
     * @param  list<string>  $uris
     */
    private function block(array $uris): ExerciseProgramMedia
    {
        if (count($uris) === 1) {
            [$width, $height] = $this->fit($uris[0], self::STILL_MAX_WIDTH_PX, self::STILL_MAX_HEIGHT_PX);

            return new ExerciseProgramMedia(false, [['uri' => $uris[0], 'label' => null, 'width' => $width, 'height' => $height]]);
        }

        $labels = count($uris) === 3 ? ['Start', 'Middle', 'End'] : ['Start', 'End'];
        $frames = [];

        foreach ($uris as $index => $uri) {
            [$width, $height] = $this->fit($uri, self::STRIP_FRAME_MAX_PX, self::STRIP_FRAME_MAX_PX);
            $frames[] = ['uri' => $uri, 'label' => $labels[$index], 'width' => $width, 'height' => $height];
        }

        return new ExerciseProgramMedia(true, $frames);
    }

    /**
     * Printed size inside a box, scaled down only: a small source is never enlarged.
     *
     * @return array{int, int}
     */
    private function fit(string $dataUri, int $maxWidth, int $maxHeight): array
    {
        $size = @getimagesizefromstring((string) base64_decode(substr($dataUri, (int) strpos($dataUri, ',') + 1)));

        if ($size === false || $size[0] <= 0 || $size[1] <= 0) {
            return [min($maxWidth, $maxHeight), min($maxWidth, $maxHeight)];
        }

        $scale = min(1.0, $maxWidth / $size[0], $maxHeight / $size[1]);

        return [max(1, (int) round($size[0] * $scale)), max(1, (int) round($size[1] * $scale))];
    }
}
