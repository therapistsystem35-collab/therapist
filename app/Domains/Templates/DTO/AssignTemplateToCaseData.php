<?php

declare(strict_types=1);

namespace App\Domains\Templates\DTO;

readonly class AssignTemplateToCaseData
{
    public function __construct(
        public int $templateId,
        public int $injuryId,
        public int $therapistUserId,
    ) {}
}
