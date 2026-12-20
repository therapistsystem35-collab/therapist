<?php

declare(strict_types=1);

namespace App\Domains\Exercises\Services;

use App\Domains\Exercises\DTO\SharedExerciseFile;
use App\Domains\Exercises\Interface\Services\IExerciseGifConverter;
use App\Domains\Exercises\Models\ExerciseDocument;
use App\Domains\Exercises\Repositories\ExerciseProgramRepository;
use App\Domains\Exercises\Repositories\ExerciseShareRepository;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

/**
 * Media of the public play page. The original is only ever read from the
 * bucket; the GIF made from a webp is written to the local disk once per
 * document id and updated_at and served from there afterwards.
 */
class ExerciseShareMediaService
{
    public const string GIF_DISK = 'local';

    public const string GIF_DIRECTORY = 'exercise-share-gifs';

    private const int LOCK_SECONDS = 60;

    private const int LOCK_WAIT_SECONDS = 20;

    /** @var array<string, string> */
    private const array MIME_TYPES = [
        'webp' => 'image/webp',
        'jpg' => 'image/jpeg',
        'jpeg' => 'image/jpeg',
        'png' => 'image/png',
    ];

    public function __construct(
        private readonly ExerciseShareRepository $shareRepository,
        private readonly ExerciseProgramRepository $programRepository,
        private readonly IExerciseGifConverter $converter,
    ) {}

    /** The stored original, to show inline. Null when it cannot be read. */
    public function original(ExerciseDocument $document): ?SharedExerciseFile
    {
        $extension = $this->extension($document);

        if ($extension === null) {
            return null;
        }

        $stream = $this->shareRepository->documentStream($document);

        if ($stream === null) {
            Log::warning('Exercise share: picture file is missing from storage.', ['document_id' => $document->getKey()]);

            return null;
        }

        $size = $document->file_size !== null ? (int) $document->file_size : null;

        return new SharedExerciseFile($stream, self::MIME_TYPES[$extension], $extension, $size > 0 ? $size : null);
    }

    /**
     * The file a patient saves: an animated GIF for webp (converted once, then served
     * from the local cache), the original for jpg and png. Null when it cannot be produced.
     */
    public function download(ExerciseDocument $document): ?SharedExerciseFile
    {
        $extension = $this->extension($document);

        if ($extension === null) {
            return null;
        }

        if ($extension !== 'webp') {
            return $this->original($document);
        }

        $path = self::gifPath($document);

        if (! $this->disk()->exists($path) && ! $this->convert($document, $path)) {
            return null;
        }

        $stream = $this->disk()->readStream($path);

        return is_resource($stream)
            ? new SharedExerciseFile($stream, 'image/gif', 'gif', (int) $this->disk()->size($path))
            : null;
    }

    /** Local cache path of a document's GIF: a new upload (new updated_at) gets a new file. */
    public static function gifPath(ExerciseDocument $document): string
    {
        return sprintf(
            '%s/%d-%d.gif',
            self::GIF_DIRECTORY,
            $document->getKey(),
            $document->updated_at?->getTimestamp() ?? 0,
        );
    }

    private function convert(ExerciseDocument $document, string $path): bool
    {
        try {
            // One conversion per file even when several phones ask at once.
            return (bool) Cache::lock('exercise-share-gif:'.$path, self::LOCK_SECONDS)
                ->block(self::LOCK_WAIT_SECONDS, function () use ($document, $path): bool {
                    if ($this->disk()->exists($path)) {
                        return true;
                    }

                    $bytes = $this->programRepository->documentBytes($document, ExerciseProgramMediaService::MAX_SOURCE_BYTES);
                    $gif = $bytes === null ? null : $this->converter->toGif($bytes);

                    if ($gif === null) {
                        Log::warning('Exercise share: no GIF made.', ['document_id' => $document->getKey()]);

                        return false;
                    }

                    // Written under a temporary name and moved, so a reader never sees half a file.
                    $temporary = $path.'.'.Str::random(8).'.tmp';

                    return $this->disk()->put($temporary, $gif) && $this->disk()->move($temporary, $path);
                });
        } catch (Throwable $exception) {
            Log::warning('Exercise share: no GIF made.', [
                'document_id' => $document->getKey(),
                'reason' => $exception::class,
            ]);

            return false;
        }
    }

    private function extension(ExerciseDocument $document): ?string
    {
        if (! $document->isImage()) {
            return null;
        }

        $extension = strtolower((string) $document->file_type);

        return array_key_exists($extension, self::MIME_TYPES) ? $extension : null;
    }

    private function disk(): Filesystem
    {
        return Storage::disk(self::GIF_DISK);
    }
}
