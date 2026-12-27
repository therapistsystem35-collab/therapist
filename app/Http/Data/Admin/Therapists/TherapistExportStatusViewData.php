<?php

declare(strict_types=1);

namespace App\Http\Data\Admin\Therapists;

use App\Domains\Exports\DTO\TherapistExportStatusData;
use Spatie\LaravelData\Attributes\MapOutputName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

/** The therapist data export in progress, or nulls when none runs. */
#[MapOutputName(SnakeCaseMapper::class)]
final class TherapistExportStatusViewData extends Data
{
    public function __construct(
        public ?string $status,
        public ?int $progressPercent,
        public ?string $currentStep,
        public ?int $patientsProcessed,
        public ?int $totalPatients,
        public ?int $etaSeconds,
    ) {}

    public static function forStatus(TherapistExportStatusData $status): self
    {
        return new self($status->status, $status->progressPercent, $status->currentStep, $status->patientsProcessed, $status->totalPatients, $status->etaSeconds);
    }
}
