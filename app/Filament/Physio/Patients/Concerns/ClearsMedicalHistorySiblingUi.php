<?php

declare(strict_types=1);

namespace App\Filament\Physio\Patients\Concerns;

/**
 * Clears cross-section inline edit/add UI flags when a medical-history
 * section starts a mutually exclusive interaction.
 */
trait ClearsMedicalHistorySiblingUi
{
    protected function clearSiblingClinicalUiState(): void
    {
        if (property_exists($this, 'showAddForm')) {
            $this->showAddForm = false;
        }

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
        if (method_exists($this, 'clearDocumentUiState')) {
            $this->clearDocumentUiState();
        }
        if (method_exists($this, 'clearMedicationUiState')) {
            $this->clearMedicationUiState();
        }
        if (property_exists($this, 'editingSleepPattern')) {
            $this->editingSleepPattern = false;
        }
    }
}
