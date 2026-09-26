<div
    class="therapist-details__tab-island space-y-6"
    wire:key="admin-therapist-quota-tab-{{ $therapistId }}"
    x-data="{
        livewireId: @js($this->getId()),
        livewire() {
            return Livewire.find(this.livewireId);
        },
        adjustQuotaModalOpen: @entangle('showAdjustQuotaModal').live,
        storageStats: @entangle('storageStats').live,
        quotaLimitModalOpen: false,
        removeQuotaLimitModalOpen: false,
        quotaLimitSubmitting: false,
        removeQuotaLimitSubmitting: false,
        pendingRemoveQuotaLimitLabel: '',
        init() {
            if (!Alpine.store('therapistQuotaModal')) {
                Alpine.store('therapistQuotaModal', {
                    open: false,
                    show() { this.open = true; },
                    hide() { this.open = false; },
                });
            }
            this.$watch('adjustQuotaModalOpen', (value) => {
                Alpine.store('therapistQuotaModal').open = value;
            });
        },
        openAdjustStorageQuotaModal() {
            const wire = this.livewire();
            if (wire) {
                wire.openAdjustQuotaModal();
            }
            Alpine.store('therapistQuotaModal').show();
        },
        storageFileCount() {
            return new Intl.NumberFormat().format(Number(this.storageStats?.file_count ?? 0));
        },
        closeQuotaLimitModal() {
            this.quotaLimitModalOpen = false;
            this.quotaLimitSubmitting = false;
            this.livewire().resetQuotaLimitForm();
        },
        openRemoveQuotaLimitModal(detail) {
            if (this.removeQuotaLimitSubmitting) {
                return;
            }

            const wire = this.livewire();

            if (!wire) {
                return;
            }

            wire.set('pendingRemoveQuotaLimitId', detail?.id ?? null);
            this.pendingRemoveQuotaLimitLabel = detail?.label ?? '';
            this.removeQuotaLimitModalOpen = true;
        },
        closeRemoveQuotaLimitModal() {
            if (this.removeQuotaLimitSubmitting) {
                return;
            }

            this.removeQuotaLimitModalOpen = false;
            this.pendingRemoveQuotaLimitLabel = '';
            const wire = this.livewire();

            if (wire) {
                wire.set('pendingRemoveQuotaLimitId', null);
                wire.set('pendingRemoveQuotaLimitLabel', '');
            }
        },
        async confirmRemoveQuotaLimit() {
            if (this.removeQuotaLimitSubmitting) {
                return;
            }

            const wire = this.livewire();

            if (!wire) {
                return;
            }

            this.removeQuotaLimitSubmitting = true;

            try {
                await wire.removeQuotaLimit();
            } finally {
                this.removeQuotaLimitSubmitting = false;
            }
        },
        submitQuotaLimitForm(formEl) {
            if (this.quotaLimitSubmitting) {
                return;
            }

            if (!formEl || !formEl.reportValidity()) {
                return;
            }

            const wire = this.livewire();

            if (!wire) {
                return;
            }

            this.quotaLimitSubmitting = true;

            wire.submitQuotaLimit({
                type: formEl.querySelector('#td-ql-type')?.value ?? 'patients',
                nb: formEl.querySelector('#td-ql-nb')?.value ?? '',
                note: formEl.querySelector('#td-ql-note')?.value ?? '',
            }).finally(() => {
                this.quotaLimitSubmitting = false;
            });
        },
    }"
    x-on:close-quota-limit-modal.window="closeQuotaLimitModal()"
    x-on:close-remove-quota-limit-modal.window="removeQuotaLimitModalOpen = false; removeQuotaLimitSubmitting = false; pendingRemoveQuotaLimitLabel = ''"
    x-on:open-remove-quota-limit-modal.window="openRemoveQuotaLimitModal($event.detail)"
>
    @include('filament.admin.TherapistPage.partials.therapist-storage-section', [
        'adjustStorageQuotaEnabled' => $adjustStorageQuotaEnabled,
    ])

    @include('filament.admin.TherapistPage.partials.therapist-quota-limits-section')

    @if ($adjustStorageQuotaEnabled)
        @include('filament.shared.adjust-storage-quota-modal', [
            'alpineStoreName' => 'therapistQuotaModal',
            'showProperty' => 'showAdjustQuotaModal',
            'inputProperty' => 'adjustQuotaInput',
            'errorProperty' => 'adjustQuotaError',
            'closeMethod' => 'closeAdjustQuotaModal',
            'saveMethod' => 'saveStorageQuota',
            'currentMb' => (int) $storageStats['quota_mb'],
            'therapistName' => $therapistName,
        ])
    @endif

    @include('filament.admin.TherapistPage.partials.add-quota-limit-modal')
    @include('filament.admin.TherapistPage.partials.remove-quota-limit-confirm')
</div>
