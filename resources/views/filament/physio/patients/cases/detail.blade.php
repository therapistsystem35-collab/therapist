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
        init() {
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
                onAccidentalClose(wire) {
                    wire.closeSessionModal();
                },
                onCancel(wire) {
                    window.theralinkModalDraftApplySessionDefaults(wire);
                    wire.closeSessionModal();
                },
            }));

            if (autoOpenAssign) {
                this.referralBackgroundOpen = true;
                this.openAssignTemplateModal();
                const url = new URL(window.location.href);
                if (url.searchParams.has('action')) {
                    url.searchParams.delete('action');
                    window.history.replaceState({}, '', url.pathname + url.search);
                }
            }

            const prefs = window.theralinkPhysioUiPrefs;
            if (! prefs) {
                return;
            }

            this.dischargeOpen = prefs.getBool(prefs.KEYS.caseDetailDischargeOpen, true);
            this.sessionsOpen = prefs.getBool(prefs.KEYS.caseDetailSessionsOpen, true);
            this.referralBackgroundOpen = autoOpenAssign
                ? true
                : prefs.getBool(prefs.KEYS.caseDetailReferralOpen, false);

            this.$watch('dischargeOpen', (value) => prefs.setBool(prefs.KEYS.caseDetailDischargeOpen, value));
            this.$watch('sessionsOpen', (value) => {
                prefs.setBool(prefs.KEYS.caseDetailSessionsOpen, value);
                if (value) {
                    this.$nextTick(() => {
                        setTimeout(() => window.dispatchEvent(new CustomEvent('pain-chart-resize')), 220);
                    });
                }
            });
            this.$watch('referralBackgroundOpen', (value) => prefs.setBool(prefs.KEYS.caseDetailReferralOpen, value));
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
        submitCaseExport() {
            this.caseExportSubmitting = true;
            setTimeout(() => { this.caseExportSubmitting = false }, 6000);
        },
        openEditCaseDetailModal() {
            this.editCaseSubmitting = false;
            const draftKey = `modal-edit-case:${caseId}`;
            const hasDraft = Alpine.store('formDrafts')?.get(draftKey) != null;
            $wire.editCaseInfo().then(() => {
                this.editCaseModalOpen = true;
                if (hasDraft) {
                    this.$nextTick(() => {
                        this.editCaseDetailDraftRestore($wire);
                        this.$dispatch('case-edit-severity-sync');
                    });
                } else {
                    this.$nextTick(() => this.$dispatch('case-edit-severity-sync'));
                }
            });
        },
        openUploadDocModal() {
            this.uploadDocSubmitting = false;
            this.uploadDocModalOpen = true;
            this.uploadDocDraftPrepareOpen($wire, async (hasDraft) => {
                if (! hasDraft) {
                    await $wire.openDocumentUpload();
                }
            });
        },
        openAssignTemplateModal() {
            this.assignTemplateSubmitting = false;
            this.assignTemplateModalOpen = true;
            this.assignTemplateDraftPrepareOpen($wire, async (hasDraft) => {
                if (! hasDraft) {
                    await $wire.openAssignTemplateModal();
                }
            });
        },
        scrollToCaseTemplates() {
            this.referralBackgroundOpen = true;
            this.$nextTick(() => {
                document.getElementById('pcd-referral-assessment')?.scrollIntoView({ behavior: 'smooth', block: 'start' });
            });
        },
        openEditCaseReferralModal() {
            this.editCaseReferralSubmitting = false;
            const draftKey = `modal-edit-referral:${patientId}`;
            const hasDraft = Alpine.store('formDrafts')?.get(draftKey) != null;
            $wire.openEditCaseReferral().then(() => {
                this.editCaseReferralModalOpen = true;
                this.$nextTick(() => {
                    const formEl = document.querySelector('[data-case-referral-form]');
                    syncReferralFormFromWire($wire, formEl);
                    if (hasDraft) {
                        this.editReferralDraftRestore($wire);
                        syncReferralFormFromWire($wire, formEl);
                    }
                });
            });
        },
        openEditCaseActivitiesModal() {
            this.editCaseActivitiesSubmitting = false;
            const draftKey = `modal-edit-activities:${caseId}`;
            const hasDraft = Alpine.store('formDrafts')?.get(draftKey) != null;
            $wire.openEditCaseActivities().then(() => {
                this.editCaseActivitiesModalOpen = true;
                this.$nextTick(() => {
                    const formEl = document.querySelector('[data-case-activities-form]');
                    syncActivitiesFormFromWire($wire, formEl);
                    if (hasDraft) {
                        this.editActivitiesDraftRestore($wire);
                        syncActivitiesFormFromWire($wire, formEl);
                    }
                });
            });
        },
        openNewSessionModal() {
            if (this.sessionSubmitting) {
                return;
            }

            this.sessionsOpen = true;
            const draftKey = `modal-new-session:${caseId}`;
            const hasDraft = Alpine.store('formDrafts')?.get(draftKey) != null;

            if (hasDraft) {
                $wire.set('showSessionModal', true).then(() => {
                    this.$nextTick(() => this.newSessionDraftRestore($wire));
                });

                return;
            }

            $wire.openSessionModal();
        },
        submitNewSession() {
            if (this.sessionSubmitting) {
                return;
            }

            this.sessionSubmitting = true;
            $wire.createSession().then(() => {
                if (! $wire.showSessionModal) {
                    this.newSessionDraftHandleSaved($wire);
                }
            }).finally(() => {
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
    class="case-detail-page"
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
        scrollToCaseTemplates() {
            this.referralBackgroundOpen = true;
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
    x-on:close-assign-template-modal.window="assignTemplateModalOpen = false; assignTemplateSubmitting = false; typeof assignTemplateDraftHandleSaved === 'function' && assignTemplateDraftHandleSaved($wire)"
    x-on:assign-template-succeeded.window="assignTemplateSuccessContext = ($event.detail.context ?? 'case'); assignTemplateSuccessModalOpen = true"
    x-on:open-remove-assigned-template-modal.window="if (($event.detail.context ?? null) === 'case') removeAssignedTemplateModalOpen = true"
    x-on:close-remove-assigned-template-modal.window="if (($event.detail.context ?? null) === 'case') { removeAssignedTemplateModalOpen = false; removeAssignedTemplateSubmitting = false }"
    x-on:open-fill-template-modal.window="$nextTick(() => { $store.fillTemplateModal.open = true })"
    x-on:close-fill-template-modal.window="$store.fillTemplateModal.open = false"
    x-effect="window.theralinkBodyScrollLock?.syncOwner('case-detail', ($wire.showSessionModal || $wire.showDeleteCaseModal || closeCaseModalOpen || editCaseModalOpen || editCaseNotesModalOpen || editCaseReferralModalOpen || editCaseActivitiesModalOpen || editCaseDischargeModalOpen || uploadDocModalOpen || uploadDocSuccessModalOpen || assignTemplateModalOpen || assignTemplateSuccessModalOpen || removeAssignedTemplateModalOpen || caseTextPreviewOpen || ($store.fillTemplateModal && $store.fillTemplateModal.open)))"
    @scroll-to-case-info.window="$nextTick(() => { document.getElementById('case-info-section')?.scrollIntoView({ behavior: 'smooth', block: 'start' }) })"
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
                        class="pcd-dropdown-item"
                        x-on:click="open = false"
                    >
                        <x-physio.icon name="document" class="pcd-icon pcd-icon--sm" aria-hidden="true" />
                        Documents
                    </a>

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
                        x-on:submit="open = false; submitCaseExport()"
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
                            <x-loading.busy-button alpine-busy="caseExportSubmitting" idle-label="Export case" busy-label="Exporting..." />
                        </button>
                    </form>

                    @if ($case->status !== 'closed')
                        <button
                            type="button"
                            class="pcd-dropdown-item"
                            x-on:click="open = false; closeCaseModalOpen = true; $wire.openCloseCaseModal()"
                        >
                            <x-physio.icon name="archive-box" class="pcd-icon pcd-icon--sm" aria-hidden="true" />
                            Close Case
                        </button>
                    @else
                        <button
                            type="button"
                            class="pcd-dropdown-item"
                            wire:click="reopenCase"
                            wire:loading.attr="disabled"
                            wire:target="reopenCase"
                            x-on:click="open = false"
                        >
                            <x-physio.icon name="arrow-path" class="pcd-icon pcd-icon--sm" wire:loading.remove wire:target="reopenCase" aria-hidden="true" />
                            <x-loading.busy-button wire-target="reopenCase" idle-label="Reopen Case" busy-label="Reopening…" />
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
        <a href="#case-info-section">Overview</a>
        <a href="#patient-case-sessions" x-on:click="sessionsOpen = true">Sessions</a>
        <button type="button" x-on:click="scrollToCaseTemplates()">Templates</button>
        <a href="{{ \App\Filament\Physio\Patients\Pages\PatientCaseDocuments::getUrl(['patient_id' => $encryptedPatientId, 'case_id' => $encryptedCaseId], panel: 'physio') }}">Files</a>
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
                                        x-on:click="editCaseNotesModalOpen = true; editCaseNotesSubmitting = false; $wire.openEditCaseNotes()"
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
                                        x-on:click="editCaseDischargeModalOpen = true; editCaseDischargeSubmitting = false; $wire.openEditCaseDischargeSummary()"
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

    <section id="pcd-referral-assessment" class="pcd-card pcd-card--table pcd-section-card" aria-labelledby="pcd-referral-background-heading">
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

    @include('filament.physio.patients.partials.discharge-summary-card', ['case' => $case])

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
                    <div class="pcd-pain-chart-card">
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
                            <div class="pcd-pain-chart-card__empty">
                                <x-physio.icon name="chart-bar" class="pcd-icon pcd-icon--md pcd-pain-chart-card__empty-icon" aria-hidden="true" />
                                <p class="pcd-pain-chart-card__empty-title">Not enough pain data yet</p>
                                <p class="pcd-pain-chart-card__empty-sub">Log pain levels on at least two sessions to see the trend chart.</p>
                            </div>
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
                    <div class="pcd-empty-cell py-10 text-center">
                        <p class="pcd-empty-title">No sessions yet.</p>
                        <p class="pcd-empty-sub">Add the first session to start tracking progress.</p>
                    </div>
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

    </div>{{-- end .cd-page-stack --}}

    {{-- Mount only while open so Livewire binds wire:click / wire:model on  --}}
    {{-- the teleported tree (always-on + x-teleport leaves actions dead).  --}}
    @if ($showSessionModal)
    <template x-teleport="body">
        <div
            class="tl-modal-overlay is-open"
            x-on:click.self="if (!sessionSubmitting) newSessionDraftAccidentalClose($wire)"
            x-on:keydown.escape.window="if (!sessionSubmitting) newSessionDraftAccidentalClose($wire)"
        >
            <div class="pcd-modal-dialog mx-4 md:mx-0 p-5! md:p-8!" style="position: relative; z-index: 10000;" wire:click.stop>
                <div class="pcd-modal-header">
                    <div>
                        <p class="pcd-modal-kicker">New Session</p>
                        <p class="pcd-modal-title">Log Session</p>
                    </div>
                    <button type="button" class="pcd-modal-close" x-on:click="if (!sessionSubmitting) newSessionDraftAccidentalClose($wire)" aria-label="Close">
                        <x-physio.icon name="x-mark" class="pcd-icon pcd-icon--md" aria-hidden="true" />
                    </button>
                </div>

                <x-modal-draft-restored prefix="newSession" />

                <fieldset
                    wire:ignore
                    x-bind:disabled="sessionSubmitting"
                    x-on:input.debounce.400ms="newSessionDraftQueueSave($wire)"
                    x-on:change="newSessionDraftQueueSave($wire)"
                >
                <div class="pcd-modal-field">
                    <label class="pcd-label" for="pcd-session-date">Session date <span class="pcd-req">*</span></label>
                    <input
                        id="pcd-session-date"
                        class="pcd-input @error('sessionForm_date') is-invalid @enderror"
                        type="date"
                        wire:model="sessionForm_date"
                    >
                    @error('sessionForm_date')
                        <p class="pcd-field-error">{{ $message }}</p>
                    @enderror
                </div>

                <div class="pcd-modal-row2">
                    <div>
                        <label class="pcd-label" for="pcd-session-duration">Duration (minutes)</label>
                        <input
                            id="pcd-session-duration"
                            class="pcd-input @error('sessionForm_duration') is-invalid @enderror"
                            type="number"
                            wire:model="sessionForm_duration"
                            min="1"
                            max="480"
                            placeholder="e.g. 45"
                        >
                        @error('sessionForm_duration')
                            <p class="pcd-field-error">{{ $message }}</p>
                        @enderror
                    </div>
                    <div>
                        <label class="pcd-label" for="pcd-session-progression">Progression evaluation</label>
                        <select
                            id="pcd-session-progression"
                            class="pcd-input @error('sessionForm_progression') is-invalid @enderror"
                            wire:model="sessionForm_progression"
                        >
                            <option value="">Select progression</option>
                            @foreach (\App\Domains\Sessions\Support\SessionProgressionEvaluations::values() as $progression)
                                <option value="{{ $progression }}">{{ $progression }}</option>
                            @endforeach
                        </select>
                        @error('sessionForm_progression')
                            <p class="pcd-field-error">{{ $message }}</p>
                        @enderror
                    </div>
                </div>

                <div class="pcd-modal-field">
                    <div class="pcd-pain-slider">
                        <div class="pcd-pain-slider__head">
                            <label class="pcd-label" for="pcd-session-pain-before">Pain level before</label>
                            <span class="pcd-pain-slider__value" aria-live="polite">{{ $sessionForm_pain_before ?? 0 }}</span>
                        </div>
                        <input
                            id="pcd-session-pain-before"
                            class="pcd-pain-slider__input @error('sessionForm_pain_before') is-invalid @enderror"
                            type="range"
                            wire:model.live="sessionForm_pain_before"
                            min="0"
                            max="10"
                            step="1"
                            aria-valuemin="0"
                            aria-valuemax="10"
                            aria-valuenow="{{ $sessionForm_pain_before ?? 0 }}"
                        >
                        <div class="pcd-pain-slider__ticks" aria-hidden="true">
                            @foreach (range(0, 10) as $tick)
                                <span @class(['is-active' => (int) ($sessionForm_pain_before ?? 0) === $tick])>{{ $tick }}</span>
                            @endforeach
                        </div>
                        @error('sessionForm_pain_before')
                            <p class="pcd-field-error">{{ $message }}</p>
                        @enderror
                    </div>
                </div>

                <div class="pcd-modal-field">
                    <div class="pcd-pain-slider">
                        <div class="pcd-pain-slider__head">
                            <label class="pcd-label" for="pcd-session-pain-after">Pain level after</label>
                            <span class="pcd-pain-slider__value" aria-live="polite">{{ $sessionForm_pain_after ?? 0 }}</span>
                        </div>
                        <input
                            id="pcd-session-pain-after"
                            class="pcd-pain-slider__input @error('sessionForm_pain_after') is-invalid @enderror"
                            type="range"
                            wire:model.live="sessionForm_pain_after"
                            min="0"
                            max="10"
                            step="1"
                            aria-valuemin="0"
                            aria-valuemax="10"
                            aria-valuenow="{{ $sessionForm_pain_after ?? 0 }}"
                        >
                        <div class="pcd-pain-slider__ticks" aria-hidden="true">
                            @foreach (range(0, 10) as $tick)
                                <span @class(['is-active' => (int) ($sessionForm_pain_after ?? 0) === $tick])>{{ $tick }}</span>
                            @endforeach
                        </div>
                        @error('sessionForm_pain_after')
                            <p class="pcd-field-error">{{ $message }}</p>
                        @enderror
                    </div>
                </div>

                <div class="pcd-modal-field">
                    <label class="pcd-label" for="pcd-session-notes">Notes</label>
                    <textarea
                        id="pcd-session-notes"
                        class="pcd-textarea pcd-textarea--tall @error('sessionForm_notes') is-invalid @enderror"
                        wire:model="sessionForm_notes"
                        rows="4"
                        maxlength="5000"
                        placeholder="Session notes, observations..."
                    ></textarea>
                    @error('sessionForm_notes')
                        <p class="pcd-field-error">{{ $message }}</p>
                    @enderror
                </div>

                <div class="pcd-modal-field">
                    <label class="pcd-label" for="pcd-session-feedback">Feedback</label>
                    <textarea
                        id="pcd-session-feedback"
                        class="pcd-textarea pcd-textarea--tall @error('sessionForm_feedback') is-invalid @enderror"
                        wire:model="sessionForm_feedback"
                        rows="4"
                        maxlength="5000"
                        placeholder="Patient feedback, response to treatment..."
                    ></textarea>
                    @error('sessionForm_feedback')
                        <p class="pcd-field-error">{{ $message }}</p>
                    @enderror
                </div>

                </fieldset>

                <div class="pcd-modal-footer flex-col-reverse! md:flex-row!">
                    <button type="button" class="pcd-btn pcd-btn--ghost w-full! md:w-auto! min-h-[44px] md:min-h-0" x-bind:disabled="sessionSubmitting" x-on:click="if (!sessionSubmitting) newSessionDraftCancel($wire)">Cancel</button>
                    <button type="button"
                            class="pcd-btn pcd-btn--primary w-full! md:w-auto! min-h-[44px] md:min-h-0"
                            x-bind:disabled="sessionSubmitting"
                            x-on:click="submitNewSession()">
                        <span x-show="! sessionSubmitting">Save Session</span>
                        <span x-show="sessionSubmitting" x-cloak>Saving…</span>
                    </button>
                </div>
            </div>
        </div>
    </template>
    @endif

    {{-- U3 + P1: Alpine-driven visibility AND Alpine-driven confirm text. --}}
    {{-- The Livewire deleteCase() guard still runs server-side as defence- --}}
    {{-- in-depth, but the per-keystroke wire trip is gone.                 --}}
    {{--                                                                    --}}
    {{-- See New Session modal above — @if mount so wire:click binds.       --}}
    @if ($showDeleteCaseModal)
    <template x-teleport="body">
        <div
            class="tl-modal-overlay is-open"
            x-data="{ confirmText: '' }"
            x-on:close-delete-case-modal.window="confirmText = ''"
            wire:click.self="closeDeleteCaseModal"
        >
            <div
                style="position: relative; width: 100%; max-width: 480px; background: #ffffff; border-radius: 12px; padding: 24px; z-index: 10000; box-shadow: 0 20px 60px rgba(0,0,0,0.2);"
                wire:click.stop
            >
                <div style="display:flex;align-items:center;gap:12px;margin-bottom:16px;">
                    <div style="width:40px;height:40px;border-radius:50%;background:#fef2f2;display:flex;align-items:center;justify-content:center;">
                        <x-physio.icon name="exclamation-triangle" class="pcd-icon pcd-icon--md" style="color:#ef4444;" aria-hidden="true" />
                    </div>
                    <div>
                        <div style="font-size:16px;font-weight:600;color:var(--physio-text);">Delete Case</div>
                        <div style="font-size:13px; color:var(--physio-muted);">This action cannot be undone</div>
                    </div>
                </div>

                <p style="font-size:13px;margin-bottom:20px;line-height:1.6;color:var(--physio-text);">
                    This will permanently delete the case and all its sessions,
                    exercises, assessments, and documents.
                    Type <strong style="color:#ef4444;">DELETE</strong> to confirm.
                </p>

                <input
                    type="text"
                    x-model="confirmText"
                    wire:model="deleteConfirmText"
                    placeholder="Type DELETE here"
                    style="width:100%;border:1px solid #e5e7eb;border-radius:8px;padding:10px 14px;font-size:14px;margin-bottom:20px;outline:none;box-sizing:border-box;font-family:monospace;letter-spacing:0.05em;"
                >

                <div style="display:flex;gap:12px;justify-content:flex-end;">
                    <button
                        type="button"
                        wire:click="closeDeleteCaseModal"
                        style="padding:8px 20px;border:1px solid #e5e7eb;border-radius:8px;background:#fff;font-size:13px;cursor:pointer;color:var(--physio-text);"
                    >
                        Cancel
                    </button>
                    <button
                        type="button"
                        wire:click="deleteCase"
                        wire:loading.attr="disabled"
                        wire:target="deleteCase"
                        x-bind:disabled="confirmText !== 'DELETE'"
                        x-bind:style="confirmText === 'DELETE'
                            ? 'padding:8px 20px;border-radius:8px;font-size:13px;cursor:pointer;border:none;background:#ef4444;color:#fff;transition:background 0.2s;'
                            : 'padding:8px 20px;border-radius:8px;font-size:13px;cursor:not-allowed;border:none;background:#fca5a5;color:#fff;transition:background 0.2s;'"
                    >
                        <x-loading.busy-button wire-target="deleteCase" idle-label="Delete Case" busy-label="Deleting…" />
                    </button>
                </div>
            </div>
        </div>
    </template>
    @endif

    @include('filament.physio.patients.partials.close-case-modal')

    @include('filament.physio.patients.partials.edit-case-modal')

    @include('filament.physio.patients.partials.edit-case-notes-modal')

    <div wire:ignore>
        @include('filament.physio.patients.partials.edit-case-referral-modal')
    </div>

    <div wire:ignore>
        @include('filament.physio.patients.partials.edit-case-activities-modal')
    </div>

    @include('filament.physio.patients.partials.edit-case-discharge-modal')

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

    @include('filament.physio.patients.partials.pain-map-modal', ['case' => $case])

    @if ($fillingEntryId)
        @include('filament.physio.patients.partials.fill-template-modal', ['case' => $case])
    @endif

    <x-chart-js-script />
    @script
    <script nonce="{{ $cspNonce }}">
    (function () {
        var chartInstance = null;

        function destroyPainChart() {
            if (chartInstance) {
                chartInstance.destroy();
                chartInstance = null;
            }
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
            setTimeout(buildPainChart, 30);
        }

        if (typeof Chart !== 'undefined') {
            buildPainChart();
        } else {
            window.addEventListener('load', buildPainChart, { once: true });
        }

        $wire.on('pain-chart-updated', scheduleBuild);

        document.addEventListener('physio-theme-applied', scheduleBuild);

        window.addEventListener('pain-chart-resize', function () {
            if (chartInstance) {
                chartInstance.resize();
            } else {
                buildPainChart();
            }
        });
    })();
    </script>
    @endscript

</div>
</x-filament::page>
