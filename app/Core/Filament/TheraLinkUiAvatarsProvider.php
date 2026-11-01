<?php

declare(strict_types=1);

namespace App\Core\Filament;

use App\Domains\Therapists\Services\TherapistPhotoService;
use App\Domains\Users\Models\User;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Model;

/**
 * A therapist's own photo when one is uploaded (Profile settings), otherwise initials on the panel colour.
 */
final class TheraLinkUiAvatarsProvider
{
    /** @var array<string, string> */
    private const array BACKGROUNDS = [
        'admin' => '3E6AB3',
        'physio' => '1A6B9E',
        'patient' => '0EA5E9',
    ];

    public function get(Model|Authenticatable $record, ?string $panel = null): string
    {
        if ($record instanceof User && $record->isPhysioTherapist()) {
            $photo = app(TherapistPhotoService::class)->urlFor((int) $record->id, 128);

            if ($photo !== null) {
                return $photo;
            }
        }

        $name = $record instanceof User
            ? $record->fullName()
            : (string) ($record->name ?? '');

        $initials = str($name)
            ->trim()
            ->explode(' ')
            ->map(fn (string $segment): string => filled($segment) ? mb_substr($segment, 0, 1) : '')
            ->join(' ');

        $background = self::BACKGROUNDS[$panel ?? 'admin'] ?? '3E6AB3';

        return 'https://ui-avatars.com/api/?name='.urlencode($initials).'&color=FFFFFF&background='.urlencode($background);
    }
}
