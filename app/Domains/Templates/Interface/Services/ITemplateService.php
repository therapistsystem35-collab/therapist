<?php

declare(strict_types=1);

namespace App\Domains\Templates\Interface\Services;

use App\Domains\Templates\DTO\CreateAdminTemplateData;
use App\Domains\Templates\DTO\CreateCustomTemplateData;
use App\Domains\Templates\DTO\UpdateCustomTemplateData;
use App\Domains\Templates\DTO\UpdateAdminTemplateData;
use App\Domains\Templates\Models\Template;
use App\Domains\Templates\Models\TemplateField;
use Illuminate\Database\Eloquent\Collection;

interface ITemplateService
{
    /**
     * @return array{system: Collection<int, Template>, custom: Collection<int, Template>}
     */
    public function getAvailableTemplates(int $therapistId, string $context): array;

    /**
     * @return Collection<int, Template>
     */
    public function getAllCustomTemplates(int $therapistId): Collection;

    /**
     * @return Collection<int, Template>
     */
    public function listVisibleToTherapist(int $therapistId): Collection;

    /**
     * @return Collection<int, Template>
     */
    public function listAllForAdmin(): Collection;

    public function findWithFields(int $templateId): ?Template;

    public function findVisibleToTherapist(int $templateId, int $therapistId): ?Template;

    public function createAdminTemplate(CreateAdminTemplateData $data): Template;

    public function updateAdminTemplate(UpdateAdminTemplateData $data): Template;

    public function createCustomTemplate(CreateCustomTemplateData $data): Template;

    public function updateCustomTemplate(UpdateCustomTemplateData $data): Template;

    public function deleteCustomTemplate(Template $template): void;

    public function deactivateTemplate(Template $template, int $actingUserId): void;

    public function activateTemplate(Template $template, int $actingUserId): void;

    public function canHardDelete(Template $template): bool;

    public function canHideSystemTemplate(Template $template, int $therapistId): bool;

    public function hideSystemTemplateForTherapist(Template $template, int $therapistId): void;

    public function unhideSystemTemplateForTherapist(Template $template, int $therapistId): void;

    public function isSystemTemplateHiddenForTherapist(Template|int $template, int $therapistId): bool;

    public function isActiveForTherapist(Template $template, int $therapistId): bool;

    /**
     * @param  Collection<int, Template>  $templates
     * @return array<int, array{isActive: bool, canHardDelete: bool}>
     */
    public function templateRowFlags(int $therapistId, Collection $templates): array;

    public function canEditCustomTemplateMetadata(Template $template, int $actingUserId): bool;

    public function canMutateCustomTemplateFields(Template $template, int $actingUserId): bool;

    /**
     * @return list<int>
     */
    public function answeredFieldIds(Template $template): array;

    public function archiveField(TemplateField $field): TemplateField;

    public function removeFieldFromTemplate(TemplateField $field): void;

    /**
     * @param  array<int, array<string, mixed>>  $fields
     * @return list<array{id: int|null, label: string, type: string, required: bool, option_json: array<string, mixed>|null}>
     */
    public function normalizeCustomTemplateFields(array $fields): array;
}
