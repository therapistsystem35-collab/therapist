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
  href="{{ asset('css/filament/Physio/Patient/assigned-templates.css') }}?v={{ filemtime(public_path('css/filament/Physio/Patient/assigned-templates.css')) }}">
<link rel="stylesheet"
  href="{{ asset('css/filament/Physio/Patient/template-fillout.css') }}?v={{ filemtime(public_path('css/filament/Physio/Patient/template-fillout.css')) }}">
<link rel="stylesheet"
  href="{{ asset('css/filament/Physio/Patient/painMap.css') }}?v={{ filemtime(public_path('css/filament/Physio/Patient/painMap.css')) }}">
@endpush

@include('filament.physio.patients.partials.fill-template-modal-store')

<div
    class="case-detail-page p-4! md:px-8! md:py-4!"
    x-data="{
        caseExportSubmitting: false,
        closeCaseModalOpen: false,
        closeCaseSubmitting: false,
        assignTemplateModalOpen: false,
        assignTemplateSubmitting: false,
        removeAssignedTemplateModalOpen: false,
        removeAssignedTemplateSubmitting: false,
        submitCaseExport() {
            this.caseExportSubmitting = true;
            setTimeout(() => { this.caseExportSubmitting = false }, 6000);
        },
    }"
    x-on:close-close-case-modal.window="closeCaseModalOpen = false; closeCaseSubmitting = false"
    x-on:close-assign-template-modal.window="assignTemplateModalOpen = false"
    x-on:open-remove-assigned-template-modal.window="removeAssignedTemplateModalOpen = true"
    x-on:close-remove-assigned-template-modal.window="removeAssignedTemplateModalOpen = false; removeAssignedTemplateSubmitting = false"
    x-on:open-fill-template-modal.window="$nextTick(() => { $store.fillTemplateModal.open = true })"
    x-on:close-fill-template-modal.window="$store.fillTemplateModal.open = false"
    x-effect="document.body.style.overflow = (closeCaseModalOpen || assignTemplateModalOpen || removeAssignedTemplateModalOpen || ($store.fillTemplateModal && $store.fillTemplateModal.open)) ? 'hidden' : ''"
    @scroll-to-case-info.window="$nextTick(() => document.getElementById('case-info-section')?.scrollIntoView({ behavior: 'smooth', block: 'start' }))"
