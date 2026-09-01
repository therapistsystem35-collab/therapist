<?php

declare(strict_types=1);

namespace App\Domains\Templates\Interface\Repositories;

use App\Domains\Templates\Models\Template;
use App\Domains\Templates\Models\TemplateField;
use Illuminate\Database\Eloquent\Collection;

interface ITemplateRepository
{
    /**
     * @return Collection<int, Template>
     */
    public function getSystemTemplates(string $context, int $therapistId): Collection;

    /**
     * @return Collection<int, Template>
     */
    public function getCustomTemplates(int $therapistId, string $context): Collection;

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

    public function findVisibleToTherapistWithFields(int $templateId, int $therapistId): ?Template;

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function createTemplate(array $attributes): Template;

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function updateTemplate(Template $template, array $attributes): Template;

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function createField(array $attributes): TemplateField;

    public function deleteTemplate(Template $template): void;

    public function templateHasAnsweredData(Template|int $template): bool;

    public function fieldHasAnsweredData(TemplateField|int $field): bool;

    /**
     * @param  list<int>  $fieldIds
     * @return list<int>
     */
    public function answeredFieldIds(array $fieldIds): array;

    public function deactivateTemplate(Template $template): Template;

    public function activateTemplate(Template $template): Template;

    public function archiveField(TemplateField $field): TemplateField;

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function updateField(TemplateField $field, array $attributes): TemplateField;

    public function deleteField(TemplateField $field): void;

    public function hideSystemTemplateForTherapist(int $templateId, int $therapistId): void;

    public function unhideSystemTemplateForTherapist(int $templateId, int $therapistId): void;

    public function isSystemTemplateHiddenForTherapist(int $templateId, int $therapistId): bool;

    /**
     * @return list<int>
     */
    public function hiddenSystemTemplateIdsForTherapist(int $therapistId): array;

    /**
     * @param  list<int>  $templateIds
     * @return list<int>
     */
    public function templateIdsWithAnsweredData(array $templateIds): array;
}
