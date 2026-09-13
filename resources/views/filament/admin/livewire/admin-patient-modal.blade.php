{{--
    Admin patient create / unlink / hard-delete modals.

    Production: rendered by AdminPatientModal Livewire (owns form + confirm state).
    Pest bridge: included from patients.blade.php so Livewire::test(Patients)
    still owns the same methods via ManagesAdminPatientModal.

    Add-patient form stays outside the confirm Alpine scope so parent
    `createModalOpen` remains visible (Alpine nested scopes do not inherit).
--}}
<div>
    @include('filament.admin.pages.partials.add-patient-modal')

    <div
        x-data="{
            deleteModalOpen: @entangle('showDeleteModal'),
            blockedModalOpen: @entangle('showBlockedModal'),
            deleteConfirmText: @entangle('deleteConfirmText'),
            hardDeleteModalOpen: @entangle('showHardDeleteModal'),
            hardDeleteConfirmText: @entangle('hardDeleteConfirmText'),
            hardDeleteRequiresGuardianAck: @entangle('hardDeleteRequiresGuardianAck'),
            hardDeleteGuardianAcknowledged: @entangle('hardDeleteGuardianAcknowledged'),
            unlinkSubmitting: false,
            hardDeleteSubmitting: false,
            closeDeleteModal() {
                if (this.unlinkSubmitting) return;
                this.deleteModalOpen = false;
                $wire.closeDeleteModal();
            },
            confirmUnlinkPatient() {
                if (this.unlinkSubmitting || this.deleteConfirmText !== 'DELETE') return;
                this.unlinkSubmitting = true;
                $wire.confirmDelete().finally(() => { this.unlinkSubmitting = false; });
            },
            closeHardDeleteModal() {
                if (this.hardDeleteSubmitting) return;
                this.hardDeleteModalOpen = false;
                $wire.closeHardDeleteModal();
            },
            confirmHardDeletePatient() {
                if (this.hardDeleteSubmitting) return;
                if (this.hardDeleteConfirmText !== 'DELETE') return;
                if (this.hardDeleteRequiresGuardianAck && !this.hardDeleteGuardianAcknowledged) return;
                this.hardDeleteSubmitting = true;
                $wire.confirmHardDelete().finally(() => { this.hardDeleteSubmitting = false; });
            },
        }"
        x-effect="
            if (deleteModalOpen || blockedModalOpen || hardDeleteModalOpen) {
                document.body.dataset.adminPatientConfirmLock = '1';
                document.body.style.overflow = 'hidden';
            } else {
                delete document.body.dataset.adminPatientConfirmLock;
                if (! document.body.dataset.adminPatientCreateLock) {
                    document.body.style.overflow = '';
                }
            }
        "
    >
        <x-confirm-modal
            title="Unlink from therapist"
            alpine-show="deleteModalOpen"
            alpine-close-method="closeDeleteModal()"
            lock-when="unlinkSubmitting"
            dialog-id="delete-patient-admin"
            variant="alert"
        >
        <p class="tm-confirm-text mb-3">
            You are about to remove
            <strong>{{ $deletingPatientName !== '' ? $deletingPatientName : 'this patient' }}</strong>
            @if ($deletingTherapistName !== '')
                from <strong>{{ $deletingTherapistName }}</strong>'s patient list
            @else
                from this therapist's patient list
            @endif
            . Their user account and clinical history are preserved unless this was their last therapist link.
        </p>
        @if ($deletingRelationshipCount > 1)
            <p class="tm-confirm-text mb-3 text-gray-500 dark:text-gray-400">
                This person has {{ $deletingRelationshipCount }} therapist relationships. Only this one will be unlinked. Use patient details to manage other relationships.
            </p>
        @endif
        <p class="tm-confirm-text">Type <strong class="tm-required">DELETE</strong> to confirm.</p>
        <div class="tm-field mt-3">
            <label for="admin-delete-patient-confirm" class="tm-label">Confirmation</label>
            <input
                id="admin-delete-patient-confirm"
                type="text"
                wire:model="deleteConfirmText"
                class="tm-input font-mono tracking-wider"
                placeholder="Type DELETE here"
                autocomplete="off"
            >
        </div>
        <x-slot name="footer">
            <button
                type="button"
                class="tm-btn tm-btn--cancel"
                x-bind:disabled="unlinkSubmitting"
                x-on:click="closeDeleteModal()"
            >
                Cancel
            </button>
            <button
                type="button"
                class="tm-btn tm-btn--danger"
                x-bind:disabled="unlinkSubmitting || deleteConfirmText !== 'DELETE'"
                x-on:click="confirmUnlinkPatient()"
            >
                <x-loading.busy-button
                    alpine-busy="unlinkSubmitting"
                    idle-label="Unlink from therapist"
                    busy-label="Unlinking…"
                />
            </button>
        </x-slot>
    </x-confirm-modal>

    <x-confirm-modal
        title="Cannot unlink patient"
        subtitle="This patient stays on the therapist list"
        alpine-show="blockedModalOpen"
        alpine-close-method="$wire.set('showBlockedModal', false)"
        dialog-id="blocked-delete-patient-admin"
        variant="alert"
    >
        <div class="tm-confirm-notice tm-confirm-notice--warn">
            <span class="tm-confirm-notice__icon" aria-hidden="true">
                <x-heroicon-o-exclamation-triangle class="size-5" />
            </span>
            <div class="tm-confirm-notice__body">
                <p class="tm-confirm-text">This patient cannot be removed because:</p>
                @if ($unlinkBlockedReasons !== [])
                    <ul class="tm-confirm-notice__list">
                        @foreach ($unlinkBlockedReasons as $reason)
                            <li>{{ $reason }}</li>
                        @endforeach
                    </ul>
                @else
                    <p class="tm-confirm-text">
                        {{ $unlinkBlockedMessage !== '' ? $unlinkBlockedMessage : 'This patient has clinical records linked to this therapist relationship and cannot be removed.' }}
                    </p>
                @endif
            </div>
        </div>
        <p class="tm-confirm-hint">
            To remove this patient's access, disable their account instead.
            The therapist's records remain intact.
        </p>
        <x-slot name="footer">
            <button type="button" class="tm-btn tm-btn--primary" wire:click="$set('showBlockedModal', false)">
                Understood
            </button>
        </x-slot>
    </x-confirm-modal>

    <x-confirm-modal
        title="Permanently delete patient account"
        alpine-show="hardDeleteModalOpen"
        alpine-close-method="closeHardDeleteModal()"
        lock-when="hardDeleteSubmitting"
        dialog-id="hard-delete-patient-admin"
        variant="alert"
    >
        <p class="tm-confirm-text mb-3">
            You are about to permanently delete
            <strong>{{ $hardDeletingPatientName !== '' ? $hardDeletingPatientName : 'this patient' }}</strong>'s
            entire account — every therapist relationship, not just this one. This cannot be undone.
        </p>
        @php
            $s = $hardDeleteSummary;
            $relationshipCount = max(1, (int) ($s['relationship_count'] ?? 1));
            $totalDocuments = (int) ($s['patient_documents'] ?? 0) + (int) ($s['injury_documents'] ?? 0) + (int) ($s['session_documents'] ?? 0);
            $hasClinicalHistory = (int) ($s['medical_history'] ?? 0) > 0
                || (int) ($s['medication_history'] ?? 0) > 0
                || (int) ($s['surgical_history'] ?? 0) > 0
                || (int) ($s['previous_rehabilitation'] ?? 0) > 0;
            $hasAnyFootprint = ($s['injuries'] ?? 0) > 0
                || ($s['sessions'] ?? 0) > 0
                || $totalDocuments > 0
                || ($s['appointment_schedules'] ?? 0) > 0
                || ($s['form_entries'] ?? 0) > 0
                || $hasClinicalHistory
                || ($s['reminders'] ?? 0) > 0
                || ($s['notifications'] ?? 0) > 0;
        @endphp
        <div class="tm-confirm-notice tm-confirm-notice--warn">
            <span class="tm-confirm-notice__icon" aria-hidden="true">
                <x-heroicon-o-exclamation-triangle class="size-5" />
            </span>
            <div class="tm-confirm-notice__body">
                <p class="tm-confirm-text">
                    This will permanently delete, across {{ $relationshipCount }}
                    {{ $relationshipCount === 1 ? 'therapist relationship' : 'therapist relationships' }}:
                </p>
                @if ($hasAnyFootprint)
                    <ul class="tm-confirm-notice__list">
                        @if (($s['injuries'] ?? 0) > 0)
                            <li>{{ $s['injuries'] }} {{ $s['injuries'] === 1 ? 'case' : 'cases' }}</li>
                        @endif
                        @if (($s['sessions'] ?? 0) > 0)
                            <li>{{ $s['sessions'] }} {{ $s['sessions'] === 1 ? 'session' : 'sessions' }}</li>
                        @endif
                        @if ($totalDocuments > 0)
                            <li>{{ $totalDocuments }} {{ $totalDocuments === 1 ? 'document' : 'documents' }}</li>
                        @endif
                        @if (($s['exercise_documents'] ?? 0) > 0)
                            <li>
                                {{ $s['exercise_documents'] }}
                                {{ $s['exercise_documents'] === 1 ? 'exercise attachment' : 'exercise attachments' }}
                                used in sessions (not deleted — shared library content)
                            </li>
                        @endif
                        @if (($s['appointment_schedules'] ?? 0) > 0)
                            <li>{{ $s['appointment_schedules'] }} {{ $s['appointment_schedules'] === 1 ? 'appointment' : 'appointments' }}</li>
                        @endif
                        @if (($s['form_entries'] ?? 0) > 0)
                            <li>{{ $s['form_entries'] }} {{ $s['form_entries'] === 1 ? 'form entry' : 'form entries' }}</li>
                        @endif
                        @if ($hasClinicalHistory)
                            <li>full medical history</li>
                        @endif
                        @if (($s['reminders'] ?? 0) > 0)
                            <li>{{ $s['reminders'] }} {{ $s['reminders'] === 1 ? 'reminder' : 'reminders' }}</li>
                        @endif
                        @if (($s['notifications'] ?? 0) > 0)
                            <li>{{ $s['notifications'] }} {{ $s['notifications'] === 1 ? 'notification' : 'notifications' }}</li>
                        @endif
                    </ul>
                @else
                    <p class="tm-confirm-text">No clinical records, documents, or appointments are on file for this patient.</p>
                @endif
            </div>
        </div>

        @if (($s['guardian_of_others_count'] ?? 0) > 0)
            <div class="tm-confirm-notice tm-confirm-notice--warn mt-3">
                <span class="tm-confirm-notice__icon" aria-hidden="true">
                    <x-heroicon-o-exclamation-triangle class="size-5" />
                </span>
                <div class="tm-confirm-notice__body">
                    <p class="tm-confirm-text">
                        This person is also a guardian for {{ $s['guardian_of_others_count'] }}
                        other {{ $s['guardian_of_others_count'] === 1 ? 'patient' : 'patients' }}.
                        @if (($s['sole_guardian_of_others_count'] ?? 0) > 0)
                            {{ $s['sole_guardian_of_others_count'] }}
                            {{ $s['sole_guardian_of_others_count'] === 1 ? 'of them has' : 'of them have' }}
                            no other active guardian.
                        @endif
                    </p>
                    <label class="flex items-start gap-2 mt-2">
                        <input
                            type="checkbox"
                            wire:model="hardDeleteGuardianAcknowledged"
                            class="mt-[0.2rem]"
                        >
                        <span class="tm-confirm-text">I understand this will remove their guardian access for these dependents.</span>
                    </label>
                </div>
            </div>
        @endif

        <p class="tm-confirm-text mt-3">Type <strong class="tm-required">DELETE</strong> to confirm.</p>
        <div class="tm-field mt-3">
            <label for="admin-hard-delete-patient-confirm" class="tm-label">Confirmation</label>
            <input
                id="admin-hard-delete-patient-confirm"
                type="text"
                wire:model="hardDeleteConfirmText"
                class="tm-input font-mono tracking-wider"
                placeholder="Type DELETE here"
                autocomplete="off"
            >
        </div>
        <x-slot name="footer">
            <button
                type="button"
                class="tm-btn tm-btn--cancel"
                x-bind:disabled="hardDeleteSubmitting"
                x-on:click="closeHardDeleteModal()"
            >
                Cancel
            </button>
            <button
                type="button"
                class="tm-btn tm-btn--danger"
                x-bind:disabled="hardDeleteSubmitting || hardDeleteConfirmText !== 'DELETE' || (hardDeleteRequiresGuardianAck && !hardDeleteGuardianAcknowledged)"
                x-on:click="confirmHardDeletePatient()"
            >
                <x-loading.busy-button
                    alpine-busy="hardDeleteSubmitting"
                    idle-label="Permanently delete"
                    busy-label="Deleting…"
                />
            </button>
        </x-slot>
    </x-confirm-modal>
    </div>
</div>