>

    <x-ui.breadcrumb :items="$this->getPageBreadcrumbItems()" truncate />

    @if ($isCaseClosed)
        @include('filament.physio.patients.partials.case-closed-notice')
    @endif

    <header class="pcd-page-header">
        <h1 class="pcd-page-title text-xl! md:text-2xl!">{{ $case->title ?? 'Case Detail' }}</h1>

        <div class="pcd-header-actions flex-col! md:flex-row! w-full md:w-auto">
            @unless ($isCaseClosed)
            <button
                type="button"
                class="pcd-btn pcd-btn--secondary pcd-btn--secondary-blue pcd-btn--section-edit w-full! md:w-auto!"
                wire:click="editCaseInfo"
            >
                <x-physio.icon name="pencil" class="pcd-icon pcd-icon--sm" aria-hidden="true" />
                <span class="pcd-btn__label">Edit Case</span>
            </button>
            @endunless

            <form
                method="GET"
                action="{{ route('filament.physio.exports.case-report') }}"
                x-on:submit="submitCaseExport()"
                class="w-full! md:w-auto!"
            >
                <input type="hidden" name="patient_id" value="{{ $encryptedPatientId }}">
                <input type="hidden" name="case_id" value="{{ $encryptedCaseId }}">
                <input type="hidden" name="sections[]" value="cases">
                <button
                    type="submit"
                    x-bind:disabled="caseExportSubmitting"
                    class="pcd-btn pcd-btn--secondary pcd-btn--secondary-sky pcd-btn--section-edit w-full! md:w-auto!"
                >
                    <x-physio.icon name="download" class="pcd-icon pcd-icon--sm" aria-hidden="true" />
                    <span class="pcd-btn__label">
                        <x-loading.busy-button alpine-busy="caseExportSubmitting" idle-label="Export case" busy-label="Exporting…" />
                    </span>
                </button>
            </form>

            @if ($case->status !== 'closed')
                <button
                    type="button"
                    class="pcd-btn pcd-btn--secondary pcd-btn--secondary-amber pcd-btn--section-edit w-full! md:w-auto!"
                    x-on:click="closeCaseModalOpen = true; $wire.openCloseCaseModal()"
                >
                    <x-physio.icon name="archive-box" class="pcd-icon pcd-icon--sm" aria-hidden="true" />
                    <span class="pcd-btn__label">Close Case</span>
                </button>
            @else
                <button type="button"
                        class="pcd-btn pcd-btn--secondary pcd-btn--secondary-green pcd-btn--section-edit w-full! md:w-auto!"
                        wire:click="reopenCase"
                        wire:loading.attr="disabled"
                        wire:target="reopenCase">
                    <x-physio.icon name="arrow-path" class="pcd-icon pcd-icon--sm" wire:loading.remove wire:target="reopenCase" aria-hidden="true" />
                    <span class="pcd-btn__label">
                        <x-loading.busy-button wire-target="reopenCase" idle-label="Reopen Case" busy-label="Reopening…" />
                    </span>
                </button>
            @endif

            @unless ($isCaseClosed)
            <button
                type="button"
                wire:click="openDeleteCaseModal"
                class="pcd-btn pcd-btn--secondary pcd-btn--secondary-red pcd-btn--section-edit w-full! md:w-auto!"
            >
                <x-physio.icon name="trash" class="pcd-icon pcd-icon--sm" aria-hidden="true" />
                <span class="pcd-btn__label">Delete Case</span>
            </button>
            @endunless
        </div>
    </header>

    <div class="cd-page-stack">

    @php
        $caseHasAssessment = \App\Domains\Templates\Support\PhysicalExamSystemTemplates::isCompleted($this->assignedTemplates);

        $caseSeverityLabel = match ($case->severity) {
            'severe' => 'Severe',
            'moderate' => 'Moderate',
            'mild' => 'Mild',
            default => null,
        };
    @endphp

    {{-- ═══ CASE INFO + PAIN MAP ═══ --}}
    <div class="pcd-case-info-row">
        <div id="case-info-section" class="pcd-card pcd-case-info">
            <p class="pcd-section-label pcd-case-info__title">Case Info</p>

            @if (! $editingCaseInfo)
                <div class="pcd-case-info-grid">
                    <div class="pcd-case-info-field">
                        <p class="pcd-info-k">Status</p>
                        <div class="pcd-case-meta-readonly__value">
                            @if ($case->status === 'active')
                                <span class="pcd-badge pcd-badge--status-active">
                                    <span class="pcd-badge__dot pcd-badge__dot--green"></span>
                                    Active
                                </span>
                            @elseif ($case->status === 'on_hold')
                                <span class="pcd-badge pcd-badge--status-hold">
                                    <span class="pcd-badge__dot pcd-badge__dot--amber"></span>
                                    On Hold
                                </span>
                            @else
                                <span class="pcd-badge pcd-badge--status-closed">
                                    <span class="pcd-badge__dot pcd-badge__dot--gray"></span>
                                    Closed
                                </span>
                            @endif
                        </div>
                    </div>
                    <div class="pcd-case-info-field">
                        <p class="pcd-info-k">Body area</p>
                        <p class="pcd-info-v">{{ $case->body_area ?: '—' }}</p>
                    </div>
                    <div class="pcd-case-info-field">
                        <p class="pcd-info-k">Severity</p>
                        <p class="pcd-info-v {{ $caseSeverityLabel ? '' : 'pcd-info-v--muted' }}">{{ $caseSeverityLabel ?? '—' }}</p>
                    </div>
                    <div class="pcd-case-info-field">
                        <p class="pcd-info-k">Case type</p>
                        <p class="pcd-info-v">{{ $case->injury_type ?? '—' }}</p>
                    </div>
                    <div class="pcd-case-info-field">
                        <p class="pcd-info-k">Cause</p>
                        <p class="pcd-info-v">{{ $case->cause ?? '—' }}</p>
                    </div>
                    <div class="pcd-case-info-field pcd-case-info-field--stacked">
                        <div>
                            <p class="pcd-info-k">Diagnosis</p>
                            @if (blank($case->diagnose))
                                <p class="pcd-info-v pcd-info-v--muted">—</p>
                                @if (! $caseHasAssessment)
                                    <p class="pcd-case-info-hint">Assign and fill a physical examination template first, then write the diagnosis here.</p>
                                @endif
                            @else
                                <p class="pcd-info-v pcd-info-v--pre">{{ $case->diagnose }}</p>
                            @endif
                        </div>
                        <div>
                            <p class="pcd-info-k">Timeline</p>
                            <p class="pcd-info-v pcd-info-v--compact">
                                {{ $case->injury_date?->format('M d, Y') ?? '—' }}
                                @if ($case->end_date)
                                    → {{ $case->end_date->format('M d, Y') }}
                                @else
                                    · <span class="pcd-meta-line__ongoing">Ongoing</span>
                                @endif
                            </p>
                        </div>
                    </div>
                    <div class="pcd-case-info-field pcd-case-info-field--wide">
                        <p class="pcd-info-k">Notes</p>
                        <p class="pcd-info-v pcd-info-v--pre">{{ $case->notes ?? '—' }}</p>
                    </div>
                    <div class="pcd-case-info-field pcd-case-info-field--wide">
                        <p class="pcd-info-k">Discharge Summary</p>
                        <p class="pcd-info-v pcd-info-v--pre">{{ $case->discharge_summary ?? '—' }}</p>
                    </div>
                </div>
            @else
            <div class="pcd-case-info-grid pcd-case-info-grid--readonly">
                <div class="pcd-case-info-field">
                    <p class="pcd-info-k">Status</p>
                    <div class="pcd-case-meta-readonly__value">
                        @if ($case->status === 'active')
                            <span class="pcd-badge pcd-badge--status-active">
                                <span class="pcd-badge__dot pcd-badge__dot--green"></span>
                                Active
                            </span>
                        @elseif ($case->status === 'on_hold')
                            <span class="pcd-badge pcd-badge--status-hold">
                                <span class="pcd-badge__dot pcd-badge__dot--amber"></span>
                                On Hold
                            </span>
                        @else
                            <span class="pcd-badge pcd-badge--status-closed">
                                <span class="pcd-badge__dot pcd-badge__dot--gray"></span>
                                Closed
                            </span>
                        @endif
                    </div>
                </div>
                <div class="pcd-case-info-field">
                    <p class="pcd-info-k">Body area</p>
                    <p class="pcd-info-v">{{ $case->body_area ?: '—' }}</p>
                </div>
                <div class="pcd-case-info-field">
                    <p class="pcd-info-k">Severity</p>
                    <p class="pcd-info-v {{ $caseSeverityLabel ? '' : 'pcd-info-v--muted' }}">{{ $caseSeverityLabel ?? '—' }}</p>
                </div>
            </div>

            <div class="pcd-case-info-grid pcd-case-info-grid--edit">
                <div class="pcd-case-info-field">
                    <label class="pcd-label pcd-label--compact" for="pcd-case-injury-type">Case type</label>
                    <input id="pcd-case-injury-type" class="pcd-input pcd-input--compact" type="text" wire:model="caseEdit_injury_type" placeholder="e.g. Sports injury">
                </div>
                <div class="pcd-case-info-field">
                    <label class="pcd-label pcd-label--compact" for="pcd-case-cause">Cause</label>
                    <input id="pcd-case-cause" class="pcd-input pcd-input--compact" type="text" wire:model="caseEdit_cause" placeholder="e.g. Fall, accident...">
                </div>
                <div class="pcd-case-info-field pcd-case-info-field--stacked">
                    <div>
                        <label class="pcd-label pcd-label--compact" for="pcd-case-diagnose">Diagnosis</label>
                        <textarea id="pcd-case-diagnose" class="pcd-textarea pcd-textarea--compact" wire:model="caseEdit_diagnose" rows="2" placeholder="Write the diagnosis after completing the physical assessment…"></textarea>
                    </div>
                    <div>
                        <p class="pcd-info-k">Timeline</p>
                        <p class="pcd-info-v pcd-info-v--compact">
                            {{ $case->injury_date?->format('M d, Y') ?? '—' }}
                            @if ($case->end_date)
                                → {{ $case->end_date->format('M d, Y') }}
                            @else
                                · <span class="pcd-meta-line__ongoing">Ongoing</span>
                            @endif
                        </p>
                    </div>
                </div>
                <div class="pcd-case-info-field pcd-case-info-field--wide">
                    <label class="pcd-label pcd-label--compact" for="pcd-case-notes">Notes</label>
                    <textarea id="pcd-case-notes" class="pcd-textarea pcd-textarea--compact" wire:model="caseEdit_notes" rows="2"></textarea>
                </div>
                <div class="pcd-case-info-field pcd-case-info-field--wide">
                    <label class="pcd-label pcd-label--compact" for="pcd-case-discharge-summary">Discharge Summary</label>
                    <textarea id="pcd-case-discharge-summary" class="pcd-textarea pcd-textarea--compact" wire:model="caseEdit_discharge_summary" rows="2"></textarea>
                </div>
            </div>

            <div class="pcd-form-actions pcd-form-actions--compact flex-col-reverse! md:flex-row!">
                <button type="button" class="pcd-btn pcd-btn--ghost w-full! md:w-auto! min-h-[44px] md:min-h-0" wire:click="cancelCaseInfo">Cancel</button>
                <button type="button"
                        class="pcd-btn pcd-btn--primary w-full! md:w-auto! min-h-[44px] md:min-h-0"
                        wire:click="saveCaseInfo"
                        wire:loading.attr="disabled"
                        wire:target="saveCaseInfo">
                    <x-loading.busy-button wire-target="saveCaseInfo" idle-label="Save changes" busy-label="Saving…" />
                </button>
            </div>
        @endif
        </div>

        @unless ($editingCaseInfo)
            <div class="pcd-pain-map-panel pcd-card">
                <p class="pcd-pain-map-panel__label">Pain map</p>
                @include('filament.physio.patients.partials.pain-map-thumbnail', ['case' => $case])
            </div>
        @endunless
    </div>

    @include('filament.physio.patients.partials.discharge-summary-card', ['case' => $case])

    <div class="pcd-card pcd-card--table">
        <div class="pcd-card__toolbar">
            <p class="pcd-section-label">Sessions</p>
            <div style="display:flex;align-items:center;gap:12px;flex-wrap:wrap;justify-content:flex-end">
                @if ($case->status !== 'closed')
                    <button type="button" class="pcd-btn pcd-btn--secondary pcd-btn--secondary-blue pcd-btn--section-edit" wire:click="openSessionModal">
                        <x-physio.icon name="plus" class="pcd-icon pcd-icon--sm" aria-hidden="true" />
                        <span class="pcd-btn__label">New Session</span>
                    </button>
                @endif
            </div>
        </div>

        <table class="pcd-table hidden md:table">
            <thead>
                <tr>
                    <th class="pcd-table__th pcd-table__th--num">#</th>
                    <th class="pcd-table__th">Date</th>
                    <th class="pcd-table__th hidden xl:table-cell">Duration</th>
                    <th class="pcd-table__th">Pain</th>
                    <th class="pcd-table__th">Progression</th>
                    <th class="pcd-table__th">Notes</th>
                    <th class="pcd-table__th pcd-table__th--action"></th>
                </tr>
            </thead>
            <tbody>
                @forelse ($sessions as $index => $session)
                    <tr class="pcd-table__row">
                        <td class="pcd-table__td pcd-table__td--muted-num">{{ $session->case_ordinal }}</td>
                        <td class="pcd-table__td pcd-table__td--strong">{{ $session->session_date?->format('M d, Y') ?? '—' }}</td>
                        <td class="pcd-table__td hidden xl:table-cell">{{ $session->duration_minutes ? $session->duration_minutes . ' min' : '—' }}</td>
                        <td class="pcd-table__td">
                            @if ($session->pain_level_before !== null || $session->pain_level_after !== null)
                                @php
                                    $pre = $session->pain_level_before;
                                    $post = $session->pain_level_after;
                                    $painColor = static fn (?int $v): string => $v === null ? '#9ca3af' : ($v <= 3 ? '#16a34a' : ($v <= 6 ? '#d97706' : '#dc2626'));
                                @endphp
                                <span style="display:inline-flex;align-items:center;gap:4px;font-size:13px;">
                                    <span style="color:{{ $painColor($pre) }};font-weight:500;">{{ $pre ?? '—' }}</span>
                                    <span style="color:#9ca3af;">→</span>
                                    <span style="color:{{ $painColor($post) }};font-weight:500;">{{ $post ?? '—' }}</span>
                                    @if ($pre !== null && $post !== null)
                                        @if ($post < $pre)
                                            <span style="color:#16a34a;font-weight:600;">↓</span>
                                        @elseif ($post > $pre)
                                            <span style="color:#dc2626;font-weight:600;">↑</span>
                                        @else
                                            <span style="color:#9ca3af;">→</span>
                                        @endif
                                    @endif
                                </span>
                            @else
                                <span class="pcd-dash">—</span>
                            @endif
                        </td>
                        <td class="pcd-table__td">
                            {{ $session->progression_evaluation ? Str::limit($session->progression_evaluation, 40) : '—' }}
                        </td>
                        <td class="pcd-table__td">
                            {{ $session->notes ? Str::limit($session->notes, 40) : '—' }}
                        </td>
                        <td class="pcd-table__td pcd-table__td--right">
                            <a
                                class="pcd-btn-view"
                                href="{{ \Filament\Facades\Filament::getUrl() }}/patients/session?patient_id=@eid($patient->id)&case_id=@eid($case->id)&session_id=@eid($session->id)"
                            >View</a>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td class="pcd-empty-cell" colspan="7">
                            <p class="pcd-empty-title">No sessions yet.</p>
                            <p class="pcd-empty-sub">Add the first session to start tracking progress.</p>
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>

        {{-- Mobile session card list — replaces sessions table below md. --}}
        <div class="block md:hidden divide-y divide-gray-100">
            @forelse ($sessions as $index => $session)
                <div wire:key="session-card-{{ $session->id }}" class="p-4 flex flex-col gap-2">
                    <div class="flex items-start justify-between gap-3">
                        <div class="flex-1 min-w-0">
                            <p class="text-sm font-medium text-gray-900">{{ $session->session_date?->format('M d, Y') ?? '—' }}</p>
                            @if ($session->duration_minutes)
                                <p class="text-xs text-gray-500 mt-0.5">{{ $session->duration_minutes }} min</p>
                            @endif
                        </div>
                        @if ($session->pain_level_before !== null && $session->pain_level_after !== null)
                            <span class="flex-shrink-0 inline-flex items-center text-xs font-medium px-2.5 py-1 rounded-full {{ $session->pain_level_after < $session->pain_level_before ? 'text-green-700 bg-green-50' : ($session->pain_level_after > $session->pain_level_before ? 'text-red-700 bg-red-50' : 'text-gray-700 bg-gray-100') }}">
                                Pain: {{ $session->pain_level_before }} → {{ $session->pain_level_after }}
                                {{ $session->pain_level_after < $session->pain_level_before ? '↓' : ($session->pain_level_after > $session->pain_level_before ? '↑' : '') }}
                            </span>
                        @endif
                    </div>
                    @if ($session->progression_evaluation || $session->notes)
                        <p class="text-xs text-gray-600">
                            {{ $session->progression_evaluation ? \Illuminate\Support\Str::limit($session->progression_evaluation, 60) : '' }}
                            @if ($session->notes)
                                @if ($session->progression_evaluation) · @endif
                                {{ \Illuminate\Support\Str::limit($session->notes, 60) }}
                            @endif
                        </p>
                    @endif
                    <a class="w-full text-center inline-flex items-center justify-center min-h-[44px] text-sm font-medium rounded-lg border bg-white" style="color:#185FA5; border-color:#B5D4F4;"
                       href="{{ \Filament\Facades\Filament::getUrl() }}/patients/session?patient_id=@eid($patient->id)&case_id=@eid($case->id)&session_id=@eid($session->id)">
                        View
                    </a>
                </div>
            @empty
                <div class="p-6 text-center">
                    <p class="text-sm font-medium text-gray-500 mb-1">No sessions recorded yet.</p>
                    <p class="text-xs text-gray-400">Click + New Session to log the first session.</p>
                </div>
            @endforelse
        </div>
    </div>

    @include('filament.physio.patients.partials.assigned-templates-section')

    <div class="pcd-card pcd-card--table pcd-documents-card">
      <div class="pcd-card__toolbar pcd-documents-card__toolbar">
        <p class="pcd-section-label">Documents</p>
        @unless ($isCaseClosed)
        <button wire:click="openDocumentUpload"
          x-show="! $wire.showDocumentUpload"
          x-cloak
          type="button"
          class="pcd-btn pcd-btn--secondary pcd-btn--secondary-blue pcd-btn--section-edit">
          <x-physio.icon name="upload" class="pcd-icon pcd-icon--sm" aria-hidden="true" />
          <span class="pcd-btn__label">Upload</span>
        </button>
        @endunless
      </div>

      {{-- U3: upload panel visibility now lives in Alpine; the Livewire --}}
      {{-- $showDocumentUpload boolean is still the single source of truth. --}}
      <div x-show="$wire.showDocumentUpload"
           x-cloak
           class="pcd-documents-upload">
        <div class="pcd-documents-upload__grid">
          <div>
            <x-loading.upload-progress>
              <label class="pcd-label">
                File <span class="pcd-req">*</span>
              </label>

              <input type="file"
                     wire:model="caseUploadFile"
                     accept=".pdf,.jpg,.jpeg,.png,.webp"
                     class="pcd-input pcd-input--file">

              @error('caseUploadFile')
                <p class="pcd-field-error">{{ $message }}</p>
              @enderror

              <p class="pcd-field-hint">PDF, JPG, PNG — max 25MB</p>
            </x-loading.upload-progress>
          </div>
          <div>
            <label class="pcd-label">Category</label>
            <select wire:model="caseUploadCategory" class="pcd-input">
              <option value="">— Select —</option>
              <option value="X-ray">X-ray</option>
              <option value="MRI / CT scan">MRI / CT scan</option>
              <option value="Lab result">Lab result</option>
              <option value="Referral letter">Referral letter</option>
              <option value="Insurance document">Insurance document</option>
              <option value="Consent form">Consent form</option>
              <option value="Progress report">Progress report</option>
              <option value="Other">Other</option>
            </select>
          </div>
        </div>
        <div class="pcd-documents-upload__actions">
          <button type="button" wire:click="cancelDocumentUpload" class="pcd-btn pcd-btn--ghost">
            Cancel
          </button>
          <button type="button"
                  wire:click="uploadCaseDocument"
                  wire:loading.attr="disabled"
                  wire:target="uploadCaseDocument"
                  class="pcd-btn pcd-btn--primary-sm">
            <x-loading.busy-button wire-target="uploadCaseDocument" idle-label="Upload" busy-label="Uploading…" />
          </button>
        </div>
      </div>

      @if($case->documents->count() > 0)
      <table class="pcd-table pcd-table--docs hidden md:table">
        <thead>
          <tr>
            <th class="pcd-table__th pcd-table__th--file">File</th>
            <th class="pcd-table__th pcd-table__th--category">Category</th>
            <th class="pcd-table__th pcd-table__th--type">Type</th>
            <th class="pcd-table__th pcd-table__th--size">Size</th>
            <th class="pcd-table__th pcd-table__th--date">Date</th>
            <th class="pcd-table__th pcd-table__th--action">Actions</th>
          </tr>
        </thead>
        <tbody>
          @foreach($case->documents as $document)

            @if($deletingDocumentId === $document->id)
            <tr class="pcd-table__row pcd-table__row--danger">
              <td colspan="5" class="pcd-table__td">
                <p class="pcd-docs-delete-prompt">
                  Delete <strong>{{ $document->file_name ?? 'Document' }}</strong>?
                </p>
              </td>
              <td class="pcd-table__td pcd-table__td--right">
                <div class="pcd-row-actions">
                  <button type="button"
                          wire:click="deleteCaseDocument"
                          wire:loading.attr="disabled"
                          wire:target="deleteCaseDocument"
                          class="pcd-btn pcd-btn--danger-solid pcd-btn--compact">
                    <x-loading.busy-button wire-target="deleteCaseDocument" idle-label="Delete" busy-label="Deleting…" />
                  </button>
                  <button type="button" wire:click="cancelDeleteDocument" class="pcd-btn pcd-btn--ghost pcd-btn--compact">
                    Cancel
                  </button>
                </div>
              </td>
            </tr>

            @else
            @php
                $documentFileName = (string) ($document->file_name ?? 'Document');
                $documentFileType = strtoupper((string) ($document->file_type ?: pathinfo($documentFileName, PATHINFO_EXTENSION) ?: '—'));
            @endphp
            <tr class="pcd-table__row">
              <td class="pcd-table__td pcd-table__td--truncate">
                <span class="pcd-table__truncate pcd-table__truncate--file" title="{{ $documentFileName }}">
                  {{ Str::limit($documentFileName, 24) }}
                </span>
              </td>
              <td class="pcd-table__td pcd-table__td--truncate">
                <span class="pcd-table__truncate" title="{{ $document->category ?? '—' }}">
                  {{ $document->category ?? '—' }}
                </span>
              </td>
              <td class="pcd-table__td pcd-table__td--type">
                {{ $documentFileType }}
              </td>
              <td class="pcd-table__td pcd-table__td--size">
                {{ $document->displayFileSize() }}
              </td>
              <td class="pcd-table__td pcd-table__td--nowrap">
                {{ $document->created_at->format('M d, Y') }}
              </td>
              <td class="pcd-table__td pcd-table__td--right">
                <div class="pcd-row-actions">
                  <button type="button"
                          wire:click="downloadCaseDocument('{{ \App\Core\Support\EncryptedId::encode($document->id) }}')"
                          class="pcd-icon-btn pcd-icon-btn--download"
                          aria-label="Download {{ $document->file_name ?? 'document' }}"
                          title="Download">
                    <x-physio.icon name="download" class="pcd-icon" aria-hidden="true" />
                  </button>
                  @unless ($isCaseClosed)
                  <button type="button"
                          wire:click="confirmDeleteDocument({{ $document->id }})"
                          class="pcd-icon-btn pcd-icon-btn--danger"
                          aria-label="Delete {{ $document->file_name ?? 'document' }}"
                          title="Delete">
                    <x-physio.icon name="trash" class="pcd-icon" aria-hidden="true" />
                  </button>
                  @endunless
                </div>
              </td>
            </tr>
            @endif

          @endforeach
        </tbody>
      </table>

      {{-- Mobile card list for case documents (< md breakpoint). --}}
      <div class="block md:hidden pcd-documents-mobile">
        @foreach($case->documents as $document)
          @if($deletingDocumentId === $document->id)
            <div class="pcd-documents-mobile__item pcd-documents-mobile__item--danger">
              <p class="pcd-docs-delete-prompt">Delete <strong>{{ $document->file_name ?? 'Document' }}</strong>?</p>
              <div class="pcd-row-actions pcd-row-actions--stretch">
                <button type="button"
                        wire:click="deleteCaseDocument"
                        wire:loading.attr="disabled"
                        wire:target="deleteCaseDocument"
                        class="pcd-btn pcd-btn--danger-solid pcd-btn--compact flex-1! min-h-[44px]!">
                  <x-loading.busy-button wire-target="deleteCaseDocument" idle-label="Delete" busy-label="Deleting…" />
                </button>
                <button type="button" wire:click="cancelDeleteDocument" class="pcd-btn pcd-btn--ghost pcd-btn--compact flex-1! min-h-[44px]!">
                  Cancel
                </button>
              </div>
            </div>
          @else
            <div class="pcd-documents-mobile__item">
              <div class="pcd-documents-mobile__main">
                <x-physio.icon name="document" class="pcd-icon pcd-icon--md pcd-documents-mobile__icon" aria-hidden="true" />
                <div class="pcd-documents-mobile__copy min-w-0">
                  <p class="pcd-documents-mobile__name" title="{{ $document->file_name ?? 'Document' }}">
                    {{ Str::limit($document->file_name ?? 'Document', 24) }}
                  </p>
                  <div class="pcd-documents-mobile__meta">
                    @if($document->category)
                      <span class="pcd-documents-mobile__category" title="{{ $document->category }}">{{ $document->category }}</span>
                    @endif
                    <span class="pcd-documents-mobile__type">{{ strtoupper((string) ($document->file_type ?: pathinfo((string) ($document->file_name ?? ''), PATHINFO_EXTENSION) ?: '—')) }}</span>
                    <span class="pcd-documents-mobile__size">{{ $document->displayFileSize() }}</span>
                    <span class="pcd-documents-mobile__date">{{ $document->created_at->format('M d, Y') }}</span>
                  </div>
                </div>
              </div>
              <div class="pcd-row-actions">
                <button type="button"
                        wire:click="downloadCaseDocument('{{ \App\Core\Support\EncryptedId::encode($document->id) }}')"
                        class="pcd-icon-btn pcd-icon-btn--download min-h-[44px]! min-w-[44px]!"
                        aria-label="Download {{ $document->file_name ?? 'document' }}"
                        title="Download">
                  <x-physio.icon name="download" class="pcd-icon" aria-hidden="true" />
                </button>
                @unless ($isCaseClosed)
                <button type="button"
                        wire:click="confirmDeleteDocument({{ $document->id }})"
                        class="pcd-icon-btn pcd-icon-btn--danger min-h-[44px]! min-w-[44px]!"
                        aria-label="Delete {{ $document->file_name ?? 'document' }}"
                        title="Delete">
                  <x-physio.icon name="trash" class="pcd-icon" aria-hidden="true" />
                </button>
                @endunless
              </div>
            </div>
          @endif
        @endforeach
      </div>

      @else
        <p x-show="! $wire.showDocumentUpload"
           x-cloak
           class="pcd-docs-empty">
          No documents uploaded yet.
        </p>
      @endif

    </div>

    </div>{{-- end .cd-page-stack --}}

    {{-- Mount only while open so Livewire binds wire:click / wire:model on  --}}
    {{-- the teleported tree (always-on + x-teleport leaves actions dead).  --}}
    @if ($showSessionModal)
    <template x-teleport="body">
        <div
            class="tl-modal-overlay is-open"
            wire:click.self="closeSessionModal"
        >
            <div class="pcd-modal-dialog mx-4 md:mx-0 p-5! md:p-8!" style="position: relative; z-index: 10000;" wire:click.stop>
                <div class="pcd-modal-header">
                    <div>
                        <p class="pcd-modal-kicker">New Session</p>
                        <p class="pcd-modal-title">Log Session</p>
                    </div>
                    <button type="button" class="pcd-modal-close" wire:click="closeSessionModal" aria-label="Close">
                        <x-physio.icon name="x-mark" class="pcd-icon pcd-icon--md" aria-hidden="true" />
                    </button>
                </div>

                <div class="pcd-modal-field">
                    <label class="pcd-label" for="pcd-session-date">Session date <span class="pcd-req">*</span></label>
                    <input id="pcd-session-date" class="pcd-input" type="date" wire:model="sessionForm_date">
                    @error('sessionForm_date')
                        <p class="pcd-field-error">{{ $message }}</p>
                    @enderror
                </div>

                <div class="pcd-modal-row2">
                    <div>
                        <label class="pcd-label" for="pcd-session-duration">Duration (minutes)</label>
                        <input id="pcd-session-duration" class="pcd-input" type="number" wire:model="sessionForm_duration" min="1" max="480" placeholder="e.g. 45">
                    </div>
                    <div>
                        <label class="pcd-label" for="pcd-session-pain-before">Pain level before (0-10)</label>
                        <input id="pcd-session-pain-before" class="pcd-input" type="number" wire:model="sessionForm_pain_before" min="0" max="10" placeholder="0-10">
                    </div>
                </div>

                <div class="pcd-modal-row2">
                    <div>
                        <label class="pcd-label" for="pcd-session-pain-after">Pain level after (0-10)</label>
                        <input id="pcd-session-pain-after" class="pcd-input" type="number" wire:model="sessionForm_pain_after" min="0" max="10" placeholder="0-10">
                    </div>
                    <div>
                        <label class="pcd-label" for="pcd-session-progression">Progression evaluation</label>
                        <input id="pcd-session-progression" class="pcd-input" type="text" wire:model="sessionForm_progression" placeholder="e.g. Improving, stable...">
                    </div>
                </div>

                <div class="pcd-modal-field">
                    <label class="pcd-label" for="pcd-session-notes">Notes</label>
                    <textarea id="pcd-session-notes" class="pcd-textarea pcd-textarea--tall" wire:model="sessionForm_notes" rows="4" placeholder="Session notes, observations..."></textarea>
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
                                        class="pcd-input"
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
                                        class="pcd-input"
                                        type="date"
                                        wire:model="sessionForm_paymentDate"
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

                <div class="pcd-modal-footer flex-col-reverse! md:flex-row!">
                    <button type="button" class="pcd-btn pcd-btn--ghost w-full! md:w-auto! min-h-[44px] md:min-h-0" wire:click="closeSessionModal">Cancel</button>
                    <button type="button"
                            class="pcd-btn pcd-btn--primary w-full! md:w-auto! min-h-[44px] md:min-h-0"
                            wire:click="createSession"
                            wire:loading.attr="disabled"
                            wire:target="createSession">
                        <x-loading.busy-button wire-target="createSession" idle-label="Save Session" busy-label="Saving…" />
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
                        <div style="font-size:16px;font-weight:600;color:#111827;">Delete Case</div>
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

    @include('filament.physio.patients.partials.pain-map-modal', ['case' => $case])

    @if ($fillingEntryId)
        @include('filament.physio.patients.partials.fill-template-modal', ['case' => $case])
    @endif
</div>
</x-filament::page>
