<?php

declare(strict_types=1);

namespace App\Http\Data\Physio\Cases;

use Spatie\LaravelData\Data;

/** An earlier brief in the brief sheet's history (keys in camelCase, as the sheet always read them). */
final class BriefHistoryItemData extends Data
{
    public function __construct(
        public string $id,
        public string $when,
        public string $preview,
        public bool $canDelete,
    ) {}
}
