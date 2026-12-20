<?php

declare(strict_types=1);

namespace App\Domains\PublicIntake\Submissions\DTO;

use App\Domains\PublicIntake\Submissions\Enums\ContactEnquiryType;
use Carbon\CarbonImmutable;

readonly class ContactSubmissionData
{
    public function __construct(
        public string $name,
        public string $email,
        public ?string $phone,
        public ContactEnquiryType $enquiryType,
        public string $subject,
        public string $message,
        public CarbonImmutable $submittedAt,
        public ?string $ipAddress = null,
        public ?string $userAgent = null,
    ) {}
}
