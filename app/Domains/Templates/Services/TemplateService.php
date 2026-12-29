<?php

declare(strict_types=1);

namespace App\Domains\Templates\Services;

use App\Core\Audit\Enums\AuditAction;
use App\Core\Audit\Services\AuditLogService;
use App\Domains\Templates\DTO\CreateAdminTemplateData;
use App\Domains\Templates\DTO\CreateCustomTemplateData;
use App\Domains\Templates\DTO\UpdateAdminTemplateData;
use App\Domains\Templates\DTO\UpdateCustomTemplateData;
use App\Domains\Templates\Enums\TemplatePublicationStatus;
use App\Domains\Templates\Enums\TemplateType;
use App\Domains\Templates\Exceptions\TemplateCannotBeDeactivatedException;
use App\Domains\Templates\Exceptions\TemplateHasAnsweredDataException;
use App\Domains\Templates\Models\Template;
use App\Domains\Templates\Models\TemplateField;
use App\Domains\Templates\Repositories\TemplateRepository;
use App\Domains\Users\Models\User;
use App\Domains\Users\Support\NameCasing;
use Exception;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class TemplateService
{
    public function __construct(
        private readonly TemplateRepository $templateRepository,
        private readonly AuditLogService $auditLogService,
    ) {}

    public function getAllCustomTemplates(int $therapistId): Collection
    {
        return $this->templateRepository->getAllCustomTemplates($therapistId);
    }

    /**
     * @return Collection<int, Template>
     */
    public function listVisibleToTherapist(int $therapistId): Collection
    {
        return $this->templateRepository->listVisibleToTherapist($therapistId);
    }

    /**
     * Active templates the therapist may assign to a case (`$forCase`) or to a session.
     *
     * @return Collection<int, Template>
     */
    public function listAssignableToTherapist(int $therapistId, bool $forCase): Collection
    {
        return $this->listVisibleToTherapist($therapistId)
            ->filter(static fn (Template $template): bool => $template->isActive()
                && ($forCase ? (bool) $template->applies_to_case : (bool) $template->applies_to_session))
            ->values();
    }

    /**
     * @return Collection<int, Template>
     */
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
            'name' => NameCasing::format($data->name) ?? $data->name,
            'desc' => $data->description,
            'type' => $data->type,
            'status' => TemplatePublicationStatus::Published->value,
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
            'name' => NameCasing::format($data->name) ?? $data->name,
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
            'name' => NameCasing::format($data->name) ?? $data->name,
            'desc' => $data->description,
            'type' => 'custom',
            'status' => $data->status->value,
            'applies_to_case' => $data->appliesToCase,
            'applies_to_session' => $data->appliesToSession,
            'allows_repeat' => $data->allowsRepeat,
            'is_default' => false,
        ]);

        $this->persistFields($template, $data->fields);

        return $template->fresh(['fields']);
    }

    public function updateCustomTemplate(UpdateCustomTemplateData $data): Template
    {
        $this->assertTemplateAppliesToAtLeastOneContext($data->appliesToCase, $data->appliesToSession);

        $template = Template::query()
            ->with(['fields' => fn ($query) => $query->orderBy('order_indx')])
            ->findOrFail($data->templateId);

        if (! $this->canEditCustomTemplateMetadata($template, $data->therapistId)) {
            throw ValidationException::withMessages([
                'template' => 'This template can no longer be edited.',
            ]);
        }

        $this->assertCanSetPublicationStatus($template, $data->status);
        $this->assertNoAnsweredFieldMutations($template, $data->fields);

        $oldValues = $this->templateAuditValues($template);

        $this->templateRepository->updateTemplate($template, [
            'name' => NameCasing::format($data->name) ?? $data->name,
            'desc' => $data->description,
            'status' => $data->status->value,
            'applies_to_case' => $data->appliesToCase,
            'applies_to_session' => $data->appliesToSession,
            'allows_repeat' => $data->allowsRepeat,
        ]);

        $this->syncCustomTemplateFields($template, $data->fields);

        $updated = $template->fresh(['fields' => fn ($query) => $query->orderBy('order_indx')]);

        $this->auditLogService->log(
            AuditAction::TemplateUpdated,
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
            AuditAction::TemplateDeleted,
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
            AuditAction::TemplateDeactivated,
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
            AuditAction::TemplateActivated,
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

    public function hideSystemTemplateForTherapist(Template $template, int $therapistId): void
    {
        if ($template->type !== TemplateType::System) {
            throw new Exception('Only shared templates can be hidden from your library.');
        }

        $this->templateRepository->hideSystemTemplateForTherapist((int) $template->id, $therapistId);

        $this->auditLogService->log(
            AuditAction::TemplateHiddenForTherapist,
            $template,
            $therapistId,
            newValues: [
                'template_id' => $template->id,
                'therapist_id' => $therapistId,
            ],
        );
    }

    public function unhideSystemTemplateForTherapist(Template $template, int $therapistId): void
    {
        if ($template->type !== TemplateType::System) {
            throw new Exception('Only shared templates can be restored to your library.');
        }

        $this->templateRepository->unhideSystemTemplateForTherapist((int) $template->id, $therapistId);

        $this->auditLogService->log(
            AuditAction::TemplateUnhiddenForTherapist,
            $template,
            $therapistId,
            newValues: [
                'template_id' => $template->id,
                'therapist_id' => $therapistId,
            ],
        );
    }

    public function isSystemTemplateHiddenForTherapist(Template|int $template, int $therapistId): bool
    {
        $templateId = $template instanceof Template ? (int) $template->id : $template;

        return $this->templateRepository->isSystemTemplateHiddenForTherapist($templateId, $therapistId);
    }

    public function isActiveForTherapist(Template $template, int $therapistId): bool
    {
        if ($template->type === TemplateType::System) {
            return $template->isActive()
                && ! $this->isSystemTemplateHiddenForTherapist($template, $therapistId);
        }

        return $template->isActive();
    }

    public function templateRowFlags(int $therapistId, Collection $templates): array
    {
        $hiddenTemplateIds = array_flip(
            $this->templateRepository->hiddenSystemTemplateIdsForTherapist($therapistId),
        );

        $customTemplateIds = $templates
            ->filter(static fn (Template $template): bool => $template->type === TemplateType::Custom)
            ->map(static fn (Template $template): int => (int) $template->id)
            ->values()
            ->all();

        $answeredTemplateIds = array_flip(
            $this->templateRepository->templateIdsWithAnsweredData($customTemplateIds),
        );

        $flags = [];

        foreach ($templates as $template) {
            $templateId = (int) $template->id;

            $isActive = $template->type === TemplateType::System
                ? $template->isActive() && ! isset($hiddenTemplateIds[$templateId])
                : $template->isActive();

            $canHardDelete = $template->type === TemplateType::Custom
                && ! isset($answeredTemplateIds[$templateId]);

            $flags[$templateId] = [
                'isActive' => $isActive,
                'canHardDelete' => $canHardDelete,
            ];
        }

        return $flags;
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

    public function answeredFieldIds(Template $template): array
    {
        return $this->templateRepository->answeredFieldIds($template->fields->pluck('id')->all());
    }

    public function hasAnsweredData(Template $template): bool
    {
        return $this->templateRepository->templateHasAnsweredData($template);
    }

    public function archiveField(TemplateField $field): TemplateField
    {
        return $this->templateRepository->archiveField($field);
    }

    public function removeFieldFromTemplate(TemplateField $field): void
    {
        if ($this->templateRepository->fieldHasAnsweredData($field)) {
            throw ValidationException::withMessages([
                'newTemplate_fields' => 'This question has existing patient answers, so it cannot be deleted. Deactivate it instead.',
            ]);
        }

        $this->templateRepository->deleteField($field);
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
                'archived_at' => ($field['archived'] ?? false) ? now() : null,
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
            'status' => $template->status instanceof TemplatePublicationStatus ? $template->status->value : $template->status,
            'applies_to_case' => (bool) $template->applies_to_case,
            'applies_to_session' => (bool) $template->applies_to_session,
            'allows_repeat' => (bool) $template->allows_repeat,
            'is_default' => (bool) $template->is_default,
            'is_active' => (bool) $template->is_active,
        ];
    }

    private function assertCanSetPublicationStatus(Template $template, TemplatePublicationStatus $status): void
    {
        if ($status !== TemplatePublicationStatus::Draft) {
            return;
        }

        if (! $this->templateRepository->templateHasAnsweredData($template)) {
            return;
        }

        throw ValidationException::withMessages([
            'status' => 'This template has filled answers, so it cannot return to draft. Deactivate it instead.',
        ]);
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
     * Guard against silently discarding answered clinical data: a question that already
     * has at least one FormAnswer may be reordered or removed (removal archives it, see
     * syncCustomTemplateFields()), but its label/type/required/options can never change
     * once a patient has answered it.
     *
     * @param  list<array<string, mixed>>  $submittedFields
     */
    private function assertNoAnsweredFieldMutations(Template $template, array $submittedFields): void
    {
        $existingFields = $template->fields->keyBy('id');

        foreach ($submittedFields as $field) {
            $fieldId = $field['id'] ?? null;

            if ($fieldId === null || ! $existingFields->has((int) $fieldId)) {
                continue;
            }

            $existingField = $existingFields->get((int) $fieldId);

            if (! $this->templateRepository->fieldHasAnsweredData($existingField)) {
                continue;
            }

            if (! $this->fieldContentMatches($existingField, $field)) {
                throw ValidationException::withMessages([
                    'newTemplate_fields' => 'This question has existing patient answers, so its content is locked. You can still reorder or deactivate it.',
                ]);
            }
        }
    }

    /**
     * @param  array<string, mixed>  $submitted
     */
    private function fieldContentMatches(TemplateField $field, array $submitted): bool
    {
        $existingOptionJson = is_array($field->option_json) ? $field->option_json : null;

        return (string) $field->label === (string) ($submitted['label'] ?? '')
            && (string) $field->type === (string) ($submitted['type'] ?? '')
            && (bool) $field->required === (bool) ($submitted['required'] ?? false)
            && $existingOptionJson === ($submitted['option_json'] ?? null);
    }

    /**
     * Diffs the submitted field rows against the template's current fields: kept rows
     * are updated (content locked in place for answered fields, order always allowed to
     * change, archived flag deactivates or activates the row), new rows (no id) are
     * created, and rows that dropped out of the submitted array are hard-deleted only
     * when they have no answers. An answered question cannot be deleted.
     *
     * @param  list<array<string, mixed>>  $submittedFields
     */
    private function syncCustomTemplateFields(Template $template, array $submittedFields): void
    {
        $existingFields = $template->fields->keyBy('id');
        $keptFieldIds = [];

        foreach ($submittedFields as $field) {
            $fieldId = $field['id'] ?? null;

            if ($fieldId !== null && $existingFields->has((int) $fieldId)) {
                $keptFieldIds[] = (int) $fieldId;
            }
        }

        foreach ($existingFields as $fieldId => $existingField) {
            if (in_array((int) $fieldId, $keptFieldIds, true)) {
                continue;
            }

            if ($this->templateRepository->fieldHasAnsweredData($existingField)) {
                throw ValidationException::withMessages([
                    'newTemplate_fields' => 'This question has existing patient answers, so it cannot be deleted. Deactivate it instead.',
                ]);
            }
        }

        $keptFieldIds = [];

        $usedFieldKeys = [];
        foreach ($existingFields as $existingField) {
            $usedFieldKeys[$existingField->field_key] = true;
        }

        foreach ($submittedFields as $index => $field) {
            $fieldId = $field['id'] ?? null;
            $optionJson = $field['option_json'] ?? null;

            if ($fieldId !== null && $existingFields->has((int) $fieldId)) {
                $existingField = $existingFields->get((int) $fieldId);
                $keptFieldIds[] = (int) $fieldId;

                $attributes = ['order_indx' => $index + 1];

                if (! $this->templateRepository->fieldHasAnsweredData($existingField)) {
                    $attributes += [
                        'label' => $field['label'],
                        'type' => $field['type'],
                        'required' => $field['required'] ?? false,
                        'option_json' => $optionJson,
                    ];
                }

                $wantsArchived = (bool) ($field['archived'] ?? false);

                if ($wantsArchived && $existingField->archived_at === null) {
                    $attributes['archived_at'] = now();
                } elseif (! $wantsArchived && $existingField->archived_at !== null) {
                    $attributes['archived_at'] = null;
                }

                $this->templateRepository->updateField($existingField, $attributes);

                continue;
            }

            $fieldKey = $this->uniqueFieldKeyForTemplateField((string) $field['label'], $index, $usedFieldKeys);

            $this->templateRepository->createField([
                'template_id' => $template->id,
                'label' => $field['label'],
                'field_key' => $fieldKey,
                'type' => $field['type'],
                'required' => $field['required'] ?? false,
                'option_json' => $optionJson,
                'order_indx' => $index + 1,
                'archived_at' => ($field['archived'] ?? false) ? now() : null,
            ]);
        }

        foreach ($existingFields as $fieldId => $existingField) {
            if (! in_array((int) $fieldId, $keptFieldIds, true)) {
                $this->removeFieldFromTemplate($existingField);
            }
        }
    }
}
