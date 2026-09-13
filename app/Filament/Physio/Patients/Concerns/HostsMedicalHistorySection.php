<?php

declare(strict_types=1);

namespace App\Filament\Physio\Patients\Concerns;

use Livewire\Attributes\On;

/**
 * Shared host helpers for medical-history Livewire section islands.
 */
trait HostsMedicalHistorySection
{
    public bool $showAddForm = false;

    public string $activeSection = 'chronic';

    /**
     * @param  list<string>  $fields
     */
    protected function resetNamedAddFormFields(array $fields): void
    {
        foreach ($fields as $field) {
            $this->{$field} = null;
        }
    }

    private function completeInlineAddForm(): void
    {
        $this->showAddForm = false;
        $this->resetAddForm();
        $this->dispatch('mh-add-saved');
    }

    private function clearDocumentUiState(): void
    {
        $this->dispatch('mh-clinical-ui-started');
    }

    private function clearClinicalEditState(): void
    {
        $this->clearLocalClinicalUiState();
        $this->dispatch('mh-clinical-ui-started');
    }

    #[On('mh-clear-clinical-ui')]
    #[On('mh-cancel-add-for-tab')]
    public function handleMhClearClinicalUi(?string $section = null): void
    {
        $this->clearLocalClinicalUiState();
    }

    private function clearLocalClinicalUiState(): void
    {
        $this->showAddForm = false;

        if (property_exists($this, 'editingId')) {
            $this->editingId = null;
        }
        if (property_exists($this, 'deletingId')) {
            $this->deletingId = null;
        }
        if (property_exists($this, 'rehabEditingId')) {
            $this->rehabEditingId = null;
        }
        if (property_exists($this, 'rehabDeletingId')) {
            $this->rehabDeletingId = null;
        }
        if (property_exists($this, 'surgicalEditingId')) {
            $this->surgicalEditingId = null;
        }
        if (property_exists($this, 'surgicalDeletingId')) {
            $this->surgicalDeletingId = null;
        }
        if (method_exists($this, 'clearMedicationUiState')) {
            $this->clearMedicationUiState();
        }
        if (method_exists($this, 'resetAddForm')) {
            $this->resetAddForm();
        }
    }

    private function clearMedicationUiState(): void
    {
        if (property_exists($this, 'showAddMedication')) {
            $this->showAddMedication = false;
        }
        if (property_exists($this, 'editingMedicationId')) {
            $this->editingMedicationId = null;
        }
        if (property_exists($this, 'deletingMedicationId')) {
            $this->deletingMedicationId = null;
        }
    }

    private function emptyToNull(?string $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $trimmed = trim($value);

        return $trimmed === '' ? null : $trimmed;
    }
}
