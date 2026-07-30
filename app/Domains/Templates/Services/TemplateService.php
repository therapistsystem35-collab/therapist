<?php

declare(strict_types=1);

namespace App\Domains\Templates\Services;

use App\Domains\Templates\DTO\CreateAdminTemplateData;
use App\Domains\Templates\DTO\CreateCustomTemplateData;
use App\Domains\Templates\DTO\UpdateAdminTemplateData;
use App\Domains\Templates\Enums\TemplateFieldType;
use App\Domains\Templates\Enums\TemplateType;
use App\Domains\Templates\Exceptions\TemplateCannotBeDeactivatedException;
use App\Domains\Templates\Exceptions\TemplateHasAnsweredDataException;
use App\Domains\Templates\Interface\Repositories\ITemplateRepository;
use App\Domains\Templates\Interface\Services\ITemplateService;
use App\Domains\Templates\Models\Template;
use App\Domains\Templates\Models\TemplateField;
use App\Domains\Users\Models\User;
use Exception;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class TemplateService implements ITemplateService
{
    public function __construct(
        private readonly ITemplateRepository $templateRepository,
    ) {}

    public function getAvailableTemplates(int $therapistId, string $level): array
    {
        return [
            'system' => $this->templateRepository->getSystemTemplates($level),
            'custom' => $this->templateRepository->getCustomTemplates($therapistId, $level),
        ];
    }

    public function getAllCustomTemplates(int $therapistId): Collection
    {
        return $this->templateRepository->getAllCustomTemplates($therapistId);
    }

    public function listAllForAdmin(): Collection
    {
        return $this->templateRepository->listAllForAdmin();
    }

    public function findWithFields(int $templateId): ?Template
    {
        return $this->templateRepository->findWithFields($templateId);
    }

    public function createAdminTemplate(CreateAdminTemplateData $data): Template
    {
        $template = $this->templateRepository->createTemplate([
            'user_id' => $data->userId,
            'name' => $data->name,
            'desc' => $data->description,
            'type' => $data->type,
            'level' => $data->level,
            'is_default' => $data->isDefault,
        ]);

        $this->persistFields($template, $data->fields);

        return $template->fresh(['fields']);
    }

    public function updateAdminTemplate(UpdateAdminTemplateData $data): Template
    {
        $template = Template::query()->findOrFail($data->templateId);

        return $this->templateRepository->updateTemplate($template, [
            'user_id' => $data->userId,
            'name' => $data->name,
            'desc' => $data->description,
            'type' => $data->type,
            'level' => $data->level,
            'is_default' => $data->isDefault,
        ]);
    }

    public function createCustomTemplate(CreateCustomTemplateData $data): Template
    {
        $template = $this->templateRepository->createTemplate([
            'user_id' => $data->therapistId,
            'name' => $data->name,
            'desc' => $data->description,
            'type' => 'custom',
            'level' => $data->level,
            'is_default' => false,
        ]);

        $this->persistFields($template, $data->fields);

        return $template->fresh(['fields']);
    }

    public function deleteCustomTemplate(Template $template): void
    {
        if ($template->type !== TemplateType::Custom) {
            throw new Exception('Cannot delete system templates.');
        }

        if ($this->templateRepository->templateHasAnsweredData($template)) {
            throw TemplateHasAnsweredDataException::hasAnsweredData();
        }

        $this->templateRepository->deleteTemplate($template);
    }

    public function deactivateTemplate(Template $template, int $actingUserId): void
    {
        $actingUser = User::query()->findOrFail($actingUserId);

        $this->assertCanDeactivate($template, $actingUserId, $actingUser->isAdmin());

        $this->templateRepository->deactivateTemplate($template);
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

            if ($type === null) {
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
        foreach ($fields as $index => $field) {
            $optionJson = $field['option_json'] ?? null;

            if ($optionJson === null && isset($field['options']) && is_array($field['options'])) {
                $optionJson = ['options' => array_values($field['options'])];
            }

            $this->templateRepository->createField([
                'template_id' => $template->id,
                'label' => $field['label'],
                'field_key' => Str::slug((string) $field['label'], '_'),
                'type' => $field['type'],
                'required' => $field['required'] ?? false,
                'option_json' => $optionJson,
                'order_indx' => $index + 1,
            ]);
        }
    }

    private function assertCanDeactivate(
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
}
