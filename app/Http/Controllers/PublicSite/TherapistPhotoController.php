<?php

declare(strict_types=1);

namespace App\Http\Controllers\PublicSite;

use App\Domains\Therapists\Services\TherapistPhotoService;
use Illuminate\Http\Response;

/**
 * Serves a therapist's profile photo from the avatars disk. Public: the booking pages show it. The
 * URL carries the photo's version, so the answer can be cached for a year.
 */
final class TherapistPhotoController
{
    public function __construct(private readonly TherapistPhotoService $photos) {}

    public function show(int $therapist, int $size): Response
    {
        $bytes = $this->photos->read($therapist, $size);

        abort_if($bytes === null, 404);

        return response($bytes, 200, [
            'Content-Type' => 'image/webp',
            'Cache-Control' => 'public, max-age=31536000, immutable',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
