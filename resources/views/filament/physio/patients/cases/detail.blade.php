<x-filament::page>
@include('filament.physio.partials.modal-draft-js')
@include('filament.physio.patients._responsive-utils')
@php
    $patient = $this->patient;
    $case = $this->case;
    $sessions = $this->sessions;
    $painChartPayload = $this->painChartPayload();
    $isCaseClosed = $case->status === 'closed';
@endphp
@push('styles')
<link rel="stylesheet"
  href="{{ asset('css/filament/modal-overlay.css') }}?v={{ filemtime(public_path('css/filament/modal-overlay.css')) }}">
<link rel="stylesheet"
  href="{{ asset('css/filament/Physio/Pages/exercises.css') }}?v={{ filemtime(public_path('css/filament/Physio/Pages/exercises.css')) }}">
<link rel="stylesheet"
  href="{{ asset('css/filament/Physio/Patient/painMap.css') }}?v={{ filemtime(public_path('css/filament/Physio/Patient/painMap.css')) }}">
<link rel="stylesheet"
  href="{{ asset('css/filament/Physio/Patient/assigned-templates.css') }}?v={{ filemtime(public_path('css/filament/Physio/Patient/assigned-templates.css')) }}">
<link rel="stylesheet"
  href="{{ asset('css/filament/Physio/Patient/patientSessionDetail.css') }}?v={{ filemtime(public_path('css/filament/Physio/Patient/patientSessionDetail.css')) }}">
<link rel="stylesheet"
  href="{{ asset('css/filament/Physio/Patient/template-fillout.css') }}?v={{ filemtime(public_path('css/filament/Physio/Patient/template-fillout.css')) }}">
@endpush

@include('filament.physio.patients.partials.fill-template-modal-store')

@php
    $caseDetailCaseId = (int) $case->id;
    $caseDetailPatientId = (int) $patient->id;
@endphp

