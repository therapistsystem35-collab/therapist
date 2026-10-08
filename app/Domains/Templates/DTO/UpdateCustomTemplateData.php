<?php

declare(strict_types=1);

namespace App\Domains\Templates\DTO;

use App\Domains\Templates\Enums\TemplatePublicationStatus;

readonly class UpdateCustomTemplateData
{
    /**
     * @param  array<int, array<string, mixed>>  $fields
     */
    public function __construct(
        public int $templateId,
        public int $therapistId,
        public string $name,
        public ?string $description,
        public bool $appliesToCase,
        public bool $appliesToSession,
        public array $fields,
        public TemplatePublicationStatus $status,
        public bool $allowsRepeat = true,
    ) {}
}
