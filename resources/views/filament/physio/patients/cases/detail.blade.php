<x-filament::page>
@include('filament.physio.patients._responsive-utils')
@php
    $patient = $this->patient;
    $case = $this->case;
    $sessions = $this->sessions;
    $isCaseClosed = $case->status === 'closed';
@endphp
@push('styles')
<link rel="stylesheet"
  href="{{ asset('css/filament/modal-overlay.css') }}?v={{ filemtime(public_path('css/filament/modal-overlay.css')) }}">
<link rel="stylesheet"
  href="{{ asset('css/filament/form-modal.css') }}?v={{ filemtime(public_path('css/filament/form-modal.css')) }}">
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
@endphp

@script
<script>
(() => {
    const caseId = @js($caseDetailCaseId);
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
        'caseReferralEdit_referred_by_dr',
        'caseReferralEdit_date_of_referral',
        'caseReferralEdit_chief_complaint',
        'caseReferralEdit_past_medical_history',
        'caseReferralEdit_general_health_status',
        'caseReferralEdit_activities_personal',
        'caseReferralEdit_activities_work',
        'caseReferralEdit_activities_devices',
    ]);
    const sessionFormFields = @js([
        'sessionForm_date',
        'sessionForm_duration',
        'sessionForm_progression',
        'sessionForm_pain_before',
        'sessionForm_pain_after',
        'sessionForm_notes',
        'sessionForm_paymentEnabled',
        'sessionForm_paymentAmount',
        'sessionForm_paymentDate',
    ]);

    window.physioCaseDetailPage = () => ({
        closeCaseModalOpen: false,
        closeCaseSubmitting: false,
        editCaseModalOpen: false,
        editCaseSubmitting: false,
        editCaseNotesModalOpen: false,
        editCaseNotesSubmitting: false,
        editCaseReferralBackgroundModalOpen: false,
        editCaseReferralBackgroundSubmitting: false,
        editCaseDischargeModalOpen: false,
        editCaseDischargeSubmitting: false,
        uploadDocModalOpen: false,
        uploadDocSubmitting: false,
        uploadDocSuccessModalOpen: false,
        assignTemplateModalOpen: false,
        assignTemplateSubmitting: false,
        assignTemplateSuccessModalOpen: false,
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
                key: `modal-edit-referral:${caseId}`,
                fields: caseReferralEditFields,
                alpineShow: 'editCaseReferralBackgroundModalOpen',
                wireResetMethod: 'resetEditCaseReferralBackground',
                isSubmitting: (c) => c.editCaseReferralBackgroundSubmitting,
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

            const prefs = window.theralinkPhysioUiPrefs;
            if (! prefs) {
                return;
            }

            this.dischargeOpen = prefs.getBool(prefs.KEYS.caseDetailDischargeOpen, true);
            this.sessionsOpen = prefs.getBool(prefs.KEYS.caseDetailSessionsOpen, true);

            this.$watch('dischargeOpen', (value) => prefs.setBool(prefs.KEYS.caseDetailDischargeOpen, value));
            this.$watch('sessionsOpen', (value) => prefs.setBool(prefs.KEYS.caseDetailSessionsOpen, value));
        },
        openCaseTextPreview(title, body) {
            this.caseTextPreviewTitle = title;
            this.caseTextPreviewBody = body;
            this.caseTextPreviewOpen = true;
        },
        closeCaseTextPreview() {
            this.caseTextPreviewOpen = false;
            this.caseTextPreviewTitle = '';
            this.caseTextPreviewBody = '';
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
                    this.$nextTick(() => this.editCaseDetailDraftRestore($wire));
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
        openEditCaseReferralBackgroundModal() {
            this.editCaseReferralBackgroundSubmitting = false;
            const draftKey = `modal-edit-referral:${caseId}`;
            const hasDraft = Alpine.store('formDrafts')?.get(draftKey) != null;
            $wire.openEditCaseReferralBackground().then(() => {
                this.editCaseReferralBackgroundModalOpen = true;
                if (hasDraft) {
                    this.$nextTick(() => this.editReferralDraftRestore($wire));
                }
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
        editCaseReferralBackgroundModalOpen: false,
        editCaseReferralBackgroundSubmitting: false,
        editCaseDischargeModalOpen: false,
        editCaseDischargeSubmitting: false,
        uploadDocModalOpen: false,
        uploadDocSubmitting: false,
        uploadDocSuccessModalOpen: false,
        assignTemplateModalOpen: false,
        assignTemplateSubmitting: false,
        assignTemplateSuccessModalOpen: false,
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
    }"
    x-on:close-close-case-modal.window="closeCaseModalOpen = false; closeCaseSubmitting = false"
    x-on:close-edit-case-modal.window="editCaseModalOpen = false; editCaseSubmitting = false; typeof editCaseDetailDraftHandleSaved === 'function' && editCaseDetailDraftHandleSaved($wire)"
    x-on:close-edit-case-notes-modal.window="editCaseNotesModalOpen = false; editCaseNotesSubmitting = false"
    x-on:close-edit-case-referral-background-modal.window="editCaseReferralBackgroundModalOpen = false; editCaseReferralBackgroundSubmitting = false; typeof editReferralDraftHandleSaved === 'function' && editReferralDraftHandleSaved($wire)"
    x-on:close-edit-case-discharge-modal.window="editCaseDischargeModalOpen = false; editCaseDischargeSubmitting = false"
    x-on:close-upload-case-document-modal.window="uploadDocModalOpen = false; uploadDocSubmitting = false; typeof uploadDocDraftHandleSaved === 'function' && uploadDocDraftHandleSaved($wire)"
    x-on:upload-case-document-succeeded.window="uploadDocSuccessModalOpen = true"
    x-on:close-assign-template-modal.window="assignTemplateModalOpen = false; assignTemplateSubmitting = false; typeof assignTemplateDraftHandleSaved === 'function' && assignTemplateDraftHandleSaved($wire)"
    x-on:assign-template-succeeded.window="assignTemplateSuccessModalOpen = true"
    x-on:open-remove-assigned-template-modal.window="if (($event.detail.context ?? null) === 'case') removeAssignedTemplateModalOpen = true"
    x-on:close-remove-assigned-template-modal.window="if (($event.detail.context ?? null) === 'case') { removeAssignedTemplateModalOpen = false; removeAssignedTemplateSubmitting = false }"
    x-on:open-fill-template-modal.window="$nextTick(() => { $store.fillTemplateModal.open = true })"
    x-on:close-fill-template-modal.window="$store.fillTemplateModal.open = false"
    x-effect="document.body.style.overflow = ($wire.showSessionModal || $wire.showDeleteCaseModal || closeCaseModalOpen || editCaseModalOpen || editCaseNotesModalOpen || editCaseReferralBackgroundModalOpen || editCaseDischargeModalOpen || uploadDocModalOpen || uploadDocSuccessModalOpen || assignTemplateModalOpen || assignTemplateSuccessModalOpen || removeAssignedTemplateModalOpen || caseTextPreviewOpen || ($store.fillTemplateModal && $store.fillTemplateModal.open)) ? 'hidden' : ''"
    @scroll-to-case-info.window="$nextTick(() => { document.getElementById('case-info-section')?.scrollIntoView({ behavior: 'smooth', block: 'start' }) })"
>

    <x-ui.breadcrumb :items="$this->getPageBreadcrumbItems()" truncate />

    @if ($isCaseClosed)
        @include('filament.physio.patients.partials.case-closed-notice')
    @endif

    <header class="pcd-page-header">
        <h1 class="pcd-page-title text-xl! md:text-2xl!">{{ $case->title ?? 'Case Detail' }}</h1>

        <div class="pcd-header-actions">
            @unless ($isCaseClosed)
                <button
                    type="button"
                    class="pcd-btn pcd-btn--secondary pcd-btn--secondary-blue pcd-btn--section-edit"
                    x-on:click="openUploadDocModal()"
                >
                    <x-physio.icon name="upload" class="pcd-icon pcd-icon--sm" aria-hidden="true" />
                    <span class="pcd-btn__label">Upload doc</span>
                </button>
                <button
                    type="button"
                    class="pcd-btn pcd-btn--secondary pcd-btn--secondary-sky pcd-btn--section-edit"
                    x-on:click="openAssignTemplateModal()"
                >
                    <x-physio.icon name="plus" class="pcd-icon pcd-icon--sm" aria-hidden="true" />
                    <span class="pcd-btn__label">Assign template</span>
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
                    <a
                        href="{{ \App\Filament\Physio\Patients\Pages\PatientCaseTemplates::getUrl(['patient_id' => $encryptedPatientId, 'case_id' => $encryptedCaseId], panel: 'physio') }}"
                        class="pcd-dropdown-item"
                        x-on:click="open = false"
                    >
                        <x-physio.icon name="file-text" class="pcd-icon pcd-icon--sm" aria-hidden="true" />
                        Templates
                    </a>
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
                        method="GET"
                        action="{{ route('filament.physio.exports.case-report') }}"
                        x-on:submit="open = false; submitCaseExport()"
                    >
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
        $referralDisplay = collect([
            filled($case->referred_by_dr) ? 'Referred by Dr.: '.$case->referred_by_dr : null,
            filled($case->date_of_referral) ? 'Date of referral: '.$case->date_of_referral?->format('M d, Y') : null,
        ])->filter()->implode("\n");
        $reasonDisplay = collect([
            filled($case->chief_complaint) ? "Chief Complaint:\n".$case->chief_complaint : null,
            filled($case->past_medical_history) ? "Past Medical History:\n".$case->past_medical_history : null,
            filled($case->general_health_status) ? "General Health Status:\n".$case->general_health_status : null,
        ])->filter()->implode("\n\n");
        $activitiesDisplay = collect([
            filled($case->activities_personal) ? "Personal Activities:\n".$case->activities_personal : null,
            filled($case->activities_work) ? "Occupational / Work Activities:\n".$case->activities_work : null,
            filled($case->activities_devices) ? "Assistive / Adaptive Devices:\n".$case->activities_devices : null,
        ])->filter()->implode("\n\n");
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
                                    x-on:click="openCaseTextPreview('Notes', {{ \Illuminate\Support\Js::from($caseNotesDisplay) }})"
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
                                    x-on:click="openCaseTextPreview('Discharge summary', {{ \Illuminate\Support\Js::from($caseDischargeDisplay) }})"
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

    <section class="pcd-card pcd-section-card" aria-labelledby="pcd-referral-background-heading">
        <div class="pcd-section__head pcd-section__toolbar-row">
            <button
                type="button"
                class="pcd-section__toggle pcd-section__toggle--inline"
                x-on:click="referralBackgroundOpen = !referralBackgroundOpen"
                :aria-expanded="referralBackgroundOpen.toString()"
                aria-controls="pcd-referral-background-body"
            >
                <div class="pcd-section__titles">
                    <p id="pcd-referral-background-heading" class="pcd-section-label">Referral &amp; Background</p>
                    <p class="pcd-section__sub" x-text="referralBackgroundOpen ? 'Case-specific referral context and activity limits' : 'Tap to expand'"></p>
                </div>
            </button>
            <button
                type="button"
                class="pcd-section__chevron"
                :class="{ 'pcd-section__chevron--open': referralBackgroundOpen }"
                x-on:click="referralBackgroundOpen = !referralBackgroundOpen"
                :aria-expanded="referralBackgroundOpen.toString()"
                aria-controls="pcd-referral-background-body"
                aria-label="Toggle Referral and Background"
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
                <div class="pcd-case-notes-grid">
                    <div class="pcd-case-block">
                        <div class="pcd-case-block__head">
                            <p class="pcd-case-block__label">Referral</p>
                            <div class="pcd-case-block__actions">
                                @unless ($isCaseClosed)
                                    <button
                                        type="button"
                                        class="pcd-case-block__view"
                                        x-on:click="openEditCaseReferralBackgroundModal()"
                                        aria-label="Edit referral and background"
                                        title="Edit referral and background"
                                    >
                                        <x-physio.icon name="pencil" class="pcd-icon pcd-icon--sm" aria-hidden="true" />
                                    </button>
                                @endunless
                                <button
                                    type="button"
                                    class="pcd-case-block__view"
                                    x-on:click="openCaseTextPreview('Referral', {{ \Illuminate\Support\Js::from($referralDisplay !== '' ? $referralDisplay : 'No referral details') }})"
                                    aria-label="View full referral"
                                    title="View full referral"
                                >
                                    <x-physio.icon name="eye" class="pcd-icon pcd-icon--sm" aria-hidden="true" />
                                </button>
                            </div>
                        </div>
                        <p class="pcd-case-block__body pcd-case-block__body--pre {{ $referralDisplay !== '' ? '' : 'is-empty' }}">{{ $referralDisplay !== '' ? $referralDisplay : 'No referral details' }}</p>
                    </div>

                    <div class="pcd-case-block">
                        <div class="pcd-case-block__head">
                            <p class="pcd-case-block__label">Reason for Referral</p>
                            <div class="pcd-case-block__actions">
                                @unless ($isCaseClosed)
                                    <button
                                        type="button"
                                        class="pcd-case-block__view"
                                        x-on:click="openEditCaseReferralBackgroundModal()"
                                        aria-label="Edit referral and background"
                                        title="Edit referral and background"
                                    >
                                        <x-physio.icon name="pencil" class="pcd-icon pcd-icon--sm" aria-hidden="true" />
                                    </button>
                                @endunless
                                <button
                                    type="button"
                                    class="pcd-case-block__view"
                                    x-on:click="openCaseTextPreview('Reason for Referral', {{ \Illuminate\Support\Js::from($reasonDisplay !== '' ? $reasonDisplay : 'No referral reason details') }})"
                                    aria-label="View full reason for referral"
                                    title="View full reason for referral"
                                >
                                    <x-physio.icon name="eye" class="pcd-icon pcd-icon--sm" aria-hidden="true" />
                                </button>
                            </div>
                        </div>
                        <p class="pcd-case-block__body pcd-case-block__body--pre {{ $reasonDisplay !== '' ? '' : 'is-empty' }}">{{ $reasonDisplay !== '' ? $reasonDisplay : 'No referral reason details' }}</p>
                    </div>

                    <div class="pcd-case-block">
                        <div class="pcd-case-block__head">
                            <p class="pcd-case-block__label">Activities</p>
                            <div class="pcd-case-block__actions">
                                @unless ($isCaseClosed)
                                    <button
                                        type="button"
                                        class="pcd-case-block__view"
                                        x-on:click="openEditCaseReferralBackgroundModal()"
                                        aria-label="Edit referral and background"
                                        title="Edit referral and background"
                                    >
                                        <x-physio.icon name="pencil" class="pcd-icon pcd-icon--sm" aria-hidden="true" />
                                    </button>
                                @endunless
                                <button
                                    type="button"
                                    class="pcd-case-block__view"
                                    x-on:click="openCaseTextPreview('Activities', {{ \Illuminate\Support\Js::from($activitiesDisplay !== '' ? $activitiesDisplay : 'No activities details') }})"
                                    aria-label="View full activities"
                                    title="View full activities"
                                >
                                    <x-physio.icon name="eye" class="pcd-icon pcd-icon--sm" aria-hidden="true" />
                                </button>
                            </div>
                        </div>
                        <p class="pcd-case-block__body pcd-case-block__body--pre {{ $activitiesDisplay !== '' ? '' : 'is-empty' }}">{{ $activitiesDisplay !== '' ? $activitiesDisplay : 'No activities details' }}</p>
                    </div>
                </div>
            </div>
        </div>
    </section>

    @include('filament.physio.patients.partials.discharge-summary-card', ['case' => $case])

    <div class="pcd-card pcd-card--table pcd-section-card pcd-sessions-shell" aria-labelledby="pcd-sessions-heading">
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
                @if ($sessions->isEmpty())
                    <div class="pcd-empty-cell py-10 text-center">
                        <p class="pcd-empty-title">No sessions yet.</p>
                        <p class="pcd-empty-sub">Add the first session to start tracking progress.</p>
                    </div>
                @else
                    @once
                        <script>
                            window.pcdSessionsInteractive = function (initiallyOpen) {
                                const reduceMotion = () => window.matchMedia('(prefers-reduced-motion: reduce)').matches;
                                const wait = (ms) => new Promise((resolve) => setTimeout(resolve, reduceMotion() ? 0 : ms));

                                return {
                                    panelVisible: Boolean(initiallyOpen),
                                    busy: false,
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
                                        this.$nextTick(() => {
                                            const el = this.$refs.track?.querySelector('[data-session-id="' + id + '"]');
                                            el?.scrollIntoView({
                                                behavior: reduceMotion() ? 'auto' : 'smooth',
                                                inline: 'nearest',
                                                block: 'nearest',
                                            });
                                        });
                                    },
                                    async toggleSession(id) {
                                        if (this.busy || ! id) {
                                            return;
                                        }

                                        this.busy = true;
                                        const current = Number(this.$wire.selectedSessionId || 0);

                                        try {
                                            if (current === id) {
                                                this.panelVisible = false;
                                                await wait(200);
                                                await this.$wire.selectSession(id);

                                                return;
                                            }

                                            if (current) {
                                                this.panelVisible = false;
                                                await wait(200);
                                            }

                                            await this.$wire.selectSession(id);
                                            await this.$nextTick();
                                            this.panelVisible = true;
                                            this.scrollToSession(id);
                                        } finally {
                                            this.busy = false;
                                        }
                                    },
                                    init() {
                                        this.$wire.$watch('selectedSessionId', async (id, oldId) => {
                                            if (this.busy) {
                                                return;
                                            }

                                            const next = id ? Number(id) : 0;
                                            const prev = oldId ? Number(oldId) : 0;

                                            if (! next) {
                                                this.panelVisible = false;

                                                return;
                                            }

                                            if (next === prev) {
                                                return;
                                            }

                                            if (prev) {
                                                this.panelVisible = false;
                                                await wait(180);
                                                await this.$nextTick();
                                                this.panelVisible = true;
                                            } else {
                                                await this.$nextTick();
                                                this.panelVisible = true;
                                            }

                                            this.scrollToSession(next);
                                        });
                                    },
                                };
                            };
                        </script>
                    @endonce

                    <div
                        class="pcd-sessions-interactive"
                        x-data="pcdSessionsInteractive({{ $selectedSessionId ? 'true' : 'false' }})"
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
                                        data-session-id="{{ $session->id }}"
                                        role="tab"
                                        aria-selected="{{ $selectedSessionId === (int) $session->id ? 'true' : 'false' }}"
                                        class="pcd-session-card{{ $selectedSessionId === (int) $session->id ? ' pcd-session-card--active' : '' }}"
                                        x-bind:disabled="busy"
                                        x-on:click="toggleSession({{ (int) $session->id }})"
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

                        <div
                            class="pcd-session-panel-frame"
                            x-show="panelVisible"
                            x-cloak
                            x-transition:enter="pcd-sp-enter"
                            x-transition:enter-start="pcd-sp-enter-start"
                            x-transition:enter-end="pcd-sp-enter-end"
                            x-transition:leave="pcd-sp-leave"
                            x-transition:leave-start="pcd-sp-leave-start"
                            x-transition:leave-end="pcd-sp-leave-end"
                        >
                            @if ($selectedSessionId)
                                <div class="pcd-session-panel-body tl-loading-section-anchor tl-loading-section-anchor--min">
                                    <x-loading.section-overlay
                                        variant="spinner"
                                        message="Loading session…"
                                        wire:loading.flex
                                        wire:target="selectSession"
                                    />

                                    <livewire:app.filament.physio.patients.livewire.case-session-panel
                                        :patient-id="$patientId"
                                        :case-id="$caseId"
                                        :session-id="$selectedSessionId"
                                        :key="'session-'.$selectedSessionId"
                                    />
                                </div>
                            @endif
                        </div>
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

                <div class="pcd-modal-field pcd-session-payment">
                    <label class="pcd-session-payment__toggle">
                        <input
                            type="checkbox"
                            wire:model.live="sessionForm_paymentEnabled"
                            class="pcd-session-payment__checkbox"
                        >
                        <span>Patient paid for this session</span>
                    </label>

                    @if ($sessionForm_paymentEnabled)
                        <div class="pcd-session-payment__fields">
                            <div class="pcd-modal-row2">
                                <div>
                                    <label class="pcd-label" for="pcd-session-payment-amount">
                                        Amount ({{ $this->therapistCurrencySymbol() }}) <span class="pcd-req">*</span>
                                    </label>
                                    <input
                                        id="pcd-session-payment-amount"
                                        class="pcd-input @error('sessionForm_paymentAmount') is-invalid @enderror"
                                        type="number"
                                        step="0.01"
                                        min="0.01"
                                        wire:model="sessionForm_paymentAmount"
                                        placeholder="0.00"
                                    >
                                    @error('sessionForm_paymentAmount')
                                        <p class="pcd-field-error">{{ $message }}</p>
                                    @enderror
                                </div>
                                <div>
                                    <label class="pcd-label" for="pcd-session-payment-date">
                                        Date <span class="pcd-req">*</span>
                                    </label>
                                    <input
                                        id="pcd-session-payment-date"
                                        class="pcd-input @error('sessionForm_paymentDate') is-invalid @enderror"
                                        type="date"
                                        wire:model.live="sessionForm_paymentDate"
                                    >
                                    @error('sessionForm_paymentDate')
                                        <p class="pcd-field-error">{{ $message }}</p>
                                    @enderror
                                </div>
                            </div>
                            <div class="pcd-session-payment__category">
                                <span class="pcd-label">Category</span>
                                <span class="pcd-session-payment__badge" aria-label="Category: Session Fees">Session Fees</span>
                            </div>
                        </div>
                    @endif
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
                        <div style="font-size:13px;color:#6b7280;">This action cannot be undone</div>
                    </div>
                </div>

                <p style="font-size:13px;color:#374151;margin-bottom:20px;line-height:1.6;">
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
                        style="padding:8px 20px;border:1px solid #e5e7eb;border-radius:8px;background:#fff;color:#374151;font-size:13px;cursor:pointer;"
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

    @include('filament.physio.patients.partials.edit-case-referral-background-modal')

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

</div>
</x-filament::page>
