<?php

declare(strict_types=1);

namespace App\Http\Data\Physio\Cases;

use Spatie\LaravelData\Data;

/** A filled referral field on the case page. */
final class CaseReferralFieldData extends Data
{
    public function __construct(
        public string $label,
        public string $value,
    ) {}
}
