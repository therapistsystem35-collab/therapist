<?php

declare(strict_types=1);

namespace App\Http\Data\Physio\Cases;

use Spatie\LaravelData\Data;

/** A labelled line of the case page (a referral field, an activity). */
final class CaseLabelledValueData extends Data
{
    public function __construct(
        public string $label,
        public ?string $value,
    ) {}
}
