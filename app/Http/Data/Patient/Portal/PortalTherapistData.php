<?php

declare(strict_types=1);

namespace App\Http\Data\Patient\Portal;

use App\Domains\Patients\Support\PhoneDisplayFormatter;
use App\Domains\Users\Models\User;
use Illuminate\Support\Str;
use Spatie\LaravelData\Data;

/** The therapist on a patient's home card and therapist page. */
final class PortalTherapistData extends Data
{
    public function __construct(
        public ?string $name,
        /** A TherapistType value. */
        public ?string $type,
        public ?string $phone,
        public ?string $phoneDisplay,
        public ?string $email,
    ) {}

    /** @param  bool  $displayWhenEmpty  the home card formats an empty phone too ('' rather than null) */
    public static function forTherapist(?User $therapist, PhoneDisplayFormatter $phones, bool $displayWhenEmpty): self
    {
        $name = trim(collect([$therapist?->first_name, $therapist?->last_name])->filter()->implode(' '));

        return new self(
            name: $name !== '' ? Str::title($name) : null,
            type: $therapist?->therapistProfile?->type?->value,
            phone: $therapist?->phone,
            phoneDisplay: $displayWhenEmpty || filled($therapist?->phone) ? $phones->format($therapist?->phone) : null,
            email: $therapist?->email,
        );
    }
}