@script
<script>
(() => {
    const caseId = @js($caseDetailCaseId);
    const patientId = @js($caseDetailPatientId);
    const autoOpenAssign = @js($this->autoOpenAssign);
    const caseEditDetailFields = @js([
        'caseEdit_diagnose',
        'caseEdit_injury_type',
        'caseEdit_cause',
        'caseEdit_notes',
        'caseEdit_discharge_summary',
        'caseEdit_status',
        'caseEdit_severity',
        'caseEdit_body_area',
    ]);
    const caseReferralEditFields = @js([
        'caseReferralEdit_reffered_by',
        'caseReferralEdit_referred_date',
        'caseReferralEdit_note',
        'caseReferralEdit_pmh',
        'caseReferralEdit_family_history',
        'caseReferralEdit_general_health_status',
        'caseReferralEdit_referral_medication',
        'caseReferralEdit_diagnosis',
    ]);
    const caseActivitiesEditFields = @js([
        'caseActivitiesEdit_activities_personal',
        'caseActivitiesEdit_activities_work',
        'caseActivitiesEdit_activities_leisure',
        'caseActivitiesEdit_activities_devices',
    ]);
    const caseReferralFormSyncMap = {
        '#edit-case-referred-by': 'caseReferralEdit_reffered_by',
        '#edit-case-referred-date': 'caseReferralEdit_referred_date',
        '#edit-case-referral-diagnosis': 'caseReferralEdit_diagnosis',
        '#edit-case-chief-complaint': 'caseReferralEdit_note',
        '#edit-case-pmh': 'caseReferralEdit_pmh',
        '#edit-case-family-history': 'caseReferralEdit_family_history',
        '#edit-case-ghs': 'caseReferralEdit_general_health_status',
        '#edit-case-referral-medication': 'caseReferralEdit_referral_medication',
    };
    const caseActivitiesFormSyncMap = {
        '#edit-case-activities-personal': 'caseActivitiesEdit_activities_personal',
        '#edit-case-activities-work': 'caseActivitiesEdit_activities_work',
        '#edit-case-activities-leisure': 'caseActivitiesEdit_activities_leisure',
        '#edit-case-activities-devices': 'caseActivitiesEdit_activities_devices',
    };
    window.caseReferralFormSyncMap = caseReferralFormSyncMap;
    window.caseActivitiesFormSyncMap = caseActivitiesFormSyncMap;

    const syncReferralFormFromWire = (wire, formEl) => {
        if (typeof window.theralinkSyncWireToFormFields === 'function') {
            window.theralinkSyncWireToFormFields(wire, formEl, caseReferralFormSyncMap);
        }
    };

    const syncReferralFormToWire = (wire, formEl) => {
        if (typeof window.theralinkSyncFormFieldsToWire === 'function') {
            window.theralinkSyncFormFieldsToWire(wire, formEl, caseReferralFormSyncMap);
        }
    };

    const syncActivitiesFormFromWire = (wire, formEl) => {
        if (typeof window.theralinkSyncWireToFormFields === 'function') {
            window.theralinkSyncWireToFormFields(wire, formEl, caseActivitiesFormSyncMap);
        }
    };

    const syncActivitiesFormToWire = (wire, formEl) => {
        if (typeof window.theralinkSyncFormFieldsToWire === 'function') {
            window.theralinkSyncFormFieldsToWire(wire, formEl, caseActivitiesFormSyncMap);
        }
    };
    const sessionFormFields = @js([
        'sessionForm_date',
        'sessionForm_duration',
        'sessionForm_progression',
        'sessionForm_pain_before',
        'sessionForm_pain_after',
        'sessionForm_notes',
        'sessionForm_feedback',
    ]);

    window.physioCaseDetailPage = () => ({
        closeCaseModalOpen: false,
        closeCaseSubmitting: false,
        editCaseModalOpen: false,
        editCaseSubmitting: false,
        editCaseNotesModalOpen: false,
        editCaseNotesSubmitting: false,
        editCaseReferralModalOpen: false,
        editCaseReferralSubmitting: false,
        editCaseActivitiesModalOpen: false,
        editCaseActivitiesSubmitting: false,
        editCaseDischargeModalOpen: false,
        editCaseDischargeSubmitting: false,
        uploadDocModalOpen: false,
        uploadDocSubmitting: false,
        uploadDocSuccessModalOpen: false,
        assignTemplateModalOpen: false,
        assignTemplateSubmitting: false,
        assignTemplateSuccessModalOpen: false,
        assignTemplateSuccessContext: 'case',
        removeAssignedTemplateModalOpen: false,
        removeAssignedTemplateSubmitting: false,
        caseTextPreviewOpen: false,
        caseTextPreviewTitle: '',
        caseTextPreviewBody: '',
        caseExportSubmitting: false,
        referralBackgroundOpen: false,
        dischargeOpen: true,
        sessionsOpen: true,
        sessionSubmitting: false,
        activeTab: 'main',
        layoutSettingsModalOpen: false,
        layoutShowReferral: true,
        layoutShowPainProgression: true,
        layoutShowTreatment: true,
        layoutShowExercises: true,
        layoutShowTemplates: true,
        // Keep $wire off Alpine reactive state (Proxy wrap breaks .call / .set).
        get _assignWire() {
            return this.$el?.__tlAssignWire ?? null;
        },
        bindAssignWire() {
            const wire = this.$wire;
            if (this.$el) {
                this.$el.__tlAssignWire = wire;
            }
            return wire;
        },
        goToTab(tab) {
            const allowed = ['main', 'sessions', 'assessments'];
            if (! allowed.includes(tab) || this.activeTab === tab) {
                if (tab === 'sessions') {
                    this.sessionsOpen = true;
                    this.$nextTick(() => {
                        setTimeout(() => window.dispatchEvent(new CustomEvent('pain-chart-resize')), 220);
                    });
                }
                if (tab === 'assessments') {
                    this.layoutShowReferral = true;
                    this.referralBackgroundOpen = true;
                }
                return;
            }

            this.activeTab = tab;

            if (tab === 'sessions') {
                this.sessionsOpen = true;
                this.$nextTick(() => {
                    setTimeout(() => window.dispatchEvent(new CustomEvent('pain-chart-resize')), 220);
                });
            }

            if (tab === 'assessments') {
                this.layoutShowReferral = true;
                this.referralBackgroundOpen = true;
            }
        },
        init() {
            this.bindAssignWire();

            // Stale session-assign teleports under body still carry wire:model and
            // spam CaseSessionPanel whenever the panel re-renders (e.g. payment).
            document.querySelectorAll('body > .tl-modal-overlay, body > .tm-overlay').forEach((overlay) => {
                if (overlay.querySelector('[wire\\:model="assignPickerTemplateId"]')) {
                    overlay.remove();
                }
            });

            Object.assign(this, window.theralinkModalDraftMixin({
                prefix: 'editCaseDetail',
                key: `modal-edit-case:${caseId}`,
                fields: caseEditDetailFields,
                alpineShow: 'editCaseModalOpen',
                wireResetMethod: 'cancelCaseInfo',
                isSubmitting: (c) => c.editCaseSubmitting,
            }));
            Object.assign(this, window.theralinkModalDraftMixin({
                prefix: 'uploadDoc',
                key: `modal-upload-doc:${caseId}`,
                fields: ['caseUploadCategory'],
                alpineShow: 'uploadDocModalOpen',
                wireResetMethod: 'resetDocumentUploadForm',
                isSubmitting: (c) => c.uploadDocSubmitting,
                restoreNote: 'Category restored — please re-select the file.',
            }));
            Object.assign(this, window.theralinkModalDraftMixin({
                prefix: 'assignTemplate',
                key: `modal-assign-template:case:${caseId}`,
                fields: ['assignPickerTemplateId'],
                alpineShow: 'assignTemplateModalOpen',
                wireResetMethod: 'resetAssignTemplateModal',
                isSubmitting: (c) => c.assignTemplateSubmitting,
            }));
            Object.assign(this, window.theralinkModalDraftMixin({
                prefix: 'editReferral',
                key: `modal-edit-referral:${patientId}`,
                fields: caseReferralEditFields,
                alpineShow: 'editCaseReferralModalOpen',
                wireResetMethod: 'resetEditCaseReferral',
                isSubmitting: (c) => c.editCaseReferralSubmitting,
            }));
            Object.assign(this, window.theralinkModalDraftMixin({
                prefix: 'editActivities',
                key: `modal-edit-activities:${caseId}`,
                fields: caseActivitiesEditFields,
                alpineShow: 'editCaseActivitiesModalOpen',
                wireResetMethod: 'resetEditCaseActivities',
                isSubmitting: (c) => c.editCaseActivitiesSubmitting,
            }));
            Object.assign(this, window.theralinkModalDraftMixin({
                prefix: 'newSession',
                key: `modal-new-session:${caseId}`,
                fields: sessionFormFields,
                isSubmitting: (c) => c.sessionSubmitting,
                snapshotExtra() {
                    return typeof window.theralinkReadSessionPainSliders === 'function'
                        ? window.theralinkReadSessionPainSliders({
                            beforeId: 'pcd-session-pain-before',
                            afterId: 'pcd-session-pain-after',
                            beforeProp: 'sessionForm_pain_before',
                            afterProp: 'sessionForm_pain_after',
                        })
                        : {};
                },
                onAccidentalClose(wire) {
                    wire.closeSessionModal();
                },
                onCancel(wire) {
                    window.theralinkModalDraftApplySessionDefaults(wire);
                    wire.closeSessionModal();
                },
                onAfterRestore() {
                    window.dispatchEvent(new CustomEvent('theralink-sync-session-pain-sliders'));
                },
            }));

            const prefs = window.theralinkPhysioUiPrefs;
            if (prefs) {
                const layout = typeof prefs.readCaseLayoutVisibility === 'function'
                    ? prefs.readCaseLayoutVisibility()
                    : {
                        showReferral: true,
                        showPainProgression: true,
                        showTreatment: true,
                        showExercises: true,
                        showTemplates: true,
                    };
                this.layoutShowReferral = layout.showReferral;
                this.layoutShowPainProgression = layout.showPainProgression !== false;
                this.layoutShowTreatment = layout.showTreatment;
                this.layoutShowExercises = layout.showExercises;
                this.layoutShowTemplates = layout.showTemplates;

                this.dischargeOpen = prefs.getBool(prefs.KEYS.caseDetailDischargeOpen, true);
                this.sessionsOpen = prefs.getBool(prefs.KEYS.caseDetailSessionsOpen, true);
                this.referralBackgroundOpen = autoOpenAssign
                    ? true
                    : prefs.getBool(prefs.KEYS.caseDetailReferralOpen, false);

                const allowedTabs = ['main', 'sessions', 'assessments'];
                try {
                    const storedTab = localStorage.getItem(prefs.KEYS.caseDetailActiveTab);
                    if (allowedTabs.includes(storedTab)) {
                        this.activeTab = storedTab;
                    }
                } catch (e) {
                    /* private mode / blocked storage */
                }

                if (autoOpenAssign) {
                    this.activeTab = 'assessments';
                }

                if (this.activeTab === 'sessions') {
                    this.sessionsOpen = true;
                }
                if (this.activeTab === 'assessments') {
                    this.layoutShowReferral = true;
                    this.referralBackgroundOpen = true;
                }

                this.$watch('activeTab', (value) => {
                    try {
                        localStorage.setItem(prefs.KEYS.caseDetailActiveTab, value);
                    } catch (e) {
                        /* private mode / blocked storage */
                    }
                });
                this.$watch('dischargeOpen', (value) => prefs.setBool(prefs.KEYS.caseDetailDischargeOpen, value));
                this.$watch('sessionsOpen', (value) => {
                    prefs.setBool(prefs.KEYS.caseDetailSessionsOpen, value);
                    if (value && this.activeTab === 'sessions') {
                        this.$nextTick(() => {
                            setTimeout(() => window.dispatchEvent(new CustomEvent('pain-chart-resize')), 220);
                        });
                    }
                });
                this.$watch('referralBackgroundOpen', (value) => prefs.setBool(prefs.KEYS.caseDetailReferralOpen, value));
                this.$watch('layoutShowReferral', (value) => {
                    prefs.setBool(prefs.KEYS.caseDetailShowReferral, value);
                    this.broadcastLayoutPrefs();
                });
                this.$watch('layoutShowPainProgression', (value) => {
                    prefs.setBool(prefs.KEYS.caseDetailShowPainProgression, value);
                    this.broadcastLayoutPrefs();
                    if (value && this.sessionsOpen && this.activeTab === 'sessions') {
                        this.$nextTick(() => {
                            setTimeout(() => window.dispatchEvent(new CustomEvent('pain-chart-resize')), 220);
                        });
                    }
                });
                this.$watch('layoutShowTreatment', (value) => {
                    prefs.setBool(prefs.KEYS.sessionPanelShowTreatment, value);
                    this.broadcastLayoutPrefs();
                });
                this.$watch('layoutShowExercises', (value) => {
                    prefs.setBool(prefs.KEYS.sessionPanelShowExercises, value);
                    this.broadcastLayoutPrefs();
                });
                this.$watch('layoutShowTemplates', (value) => {
                    prefs.setBool(prefs.KEYS.sessionPanelShowTemplates, value);
                    this.broadcastLayoutPrefs();
                });
            }

            if (autoOpenAssign) {
                this.layoutShowReferral = true;
                this.referralBackgroundOpen = true;
                this.activeTab = 'assessments';
                this.openAssignTemplateModal();
                const url = new URL(window.location.href);
                if (url.searchParams.has('action')) {
                    url.searchParams.delete('action');
                    window.history.replaceState({}, '', url.pathname + url.search);
                }
            }
        },
        broadcastLayoutPrefs() {
            const detail = {
                showReferral: this.layoutShowReferral,
                showPainProgression: this.layoutShowPainProgression,
                showTreatment: this.layoutShowTreatment,
                showExercises: this.layoutShowExercises,
                showTemplates: this.layoutShowTemplates,
            };
            const prefs = window.theralinkPhysioUiPrefs;
            if (prefs?.broadcastCaseLayoutVisibility) {
                prefs.broadcastCaseLayoutVisibility(detail);
                return;
            }
            window.dispatchEvent(new CustomEvent('theralink-case-layout-changed', { detail }));
        },
        openLayoutSettingsModal() {
            this.layoutSettingsModalOpen = true;
        },
        closeLayoutSettingsModal() {
            this.layoutSettingsModalOpen = false;
        },
        openCaseTextPreview(title, body, event) {
            this._caseTextPreviewReturnFocus = event?.currentTarget ?? null;
            this.caseTextPreviewTitle = title;
            this.caseTextPreviewBody = body;
            this.caseTextPreviewOpen = true;
        },
        closeCaseTextPreview() {
            const returnFocus = this._caseTextPreviewReturnFocus;
            this.caseTextPreviewOpen = false;
            this.caseTextPreviewTitle = '';
            this.caseTextPreviewBody = '';
            this._caseTextPreviewReturnFocus = null;
            this.$nextTick(() => {
                returnFocus?.focus?.({ preventScroll: true });
            });
        },
        /**
         * Nested PatientCaseFieldModals owns case field modal state.
         * Mounted on first open (B1) via ensureCaseFieldModalsMounted.
         * Root element is both data-patient-case-field-modals and wire:id —
         * do not require a descendant [wire:id].
         */
        async ensureCaseFormsReady() {
            if (! $wire.caseFieldModalsMounted) {
                await $wire.ensureCaseFieldModalsMounted();
            }

            return this.waitForCaseFormsWire();
        },
        async waitForCaseFormsWire(maxAttempts = 40) {
            for (let attempt = 0; attempt < maxAttempts; attempt += 1) {
                const wire = this.findCaseFormsWire();
                if (wire) {
                    return wire;
                }

                await new Promise((resolve) => {
                    window.requestAnimationFrame(() => resolve());
                });
            }

            throw new Error('PatientCaseFieldModals Livewire component not found');
        },
        findCaseFormsWire() {
            if (typeof Livewire === 'undefined') {
                return null;
            }

            const root = document.querySelector('[data-patient-case-field-modals]');
            if (! root) {
                return null;
            }

            const el = root.hasAttribute('wire:id')
                ? root
                : root.querySelector('[wire\\:id]');

            if (! el) {
                return null;
            }

            return Livewire.find(el.getAttribute('wire:id'));
        },
        caseFormsWire() {
            const component = this.findCaseFormsWire();
            if (! component) {
                throw new Error('PatientCaseFieldModals Livewire component not found');
            }

            return component;
        },
        async openEditCaseDetailModal() {
            this.editCaseSubmitting = false;
            const draftKey = `modal-edit-case:${caseId}`;
            const hasDraft = Alpine.store('formDrafts')?.get(draftKey) != null;
            const formsWire = await this.ensureCaseFormsReady();
            formsWire.editCaseInfo().then(() => {
                this.editCaseModalOpen = true;
                if (hasDraft) {
                    this.$nextTick(() => {
                        this.editCaseDetailDraftRestore(formsWire);
                        this.$dispatch('case-edit-severity-sync');
                    });
                } else {
                    this.$nextTick(() => this.$dispatch('case-edit-severity-sync'));
                }
            });
        },
        openUploadDocModal() {
            const wire = this.bindAssignWire();
            this.uploadDocSubmitting = false;
            this.uploadDocModalOpen = true;
            this.uploadDocDraftPrepareOpen(wire, async (hasDraft) => {
                if (! hasDraft) {
                    await wire.call('openDocumentUpload');
                }
            });
        },
        openAssignTemplateModal() {
            const wire = this.bindAssignWire();
            if (! wire || typeof wire.call !== 'function') {
                return;
            }

            this.assignTemplateSubmitting = false;
            this.assignTemplateModalOpen = true;
            return this.assignTemplateDraftPrepareOpen(wire, async (hasDraft) => {
                if (! hasDraft) {
                    await wire.call('openAssignTemplateModal');
                }
            }).then(() => {
                this.$dispatch('assign-template-picker-sync');
            });
        },
        submitAssignTemplate() {
            const wire = this.bindAssignWire();
            if (this.assignTemplateSubmitting || ! wire || typeof wire.call !== 'function') {
                return;
            }

            // Modal is body-teleported — read selectedId from the open assign overlay.
            const combobox = document.querySelector('.tm-overlay.is-open .at-assign-modal .at-template-combobox')
                || document.querySelector('.at-assign-modal .at-template-combobox');
            const selectedId = combobox?._x_dataStack?.[0]?.selectedId ?? null;
            if (selectedId == null || selectedId === '') {
                return;
            }

            this.assignTemplateSubmitting = true;

            return wire.set('assignPickerTemplateId', Number(selectedId), false)
                .then(() => wire.call('assignSelectedTemplate'))
                .finally(() => {
                    this.assignTemplateSubmitting = false;
                });
        },
        scrollToCaseTemplates() {
            this.goToTab('assessments');
            this.$nextTick(() => {
                document.getElementById('pcd-referral-assessment')?.scrollIntoView({ behavior: 'smooth', block: 'start' });
            });
        },
        async openEditCaseReferralModal() {
            this.goToTab('assessments');
            this.editCaseReferralSubmitting = false;
            const draftKey = `modal-edit-referral:${patientId}`;
            const hasDraft = Alpine.store('formDrafts')?.get(draftKey) != null;
            const formsWire = await this.ensureCaseFormsReady();
            formsWire.openEditCaseReferral().then(() => {
                this.editCaseReferralModalOpen = true;
                this.$nextTick(() => {
                    const formEl = document.querySelector('[data-case-referral-form]');
                    syncReferralFormFromWire(formsWire, formEl);
                    if (hasDraft) {
                        this.editReferralDraftRestore(formsWire);
                        syncReferralFormFromWire(formsWire, formEl);
                    }
                });
            });
        },
        async openEditCaseActivitiesModal() {
            this.editCaseActivitiesSubmitting = false;
            const draftKey = `modal-edit-activities:${caseId}`;
            const hasDraft = Alpine.store('formDrafts')?.get(draftKey) != null;
            const formsWire = await this.ensureCaseFormsReady();
            formsWire.openEditCaseActivities().then(() => {
                this.editCaseActivitiesModalOpen = true;
                this.$nextTick(() => {
                    const formEl = document.querySelector('[data-case-activities-form]');
                    syncActivitiesFormFromWire(formsWire, formEl);
                    if (hasDraft) {
                        this.editActivitiesDraftRestore(formsWire);
                        syncActivitiesFormFromWire(formsWire, formEl);
                    }
                });
            });
        },
        async openEditCaseNotesModal() {
            this.editCaseNotesModalOpen = true;
            this.editCaseNotesSubmitting = false;
            const formsWire = await this.ensureCaseFormsReady();
            await formsWire.openEditCaseNotes();
        },
        async openEditCaseDischargeModal() {
            this.editCaseDischargeModalOpen = true;
            this.editCaseDischargeSubmitting = false;
            const formsWire = await this.ensureCaseFormsReady();
            await formsWire.openEditCaseDischargeSummary();
        },
        async openCloseCaseFromMenu() {
            this.closeCaseModalOpen = true;
            const formsWire = await this.ensureCaseFormsReady();
            await formsWire.openCloseCaseModal();
        },
        async reopenCaseFromMenu() {
            const formsWire = await this.ensureCaseFormsReady();
            await formsWire.reopenCase();
        },
        openNewSessionModal() {
            if (this.sessionSubmitting) {
                return;
            }

            this.goToTab('sessions');
            const draftKey = `modal-new-session:${caseId}`;
            const hasDraft = Alpine.store('formDrafts')?.get(draftKey) != null;

            if (hasDraft) {
                $wire.set('showSessionModal', true).then(() => {
                    this.$nextTick(() => {
                        this.newSessionDraftRestore($wire);
                        window.dispatchEvent(new CustomEvent('theralink-sync-session-pain-sliders'));
                    });
                });

                return;
            }

            $wire.openSessionModal().then(() => {
                window.dispatchEvent(new CustomEvent('theralink-sync-session-pain-sliders'));
            });
        },
        submitNewSession() {
            if (this.sessionSubmitting) {
                return;
            }

            this.sessionSubmitting = true;
            const pushPain = typeof window.theralinkPushSessionPainSliders === 'function'
                ? window.theralinkPushSessionPainSliders($wire, {
                    beforeId: 'pcd-session-pain-before',
                    afterId: 'pcd-session-pain-after',
                    beforeProp: 'sessionForm_pain_before',
                    afterProp: 'sessionForm_pain_after',
                })
                : Promise.resolve();

            pushPain
                .then(() => $wire.createSession())
                .then(() => {
                    if (! $wire.showSessionModal) {
                        this.newSessionDraftHandleSaved($wire);
                    }
                })
                .finally(() => {
                    this.sessionSubmitting = false;
                });
        },
    });

    window.pcdSessionsInteractive = function () {
        const reduceMotion = () => window.matchMedia('(prefers-reduced-motion: reduce)').matches;

        return {
            scrollByCards(dir) {
                const track = this.$refs.track;
                if (! track) {
                    return;
                }

                const card = track.querySelector('.pcd-session-card');
                const step = card ? card.offsetWidth + 12 : 200;
                track.scrollBy({ left: dir * step, behavior: reduceMotion() ? 'auto' : 'smooth' });
            },
            scrollToSession(id) {
                const sessionId = Number(id || 0);
                if (sessionId <= 0) {
                    return;
                }

                this.$nextTick(() => {
                    const el = this.$refs.track?.querySelector('[data-session-id="' + sessionId + '"]');
                    el?.scrollIntoView({
                        behavior: reduceMotion() ? 'auto' : 'smooth',
                        inline: 'nearest',
                        block: 'nearest',
                    });
                });
            },
        };
    };
})();
</script>
@endscript

