<?php

declare(strict_types=1);

namespace App\Filament\Physio\Patients\Pages;

use App\Domains\Templates\Actions\CreateCustomTemplateAction;
use App\Domains\Templates\Actions\DeleteCustomTemplateAction;
use App\Domains\Templates\DTO\CreateCustomTemplateData;
use App\Domains\Templates\Enums\TemplateFieldType;
use App\Domains\Templates\Enums\TemplateType;
use App\Domains\Templates\Interface\Services\ITemplateService;
use App\Domains\Templates\Models\Template;
use App\Filament\Concerns\NotifiesWithFilament;
use Filament\Pages\Page;
use Illuminate\Database\Eloquent\Collection;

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

    /** @var array<int, array{label: string, type: string, required: bool, options: array<int, string>, scale_min: int, scale_max: int, scale_step: int}> */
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
        $this->newTemplate_fields[] = $this->emptyFieldRow();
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

    public function updatedNewTemplateFields(mixed $value, ?string $key = null): void
    {
        if ($key === null || ! str_ends_with($key, '.type')) {
            return;
        }

        $index = (int) explode('.', $key)[0];

        if (($this->newTemplate_fields[$index]['type'] ?? '') === TemplateFieldType::Section->value) {
            $this->newTemplate_fields[$index]['required'] = false;
        }

        if (
            in_array($this->newTemplate_fields[$index]['type'] ?? '', TemplateFieldType::optionBearingValues(), true)
            && ($this->newTemplate_fields[$index]['options'] ?? []) === []
        ) {
            $this->newTemplate_fields[$index]['options'] = [''];
        }
    }

    public function saveTemplate(): void
    {
        $this->validate([
            'newTemplate_name' => ['required', 'string', 'max:255'],
            'newTemplate_level' => ['required', 'in:patient,case,session'],
            'newTemplate_desc' => ['nullable', 'string', 'max:5000'],
            'newTemplate_fields' => ['required', 'array', 'min:1'],
            'newTemplate_fields.*.type' => ['required', TemplateFieldType::validationInRule()],
        ]);

        $fields = app(ITemplateService::class)->normalizeCustomTemplateFields($this->newTemplate_fields);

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

    /**
     * @return array{label: string, type: string, required: bool, options: array<int, string>, scale_min: int, scale_max: int, scale_step: int}
     */
    private function emptyFieldRow(): array
    {
        return [
            'label' => '',
            'type' => TemplateFieldType::Text->value,
            'required' => false,
            'options' => [],
            'scale_min' => 0,
            'scale_max' => 10,
            'scale_step' => 1,
        ];
    }

    private function resetCreateForm(): void
    {
        $this->newTemplate_name = '';
        $this->newTemplate_level = 'case';
        $this->newTemplate_desc = null;
        $this->newTemplate_fields = [
            $this->emptyFieldRow(),
        ];
    }
}
