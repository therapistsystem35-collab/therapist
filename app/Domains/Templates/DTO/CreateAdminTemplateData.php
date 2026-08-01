<?php

declare(strict_types=1);

namespace App\Domains\Templates\DTO;

readonly class CreateAdminTemplateData
{
    /**
     * @param  array<int, array<string, mixed>>  $fields  Normalized field rows (see
     *                                                     TemplateService::normalizeCustomTemplateFields()).
     *                                                     Empty by default — Admin's create flow keeps field
     *                                                     building optional so metadata-only templates remain
     *                                                     supported exactly as before Task 6.
     */
    public function __construct(
        public int $userId,
        public string $name,
        public string $description,
        public string $type,
        public bool $appliesToCase,
        public bool $appliesToSession,
        public bool $isDefault,
        public array $fields = [],
    ) {}
}