<div
    class="case-detail-page pcd-case-page"
    data-case-assign-host
    x-data="window.physioCaseDetailPage ? physioCaseDetailPage() : {
        closeCaseModalOpen: false,
        closeCaseSubmitting: false,
        editCaseModalOpen: false,
        editCaseSubmitting: false,
        editCaseNotesModalOpen: false,
        editCaseNotesSubmitting: false,
        editCaseReferralModalOpen: false,
        editCaseReferralSubmitting: false,
        editCaseActivitiesModalOpen: false,
        editCaseActivitiesSubmitting: false,
        editCaseDischargeModalOpen: false,
        editCaseDischargeSubmitting: false,
        uploadDocModalOpen: false,
        uploadDocSubmitting: false,
        uploadDocSuccessModalOpen: false,
        assignTemplateModalOpen: false,
        assignTemplateSubmitting: false,
        assignTemplateSuccessModalOpen: false,
        assignTemplateSuccessContext: 'case',
        removeAssignedTemplateModalOpen: false,
        removeAssignedTemplateSubmitting: false,
        caseTextPreviewOpen: false,
        caseTextPreviewTitle: '',
        caseTextPreviewBody: '',
        caseExportSubmitting: false,
        referralBackgroundOpen: false,
        dischargeOpen: true,
        sessionsOpen: true,
        sessionSubmitting: false,
        activeTab: 'main',
        layoutSettingsModalOpen: false,
        layoutShowReferral: true,
        layoutShowPainProgression: true,
        layoutShowTreatment: true,
        layoutShowExercises: true,
        layoutShowTemplates: true,
        get _assignWire() {
            return this.$el?.__tlAssignWire ?? this.$wire ?? null;
        },
        bindAssignWire() {
            const wire = this.$wire;
            if (this.$el) {
                this.$el.__tlAssignWire = wire;
            }
            return wire;
        },
        goToTab(tab) {
            const allowed = ['main', 'sessions', 'assessments'];
            if (! allowed.includes(tab)) {
                return;
            }
            this.activeTab = tab;
            if (tab === 'sessions') {
                this.sessionsOpen = true;
            }
            if (tab === 'assessments') {
                this.layoutShowReferral = true;
                this.referralBackgroundOpen = true;
            }
        },
        init() { this.bindAssignWire(); },
        openLayoutSettingsModal() { this.layoutSettingsModalOpen = true; },
        closeLayoutSettingsModal() { this.layoutSettingsModalOpen = false; },
            openAssignTemplateModal() {
                const wire = this.bindAssignWire();
                this.assignTemplateSubmitting = false;
                this.assignTemplateModalOpen = true;
                wire?.call?.('openAssignTemplateModal')?.then?.(() => {
                    this.$dispatch('assign-template-picker-sync');
                });
            },
            submitAssignTemplate() {
                const wire = this.bindAssignWire();
                if (this.assignTemplateSubmitting || ! wire || typeof wire.call !== 'function') {
                    return;
                }
                const combobox = document.querySelector('.tm-overlay.is-open .at-assign-modal .at-template-combobox')
                    || document.querySelector('.at-assign-modal .at-template-combobox');
                const selectedId = combobox?._x_dataStack?.[0]?.selectedId ?? null;
                if (selectedId == null || selectedId === '') {
                    return;
                }
                this.assignTemplateSubmitting = true;
                return wire.set('assignPickerTemplateId', Number(selectedId), false)
                    .then(() => wire.call('assignSelectedTemplate'))
                    .finally(() => {
                        this.assignTemplateSubmitting = false;
                    });
            },
            scrollToCaseTemplates() {
                this.goToTab('assessments');
                this.$nextTick(() => {
                    document.getElementById('pcd-referral-assessment')?.scrollIntoView({ behavior: 'smooth', block: 'start' });
                });
            },
        }"
    x-on:close-close-case-modal.window="closeCaseModalOpen = false; closeCaseSubmitting = false"
    x-on:close-edit-case-modal.window="editCaseModalOpen = false; editCaseSubmitting = false; typeof editCaseDetailDraftHandleSaved === 'function' && editCaseDetailDraftHandleSaved($wire)"
    x-on:close-edit-case-notes-modal.window="editCaseNotesModalOpen = false; editCaseNotesSubmitting = false"
    x-on:close-edit-case-referral-modal.window="editCaseReferralModalOpen = false; editCaseReferralSubmitting = false; typeof editReferralDraftHandleSaved === 'function' && editReferralDraftHandleSaved($wire)"
    x-on:close-edit-case-activities-modal.window="editCaseActivitiesModalOpen = false; editCaseActivitiesSubmitting = false; typeof editActivitiesDraftHandleSaved === 'function' && editActivitiesDraftHandleSaved($wire)"
    x-on:close-edit-case-discharge-modal.window="editCaseDischargeModalOpen = false; editCaseDischargeSubmitting = false"
    x-on:close-upload-case-document-modal.window="uploadDocModalOpen = false; uploadDocSubmitting = false; typeof uploadDocDraftHandleSaved === 'function' && uploadDocDraftHandleSaved($wire)"
    x-on:upload-case-document-succeeded.window="uploadDocSuccessModalOpen = true"
    x-on:close-assign-template-modal.window="assignTemplateModalOpen = false; assignTemplateSubmitting = false; typeof assignTemplateDraftHandleSaved === 'function' && assignTemplateDraftHandleSaved(_assignWire)"
    x-on:assign-template-succeeded.window="assignTemplateSuccessContext = ($event.detail.context ?? 'case'); assignTemplateSuccessModalOpen = true"
    x-on:open-remove-assigned-template-modal.window="if (($event.detail.context ?? null) === 'case') removeAssignedTemplateModalOpen = true"
    x-on:close-remove-assigned-template-modal.window="if (($event.detail.context ?? null) === 'case') { removeAssignedTemplateModalOpen = false; removeAssignedTemplateSubmitting = false }"
    x-on:open-fill-template-modal.window="if (($event.detail.context ?? null) === 'case') { $nextTick(() => { $store.fillTemplateModal.openFor('case') }) }"
    x-on:close-fill-template-modal.window="if (($event.detail.context ?? null) === 'case') { $store.fillTemplateModal.closeFor('case') }"
    x-effect="window.theralinkBodyScrollLock?.syncOwner('case-detail', ($wire.showSessionModal || $wire.showDeleteCaseModal || closeCaseModalOpen || editCaseModalOpen || editCaseNotesModalOpen || editCaseReferralModalOpen || editCaseActivitiesModalOpen || editCaseDischargeModalOpen || uploadDocModalOpen || uploadDocSuccessModalOpen || assignTemplateModalOpen || assignTemplateSuccessModalOpen || removeAssignedTemplateModalOpen || caseTextPreviewOpen || ($store.fillTemplateModal && $store.fillTemplateModal.isOpenFor('case'))))"
    @scroll-to-case-info.window="goToTab('main'); $nextTick(() => { document.getElementById('case-info-section')?.scrollIntoView({ behavior: 'smooth', block: 'start' }) })"
    @scroll-to-case-templates.window="scrollToCaseTemplates()"
