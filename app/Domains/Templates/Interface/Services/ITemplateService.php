<?php

declare(strict_types=1);

namespace App\Domains\Templates\Interface\Services;

use App\Domains\Templates\DTO\CreateAdminTemplateData;
use App\Domains\Templates\DTO\CreateCustomTemplateData;
use App\Domains\Templates\DTO\UpdateAdminTemplateData;
use App\Domains\Templates\Models\Template;
use Illuminate\Database\Eloquent\Collection;

interface ITemplateService
{
    /**
     * @return array{system: Collection<int, Template>, custom: Collection<int, Template>}
     */
    public function getAvailableTemplates(int $therapistId, string $level): array;

    /**
     * @return Collection<int, Template>
     */
    public function getAllCustomTemplates(int $therapistId): Collection;

    /**
     * @return Collection<int, Template>
     */
    public function listAllForAdmin(): Collection;

    public function findWithFields(int $templateId): ?Template;

    public function createAdminTemplate(CreateAdminTemplateData $data): Template;

    public function updateAdminTemplate(UpdateAdminTemplateData $data): Template;

    public function createCustomTemplate(CreateCustomTemplateData $data): Template;

    public function deleteCustomTemplate(Template $template): void;
}
