<?php

declare(strict_types=1);

namespace App\Http\Data\Physio\PatientRecord;

use App\Core\Support\EncryptedId;
use App\Domains\Patients\Models\GuardianPatient;
use App\Domains\Patients\Support\PhoneDisplayFormatter;
use Spatie\LaravelData\Attributes\MapOutputName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

/**
 * GET /api/physio/patients/{patient}/guardians: one guardian link. `phone` is the stored number; `phone_display`
 * the same number grouped for reading, as the profile's own phone.
 */
#[MapOutputName(SnakeCaseMapper::class)]
final class PatientGuardianData extends Data
{
    public function __construct(
        public string $id,
        public string $name,
        public string $firstName,
        public string $lastName,
        public string $phone,
        public string $phoneDisplay,
        public string $relationship,
    ) {}

    public static function forLink(GuardianPatient $link): self
    {
        $guardian = $link->guardianUser;

        return new self(
            id: EncryptedId::encode((int) $link->id),
            name: (string) $guardian?->fullName(),
            firstName: (string) $guardian?->first_name,
            lastName: (string) $guardian?->last_name,
            phone: (string) $guardian?->phone,
            phoneDisplay: app(PhoneDisplayFormatter::class)->format($guardian?->phone),
            relationship: (string) $link->relationship,
        );
    }
}
