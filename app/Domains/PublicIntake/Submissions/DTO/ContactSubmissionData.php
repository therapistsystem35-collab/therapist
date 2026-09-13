<?php

declare(strict_types=1);

namespace App\Domains\PublicIntake\Submissions\DTO;

use App\Domains\PublicIntake\Submissions\Enums\ContactEnquiryType;
use Carbon\CarbonImmutable;

readonly class ContactSubmissionData
{
    public const string WAITING_LIST_SUBJECT = 'Waiting list signup';

    public const string WAITING_LIST_MESSAGE = 'Pre-launch waiting list signup for TheraLink.';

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

    public static function forWaitingList(
        string $fullName,
        string $phone,
        ?string $email,
        ?string $ipAddress,
        ?string $userAgent,
    ): self {
        return new self(
            name: $fullName,
            email: $email ?? '',
            phone: $phone,
            enquiryType: ContactEnquiryType::WaitingList,
            subject: self::WAITING_LIST_SUBJECT,
            message: self::WAITING_LIST_MESSAGE,
            submittedAt: CarbonImmutable::now(),
            ipAddress: $ipAddress,
            userAgent: $userAgent,
        );
    }
}
