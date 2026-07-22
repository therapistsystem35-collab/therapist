<?php

declare(strict_types=1);

namespace App\Domains\Contact\DTOs;

final readonly class ContactSubmissionExportData
{
    public function __construct(
        public int $adminUserId,
        public ContactSubmissionFilterData $filter,
    ) {}
}
