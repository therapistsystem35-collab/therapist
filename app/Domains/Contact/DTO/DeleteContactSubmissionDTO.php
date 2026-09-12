<?php

declare(strict_types=1);

namespace App\Domains\Contact\DTOs;

final readonly class DeleteContactSubmissionDTO
{
    public function __construct(
        public int $submissionId,
    ) {}
}
