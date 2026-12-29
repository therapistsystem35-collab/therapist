<?php

declare(strict_types=1);

namespace App\Http\Data\Admin\Exercises;

use Spatie\LaravelData\Attributes\MapOutputName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

/** A session that used the exercise. `patient_user_id` is the raw user id, as this page always got it. */
#[MapOutputName(SnakeCaseMapper::class)]
final class AdminExerciseUsageRowData extends Data
{
    public function __construct(
        public ?int $patientUserId,
        public string $therapistName,
        public ?string $date,
    ) {}
}
