<?php

declare(strict_types=1);

namespace App\Http\Data\Admin\Patients;

use App\Core\Support\EncryptedId;
use App\Domains\Users\Models\User;
use Spatie\LaravelData\Data;

/** The patient's therapist (by therapist profile id). */
final class AdminPatientTherapistData extends Data
{
    public function __construct(
        public ?string $id,
        public string $name,
        public ?string $type,
    ) {}

    public static function forTherapist(?User $therapist): ?self
    {
        if ($therapist === null) {
            return null;
        }

        $profile = $therapist->therapistProfile;

        return new self(
            id: $profile !== null ? EncryptedId::encode((int) $profile->id) : null,
            name: trim(($therapist->first_name ?? '').' '.($therapist->last_name ?? '')),
            type: $profile?->type?->value,
        );
    }
}
