<?php

declare(strict_types=1);

namespace App\Domains\Templates\DTO;

readonly class AssignTemplateToSessionData
{
    public function __construct(
        public int $templateId,
        public int $sessionId,
        public int $therapistUserId,
    ) {}
}
