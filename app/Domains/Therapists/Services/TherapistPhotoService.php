<?php

declare(strict_types=1);

namespace App\Domains\Therapists\Services;

use App\Domains\Therapists\Models\TherapistPhoto;
use App\Domains\Therapists\Support\TherapistPhotoProcessor;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Where a therapist's photo is stored and served from. Files: avatars/{therapist_id}/{size}.webp on
 * the avatars disk (config filesystems.avatars_disk), never the private documents bucket. Pages link
 * to the cached app route, which carries the version so a new photo is a new URL.
 */
final class TherapistPhotoService
{
    public function __construct(private readonly TherapistPhotoProcessor $processor) {}

    /**
     * Processes and stores a new photo, then records its version. Returns the new version.
     */
    public function store(int $therapistId, string $bytes): string
    {
        $images = $this->processor->process($bytes);

        foreach ($images as $size => $webp) {
            $this->disk()->put($this->path($therapistId, $size), $webp);
        }

        $version = Str::lower(Str::random(12));

        TherapistPhoto::query()->updateOrCreate(['therapist_id' => $therapistId], ['version' => $version]);

        return $version;
    }

    public function remove(int $therapistId): bool
    {
        $photo = TherapistPhoto::query()->where('therapist_id', $therapistId)->first();

        if ($photo === null) {
            return false;
        }

        foreach (TherapistPhotoProcessor::SIZES as $size) {
            $this->disk()->delete($this->path($therapistId, $size));
        }

        $photo->delete();

        return true;
    }

    /**
     * The photo's URL at one of TherapistPhotoProcessor::SIZES, or null when there is none.
     */
    public function urlFor(int $therapistId, int $size = 512): ?string
    {
        $version = TherapistPhoto::query()->where('therapist_id', $therapistId)->value('version');

        if ($version === null || ! in_array($size, TherapistPhotoProcessor::SIZES, true)) {
            return null;
        }

        return route('therapist-photo', ['therapist' => $therapistId, 'size' => $size, 'v' => $version]);
    }

    /**
     * The stored WebP bytes, or null when there is no photo of that size.
     */
    public function read(int $therapistId, int $size): ?string
    {
        if (! in_array($size, TherapistPhotoProcessor::SIZES, true)
            || ! TherapistPhoto::query()->where('therapist_id', $therapistId)->exists()) {
            return null;
        }

        $path = $this->path($therapistId, $size);

        return $this->disk()->exists($path) ? $this->disk()->get($path) : null;
    }

    private function path(int $therapistId, int $size): string
    {
        return 'avatars/'.$therapistId.'/'.$size.'.webp';
    }

    private function disk(): Filesystem
    {
        return Storage::disk((string) config('filesystems.avatars_disk', 'public'));
    }
}
