<?php

declare(strict_types=1);

namespace App\Http\Data\Shared;

use Spatie\LaravelData\Data;

/** A short-lived link to view or download a stored file. */
final class DocumentUrlData extends Data
{
    public function __construct(
        public string $url,
    ) {}
}
