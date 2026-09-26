@php
    $appointmentRemindersEnabled = (bool) ($appointmentRemindersEnabled ?? false);
@endphp

{{-- Livewire requires a single root HTML tag even when the feature is off. --}}
<div
    @class([
        'physio-settings-reminders-island',
        'contents' => $appointmentRemindersEnabled,
    ])
    @if ($appointmentRemindersEnabled)
        x-data="{
            livewireId: @js($this->getId()),
            confirmModalOpen: false,
            settingsSaveSubmitting: false,
            pendingSaveAction: null,
            pendingSectionLabel: '',
            reminderModeConfirmOpen: false,
            reminderModeConfirmSubmitting: false,
            pendingReminderMode: null,
            wire() {
                return window.Livewire?.find(this.livewireId);
            },
            requestSettingsSave(action, label, formEl = null) {
                if (formEl && ! formEl.reportValidity()) {
                    return;
                }
                this.pendingSaveAction = action;
                this.pendingSectionLabel = label;
                this.confirmModalOpen = true;
            },
            cancelSettingsSave() {
                if (this.settingsSaveSubmitting) {
                    return;
                }
                this.confirmModalOpen = false;
                this.pendingSaveAction = null;
                this.pendingSectionLabel = '';
            },
            confirmSettingsSave() {
                if (this.settingsSaveSubmitting || ! this.pendingSaveAction) {
                    return;
                }
                const component = this.wire();
                if (! component) {
                    return;
                }
                this.settingsSaveSubmitting = true;
                component.call(this.pendingSaveAction)
                    .catch(() => {})
                    .finally(() => {
                        this.settingsSaveSubmitting = false;
                        this.confirmModalOpen = false;
                        this.pendingSaveAction = null;
                        this.pendingSectionLabel = '';
                    });
            },
            requestReminderModeChange(mode) {
                if (this.wire()?.get('formReminderMode') === mode) {
                    return;
                }
                this.pendingReminderMode = mode;
                this.reminderModeConfirmOpen = true;
            },
            cancelReminderModeChange() {
                if (this.reminderModeConfirmSubmitting) {
                    return;
                }
                this.reminderModeConfirmOpen = false;
                this.pendingReminderMode = null;
            },
            confirmReminderModeChange() {
                if (this.reminderModeConfirmSubmitting || ! this.pendingReminderMode) {
                    return;
                }
                const component = this.wire();
                if (! component) {
                    return;
                }
                this.reminderModeConfirmSubmitting = true;
                component.call('selectReminderMode', this.pendingReminderMode)
                    .catch(() => {})
                    .finally(() => {
                        this.reminderModeConfirmSubmitting = false;
                        this.reminderModeConfirmOpen = false;
                        this.pendingReminderMode = null;
                    });
            },
        }"
        x-effect="window.theralinkBodyScrollLock?.syncOwner('physio-settings-reminders', (confirmModalOpen || reminderModeConfirmOpen))"
    @endif
>
    @if ($appointmentRemindersEnabled)
        @include('filament.physio.pages.settings.partials.reminders-panel')

        <x-settings-save-confirm-modal dialog-id="physio-settings-reminders-save-confirm" />

        <x-confirm-modal
            title="Change reminder timing?"
            subtitle="This applies to all patients with upcoming appointments."
            alpine-show="reminderModeConfirmOpen"
            lock-when="reminderModeConfirmSubmitting"
            dialog-id="physio-reminder-mode-confirm"
        >
            <p class="tm-confirm-text">
                <strong class="tm-confirm-name">24 hours before</strong>
                — each patient gets a reminder 24 hours before their appointment.
            </p>
            <p class="tm-confirm-text">
                <strong class="tm-confirm-name">Fixed daily time</strong>
                — every day at this time, for that day's appointments.
            </p>
            <p class="tm-confirm-hint">
                This only updates the form. Click Save to apply it to unsent reminders.
            </p>
            <x-slot name="footer">
                <button
                    type="button"
                    class="tm-btn tm-btn--cancel"
                    x-bind:disabled="reminderModeConfirmSubmitting"
                    x-on:click="cancelReminderModeChange()"
                >
                    Cancel
                </button>
                <button
                    type="button"
                    class="tm-btn tm-btn--primary"
                    x-bind:disabled="reminderModeConfirmSubmitting"
                    x-on:click="confirmReminderModeChange()"
                >
                    <x-loading.busy-button
                        alpine-busy="reminderModeConfirmSubmitting"
                        idle-label="Change timing"
                        busy-label="Updating…"
                    />
                </button>
            </x-slot>
        </x-confirm-modal>
    @endif
</div>
