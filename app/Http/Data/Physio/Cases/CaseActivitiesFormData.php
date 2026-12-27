<?php

declare(strict_types=1);

namespace App\Http\Data\Physio\Cases;

use Spatie\LaravelData\Data;

/** The activities form's fields. */
final class CaseActivitiesFormData extends Data
{
    public function __construct(
        public ?string $personal,
        public ?string $work,
        public ?string $leisure,
        public ?string $devices,
    ) {}
}
