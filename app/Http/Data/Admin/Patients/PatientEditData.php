<?php

declare(strict_types=1);

namespace App\Http\Data\Admin\Patients;

use Spatie\LaravelData\Attributes\MapOutputName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

/** The edit form; blank is ''. */
#[MapOutputName(SnakeCaseMapper::class)]
final class PatientEditData extends Data
{
    public function __construct(
        public string $firstName,
        public string $lastName,
        public string $middleName,
        /** Y-m-d */
        public string $dateOfBirth,
        public string $gender,
        public string $email,
        public string $phone,
        public string $nationality,
        public string $bloodType,
        public string $address,
    ) {}
}
