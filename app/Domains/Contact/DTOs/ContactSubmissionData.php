<?php

declare(strict_types=1);

namespace App\Domains\Contact\DTOs;

readonly class ContactSubmissionData
{
    public function __construct(
        public string $name,
        public string $email,
        public ?string $phone,
        public string $subject,
        public string $message,
        public ?string $ipAddress,
        public ?string $userAgent,
    ) {}
}
