<?php

declare(strict_types=1);

namespace App\Filament\Admin\Concerns;

use App\Core\Support\EncryptedId;
use App\Domains\Patients\Exceptions\PatientHasClaimedAccountException;
use App\Domains\Patients\Exceptions\PatientHasClinicalDataException;
use App\Domains\Patients\Models\Patient;
use DomainException;
use Filament\Notifications\Notification;
use Illuminate\Auth\Access\AuthorizationException;
use Livewire\Attributes\Locked;

/**
 * Admin Patients unlink / hard-delete confirm chrome and mutations.
 */
trait ManagesAdminPatientDelete
{
    public bool $showDeleteModal = false;

    public bool $showBlockedModal = false;

    #[Locked]
    public string $deletingEncryptedPatientId = '';

    public string $deleteConfirmText = '';

    public string $deletingPatientName = '';

    public string $deletingTherapistName = '';

    public int $deletingRelationshipCount = 1;

    public string $unlinkBlockedMessage = '';

    /** @var list<string> */
    public array $unlinkBlockedReasons = [];

    public bool $showHardDeleteModal = false;

    #[Locked]
    public string $hardDeletingEncryptedPatientId = '';

    public string $hardDeleteConfirmText = '';

    public string $hardDeletingPatientName = '';

    public string $hardDeletingTherapistName = '';

    /** @var array<string, int> */
    public array $hardDeleteSummary = [];

    public bool $hardDeleteRequiresGuardianAck = false;

    public bool $hardDeleteGuardianAcknowledged = false;

    public function openDeleteModal(string $encryptedPatientId, string $patientName, string $therapistName = '', int $relationshipCount = 1): void
    {
        $this->deletingEncryptedPatientId = $encryptedPatientId;
        $this->deletingPatientName = $patientName;
        $this->deletingTherapistName = $therapistName;
        $this->deletingRelationshipCount = max(1, $relationshipCount);
        $this->deleteConfirmText = '';
        $this->unlinkBlockedMessage = '';
        $this->unlinkBlockedReasons = [];
        $this->showDeleteModal = true;
    }

    public function confirmDelete(): void
    {
        if ($this->deleteConfirmText !== 'DELETE' || $this->deletingEncryptedPatientId === '') {
            return;
        }

        try {
            $patientId = EncryptedId::decode($this->deletingEncryptedPatientId);
            $patient = Patient::query()->findOrFail($patientId);
            $this->authorize('unlink', $patient);

            $adminUserId = (int) auth()->id();

            $this->service->unlinkPatientRelationship($patientId, $adminUserId);

            $this->showDeleteModal = false;
            $this->deletingEncryptedPatientId = '';
            $this->deleteConfirmText = '';
            $this->deletingPatientName = '';
            $this->deletingTherapistName = '';
            $this->deletingRelationshipCount = 1;

            $this->refreshAdminPatientDirectory();

            Notification::make()
                ->title('Patient unlinked')
                ->body('The patient was removed from this therapist relationship.')
                ->success()
                ->duration(3000)
                ->send();
        } catch (PatientHasClinicalDataException $exception) {
            $this->showDeleteModal = false;
            $this->deleteConfirmText = '';
            $this->unlinkBlockedMessage = $exception->getMessage();
            $this->unlinkBlockedReasons = $exception->counts?->toReasonItems() ?? [];
            $this->deletingEncryptedPatientId = '';
            $this->deletingPatientName = '';
            $this->deletingTherapistName = '';
            $this->deletingRelationshipCount = 1;
            $this->showBlockedModal = true;
        } catch (PatientHasClaimedAccountException $exception) {
            $this->showDeleteModal = false;
            $this->deleteConfirmText = '';
            $this->unlinkBlockedMessage = $exception->getMessage();
            $this->unlinkBlockedReasons = ['They have an active portal account'];
            $this->deletingEncryptedPatientId = '';
            $this->deletingPatientName = '';
            $this->deletingTherapistName = '';
            $this->deletingRelationshipCount = 1;
            $this->showBlockedModal = true;
        }
    }

    public function closeDeleteModal(): void
    {
        $this->showDeleteModal = false;
        $this->deletingEncryptedPatientId = '';
        $this->deleteConfirmText = '';
        $this->deletingPatientName = '';
        $this->deletingTherapistName = '';
        $this->deletingRelationshipCount = 1;
    }

    public function openHardDeleteModal(string $encryptedPatientId, string $patientName, string $therapistName = ''): void
    {
        $patientId = EncryptedId::decode($encryptedPatientId);
        $summary = $this->service->describeHardDeleteImpact($patientId);

        $this->hardDeletingEncryptedPatientId = $encryptedPatientId;
        $this->hardDeletingPatientName = $patientName;
        $this->hardDeletingTherapistName = $therapistName;
        $this->hardDeleteConfirmText = '';
        $this->hardDeleteSummary = $summary->toArray();
        $this->hardDeleteRequiresGuardianAck = $summary->isGuardianOfOthers();
        $this->hardDeleteGuardianAcknowledged = false;
        $this->showHardDeleteModal = true;
    }

    public function closeHardDeleteModal(): void
    {
        $this->showHardDeleteModal = false;
        $this->hardDeletingEncryptedPatientId = '';
        $this->hardDeleteConfirmText = '';
        $this->hardDeletingPatientName = '';
        $this->hardDeletingTherapistName = '';
        $this->hardDeleteSummary = [];
        $this->hardDeleteRequiresGuardianAck = false;
        $this->hardDeleteGuardianAcknowledged = false;
    }

    public function confirmHardDelete(): void
    {
        if ($this->hardDeleteConfirmText !== 'DELETE' || $this->hardDeletingEncryptedPatientId === '') {
            return;
        }

        if ($this->hardDeleteRequiresGuardianAck && ! $this->hardDeleteGuardianAcknowledged) {
            return;
        }

        try {
            $patientId = EncryptedId::decode($this->hardDeletingEncryptedPatientId);
            $patient = Patient::withTrashed()->findOrFail($patientId);
            $this->authorize('forceDelete', $patient);

            $adminUserId = (int) auth()->id();

            $this->service->hardDeletePatient($patientId, $adminUserId);

            $this->closeHardDeleteModal();
            $this->refreshAdminPatientDirectory();

            Notification::make()
                ->title('Patient permanently deleted')
                ->body('The patient account and all linked records across every therapist relationship have been permanently removed.')
                ->success()
                ->duration(3000)
                ->send();
        } catch (DomainException|AuthorizationException $exception) {
            $this->closeHardDeleteModal();

            Notification::make()
                ->title('Cannot delete patient')
                ->body($exception->getMessage())
                ->danger()
                ->send();
        }
    }
}
