<?php

declare(strict_types=1);

namespace App\Domains\Templates\DTO;

readonly class SaveFormEntryAnswerData
{
    public function __construct(
        public int $formEntryId,
        public int $templateFieldId,
        public string $value,
        public int $therapistUserId,
    ) {}
}
