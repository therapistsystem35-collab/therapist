<?php

declare(strict_types=1);

namespace App\Domains\Contact\DTO;

final readonly class ContactSubmissionData
{
    public function __construct(
        public string $name,
        public string $email,
        public string $message,
    ) {}
}
