<?php

declare(strict_types=1);

namespace App\Domains\Templates\Services;

use App\Domains\Templates\DTO\CreateAdminTemplateData;
use App\Domains\Templates\DTO\CreateCustomTemplateData;
use App\Domains\Templates\DTO\UpdateCustomTemplateData;
use App\Domains\Templates\DTO\UpdateAdminTemplateData;
use App\Domains\Templates\Enums\TemplateFieldType;
use App\Domains\Templates\Enums\TemplateType;
use App\Domains\Templates\Exceptions\TemplateCannotBeDeactivatedException;
use App\Domains\Templates\Exceptions\TemplateHasAnsweredDataException;
use App\Domains\Templates\Interface\Repositories\ITemplateRepository;
use App\Domains\Templates\Interface\Services\ITemplateService;
use App\Domains\Templates\Models\Template;
use App\Domains\Templates\Models\TemplateField;
use App\Domains\System_Loggings\Interface\Services\IAuditLogService;
use App\Domains\Users\Models\User;
use Exception;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class TemplateService implements ITemplateService
{
    public function __construct(
        private readonly ITemplateRepository $templateRepository,
        private readonly IAuditLogService $auditLogService,
    ) {}

    public function getAvailableTemplates(int $therapistId, string $context): array
    {
        return [
            'system' => $this->templateRepository->getSystemTemplates($context),
            'custom' => $this->templateRepository->getCustomTemplates($therapistId, $context),
        ];
    }

    public function getAllCustomTemplates(int $therapistId): Collection
    {
        return $this->templateRepository->getAllCustomTemplates($therapistId);
    }

    public function listVisibleToTherapist(int $therapistId): Collection
    {
        return $this->templateRepository->listVisibleToTherapist($therapistId);
    }

    public function listAllForAdmin(): Collection
    {
        return $this->templateRepository->listAllForAdmin();
    }

    public function findWithFields(int $templateId): ?Template
    {
        return $this->templateRepository->findWithFields($templateId);
    }

    public function findVisibleToTherapist(int $templateId, int $therapistId): ?Template
    {
        return $this->templateRepository->findVisibleToTherapistWithFields($templateId, $therapistId);
    }

    public function createAdminTemplate(CreateAdminTemplateData $data): Template
    {
        $this->assertTemplateAppliesToAtLeastOneContext($data->appliesToCase, $data->appliesToSession);

        $template = $this->templateRepository->createTemplate([
            'user_id' => $data->userId,
            'name' => $data->name,
            'desc' => $data->description,
            'type' => $data->type,
            'applies_to_case' => $data->appliesToCase,
            'applies_to_session' => $data->appliesToSession,
            'is_default' => $data->isDefault,
        ]);

        $this->persistFields($template, $data->fields);

        return $template->fresh(['fields']);
    }

    public function updateAdminTemplate(UpdateAdminTemplateData $data): Template
    {
        $this->assertTemplateAppliesToAtLeastOneContext($data->appliesToCase, $data->appliesToSession);

        $template = Template::query()->findOrFail($data->templateId);

        return $this->templateRepository->updateTemplate($template, [
            'user_id' => $data->userId,
            'name' => $data->name,
            'desc' => $data->description,
            'type' => $data->type,
            'applies_to_case' => $data->appliesToCase,
            'applies_to_session' => $data->appliesToSession,
            'is_default' => $data->isDefault,
        ]);
    }

    public function createCustomTemplate(CreateCustomTemplateData $data): Template
    {
        $this->assertTemplateAppliesToAtLeastOneContext($data->appliesToCase, $data->appliesToSession);

        $template = $this->templateRepository->createTemplate([
            'user_id' => $data->therapistId,
            'name' => $data->name,
            'desc' => $data->description,
            'type' => 'custom',
            'applies_to_case' => $data->appliesToCase,
            'applies_to_session' => $data->appliesToSession,
            'is_default' => false,
        ]);

        $this->persistFields($template, $data->fields);

        return $template->fresh(['fields']);
    }

    public function updateCustomTemplate(UpdateCustomTemplateData $data): Template
    {
        $this->assertTemplateAppliesToAtLeastOneContext($data->appliesToCase, $data->appliesToSession);

        $template = Template::query()
            ->with(['fields' => fn ($query) => $query->active()->orderBy('order_indx')])
            ->findOrFail($data->templateId);

        if (! $this->canEditCustomTemplateMetadata($template, $data->therapistId)) {
            throw ValidationException::withMessages([
                'template' => 'This template can no longer be edited.',
            ]);
        }

        $normalizedFields = $data->fields;

        if (! $this->canMutateCustomTemplateFields($template, $data->therapistId)) {
            if (! $this->fieldsMatchActiveTemplateFields($template, $normalizedFields)) {
                throw ValidationException::withMessages([
                    'newTemplate_fields' => 'Fields on a used template can no longer be changed.',
                ]);
            }
        }

        $oldValues = $this->templateAuditValues($template);

        $this->templateRepository->updateTemplate($template, [
            'name' => $data->name,
            'desc' => $data->description,
            'applies_to_case' => $data->appliesToCase,
            'applies_to_session' => $data->appliesToSession,
        ]);

        if ($this->canMutateCustomTemplateFields($template, $data->therapistId)) {
            foreach ($template->fields as $field) {
                $this->templateRepository->deleteField($field);
            }

            $this->persistFields($template->fresh(), $normalizedFields);
        }

        $updated = $template->fresh(['fields' => fn ($query) => $query->active()->orderBy('order_indx')]);

        $this->auditLogService->log(
            'template.updated',
            $updated,
            $data->therapistId,
            $oldValues,
            $this->templateAuditValues($updated),
        );

        return $updated;
    }

    public function deleteCustomTemplate(Template $template): void
    {
        if ($template->type !== TemplateType::Custom) {
            throw new Exception('Cannot delete system templates.');
        }

        if ($this->templateRepository->templateHasAnsweredData($template)) {
            throw TemplateHasAnsweredDataException::hasAnsweredData();
        }

        $oldValues = $this->templateAuditValues($template);

        $this->templateRepository->deleteTemplate($template);

        $this->auditLogService->log(
            'template.deleted',
            $template,
            oldValues: $oldValues,
        );
    }

    public function deactivateTemplate(Template $template, int $actingUserId): void
    {
        $actingUser = User::query()->findOrFail($actingUserId);

        $this->assertCanToggleActive($template, $actingUserId, $actingUser->isAdmin());

        $oldValues = $this->templateAuditValues($template);
        $this->templateRepository->deactivateTemplate($template);
        $updated = $template->fresh();

        $this->auditLogService->log(
            'template.deactivated',
            $updated,
            $actingUserId,
            $oldValues,
            $this->templateAuditValues($updated),
        );
    }

    public function activateTemplate(Template $template, int $actingUserId): void
    {
        $actingUser = User::query()->findOrFail($actingUserId);

        $this->assertCanToggleActive($template, $actingUserId, $actingUser->isAdmin());

        $oldValues = $this->templateAuditValues($template);
        $this->templateRepository->activateTemplate($template);
        $updated = $template->fresh();

        $this->auditLogService->log(
            'template.activated',
            $updated,
            $actingUserId,
            $oldValues,
            $this->templateAuditValues($updated),
        );
    }

    public function canHardDelete(Template $template): bool
    {
        if ($template->type !== TemplateType::Custom) {
            return false;
        }

        return ! $this->templateRepository->templateHasAnsweredData($template);
    }

    public function canEditCustomTemplateMetadata(Template $template, int $actingUserId): bool
    {
        if ($template->type !== TemplateType::Custom) {
            return false;
        }

        if ((int) $template->user_id !== $actingUserId) {
            return false;
        }

        return true;
    }

    public function canMutateCustomTemplateFields(Template $template, int $actingUserId): bool
    {
        if (! $this->canEditCustomTemplateMetadata($template, $actingUserId)) {
            return false;
        }

        return ! $this->templateRepository->templateHasAnsweredData($template);
    }

    public function archiveField(TemplateField $field): TemplateField
    {
        return $this->templateRepository->archiveField($field);
    }

    public function removeFieldFromTemplate(TemplateField $field): void
    {
        if ($this->templateRepository->fieldHasAnsweredData($field)) {
            $this->templateRepository->archiveField($field);

            return;
        }

        $this->templateRepository->deleteField($field);
    }

    public function normalizeCustomTemplateFields(array $fields): array
    {
        if ($fields === []) {
            throw ValidationException::withMessages([
                'newTemplate_fields' => 'Add at least one field.',
            ]);
        }

        $normalized = [];

        foreach ($fields as $index => $field) {
            $type = TemplateFieldType::tryFrom((string) ($field['type'] ?? ''));

            if ($type === null || $type === TemplateFieldType::Grid) {
                throw ValidationException::withMessages([
                    "newTemplate_fields.{$index}.type" => 'The selected field type is invalid.',
                ]);
            }

            $label = trim((string) ($field['label'] ?? ''));

            if ($label === '') {
                throw ValidationException::withMessages([
                    "newTemplate_fields.{$index}.label" => 'The label field is required.',
                ]);
            }

            if (strlen($label) > 255) {
                throw ValidationException::withMessages([
                    "newTemplate_fields.{$index}.label" => 'The label may not be greater than 255 characters.',
                ]);
            }

            $required = $type === TemplateFieldType::Section
                ? false
                : (bool) ($field['required'] ?? false);

            $optionJson = null;

            if ($type->bearsOptions()) {
                $options = array_values(array_filter(
                    array_map(
                        static fn ($option): string => trim((string) $option),
                        $field['options'] ?? [],
                    ),
                    static fn (string $option): bool => $option !== '',
                ));

                if ($options === []) {
                    throw ValidationException::withMessages([
                        "newTemplate_fields.{$index}.options" => 'Select fields need at least one option.',
                    ]);
                }

                $optionJson = ['options' => $options];
            }

            if ($type->bearsScaleConfig()) {
                $min = (int) ($field['scale_min'] ?? 0);
                $max = (int) ($field['scale_max'] ?? 10);
                $step = (int) ($field['scale_step'] ?? 1);

                if ($step < 1) {
                    throw ValidationException::withMessages([
                        "newTemplate_fields.{$index}.scale_step" => 'Scale step must be at least 1.',
                    ]);
                }

                if ($max < $min) {
                    throw ValidationException::withMessages([
                        "newTemplate_fields.{$index}.scale_max" => 'Scale maximum must be greater than or equal to minimum.',
                    ]);
                }

                $optionJson = [
                    'min' => $min,
                    'max' => $max,
                    'step' => $step,
                ];
            }

            $normalized[] = [
                'label' => $label,
                'type' => $type->value,
                'required' => $required,
                'option_json' => $optionJson,
            ];
        }

        return $normalized;
    }

    /**
     * Persist normalized field rows for a freshly created template.
     *
     * Shared by createCustomTemplate() and createAdminTemplate() so the
     * template_fields persistence loop exists in exactly one place.
     *
     * @param  array<int, array<string, mixed>>  $fields
     */
    private function persistFields(Template $template, array $fields): void
    {
        $usedFieldKeys = [];

        foreach ($fields as $index => $field) {
            $optionJson = $field['option_json'] ?? null;

            if ($optionJson === null && isset($field['options']) && is_array($field['options'])) {
                $optionJson = ['options' => array_values($field['options'])];
            }

            $fieldKey = $this->uniqueFieldKeyForTemplateField(
                (string) $field['label'],
                $index,
                $usedFieldKeys,
            );

            $this->templateRepository->createField([
                'template_id' => $template->id,
                'label' => $field['label'],
                'field_key' => $fieldKey,
                'type' => $field['type'],
                'required' => $field['required'] ?? false,
                'option_json' => $optionJson,
                'order_indx' => $index + 1,
            ]);
        }
    }

    /**
     * @param  array<string, true>  $usedFieldKeys
     */
    private function uniqueFieldKeyForTemplateField(string $label, int $index, array &$usedFieldKeys): string
    {
        $baseKey = Str::slug($label, '_');

        if ($baseKey === '') {
            $baseKey = 'field_'.($index + 1);
        }

        $candidate = $baseKey;
        $suffix = 2;

        while (isset($usedFieldKeys[$candidate])) {
            $candidate = $baseKey.'_'.$suffix;
            $suffix++;
        }

        $usedFieldKeys[$candidate] = true;

        return $candidate;
    }

    private function assertCanToggleActive(
        Template $template,
        int $actingUserId,
        bool $actingUserIsAdmin,
    ): void {
        if ($template->type === TemplateType::System) {
            if (! $actingUserIsAdmin) {
                throw TemplateCannotBeDeactivatedException::systemTemplateRequiresAdmin();
            }

            return;
        }

        if ($actingUserIsAdmin) {
            return;
        }

        if ((int) $template->user_id !== $actingUserId) {
            throw TemplateCannotBeDeactivatedException::notOwned();
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function templateAuditValues(Template $template): array
    {
        return [
            'user_id' => $template->user_id,
            'name' => $template->name,
            'desc' => $template->desc,
            'type' => $template->type instanceof TemplateType ? $template->type->value : $template->type,
            'applies_to_case' => (bool) $template->applies_to_case,
            'applies_to_session' => (bool) $template->applies_to_session,
            'is_default' => (bool) $template->is_default,
            'is_active' => (bool) $template->is_active,
        ];
    }

    private function assertTemplateAppliesToAtLeastOneContext(bool $appliesToCase, bool $appliesToSession): void
    {
        if ($appliesToCase || $appliesToSession) {
            return;
        }

        throw ValidationException::withMessages([
            'template_applies_to' => 'Select at least one template context.',
        ]);
    }

    /**
     * @param  list<array<string, mixed>>  $submittedFields
     */
    private function fieldsMatchActiveTemplateFields(Template $template, array $submittedFields): bool
    {
        $activeFields = $template->fields
            ->filter(static fn (TemplateField $field): bool => ! $field->isArchived())
            ->values()
            ->map(static function (TemplateField $field): array {
                return [
                    'label' => (string) $field->label,
                    'type' => (string) $field->type,
                    'required' => (bool) $field->required,
                    'option_json' => is_array($field->option_json) ? $field->option_json : null,
                ];
            })
            ->all();

        return $activeFields === $submittedFields;
    }
}
