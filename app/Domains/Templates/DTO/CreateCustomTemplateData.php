<?php

declare(strict_types=1);

namespace App\Domains\Templates\DTO;

readonly class CreateCustomTemplateData
{
    /**
     * @param  array<int, array<string, mixed>>  $fields
     */
    public function __construct(
        public int $therapistId,
        public string $name,
        public ?string $description,
        public string $level,
        public array $fields,
    ) {}
}
