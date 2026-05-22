<?php

declare(strict_types=1);

namespace App\Domains\Templates\Services;

use App\Domains\Templates\DTO\CreateAdminTemplateData;
use App\Domains\Templates\DTO\CreateCustomTemplateData;
use App\Domains\Templates\DTO\UpdateAdminTemplateData;
use App\Domains\Templates\Enums\TemplateType;
use App\Domains\Templates\Interface\Repositories\ITemplateRepository;
use App\Domains\Templates\Interface\Services\ITemplateService;
use App\Domains\Templates\Models\Template;
use Exception;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Str;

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
        return $this->templateRepository->createTemplate([
            'user_id' => $data->userId,
            'name' => $data->name,
            'desc' => $data->description,
            'type' => $data->type,
            'level' => $data->level,
            'is_default' => $data->isDefault,
        ]);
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

        foreach ($data->fields as $index => $field) {
            $this->templateRepository->createField([
                'template_id' => $template->id,
                'label' => $field['label'],
                'field_key' => Str::slug((string) $field['label'], '_'),
                'type' => $field['type'],
                'required' => $field['required'] ?? false,
                'option_json' => $field['options'] ?? null,
                'order_indx' => $index + 1,
            ]);
        }

        return $template->fresh(['fields']);
    }

    public function deleteCustomTemplate(Template $template): void
    {
        if ($template->type !== TemplateType::Custom) {
            throw new Exception('Cannot delete system templates.');
        }

        $this->templateRepository->deleteTemplate($template);
    }
}
