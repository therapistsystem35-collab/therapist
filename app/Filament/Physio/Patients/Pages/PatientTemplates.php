<?php

declare(strict_types=1);

namespace App\Filament\Physio\Patients\Pages;

use App\Domains\Templates\Actions\CreateCustomTemplateAction;
use App\Domains\Templates\Actions\DeleteCustomTemplateAction;
use App\Domains\Templates\DTO\CreateCustomTemplateData;
use App\Domains\Templates\Enums\TemplateType;
use App\Domains\Templates\Interface\Services\ITemplateService;
use App\Domains\Templates\Models\Template;
use App\Filament\Concerns\NotifiesWithFilament;
use Filament\Pages\Page;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Validation\ValidationException;

class PatientTemplates extends Page
{
    use NotifiesWithFilament;

    protected static ?string $slug = 'patient-templates';

    protected static bool $shouldRegisterNavigation = false;

    protected static ?string $title = '';

    protected ?string $heading = '';

    protected ?string $subheading = '';

    protected string $view = 'filament.physio.patients.patient-templates';

    public Collection $myTemplates;

    public bool $showCreateModal = false;

    public string $newTemplate_name = '';

    public string $newTemplate_level = 'case';

    public ?string $newTemplate_desc = null;

    /** @var array<int, array{label: string, type: string, required: bool, options: array<int, string>}> */
    public array $newTemplate_fields = [];

    public ?int $deletingTemplateId = null;

    public bool $showViewFieldsModal = false;

    public ?Template $viewingTemplate = null;

    public static function canAccess(): bool
    {
        return auth()->user()?->isPhysioTherapist() ?? false;
    }

    public function mount(): void
    {
        abort_unless(auth()->user()?->isPhysioTherapist(), 403);

        $this->myTemplates = new Collection;
        $this->loadMyTemplates();
    }

    public function loadMyTemplates(): void
    {
        $this->myTemplates = app(ITemplateService::class)
            ->getAllCustomTemplates((int) auth()->id());
    }

    public function openCreateModal(): void
    {
        $this->resetCreateForm();
        $this->showCreateModal = true;
    }

    public function closeCreateModal(): void
    {
        $this->showCreateModal = false;
        $this->resetCreateForm();
    }

    public function addField(): void
    {
        $this->newTemplate_fields[] = [
            'label' => '',
            'type' => 'text',
            'required' => false,
            'options' => [],
        ];
    }

    public function removeField(int $index): void
    {
        if (! isset($this->newTemplate_fields[$index])) {
            return;
        }

        unset($this->newTemplate_fields[$index]);
        $this->newTemplate_fields = array_values($this->newTemplate_fields);
    }

    public function addFieldOption(int $fieldIndex): void
    {
        if (! isset($this->newTemplate_fields[$fieldIndex])) {
            return;
        }

        $this->newTemplate_fields[$fieldIndex]['options'][] = '';
    }

    public function removeFieldOption(int $fieldIndex, int $optionIndex): void
    {
        if (! isset($this->newTemplate_fields[$fieldIndex]['options'][$optionIndex])) {
            return;
        }

        unset($this->newTemplate_fields[$fieldIndex]['options'][$optionIndex]);
        $this->newTemplate_fields[$fieldIndex]['options'] = array_values(
            $this->newTemplate_fields[$fieldIndex]['options']
        );
    }

    public function saveTemplate(): void
    {
        $this->validate([
            'newTemplate_name' => ['required', 'string', 'max:255'],
            'newTemplate_level' => ['required', 'in:patient,case,session'],
            'newTemplate_desc' => ['nullable', 'string', 'max:5000'],
            'newTemplate_fields' => ['required', 'array', 'min:1'],
            'newTemplate_fields.*.label' => ['required', 'string', 'max:255'],
            'newTemplate_fields.*.type' => ['required', 'in:text,number,textarea,select,boolean,date'],
        ]);

        $fields = [];

        foreach ($this->newTemplate_fields as $index => $field) {
            $options = array_values(array_filter(
                array_map('trim', $field['options'] ?? []),
                fn (string $option): bool => $option !== ''
            ));

            if ($field['type'] === 'select' && $options === []) {
                throw ValidationException::withMessages([
                    "newTemplate_fields.{$index}.options" => 'Select fields need at least one option.',
                ]);
            }

            $fields[] = [
                'label' => trim($field['label']),
                'type' => $field['type'],
                'required' => (bool) ($field['required'] ?? false),
                'options' => $field['type'] === 'select' ? $options : null,
            ];
        }

        app(CreateCustomTemplateAction::class)->execute(new CreateCustomTemplateData(
            therapistId: (int) auth()->id(),
            name: trim($this->newTemplate_name),
            description: $this->newTemplate_desc !== null && trim($this->newTemplate_desc) !== ''
                ? trim($this->newTemplate_desc)
                : null,
            level: $this->newTemplate_level,
            fields: $fields,
        ));

        $this->closeCreateModal();
        $this->loadMyTemplates();
        $this->notifySuccess('Template created.');
    }

    public function viewFields(int $id): void
    {
        $template = $this->findOwnedTemplate($id);

        if ($template === null) {
            return;
        }

        $this->viewingTemplate = app(ITemplateService::class)->findWithFields($id);
        $this->showViewFieldsModal = true;
    }

    public function closeViewFields(): void
    {
        $this->showViewFieldsModal = false;
        $this->viewingTemplate = null;
    }

    public function confirmDeleteTemplate(int $id): void
    {
        if ($this->findOwnedTemplate($id) === null) {
            return;
        }

        $this->deletingTemplateId = $id;
    }

    public function cancelDelete(): void
    {
        $this->deletingTemplateId = null;
    }

    public function deleteTemplate(): void
    {
        if ($this->deletingTemplateId === null) {
            return;
        }

        $template = $this->findOwnedTemplate($this->deletingTemplateId);

        if ($template === null) {
            $this->deletingTemplateId = null;

            return;
        }

        app(DeleteCustomTemplateAction::class)->execute($template);

        $this->deletingTemplateId = null;
        $this->loadMyTemplates();
        $this->notifySuccess('Template deleted.');
    }

    public function getTitle(): string
    {
        return 'My Assessment Templates';
    }

    private function findOwnedTemplate(int $id): ?Template
    {
        $template = $this->myTemplates->firstWhere('id', $id);

        if ($template !== null) {
            return $template;
        }

        $loaded = app(ITemplateService::class)->findWithFields($id);

        if (
            $loaded === null
            || $loaded->type !== TemplateType::Custom
            || (int) $loaded->user_id !== (int) auth()->id()
        ) {
            return null;
        }

        return $loaded;
    }

    private function resetCreateForm(): void
    {
        $this->newTemplate_name = '';
        $this->newTemplate_level = 'case';
        $this->newTemplate_desc = null;
        $this->newTemplate_fields = [
            [
                'label' => '',
                'type' => 'text',
                'required' => false,
                'options' => [],
            ],
        ];
    }
}
