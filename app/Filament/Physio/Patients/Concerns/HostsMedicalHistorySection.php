<?php

declare(strict_types=1);

namespace App\Filament\Physio\Patients\Concerns;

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
        // Documents remain on the parent page; no-op for section islands.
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
