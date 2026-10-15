<?php

declare(strict_types=1);

namespace App\Domains\Exercises\Actions;

use App\Domains\Exercises\DTO\SharedExerciseFile;
use App\Domains\Exercises\Interface\Services\IExerciseShareMediaService;
use App\Domains\Exercises\Interface\Services\IExerciseShareService;
use App\Domains\Exercises\Models\ExerciseDocument;
use Illuminate\Support\Str;

/**
 * The picture of a shared exercise: the original to play inline, or the file
 * to save (an animated GIF for webp) named after the exercise.
 */
final class GetSharedExerciseFileAction
{
    public function __construct(
        private readonly IExerciseShareService $shareService,
        private readonly IExerciseShareMediaService $mediaService,
    ) {}

    /**
     * @return array{file: SharedExerciseFile, fileName: string}|null null when the token is unknown, revoked or has no picture
     */
    public function execute(string $token, bool $forDownload): ?array
    {
        $exercise = $this->shareService->findShared($token)?->exercise;
        $document = $exercise?->coverImageDocument;

        if (! $document instanceof ExerciseDocument) {
            return null;
        }

        $file = $forDownload ? $this->mediaService->download($document) : $this->mediaService->original($document);

        return $file === null ? null : [
            'file' => $file,
            'fileName' => self::fileName((string) $exercise->name, $file->extension),
        ];
    }

    /** "3/4 Sit-Up" becomes "3-4-sit-up.gif". Always ASCII, so it is safe as a plain header filename. */
    public static function fileName(string $exerciseName, string $extension): string
    {
        $slug = Str::slug(str_replace(['/', '\\'], ' ', $exerciseName));

        return ($slug !== '' ? $slug : 'exercise').'.'.$extension;
    }
}