>

    <x-ui.breadcrumb :items="$this->getPageBreadcrumbItems()" truncate />
    @include('filament.physio.patients.partials.mobile-record-nav')

    @if ($isCaseClosed)
        @include('filament.physio.patients.partials.case-closed-notice')
    @endif

    <header class="pcd-page-header">
        <h1 class="pcd-page-title text-xl! md:text-2xl!">{{ $case->title ?? 'Case Detail' }}</h1>

        <div class="pcd-header-actions">
            @unless ($isCaseClosed)
                <button type="button" class="patient-mobile-action pcd-btn pcd-btn--primary" x-on:click="openNewSessionModal()">
                    <x-physio.icon name="plus" class="pcd-icon pcd-icon--sm" aria-hidden="true" /> Add session
                </button>
            @endunless

            @unless ($isCaseClosed)
                <button
                    type="button"
                    class="pcd-btn pcd-btn--secondary pcd-btn--secondary-blue pcd-btn--section-edit"
                    x-on:click="openUploadDocModal()"
                >
                    <x-physio.icon name="upload" class="pcd-icon pcd-icon--sm" aria-hidden="true" />
                    <span class="pcd-btn__label">Upload doc</span>
                </button>
            @endunless

            @if ($canUseCaseBrief)
                <button
                    type="button"
                    class="pcd-btn pcd-btn--secondary pcd-btn--secondary-blue pcd-btn--section-edit"
                    data-open-case-agent-brief
                    x-on:click="$dispatch('open-case-agent-brief')"
                >
                    <x-physio.icon name="sparkles" class="pcd-icon pcd-icon--sm" aria-hidden="true" />
                    <span class="pcd-btn__label">Case brief</span>
                </button>
            @endif

            <div
                class="pcd-overflow-menu"
                x-data="{ open: false }"
                x-on:keydown.escape.window="open = false"
            >
                <button
                    type="button"
                    class="pcd-overflow-btn"
                    x-on:click="open = ! open"
                    aria-label="Case actions"
                    :aria-expanded="open.toString()"
                >
                    <x-physio.icon name="settings" class="pcd-icon pcd-icon--md" aria-hidden="true" />
                </button>
                <div
                    class="pcd-dropdown"
                    x-show="open"
                    x-cloak
                    x-on:click.outside="open = false"
                    x-transition:enter="transition ease-out duration-100"
                    x-transition:enter-start="opacity-0 scale-95"
                    x-transition:enter-end="opacity-100 scale-100"
                    x-transition:leave="transition ease-in duration-75"
                    x-transition:leave-start="opacity-100 scale-100"
                    x-transition:leave-end="opacity-0 scale-95"
                >
                    <button
                        type="button"
                        class="pcd-dropdown-item"
                        x-on:click="open = false; $dispatch('scroll-to-case-templates')"
                    >
                        <x-physio.icon name="file-text" class="pcd-icon pcd-icon--sm" aria-hidden="true" />
                        Templates
                    </button>
                    <a
                        href="{{ \App\Filament\Physio\Patients\Pages\PatientCaseDocuments::getUrl(['patient_id' => $encryptedPatientId, 'case_id' => $encryptedCaseId], panel: 'physio') }}"
                        wire:navigate
                        class="pcd-dropdown-item"
                        x-on:click="open = false"
                    >
                        <x-physio.icon name="document" class="pcd-icon pcd-icon--sm" aria-hidden="true" />
                        Documents
                    </a>
                    <button
                        type="button"
                        class="pcd-dropdown-item"
                        x-on:click="open = false; openLayoutSettingsModal()"
                    >
                        <x-physio.icon name="view-columns" class="pcd-icon pcd-icon--sm" aria-hidden="true" />
                        Page layout
                    </button>

                    <hr class="pcd-dropdown-sep" />

                    @unless ($isCaseClosed)
                        <button
                            type="button"
                            class="pcd-dropdown-item"
                    x-on:click="open = false; openEditCaseDetailModal()"
                        >
                            <x-physio.icon name="pencil" class="pcd-icon pcd-icon--sm" aria-hidden="true" />
                            Edit Case
                        </button>
                    @endunless

                    <form
                        method="POST"
                        action="{{ route('filament.physio.exports.case-report') }}"
                        x-on:submit.prevent="
                            if (caseExportSubmitting) return;
                            open = false;
                            caseExportSubmitting = true;
                            const queue = window.__theralinkQueueExportForm;
                            if (typeof queue !== 'function') {
                                $el.submit();
                                return;
                            }
                            queue($el, {
                                title: 'Case report PDF queued',
                                body: 'We\'ll add a Download notification to your bell menu when it\'s ready.',
                            }).finally(() => { caseExportSubmitting = false; });
                        "
                    >
                        @csrf
                        <input type="hidden" name="patient_id" value="{{ $encryptedPatientId }}">
                        <input type="hidden" name="case_id" value="{{ $encryptedCaseId }}">
                        <input type="hidden" name="sections[]" value="cases">
                        <button
                            type="submit"
                            class="pcd-dropdown-item"
                            x-bind:disabled="caseExportSubmitting"
                        >
                            <x-physio.icon name="download" class="pcd-icon pcd-icon--sm" aria-hidden="true" />
                            <x-loading.busy-button alpine-busy="caseExportSubmitting" idle-label="Export case" busy-label="Queuing…" />
                        </button>
                    </form>

                    @if ($case->status !== 'closed')
                        <button
                            type="button"
                            class="pcd-dropdown-item"
                            x-on:click="open = false; openCloseCaseFromMenu()"
                        >
                            <x-physio.icon name="archive-box" class="pcd-icon pcd-icon--sm" aria-hidden="true" />
                            Close Case
                        </button>
                    @else
                        <button
                            type="button"
                            class="pcd-dropdown-item"
                            x-on:click="open = false; reopenCaseFromMenu()"
                        >
                            <x-physio.icon name="arrow-path" class="pcd-icon pcd-icon--sm" aria-hidden="true" />
                            Reopen Case
                        </button>
                    @endif

                    @unless ($isCaseClosed)
                        <hr class="pcd-dropdown-sep" />
                        <button
                            type="button"
                            class="pcd-dropdown-item pcd-dropdown-item--danger"
                            wire:click="openDeleteCaseModal"
                            x-on:click="open = false"
                        >
                            <x-physio.icon name="trash" class="pcd-icon pcd-icon--sm" aria-hidden="true" />
                            Delete Case
                        </button>
                    @endunless
                </div>
            </div>
        </div>
    </header>

    <nav class="patient-mobile-case-nav" aria-label="Case sections">
        <button
            type="button"
            x-on:click="goToTab('main')"
            :aria-current="activeTab === 'main' ? 'page' : false"
        >Main</button>
        <button
            type="button"
            x-on:click="goToTab('sessions')"
            :aria-current="activeTab === 'sessions' ? 'page' : false"
        >Sessions</button>
        <button
            type="button"
            x-on:click="goToTab('assessments')"
            :aria-current="activeTab === 'assessments' ? 'page' : false"
        >Assessments</button>
        <a href="{{ \App\Filament\Physio\Patients\Pages\PatientCaseDocuments::getUrl(['patient_id' => $encryptedPatientId, 'case_id' => $encryptedCaseId], panel: 'physio') }}" wire:navigate>Files</a>
    </nav>

    <nav class="pcd-tabs" role="tablist" aria-label="Case detail sections">
        <button
            type="button"
            role="tab"
            id="pcd-tab-main"
            class="pcd-tab"
            :class="{ 'pcd-tab--active': activeTab === 'main' }"
            :aria-selected="activeTab === 'main'"
            aria-controls="pcd-tab-panel-main"
            x-on:click="goToTab('main')"
        >Main</button>
        <button
            type="button"
            role="tab"
            id="pcd-tab-sessions"
            class="pcd-tab"
            :class="{ 'pcd-tab--active': activeTab === 'sessions' }"
            :aria-selected="activeTab === 'sessions'"
            aria-controls="pcd-tab-panel-sessions"
            x-on:click="goToTab('sessions')"
        >Sessions</button>
        <button
            type="button"
            role="tab"
            id="pcd-tab-assessments"
            class="pcd-tab"
            :class="{ 'pcd-tab--active': activeTab === 'assessments' }"
            :aria-selected="activeTab === 'assessments'"
            aria-controls="pcd-tab-panel-assessments"
            x-on:click="goToTab('assessments')"
        >Assessments</button>
    </nav>

    <div class="cd-page-stack">

    @php
        $caseHasAssessment = $this->physicalExamAssessmentCompleted();

        $caseSeverityKey = filled($case->severity) ? strtolower(trim((string) $case->severity)) : null;

        $caseSeverityLabel = match ($caseSeverityKey) {
            'severe' => 'Severe',
            'moderate' => 'Moderate',
            'mild' => 'Mild',
            default => null,
        };

        $caseStatusLabel = match ($case->status) {
            'active' => 'Active',
            'on_hold' => 'On Hold',
            'closed' => 'Closed',
            default => filled($case->status) ? ucfirst(str_replace('_', ' ', (string) $case->status)) : '—',
        };
    @endphp

    @php
        $combinedReferralDisplay = $this->combinedReferralDisplay();
        $referralSourceFields = $this->referralSourceFields();
        $clinicalBackgroundFields = $this->clinicalBackgroundFields();
        $reasonForReferralFields = array_merge($referralSourceFields, $clinicalBackgroundFields);
        $activitiesDisplay = collect([
            filled($case->activities_personal) ? "Personal Activities:\n".$case->activities_personal : null,
            filled($case->activities_work) ? "Occupational / Work Activities:\n".$case->activities_work : null,
            filled($case->activities_leisure) ? "Leisure Activities:\n".$case->activities_leisure : null,
            filled($case->activities_devices) ? "Assistive / Adaptive Devices:\n".$case->activities_devices : null,
        ])->filter()->implode("\n\n");
        $activitiesFields = collect([
            ['label' => 'Personal Activities', 'value' => $case->activities_personal],
            ['label' => 'Occupational / Work Activities', 'value' => $case->activities_work],
            ['label' => 'Leisure Activities', 'value' => $case->activities_leisure],
            ['label' => 'Assistive / Adaptive Devices', 'value' => $case->activities_devices],
        ])->filter(static fn (array $field): bool => filled($field['value']))->values()->all();
    @endphp

    {{-- ═══ MAIN TAB ═══ --}}
    <div
        id="pcd-tab-panel-main"
        class="pcd-tab-panel"
        role="tabpanel"
        aria-labelledby="pcd-tab-main"
        x-show="activeTab === 'main'"
    >

    {{-- ═══ CASE INFO + PAIN MAP ═══ --}}
    <section id="case-info-section" class="pcd-case-info-section" aria-label="Case info">
        <div class="pcd-case-info-row">
            <div class="pcd-case-info">
                <div class="pcd-case-facts" role="list">
                    <div class="pcd-case-fact" role="listitem">
                        <span class="pcd-case-fact__k">Case type</span>
                        <span class="pcd-case-fact__v {{ filled($case->injury_type) ? '' : 'is-empty' }}">{{ $case->injury_type ?: '—' }}</span>
                    </div>
                    <div class="pcd-case-fact" role="listitem">
                        <span class="pcd-case-fact__k">Cause</span>
                        <span class="pcd-case-fact__v {{ filled($case->cause) ? '' : 'is-empty' }}">{{ $case->cause ?: '—' }}</span>
                    </div>
                    <div class="pcd-case-fact pcd-case-fact--diagnosis" role="listitem">
                        <span class="pcd-case-fact__k">Diagnosis</span>
                        @if (blank($case->diagnose))
                            <span class="pcd-case-fact__v is-empty">No diagnosis yet</span>
                            @if (! $caseHasAssessment)
                                <p class="pcd-case-info-hint">Assign and fill a physical examination template first, then write the diagnosis here.</p>
                            @endif
                        @else
                            <span class="pcd-case-fact__v pcd-case-fact__v--pre">{{ $case->diagnose }}</span>
                        @endif
                    </div>
                    <div class="pcd-case-fact" role="listitem">
                        <span class="pcd-case-fact__k">Status</span>
                        <span class="pcd-case-fact__v">{{ $caseStatusLabel }}</span>
                    </div>
                    <div class="pcd-case-fact" role="listitem">
                        <span class="pcd-case-fact__k">Severity</span>
                        <span class="pcd-case-fact__v {{ $caseSeverityLabel ? '' : 'is-empty' }}">{{ $caseSeverityLabel ?: '—' }}</span>
                    </div>
                    <div class="pcd-case-fact" role="listitem">
                        <span class="pcd-case-fact__k">Body area</span>
                        <span class="pcd-case-fact__v {{ filled($case->body_area) ? '' : 'is-empty' }}">{{ $case->body_area ?: '—' }}</span>
                    </div>
                    <div class="pcd-case-fact" role="listitem">
                        <span class="pcd-case-fact__k">Timeline</span>
                        <span class="pcd-case-fact__v">
                            {{ $case->injury_date?->format('M d, Y') ?? '—' }}
                            @if ($case->end_date)
                                <span class="pcd-case-fact__sep">→</span> {{ $case->end_date->format('M d, Y') }}
                            @else
                                <span class="pcd-case-fact__sep">·</span>
                                <span class="pcd-meta-line__ongoing">Ongoing</span>
                            @endif
                        </span>
                    </div>
                </div>

                <div class="pcd-case-notes-grid">
                    @php
                        $caseNotesDisplay = filled($case->notes) ? $case->notes : 'No notes';
                        $caseDischargeDisplay = filled($case->discharge_summary) ? $case->discharge_summary : '—';
                    @endphp
                    <div class="pcd-case-block">
                        <div class="pcd-case-block__head">
                            <p class="pcd-case-block__label">Notes</p>
                            <div class="pcd-case-block__actions">
                                @unless ($isCaseClosed)
                                    <button
                                        type="button"
                                        class="pcd-case-block__view"
                                        x-on:click="openEditCaseNotesModal()"
                                        aria-label="Edit notes"
                                        title="Edit notes"
                                    >
                                        <x-physio.icon name="pencil" class="pcd-icon pcd-icon--sm" aria-hidden="true" />
                                    </button>
                                @endunless
                                <button
                                    type="button"
                                    class="pcd-case-block__view"
                                    x-on:click="openCaseTextPreview('Notes', {{ \Illuminate\Support\Js::from($caseNotesDisplay) }}, $event)"
                                    aria-label="View full notes"
                                    title="View full notes"
                                >
                                    <x-physio.icon name="eye" class="pcd-icon pcd-icon--sm" aria-hidden="true" />
                                </button>
                            </div>
                        </div>
                        <p class="pcd-case-block__body pcd-case-block__body--clamp {{ filled($case->notes) ? '' : 'is-empty' }}">{{ $caseNotesDisplay }}</p>
                    </div>
                    <div class="pcd-case-block">
                        <div class="pcd-case-block__head">
                            <p class="pcd-case-block__label">Discharge summary</p>
                            <div class="pcd-case-block__actions">
                                @unless ($isCaseClosed)
                                    <button
                                        type="button"
                                        class="pcd-case-block__view"
                                        x-on:click="openEditCaseDischargeModal()"
                                        aria-label="Edit discharge summary"
                                        title="Edit discharge summary"
                                    >
                                        <x-physio.icon name="pencil" class="pcd-icon pcd-icon--sm" aria-hidden="true" />
                                    </button>
                                @endunless
                                <button
                                    type="button"
                                    class="pcd-case-block__view"
                                    x-on:click="openCaseTextPreview('Discharge summary', {{ \Illuminate\Support\Js::from($caseDischargeDisplay) }}, $event)"
                                    aria-label="View full discharge summary"
                                    title="View full discharge summary"
                                >
                                    <x-physio.icon name="eye" class="pcd-icon pcd-icon--sm" aria-hidden="true" />
                                </button>
                            </div>
                        </div>
                        <p class="pcd-case-block__body pcd-case-block__body--clamp {{ filled($case->discharge_summary) ? '' : 'is-empty' }}">{{ $caseDischargeDisplay }}</p>
                    </div>
                </div>
            </div>

            <div class="pcd-pain-map-panel">
                <p class="pcd-pain-map-panel__label">Pain map</p>
                @include('filament.physio.patients.partials.pain-map-thumbnail', ['case' => $case])
            </div>
        </div>
    </section>

    @include('filament.physio.patients.partials.discharge-summary-card', ['case' => $case])

    </div>{{-- /main tab --}}

    {{-- ═══ ASSESSMENTS TAB ═══ --}}
    <div
        id="pcd-tab-panel-assessments"
        class="pcd-tab-panel"
        role="tabpanel"
        aria-labelledby="pcd-tab-assessments"
        x-show="activeTab === 'assessments'"
        x-cloak
    >

    <section
        id="pcd-referral-assessment"
        class="pcd-card pcd-card--table pcd-section-card"
        aria-labelledby="pcd-referral-background-heading"
        x-show="layoutShowReferral"
        x-cloak
        x-bind:inert="!layoutShowReferral"
    >
        <div class="pcd-section__head pcd-section__toolbar-row">
            <button
                type="button"
                class="pcd-section__toggle pcd-section__toggle--inline"
                x-on:click="referralBackgroundOpen = !referralBackgroundOpen"
                :aria-expanded="referralBackgroundOpen.toString()"
                aria-controls="pcd-referral-background-body"
            >
                <div class="pcd-section__titles">
                    <p id="pcd-referral-background-heading" class="pcd-section-label">Referral &amp; Assessment</p>
                    <p class="pcd-section__sub" x-show="!referralBackgroundOpen" x-cloak>Tap to expand</p>
                </div>
            </button>
            <button
                type="button"
                class="pcd-section__chevron"
                :class="{ 'pcd-section__chevron--open': referralBackgroundOpen }"
                x-on:click="referralBackgroundOpen = !referralBackgroundOpen"
                :aria-expanded="referralBackgroundOpen.toString()"
                aria-controls="pcd-referral-background-body"
                aria-label="Toggle Referral and Assessment"
            >
                <x-physio.icon name="chevron-down" class="pcd-icon pcd-icon--sm" />
            </button>
        </div>

        <div
            id="pcd-referral-background-body"
            class="pcd-section-collapse"
            :class="{ 'pcd-section-collapse--open': referralBackgroundOpen }"
            x-bind:inert="!referralBackgroundOpen"
            role="region"
            aria-labelledby="pcd-referral-background-heading"
        >
            <div class="pcd-section-collapse__inner">
                <div class="pcd-case-notes-grid pcd-case-notes-grid--referral">
                    <div class="pcd-case-block pcd-case-block--accent-referral">
                        <div class="pcd-case-block__head">
                            <p class="pcd-case-block__label">Reason for Referral</p>
                            <div class="pcd-case-block__actions">
                                @unless ($isCaseClosed)
                                    <button
                                        type="button"
                                        class="pcd-case-block__view"
                                        x-on:click="openEditCaseReferralModal()"
                                        aria-label="Edit referral"
                                        title="Edit referral"
                                    >
                                        <x-physio.icon name="pencil" class="pcd-icon pcd-icon--sm" aria-hidden="true" />
                                    </button>
                                @endunless
                                <button
                                    type="button"
                                    class="pcd-case-block__view"
                                    x-on:click="openCaseTextPreview('Reason for Referral', {{ \Illuminate\Support\Js::from($combinedReferralDisplay) }}, $event)"
                                    aria-label="View full referral"
                                    title="View full referral"
                                >
                                    <x-physio.icon name="eye" class="pcd-icon pcd-icon--sm" aria-hidden="true" />
                                </button>
                            </div>
                        </div>
                        @if ($reasonForReferralFields !== [])
                            <div class="pcd-case-block__body pcd-case-field-list">
                                @foreach ($reasonForReferralFields as $field)
                                    <div class="pcd-case-field">
                                        <p class="pcd-case-field__label">{{ $field['label'] }}</p>
                                        <p class="pcd-case-field__value">{{ $field['value'] }}</p>
                                    </div>
                                @endforeach
                            </div>
                        @else
                            <p class="pcd-case-block__body is-empty">No referral details</p>
                        @endif
                    </div>

                    <div class="pcd-case-block pcd-case-block--accent-activities">
                        <div class="pcd-case-block__head">
                            <p class="pcd-case-block__label">Activities</p>
                            <div class="pcd-case-block__actions">
                                @unless ($isCaseClosed)
                                    <button
                                        type="button"
                                        class="pcd-case-block__view"
                                        x-on:click="openEditCaseActivitiesModal()"
                                        aria-label="Edit activities"
                                        title="Edit activities"
                                    >
                                        <x-physio.icon name="pencil" class="pcd-icon pcd-icon--sm" aria-hidden="true" />
                                    </button>
                                @endunless
                                <button
                                    type="button"
                                    class="pcd-case-block__view"
                                    x-on:click="openCaseTextPreview('Activities', {{ \Illuminate\Support\Js::from($activitiesDisplay !== '' ? $activitiesDisplay : 'No activities details') }}, $event)"
                                    aria-label="View full activities"
                                    title="View full activities"
                                >
                                    <x-physio.icon name="eye" class="pcd-icon pcd-icon--sm" aria-hidden="true" />
                                </button>
                            </div>
                        </div>
                        @if ($activitiesFields !== [])
                            <div class="pcd-case-block__body pcd-case-field-list">
                                @foreach ($activitiesFields as $field)
                                    <div class="pcd-case-field">
                                        <p class="pcd-case-field__label">{{ $field['label'] }}</p>
                                        <p class="pcd-case-field__value">{{ $field['value'] }}</p>
                                    </div>
                                @endforeach
                            </div>
                        @else
                            <p class="pcd-case-block__body is-empty">No activities details</p>
                        @endif
                    </div>

                    @include('filament.physio.patients.partials.case-assessment-status-column')
                </div>
            </div>
        </div>
    </section>

    </div>{{-- /assessments tab --}}

    {{-- ═══ SESSIONS TAB ═══ --}}
    <div
        id="pcd-tab-panel-sessions"
        class="pcd-tab-panel"
        role="tabpanel"
        aria-labelledby="pcd-tab-sessions"
        x-show="activeTab === 'sessions'"
        x-cloak
    >

    <div id="patient-case-sessions" class="pcd-card pcd-card--table pcd-section-card pcd-sessions-shell" aria-labelledby="pcd-sessions-heading">
        <div class="pcd-section__head pcd-section__toolbar-row">
            <button
                type="button"
                class="pcd-section__toggle pcd-section__toggle--inline"
                x-on:click="sessionsOpen = !sessionsOpen"
                :aria-expanded="sessionsOpen.toString()"
                aria-controls="pcd-sessions-body"
            >
                <div class="pcd-section__titles">
                    <p id="pcd-sessions-heading" class="pcd-section-label">Sessions</p>
                    <p class="pcd-section__sub" x-text="sessionsOpen ? 'Treatment sessions for this case' : 'Tap to expand'"></p>
                </div>
            </button>
            <div class="pcd-section__actions">
                @if ($case->status !== 'closed')
                    <button type="button" class="pcd-btn pcd-btn--primary pcd-btn--section-edit" x-on:click="openNewSessionModal()">
                        <x-physio.icon name="plus" class="pcd-icon pcd-icon--sm" aria-hidden="true" />
                        <span class="pcd-btn__label">New Session</span>
                    </button>
                @endif
            </div>
            <button
                type="button"
                class="pcd-section__chevron"
                :class="{ 'pcd-section__chevron--open': sessionsOpen }"
                x-on:click="sessionsOpen = !sessionsOpen"
                :aria-expanded="sessionsOpen.toString()"
                aria-controls="pcd-sessions-body"
                aria-label="Toggle Sessions"
            >
                <x-physio.icon name="chevron-down" class="pcd-icon pcd-icon--sm" />
            </button>
        </div>

        <div
            id="pcd-sessions-body"
            class="pcd-section-collapse"
            :class="{ 'pcd-section-collapse--open': sessionsOpen }"
            x-bind:inert="!sessionsOpen"
            role="region"
            aria-labelledby="pcd-sessions-heading"
        >
            <div class="pcd-section-collapse__inner">
                @if ($painChartPayload['hasChart'] || $sessions->isNotEmpty())
                    <div
                        class="pcd-pain-chart-card"
                        x-show="layoutShowPainProgression"
                        x-cloak
                        x-bind:inert="!layoutShowPainProgression"
                    >
                        <div class="pcd-pain-chart-card__head">
                            <p class="pcd-pain-chart-card__label">Pain progression</p>
                            <p class="pcd-pain-chart-card__sub">Before and after pain levels across sessions</p>
                        </div>

                        @if ($painChartPayload['hasChart'])
                            <div class="pcd-pain-chart-card__canvas-wrap">
                                <canvas
                                    id="pcd-pain-chart-canvas"
                                    wire:ignore
                                    role="img"
                                    aria-label="Pain levels before and after across treatment sessions"
                                ></canvas>
                            </div>
                        @else
                            <x-ui.empty-state
                                title="Not enough pain data yet"
                                description="Log pain levels on at least two sessions to see the trend chart."
                                size="compact"
                            >
                                <x-slot:icon>
                                    <x-physio.icon name="chart-bar" class="tl-empty-state__icon" />
                                </x-slot:icon>
                            </x-ui.empty-state>
                        @endif

                        <script
                            type="application/json"
                            id="pcd-pain-chart-payload"
                            wire:ignore
                            wire:key="pcd-pain-chart-{{ md5(json_encode($painChartPayload)) }}"
                        >@json($painChartPayload)</script>
                    </div>
                @endif

                @if ($sessions->isEmpty())
                    <x-ui.empty-state
                        title="No sessions yet"
                        description="Add the first session to start tracking progress."
                        icon="calendar-days"
                        size="compact"
                    />
                @else
                    <div
                        class="pcd-sessions-interactive"
                        x-data="window.pcdSessionsInteractive ? pcdSessionsInteractive() : {}"
                        x-on:session-carousel-scroll-to.window="scrollToSession($event.detail.sessionId ?? $event.detail[0])"
                    >
                        <div class="pcd-session-carousel">
                            <button
                                type="button"
                                class="pcd-session-carousel__nav pcd-session-carousel__nav--prev"
                                x-on:click="scrollByCards(-1)"
                                aria-label="Scroll sessions left"
                            >
                                <x-physio.icon name="chevron-left" class="pcd-icon pcd-icon--sm" />
                            </button>

                            <div
                                class="pcd-session-carousel__track"
                                x-ref="track"
                                role="tablist"
                                aria-label="Case sessions"
                            >
                                @foreach ($sessions as $session)
                                    <button
                                        type="button"
                                        wire:key="session-card-{{ $session->id }}"
                                        wire:click="selectSession({{ (int) $session->id }})"
                                        wire:loading.attr="disabled"
                                        wire:target="selectSession"
                                        data-session-id="{{ $session->id }}"
                                        role="tab"
                                        aria-selected="{{ $selectedSessionId === (int) $session->id ? 'true' : 'false' }}"
                                        class="pcd-session-card{{ $selectedSessionId === (int) $session->id ? ' pcd-session-card--active' : '' }}"
                                    >
                                        <span class="pcd-session-card__ordinal">#{{ $session->case_ordinal }}</span>
                                        <span class="pcd-session-card__date">{{ $session->session_date?->format('M d, Y') ?? '—' }}</span>
                                        <span class="pcd-session-card__meta">
                                            @if ($session->duration_minutes)
                                                {{ $session->duration_minutes }} min
                                            @else
                                                —
                                            @endif
                                            @if ($session->pain_level_before !== null || $session->pain_level_after !== null)
                                                · Pain {{ $session->pain_level_before ?? '—' }}→{{ $session->pain_level_after ?? '—' }}
                                            @endif
                                        </span>
                                    </button>
                                @endforeach
                            </div>

                            <button
                                type="button"
                                class="pcd-session-carousel__nav pcd-session-carousel__nav--next"
                                x-on:click="scrollByCards(1)"
                                aria-label="Scroll sessions right"
                            >
                                <x-physio.icon name="chevron-right" class="pcd-icon pcd-icon--sm" />
                            </button>
                        </div>

                        {{-- B1: never mount CaseSessionPanel while nothing is selected. --}}
                        @if ($selectedSessionId !== null)
                            @foreach ($cachedSessionIds as $cachedSessionId)
                            <div
                                class="pcd-session-panel-frame @if($selectedSessionId !== $cachedSessionId) hidden @endif"
                                wire:key="session-panel-wrap-{{ $cachedSessionId }}"
                            >
                                <div class="pcd-session-panel-body tl-loading-section-anchor tl-loading-section-anchor--min">
                                    @if ($sessionPanelLoading && $sessionPanelLoadingSessionId === $cachedSessionId && $selectedSessionId === $cachedSessionId)
                                        <x-loading.section-overlay
                                            variant="spinner"
                                            message="Loading session…"
                                        />
                                    @endif

                                    <livewire:app.filament.physio.patients.livewire.case-session-panel
                                        :patient-id="$patientId"
                                        :case-id="$caseId"
                                        :session-id="$cachedSessionId"
                                        :key="'session-'.$cachedSessionId"
                                    />
                                </div>
                            </div>
                            @endforeach
                        @endif
                    </div>
                @endif
            </div>
        </div>
    </div>

    </div>{{-- /sessions tab --}}

    </div>{{-- end .cd-page-stack --}}

    @include('filament.physio.patients.partials.log-session-modal')

    {{-- Delete uses Livewire showDeleteCaseModal on the parent host. --}}
    @include('filament.physio.patients.partials.delete-case-confirm-modal')

    {{-- Case field modals: nested PatientCaseFieldModals (sole runtime owner). B1: mount on first open. --}}
    @if ($caseFieldModalsMounted)
        @livewire(\App\Filament\Physio\Patients\Livewire\PatientCaseFieldModals::class, [
            'patientId' => $patientId,
            'caseId' => $caseId,
            'encryptedPatientId' => $encryptedPatientId,
        ], key('patient-case-field-modals-'.$caseId))
    @endif

    @unless ($isCaseClosed)
    @include('filament.physio.patients.partials.upload-case-document-modal')
    @include('filament.physio.patients.partials.upload-case-document-success-modal')
    @endunless

    @unless ($isCaseClosed)
    @include('filament.physio.patients.partials.assign-template-modal')
    @include('filament.physio.patients.partials.assign-template-success-modal')
    @include('filament.physio.patients.partials.remove-assigned-template-modal')
    @endunless

    @include('filament.physio.patients.partials.case-text-preview-modal')
    @include('filament.physio.patients.partials.case-layout-settings-modal')

    @if ($canUseCaseBrief)
        @livewire(\App\Filament\Physio\Patients\Livewire\CaseAgentBriefSheet::class, [
            'patientId' => $patientId,
            'caseId' => $caseId,
        ], key('case-agent-brief-'.$caseId))
    @endif

    @include('filament.physio.patients.partials.pain-map-modal', ['case' => $case])

    @if ($fillingEntryId)
        @include('filament.physio.patients.partials.fill-template-modal', ['case' => $case])
    @endif

    {{-- Chart.js is injected on first visible pain-chart build (see ensureChartJs). --}}
    @script
    <script nonce="{{ $cspNonce }}">
    (function () {
        var chartInstance = null;

        function destroyPainChart() {
            if (chartInstance) {
                chartInstance.destroy();
                chartInstance = null;
            }

            // A chart left on this canvas by an earlier run of this script (or any
            // other owner) would make new Chart() throw "Canvas is already in use".
            var canvas = document.getElementById('pcd-pain-chart-canvas');
            var orphan = canvas && typeof Chart !== 'undefined' ? Chart.getChart(canvas) : null;
            if (orphan) {
                orphan.destroy();
            }
        }

        /**
         * Run callback once Chart.js is available. On a wire:navigate visit the
         * data-navigate-once Chart.js script tag is injected dynamically (async),
         * so Chart can still be undefined here and window "load" never fires
         * again — wait on the script element itself instead.
         */
        function ensureChartJs(callback) {
            if (typeof Chart !== 'undefined') {
                callback();

                return;
            }

            var script = document.querySelector('script[src*="chart.umd.js"]');

            if (!script) {
                var csp = window.__theralinkCsp || {};
                var chartJs = csp.chartJs || {};

                script = document.createElement('script');
                script.src = chartJs.url || @js(asset(config('vendor-assets.chart_js')));
                script.setAttribute('data-navigate-once', '');
                script.async = true;

                if (csp.nonce) {
                    script.nonce = csp.nonce;
                }

                document.head.appendChild(script);
            }

            script.addEventListener('load', callback, { once: true });
        }

        function parsePayload() {
            var el = document.getElementById('pcd-pain-chart-payload');
            if (!el) {
                return null;
            }

            try {
                return JSON.parse(el.textContent || el.innerText || '{}');
            } catch (error) {
                return null;
            }
        }

        function readPainChartTheme() {
            var root = document.querySelector('.pcd-pain-chart-card');
            var fallback = document.querySelector('.fi-panel-physio') || document.documentElement;
            var source = root || fallback;
            var styles = getComputedStyle(source);

            return {
                before: styles.getPropertyValue('--pcd-pain-chart-before-color').trim() || '#d4846a',
                after: styles.getPropertyValue('--pcd-pain-chart-after-color').trim() || '#4cae93',
                beforeSoft: styles.getPropertyValue('--pcd-pain-chart-before-soft').trim() || 'rgba(212,132,106,0.1)',
                afterSoft: styles.getPropertyValue('--pcd-pain-chart-after-soft').trim() || 'rgba(78,174,146,0.1)',
                grid: styles.getPropertyValue('--tl-panel-chart-grid').trim() || 'rgba(0,0,0,0.05)',
                tick: styles.getPropertyValue('--tl-panel-chart-text').trim() || '#64748b',
                tickSoft: styles.getPropertyValue('--tl-panel-text-soft').trim() || '#94a3b8',
                text: styles.getPropertyValue('--tl-panel-text').trim() || '#0f172a',
                textMuted: styles.getPropertyValue('--tl-panel-text-muted').trim() || '#6b7280',
                tooltipBg: styles.getPropertyValue('--tl-panel-chart-tooltip-bg').trim() || '#ffffff',
                tooltipText: styles.getPropertyValue('--tl-panel-chart-tooltip-text').trim() || '#0f172a',
                tooltipBorder: styles.getPropertyValue('--tl-panel-border').trim() || '#e5e7eb',
            };
        }

        function buildPainChart() {
            if (typeof Chart === 'undefined') {
                return;
            }

            destroyPainChart();

            var payload = parsePayload();
            var canvas = document.getElementById('pcd-pain-chart-canvas');

            if (!payload || !payload.hasChart || !canvas) {
                return;
            }

            var theme = readPainChartTheme();
            var points = payload.points || [];
            var labels = points.map(function (point) {
                return point.ordinal ? ('#' + point.ordinal) : point.label;
            });
            var beforeData = points.map(function (point) {
                return point.before === null ? null : Number(point.before);
            });
            var afterData = points.map(function (point) {
                return point.after === null ? null : Number(point.after);
            });

            chartInstance = new Chart(canvas, {
                type: 'line',
                data: {
                    labels: labels,
                    datasets: [
                        {
                            label: 'Pain before',
                            data: beforeData,
                            borderColor: theme.before,
                            backgroundColor: theme.beforeSoft,
                            pointBackgroundColor: theme.before,
                            pointBorderColor: theme.before,
                            pointHoverBackgroundColor: theme.before,
                            pointHoverBorderColor: theme.before,
                            pointRadius: 2.5,
                            pointHoverRadius: 5,
                            pointHitRadius: 12,
                            tension: 0.3,
                            spanGaps: false,
                            borderWidth: 2,
                        },
                        {
                            label: 'Pain after',
                            data: afterData,
                            borderColor: theme.after,
                            backgroundColor: theme.afterSoft,
                            pointBackgroundColor: theme.after,
                            pointBorderColor: theme.after,
                            pointHoverBackgroundColor: theme.after,
                            pointHoverBorderColor: theme.after,
                            pointRadius: 2.5,
                            pointHoverRadius: 5,
                            pointHitRadius: 12,
                            tension: 0.3,
                            spanGaps: false,
                            borderWidth: 2,
                        },
                    ],
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    interaction: { mode: 'index', intersect: false },
                    scales: {
                        y: {
                            beginAtZero: true,
                            max: 10,
                            ticks: {
                                stepSize: 1,
                                padding: 8,
                                color: theme.tickSoft,
                                font: { size: 11, weight: '500' },
                            },
                            grid: {
                                color: theme.grid,
                                lineWidth: 1,
                                drawTicks: false,
                            },
                            border: { display: false },
                        },
                        x: {
                            grid: { display: false },
                            border: { display: false },
                            ticks: {
                                maxRotation: 0,
                                autoSkip: true,
                                maxTicksLimit: 8,
                                color: theme.tick,
                                font: { size: 11, weight: '600' },
                                padding: 6,
                            },
                        },
                    },
                    plugins: {
                        legend: {
                            display: true,
                            position: 'bottom',
                            align: 'start',
                            labels: {
                                boxWidth: 8,
                                boxHeight: 8,
                                padding: 18,
                                usePointStyle: true,
                                pointStyle: 'circle',
                                color: theme.textMuted,
                                font: { size: 12, weight: '500' },
                            },
                        },
                        tooltip: {
                            enabled: true,
                            position: 'nearest',
                            caretPadding: 8,
                            padding: { top: 10, right: 12, bottom: 10, left: 12 },
                            cornerRadius: 8,
                            displayColors: true,
                            usePointStyle: true,
                            boxWidth: 8,
                            boxHeight: 8,
                            boxPadding: 4,
                            backgroundColor: theme.tooltipBg,
                            titleColor: theme.tooltipText,
                            bodyColor: theme.textMuted,
                            footerColor: theme.tickSoft,
                            borderColor: theme.tooltipBorder,
                            borderWidth: 1,
                            titleFont: { size: 12, weight: '600' },
                            bodyFont: { size: 12, weight: '500' },
                            footerFont: { size: 11, weight: '500' },
                            callbacks: {
                                title: function (items) {
                                    if (!items || !items.length) {
                                        return '';
                                    }

                                    var index = items[0].dataIndex;
                                    var point = points[index];

                                    if (!point) {
                                        return items[0].label || '';
                                    }

                                    return point.ordinal
                                        ? ('Session #' + point.ordinal + ' · ' + point.label)
                                        : point.label;
                                },
                                label: function (ctx) {
                                    var value = ctx.parsed && ctx.parsed.y !== undefined
                                        ? ctx.parsed.y
                                        : ctx.raw;

                                    if (value === null || value === undefined || Number.isNaN(Number(value))) {
                                        return null;
                                    }

                                    return ' ' + ctx.dataset.label + ': ' + value + '/10';
                                },
                                afterBody: function (items) {
                                    if (!items || !items.length) {
                                        return [];
                                    }

                                    var index = items[0].dataIndex;
                                    var progression = points[index] && points[index].progression;

                                    return progression ? ['Progression: ' + progression] : [];
                                },
                            },
                        },
                    },
                },
            });
        }

        function scheduleBuild() {
            setTimeout(function () {
                ensureChartJs(buildPainChart);
            }, 30);
        }

        function onPainChartResize() {
            if (chartInstance) {
                chartInstance.resize();
            } else {
                ensureChartJs(buildPainChart);
            }
        }

        function observePainChartUntilVisible() {
            var canvas = document.getElementById('pcd-pain-chart-canvas');
            if (! canvas) {
                return;
            }

            if (! ('IntersectionObserver' in window)) {
                scheduleBuild();

                return;
            }

            var observer = new IntersectionObserver(function (entries) {
                if (! entries.some(function (entry) { return entry.isIntersecting; })) {
                    return;
                }

                observer.disconnect();
                scheduleBuild();
            }, { rootMargin: '120px 0px' });

            observer.observe(canvas);
        }

        observePainChartUntilVisible();

        $wire.on('pain-chart-updated', scheduleBuild);

        document.addEventListener('physio-theme-applied', scheduleBuild);
        window.addEventListener('pain-chart-resize', onPainChartResize);

        // This script re-runs on every wire:navigate visit; drop this visit's
        // global listeners and chart on the way out so they cannot pile up.
        document.addEventListener('livewire:navigating', function () {
            document.removeEventListener('physio-theme-applied', scheduleBuild);
            window.removeEventListener('pain-chart-resize', onPainChartResize);
            destroyPainChart();
        }, { once: true });
    })();
    </script>
    @endscript

</div>
</x-filament::page>
