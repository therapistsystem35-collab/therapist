<?php

declare(strict_types=1);

namespace App\Domains\Templates\DTO;

readonly class UpdateAdminTemplateData
{
    public function __construct(
        public int $templateId,
        public int $userId,
        public string $name,
        public string $description,
        public string $type,
        public bool $appliesToCase,
        public bool $appliesToSession,
        public bool $isDefault,
    ) {}
}
