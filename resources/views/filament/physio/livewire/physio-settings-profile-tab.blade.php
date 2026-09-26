<div
    class="physio-settings-profile-island"
    x-data="{
        confirmModalOpen: false,
        settingsSaveSubmitting: false,
        pendingSaveAction: null,
        pendingSectionLabel: '',
        upcomingScheduledCount: {{ (int) ($upcomingScheduledAppointmentCount ?? 0) }},
        completedOnZoneChangeCount: 0,
        revokeConfirmModalOpen: false,
        revokeSubmitting: false,
        pendingRevokeFingerprintId: null,
        pendingRevokeLabel: '',
        stripLbpRateInput(val) {
            return String(val || '').replace(/[^\d]/g, '');
        },
        formatLbpRateDisplay(val) {
            val = this.stripLbpRateInput(val);
            if (!val) return '';
            return val.replace(/\B(?=(\d{3})+(?!\d))/g, ',');
        },
        onLbpRateInput(ev) {
            var raw = this.stripLbpRateInput(ev.target.value);
            ev.target.value = this.formatLbpRateDisplay(raw);
            $wire.set('formLbpRate', ev.target.value);
        },
        onLbpRateBlur(ev) {
            var formatted = this.formatLbpRateDisplay(this.stripLbpRateInput(ev.target.value));
            ev.target.value = formatted;
            $wire.set('formLbpRate', formatted);
        },
        requestSettingsSave(action, label, formEl = null) {
            if (formEl && ! formEl.reportValidity()) {
                return;
            }
            if (action === 'saveCurrency' && formEl) {
                var rateEl = formEl.querySelector('#settings-lbp-rate');
                if (rateEl) {
                    var formatted = this.formatLbpRateDisplay(this.stripLbpRateInput(rateEl.value));
                    rateEl.value = formatted;
                    $wire.set('formLbpRate', formatted);
                }
            }
            if (action === 'saveTimezone') {
                this.completedOnZoneChangeCount = 0;
                $wire.timezoneChangeCompletionCount()
                    .then((count) => { this.completedOnZoneChangeCount = Number(count) || 0; })
                    .catch(() => {});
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
            this.settingsSaveSubmitting = true;
            $wire[this.pendingSaveAction]()
                .catch(() => {})
                .finally(() => {
                    this.settingsSaveSubmitting = false;
                    this.confirmModalOpen = false;
                    this.pendingSaveAction = null;
                    this.pendingSectionLabel = '';
                });
        },
        requestDeviceRevoke(fingerprintId, label) {
            this.pendingRevokeFingerprintId = fingerprintId;
            this.pendingRevokeLabel = label;
            this.revokeConfirmModalOpen = true;
        },
        cancelDeviceRevoke() {
            if (this.revokeSubmitting) {
                return;
            }
            this.revokeConfirmModalOpen = false;
            this.pendingRevokeFingerprintId = null;
            this.pendingRevokeLabel = '';
        },
        confirmDeviceRevoke() {
            if (this.revokeSubmitting || ! this.pendingRevokeFingerprintId) {
                return;
            }
            this.revokeSubmitting = true;
            $wire.revokeDevice(this.pendingRevokeFingerprintId)
                .catch(() => {})
                .finally(() => {
                    this.revokeSubmitting = false;
                    this.revokeConfirmModalOpen = false;
                    this.pendingRevokeFingerprintId = null;
                    this.pendingRevokeLabel = '';
                });
        },
    }"
    x-on:close-physio-devices-revoke-confirm-modal.window="revokeConfirmModalOpen = false"
    x-effect="window.theralinkBodyScrollLock?.syncOwner('physio-settings-profile', (confirmModalOpen || revokeConfirmModalOpen))"
>
    @include('filament.physio.pages.settings.partials.profile-panel')

    <x-settings-save-confirm-modal dialog-id="physio-settings-profile-save-confirm" timezone-hint />
    <x-devices-revoke-confirm-modal dialog-id="physio-devices-revoke-confirm" />
</div>
