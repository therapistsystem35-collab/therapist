<?php

declare(strict_types=1);

namespace App\Http\Data\Physio\Templates;

use Spatie\LaravelData\Data;

/** One answered question of a submission. */
final class TemplateSubmissionLineData extends Data
{
    public function __construct(
        /** question, section, … */
        public string $kind,
        public string $label,
        public string $value,
        public bool $deactivated,
    ) {}
}
