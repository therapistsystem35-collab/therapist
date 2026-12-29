<?php

declare(strict_types=1);

namespace App\Http\Data\Admin\Therapists;

use Spatie\LaravelData\Attributes\MapName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

/** The therapist edit form. */
#[MapName(SnakeCaseMapper::class)]
final class TherapistEditData extends Data
{
    public function __construct(
        public ?string $firstName,
        public string $middleName,
        public ?string $lastName,
        public ?string $email,
        public ?string $phone,
        /** Y-m-d */
        public ?string $dateOfBirth,
        public ?string $type,
        public ?string $licenseNb,
        public ?string $clinicAddress,
    ) {}
}
