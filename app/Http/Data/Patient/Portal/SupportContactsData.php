<?php

declare(strict_types=1);

namespace App\Http\Data\Patient\Portal;

use Spatie\LaravelData\Data;

/** "Lost your code?": the support contacts, null when not configured. */
final class SupportContactsData extends Data
{
    public function __construct(
        public ?string $whatsapp,
        public ?string $email,
    ) {}
}
