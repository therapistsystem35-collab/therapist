<?php

declare(strict_types=1);

namespace App\Domains\Contact\DTOs;

readonly class ContactSubmissionFilterData
{
    public function __construct(
        public ?string $search = null,
    ) {}
}
