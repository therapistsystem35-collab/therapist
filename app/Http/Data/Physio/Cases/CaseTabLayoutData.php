<?php

declare(strict_types=1);

namespace App\Http\Data\Physio\Cases;

use Spatie\LaravelData\Data;

/** GET / PUT /api/physio/case-tabs: the case page tabs this therapist switched off (Customize layout). */
final class CaseTabLayoutData extends Data
{
    /**
     * @param  list<string>  $hidden
     */
    public function __construct(
        public array $hidden,
    ) {}
}
