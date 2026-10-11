{{--
    Alpine helpers required by AppointmentBookingModal's Pattern A chrome.
    Host page/island must merge these into its x-data and provide:
      - defaultTherapistLocationId (string)
      - optional bookingPatientId / bookingPatientName for patient-context open
--}}
@script
<script>
(() => {
    if (window.theralinkAppointmentBookingHost) {
        return;
    }

    window.theralinkAppointmentBookingHost = () => ({
        appointmentModalOpen: false,
        isEditingLocal: false,
        editingEditId: '',
        formDraft: {},
        patientPickerOpen: false,
        patientPickerOptionsLocal: [],
        saveAppointmentSubmitting: false,
        defaultTherapistLocationId: '',
        bookingPatientId: 0,
        bookingPatientName: '',
        bookingWire() {
            return window.theralinkAppointmentBookingWire?.() ?? null;
        },
        initAppointmentBookingHost() {
            this.formDraft = this.defaultAppointmentDraft();
            Object.assign(this, window.theralinkModalDraftMixin({
                prefix: 'appointment',
                key: (wire, component) => component.isEditingLocal
                    ? `modal-appointment:${component.editingEditId}`
                    : 'modal-appointment:new',
                fields: [],
                alpineShow: 'appointmentModalOpen',
                wireResetMethod: 'resetAppointmentForm',
                isSubmitting: (c) => c.saveAppointmentSubmitting,
                snapshotExtra: (wire, component) => ({
                    isEditingLocal: component.isEditingLocal,
                    editingEditId: component.editingEditId,
                    formDraft: Object.assign({}, component.formDraft),
                }),
                applyExtra: (wire, draft, component) => {
                    if (Object.prototype.hasOwnProperty.call(draft, 'isEditingLocal')) {
                        component.isEditingLocal = Boolean(draft.isEditingLocal);
                    }
                    if (Object.prototype.hasOwnProperty.call(draft, 'editingEditId')) {
                        component.editingEditId = draft.editingEditId || '';
                    }
                    if (draft.formDraft && typeof draft.formDraft === 'object') {
                        component.formDraft = Object.assign(
                            {},
                            component.defaultAppointmentDraft(),
                            draft.formDraft,
                        );
                    }
                },
            }));
        },
        defaultAppointmentDraft(dateStr = null) {
            const today = new Date();
            const fallbackDate = [
                today.getFullYear(),
                String(today.getMonth() + 1).padStart(2, '0'),
                String(today.getDate()).padStart(2, '0'),
            ].join('-');

            return {
                newDate: dateStr || fallbackDate,
                newTimeHour: '9',
                newTimeMinute: '00',
                newTimePeriod: 'AM',
                newDuration: '45',
                newType: 'followup',
                newLocationType: 'clinic',
                newTherapistLocationId: this.defaultTherapistLocationId || '',
                newNotes: '',
                newPatient: '',
                selectedPatientId: 0,
                selectedPatientLabel: '',
                injuryId: 0,
                originalPatientId: 0,
            };
        },
        patientPickerOptions() {
            if (Array.isArray(this.patientPickerOptionsLocal) && this.patientPickerOptionsLocal.length > 0) {
                return this.patientPickerOptionsLocal;
            }

            const livewireOptions = this.bookingWire()?.patientPickerOptions;

            return Array.isArray(livewireOptions) ? livewireOptions : [];
        },
        filteredPatientPickerOptions() {
            const query = String(this.formDraft?.newPatient || '').trim().toLowerCase();
            const options = this.patientPickerOptions();
            const selectedId = Number(this.formDraft?.selectedPatientId || 0);
            const selectedLabel = String(this.formDraft?.selectedPatientLabel || '').trim().toLowerCase();

            if (selectedId > 0 && query === selectedLabel) {
                return options;
            }

            if (! query) {
                return options;
            }

            const queryDigits = query.replace(/\D/g, '');

            return options.filter((patient) => {
                const name = String(patient.name || '').toLowerCase();
                const phoneDigits = String(patient.phone || '').replace(/\D/g, '');

                return name.includes(query)
                    || (queryDigits.length >= 2 && phoneDigits.includes(queryDigits));
            });
        },
        selectedPatientRemindersOff() {
            const selectedId = Number(this.formDraft?.selectedPatientId || 0);

            if (selectedId <= 0) {
                return false;
            }

            const selected = this.patientPickerOptions().find((patient) => Number(patient.id) === selectedId);

            return selected !== undefined && selected.reminders_enabled === false;
        },
        showPatientPickerWalkIn() {
            return String(this.formDraft?.newPatient || '').trim().length >= 2
                && Number(this.formDraft?.selectedPatientId || 0) === 0;
        },
        showPatientPickerDropdown() {
            return this.patientPickerOpen && (
                this.filteredPatientPickerOptions().length > 0
                || this.showPatientPickerWalkIn()
                || this.patientPickerOptions().length === 0
            );
        },
        async openPatientPickerMenu() {
            this.patientPickerOpen = true;

            if (Array.isArray(this.patientPickerOptionsLocal) && this.patientPickerOptionsLocal.length > 0) {
                return;
            }

            const wire = this.bookingWire();
            if (! wire || typeof wire.openPatientPicker !== 'function') {
                return;
            }

            const options = await wire.openPatientPicker();
            this.patientPickerOptionsLocal = Array.isArray(options) ? options : [];
        },
        onAppointmentPatientInput(event) {
            this.formDraft.newPatient = event.target.value;
            this.patientPickerOpen = true;

            if (
                Number(this.formDraft.selectedPatientId || 0) > 0
                && String(this.formDraft.newPatient || '').trim() !== String(this.formDraft.selectedPatientLabel || '').trim()
            ) {
                this.formDraft.selectedPatientId = 0;
                this.formDraft.selectedPatientLabel = '';
            }

            this.syncPatientSelectionFromTypedName();
        },
        syncPatientSelectionFromTypedName() {
            const typed = String(this.formDraft?.newPatient || '').trim();

            if (typed === '' || Number(this.formDraft?.selectedPatientId || 0) > 0) {
                return;
            }

            const needle = typed.toLowerCase();
            const exactMatches = this.patientPickerOptions().filter(
                (patient) => String(patient.name || '').trim().toLowerCase() === needle,
            );

            if (exactMatches.length === 1) {
                this.selectAppointmentPatient(exactMatches[0]);
            }
        },
        onAppointmentPatientKeydown(event) {
            if (event.key !== 'Enter') {
                return;
            }

            if (! this.patientPickerOpen) {
                return;
            }

            const typed = String(this.formDraft?.newPatient || '').trim().toLowerCase();
            const exactMatches = this.filteredPatientPickerOptions().filter(
                (patient) => String(patient.name || '').trim().toLowerCase() === typed,
            );

            if (exactMatches.length === 1) {
                event.preventDefault();
                this.selectAppointmentPatient(exactMatches[0]);
            }
        },
        selectAppointmentPatient(result) {
            this.formDraft.newPatient = result.name;
            this.formDraft.selectedPatientId = Number(result.id || 0);
            this.formDraft.selectedPatientLabel = result.name;
            this.patientPickerOpen = false;
        },
        useWalkInAppointmentPatient() {
            this.formDraft.selectedPatientId = 0;
            this.formDraft.selectedPatientLabel = '';
            this.patientPickerOpen = false;
        },
        submitAppointmentForm(formEl, wire = null) {
            if (this.saveAppointmentSubmitting) {
                return;
            }

            if (! formEl?.reportValidity()) {
                return;
            }

            this.syncPatientSelectionFromTypedName();

            this.saveAppointmentSubmitting = true;
            const draft = Object.assign({}, this.formDraft);
            const targetWire = this.bookingWire() || wire;
            if (! targetWire) {
                this.saveAppointmentSubmitting = false;
                return;
            }
            const request = this.isEditingLocal && this.editingEditId
                ? targetWire.submitEditAppointmentFromClient(this.editingEditId, draft)
                : targetWire.saveAppointmentFromClient(draft);

            request.finally(() => {
                this.saveAppointmentSubmitting = false;
            });
        },
        openSharedAppointmentBooking(dateStr = null) {
            if (this.saveAppointmentSubmitting) {
                return;
            }

            this.saveAppointmentSubmitting = false;
            this.patientPickerOpen = false;
            this.isEditingLocal = false;
            this.editingEditId = '';
            this.formDraft = this.defaultAppointmentDraft(dateStr);
            this.patientPickerOptionsLocal = [];

            const patientId = Number(this.bookingPatientId || 0);
            const patientName = String(this.bookingPatientName || '').trim();
            if (patientId > 0 && patientName !== '') {
                this.formDraft.selectedPatientId = patientId;
                this.formDraft.selectedPatientLabel = patientName;
                this.formDraft.newPatient = patientName;
                this.formDraft.originalPatientId = patientId;
            }

            this.appointmentModalOpen = true;
            this.appointmentDraftPrepareOpen(this.bookingWire(), async () => {});

            if (typeof Livewire !== 'undefined') {
                Livewire.dispatch('open-appointment-booking', {
                    dateStr: dateStr || null,
                    patientId: patientId > 0 ? patientId : null,
                    patientName: patientName !== '' ? patientName : null,
                });
            }
        },
        handleSharedAppointmentBookingClosed() {
            this.appointmentModalOpen = false;
            this.saveAppointmentSubmitting = false;
            this.isEditingLocal = false;
            this.editingEditId = '';
            this.patientPickerOpen = false;
            if (typeof this.appointmentDraftHandleSaved === 'function') {
                this.appointmentDraftHandleSaved(this.bookingWire());
            }
        },
    });
})();
</script>
@endscript
