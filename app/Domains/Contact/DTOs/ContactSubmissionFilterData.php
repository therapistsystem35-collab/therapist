<?php

declare(strict_types=1);

namespace App\Domains\Contact\DTOs;

use App\Domains\Contact\Enums\ContactEnquiryType;
use Carbon\CarbonImmutable;

readonly class ContactSubmissionFilterData
{
    public function __construct(
        public ?string $search = null,
        public ?CarbonImmutable $dateFrom = null,
        public ?CarbonImmutable $dateTo = null,
        public ?ContactEnquiryType $enquiryType = null,
    ) {}
}
