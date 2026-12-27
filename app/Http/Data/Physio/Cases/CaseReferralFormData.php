<?php

declare(strict_types=1);

namespace App\Http\Data\Physio\Cases;

use Spatie\LaravelData\Attributes\MapOutputName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

/** The referral form's fields (the names are the 422 keys, `reffered_by` included). */
#[MapOutputName(SnakeCaseMapper::class)]
final class CaseReferralFormData extends Data
{
    public function __construct(
        public ?string $refferedBy,
        /** Y-m-d */
        public ?string $referredDate,
        public ?string $note,
        public ?string $pmh,
        public ?string $familyHistory,
        public ?string $generalHealthStatus,
        public ?string $referralMedication,
        public ?string $diagnosis,
    ) {}
}
