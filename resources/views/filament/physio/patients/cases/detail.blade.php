<x-filament::page>
@include('filament.physio.patients._responsive-utils')
@php
    $patient = $this->patient;
    $case = $this->case;
    $sessions = $this->sessions;
@endphp
<link rel="stylesheet"
  href="{{ asset('css/filament/Physio/Patient/patientCaseDetail.css') }}?v={{ filemtime(public_path('css/filament/Physio/Patient/patientCaseDetail.css')) }}">
<link rel="stylesheet"
  href="{{ asset('css/filament/modal-overlay.css') }}?v={{ filemtime(public_path('css/filament/modal-overlay.css')) }}">
<link href="{{ asset('css/filament/form-modal.css') }}" rel="stylesheet">
<link
  rel="stylesheet"
  href="https://cdn.jsdelivr.net/npm/@tabler/icons-webfont@3.26.0/dist/tabler-icons.min.css"
>

<div
    class="case-detail-page p-4! md:px-8! md:py-4!"
    x-data="{
        toast: false,
        toastMsg: '',
        toastError: false,
        exportModalOpen: false,
        exportSubmitting: false,
        openExportModal() {
            if (this.exportSubmitting) return;
            this.exportModalOpen = true;
            $wire.resetExportForm();
        },
    }"
    x-on:close-export-modal.window="exportModalOpen = false; exportSubmitting = false"
    x-effect="document.body.style.overflow = exportModalOpen ? 'hidden' : ''"
    @notify.window="toastMsg = $event.detail.message; toastError = !!($event.detail.error || $event.detail.type === 'error'); toast = true;
      clearTimeout(window.__docToast);
      window.__docToast = setTimeout(() => toast = false, 3000)"
    @scroll-to-case-info.window="$nextTick(() => document.getElementById('case-info-section')?.scrollIntoView({ behavior: 'smooth', block: 'start' }))"
>
    <template x-teleport="body">
        <div
            x-show="toast"
            x-cloak
            x-transition:enter="transition ease-out duration-200"
            x-transition:enter-start="opacity-0 translate-y-1"
            x-transition:enter-end="opacity-100 translate-y-0"
            x-transition:leave="transition ease-in duration-150"
            x-transition:leave-start="opacity-100 translate-y-0"
            x-transition:leave-end="opacity-0 translate-y-1"
            class="pcd-toast"
            x-bind:class="{ 'pcd-toast--error': toastError }"
            role="status"
            aria-live="polite"
            x-text="toastMsg"
        ></div>
    </template>

    <p class="pcd-breadcrumb truncate max-w-xs md:max-w-none">
        <a class="pcd-breadcrumb__link" href="{{ \Filament\Facades\Filament::getUrl() }}/patients">Patients</a>
        <span class="pcd-breadcrumb__sep">›</span>
        <a class="pcd-breadcrumb__link" href="{{ \Filament\Facades\Filament::getUrl() }}/patients/profile?patient_id=@eid($patient->id)">
            {{ $patient->fullName() }}
        </a>
        <span class="pcd-breadcrumb__sep">›</span>
        <a class="pcd-breadcrumb__link" href="{{ \Filament\Facades\Filament::getUrl() }}/patients/cases?patient_id=@eid($patient->id)">Cases</a>
        <span class="pcd-breadcrumb__sep">›</span>
        <span class="pcd-breadcrumb__current">{{ $case->title ?? 'Case Detail' }}</span>
    </p>

    <p class="pcd-page-title text-xl! md:text-2xl!">{{ $case->title ?? 'Case Detail' }}</p>

    <div class="pcd-card pcd-header-card p-4! md:p-6!">
        <div class="pcd-header-card__inner flex-col! md:flex-row! items-stretch! md:items-start!">
            <div>
                <div class="pcd-badges-row">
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

                    @if ($case->body_area)
                        @php
                            $ba = strtolower((string) $case->body_area);
                            $baStyle = str_contains($ba, 'spine') || str_contains($ba, 'neck') || str_contains($ba, 'back')
                                ? 'background:#f3e8ff;color:#7c3aed;'
                                : (preg_match('/shoulder|elbow|wrist/', $ba) ? 'background:#dbeafe;color:#1d4ed8;' : (preg_match('/hip|knee|ankle/', $ba) ? 'background:#d1fae5;color:#065f46;' : 'background:#f3f4f6;color:#6b7280;'));
                        @endphp
                        <span class="pcd-badge" style="{{ $baStyle }}padding:3px 10px;border-radius:20px;font-size:11px;font-weight:500;">{{ $case->body_area }}</span>
                    @endif

                    @if ($case->severity === 'severe')
                        <span class="pcd-badge pcd-badge--sev-severe">Severe</span>
                    @elseif ($case->severity === 'moderate')
                        <span class="pcd-badge pcd-badge--sev-moderate">Moderate</span>
                    @elseif ($case->severity === 'mild')
                        <span class="pcd-badge pcd-badge--sev-mild">Mild</span>
                    @endif
                </div>

                <p class="pcd-meta-line">
                    Started: {{ $case->injury_date?->format('M d, Y') ?? '—' }}
                    @if ($case->end_date)
                        · Closed: {{ $case->end_date->format('M d, Y') }}
                    @else
                        · <span class="pcd-meta-line__ongoing">Ongoing</span>
                    @endif
                </p>
            </div>

            <div class="pcd-header-actions flex-col! md:flex-row! w-full md:w-auto">
                <button type="button" class="pcd-btn pcd-btn--secondary w-full! md:w-auto! min-h-[44px] md:min-h-0" wire:click="editCaseInfo">Edit Case</button>

                <button
                    type="button"
                    x-on:click="openExportModal()"
                    class="w-full! md:w-auto! min-h-[44px] md:min-h-0"
                    style="border:1px solid #e5e7eb; color:#374151; background:#ffffff;
                           border-radius:8px; padding:6px 14px; font-size:13px; font-weight:500;
                           cursor:pointer; display:inline-flex; align-items:center; gap:6px;"
                >
                    <i class="ti ti-download" style="font-size:13px" aria-hidden="true"></i>
                    Export case
                </button>

                @if ($case->status !== 'closed')
                    @if ($showCloseConfirm)
                        <span class="pcd-close-confirm-label">Are you sure?</span>
                        <button type="button"
                                class="pcd-btn pcd-btn--danger-solid w-full! md:w-auto! min-h-[44px] md:min-h-0"
                                wire:click="closeCase"
                                wire:loading.attr="disabled"
                                wire:target="closeCase">
                            <x-loading.busy-button wire-target="closeCase" idle-label="Yes, close" busy-label="Closing…" />
                        </button>
                        <button type="button" class="pcd-btn pcd-btn--ghost w-full! md:w-auto! min-h-[44px] md:min-h-0" wire:click="cancelCloseCase">Cancel</button>
                    @else
                        <button type="button" class="pcd-btn pcd-btn--danger-outline w-full! md:w-auto! min-h-[44px] md:min-h-0" wire:click="confirmCloseCase">Close Case</button>
                    @endif
                @else
                    <button type="button"
                            class="pcd-btn pcd-btn--success-outline w-full! md:w-auto! min-h-[44px] md:min-h-0"
                            wire:click="reopenCase"
                            wire:loading.attr="disabled"
                            wire:target="reopenCase">
                        <x-loading.busy-button wire-target="reopenCase" idle-label="Reopen Case" busy-label="Reopening…" />
                    </button>
                @endif

                <button
                    type="button"
                    wire:click="openDeleteCaseModal"
                    class="w-full! md:w-auto! min-h-[44px] md:min-h-0"
                    style="padding:6px 14px;border:1px solid #ef4444;border-radius:8px;background:#fff;color:#ef4444;font-size:13px;cursor:pointer;"
                >
                    Delete Case
                </button>
            </div>
        </div>
    </div>

    <div class="cd-page-stack">

    <div class="pcd-card pcd-card--table">
        <div class="pcd-card__toolbar">
            <p class="pcd-section-label">Sessions</p>
            <div style="display:flex;align-items:center;gap:12px;flex-wrap:wrap;justify-content:flex-end">
                @if ($case->status !== 'closed')
                    <button type="button" class="pcd-btn pcd-btn--primary-sm" wire:click="openSessionModal">+ New Session</button>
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
                        <td class="pcd-table__td pcd-table__td--muted-num">{{ $index + 1 }}</td>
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

    @php
        $physicalAssessment = $case->physicalAssessments->first();
        $caseHasAssessment = $physicalAssessment?->isFilled() ?? false;
    @endphp

    {{-- ═══ PHYSICAL EXAMINATION ═══ --}}
    @include('filament.physio.patients.partials.physical-examination-card')

    {{-- ═══ CASE INFO (after physical examination) ═══ --}}
    <div id="case-info-section" class="pcd-card pcd-case-info p-4! md:p-6!">
        <div class="pcd-case-info__head">
            <p class="pcd-section-label">Case Info</p>
            @if (! $editingCaseInfo)
                <button type="button" class="pcd-btn pcd-btn--link-edit" wire:click="editCaseInfo">✎ Edit</button>
            @endif
        </div>

        @if (! $editingCaseInfo)
            {{-- Top 2-col grid: case metadata filled at creation --}}
            <div class="pcd-info-grid grid-cols-1! md:grid-cols-2!">
                <div>
                    <p class="pcd-info-k">Case type</p>
                    <p class="pcd-info-v">{{ $case->injury_type ?? '—' }}</p>
                </div>
                <div>
                    <p class="pcd-info-k">Cause</p>
                    <p class="pcd-info-v">{{ $case->cause ?? '—' }}</p>
                </div>
            </div>

            {{-- Divider --}}
            <hr style="border:none;border-top:1px solid #f3f4f6;margin:16px 0;">

            {{-- Diagnosis — full width, clinical conclusion --}}
            <div style="margin-bottom:14px;">
                <p class="pcd-info-k">Diagnosis</p>
                @if (blank($case->diagnose))
                    <p class="pcd-info-v" style="color:#9ca3af;">—</p>
                    @if (! $caseHasAssessment)
                        <div class="cd-diagnosis-hint">
                            <i class="ti ti-arrow-right" style="font-size:11px;"></i>
                            Complete the Physical Examination above first, then write the diagnosis here.
                        </div>
                    @endif
                @else
                    <p class="pcd-info-v pcd-info-v--pre">{{ $case->diagnose }}</p>
                @endif
            </div>

            {{-- Divider --}}
            <hr style="border:none;border-top:1px solid #f3f4f6;margin:16px 0;">

            {{-- Notes — full width --}}
            <div>
                <p class="pcd-info-k">Notes</p>
                <p class="pcd-info-v pcd-info-v--pre">{{ $case->notes ?? '—' }}</p>
            </div>
        @else
            {{-- Edit mode: metadata grid --}}
            <div class="pcd-form-grid grid-cols-1! md:grid-cols-2!">
                <div>
                    <label class="pcd-label" for="pcd-case-injury-type">Case type</label>
                    <input id="pcd-case-injury-type" class="pcd-input" type="text" wire:model="caseEdit_injury_type" placeholder="e.g. Sports injury">
                </div>
                <div>
                    <label class="pcd-label" for="pcd-case-cause">Cause</label>
                    <input id="pcd-case-cause" class="pcd-input" type="text" wire:model="caseEdit_cause" placeholder="e.g. Fall, accident...">
                </div>
            </div>

            <hr style="border:none;border-top:1px solid #f3f4f6;margin:16px 0;">

            {{-- Diagnosis full-width --}}
            <div style="margin-bottom:14px;">
                <label class="pcd-label" for="pcd-case-diagnose">Diagnosis</label>
                <textarea id="pcd-case-diagnose" class="pcd-textarea" wire:model="caseEdit_diagnose" rows="3" placeholder="Write the diagnosis after completing the physical assessment…"></textarea>
            </div>

            <hr style="border:none;border-top:1px solid #f3f4f6;margin:16px 0;">

            {{-- Notes full-width --}}
            <div style="margin-bottom:4px;">
                <label class="pcd-label" for="pcd-case-notes">Notes</label>
                <textarea id="pcd-case-notes" class="pcd-textarea" wire:model="caseEdit_notes" rows="3"></textarea>
            </div>

            <div class="pcd-form-actions flex-col-reverse! md:flex-row!">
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

    <div class="p-4! md:p-6!" style="background:#ffffff; border:1px solid #e5e7eb;
            border-radius:12px; padding:20px 24px; margin-bottom:12px;">

      <div style="display:flex; justify-content:space-between;
                  align-items:center; margin-bottom:16px;">
        <p style="font-size:11px; font-weight:500; color:#9ca3af;
                  text-transform:uppercase; letter-spacing:0.07em;">
          Documents
        </p>
        <button wire:click="openDocumentUpload"
          x-show="! $wire.showDocumentUpload"
          x-cloak
          style="font-size:11px; padding:4px 12px; color:#185FA5;
                 border:1px solid #B5D4F4; border-radius:8px;
                 background:transparent; cursor:pointer;">
          + Upload
        </button>
      </div>

      {{-- U3: upload panel visibility now lives in Alpine; the Livewire --}}
      {{-- $showDocumentUpload boolean is still the single source of truth. --}}
      <div x-show="$wire.showDocumentUpload"
           x-cloak
           style="padding:16px; background:#f9fafb; border-radius:8px;
                  margin-bottom:16px; border:1px solid #e5e7eb;">
        <div class="grid! grid-cols-1! md:grid-cols-2!" style="display:grid; grid-template-columns:1fr 1fr;
                    gap:12px; margin-bottom:12px;">
          <div>
            <x-loading.upload-progress>
              <label style="display:block; font-size:13px; font-weight:500;
                            color:#374151; margin-bottom:6px;">
                File <span style="color:#dc2626;">*</span>
              </label>

              <input type="file"
                     wire:model="caseUploadFile"
                     accept=".pdf,.jpg,.jpeg,.png"
                     style="width:100%; border:1px solid #e5e7eb; border-radius:8px;
                            padding:8px 12px; font-size:13px; background:#ffffff;
                            box-sizing:border-box;">

              @error('caseUploadFile')
                <p style="font-size:11px; color:#dc2626; margin-top:3px;">{{ $message }}</p>
              @enderror

              <p style="font-size:11px; color:#9ca3af; margin-top:4px;">
                PDF, JPG, PNG — max 25MB
              </p>
            </x-loading.upload-progress>
          </div>
          <div>
            <label style="display:block; font-size:13px; font-weight:500;
                          color:#374151; margin-bottom:6px;">Category</label>
            <select wire:model="caseUploadCategory"
              style="width:100%; border:1px solid #e5e7eb; border-radius:8px;
                     padding:9px 12px; font-size:13px; background:#ffffff;
                     outline:none; box-sizing:border-box;">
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
        <div class="flex! flex-col-reverse md:flex-row md:justify-end! gap-2 md:gap-2.5" style="display:flex; justify-content:flex-end; gap:10px;">
          <button type="button" wire:click="cancelDocumentUpload"
            class="w-full! md:w-auto! min-h-[44px] md:min-h-0"
            style="font-size:13px; color:#6b7280; background:none;
                   border:none; cursor:pointer; padding:6px 12px;">
            Cancel
          </button>
          <button type="button"
                  wire:click="uploadCaseDocument"
                  wire:loading.attr="disabled"
                  wire:target="uploadCaseDocument"
            class="w-full! md:w-auto! min-h-[44px] md:min-h-0"
            style="font-size:13px; font-weight:500; color:#ffffff;
                   background:#185FA5; border:none; border-radius:8px;
                   padding:8px 20px; cursor:pointer;">
            <x-loading.busy-button wire-target="uploadCaseDocument" idle-label="Upload" busy-label="Uploading…" />
          </button>
        </div>
      </div>

      @if($case->documents->count() > 0)
      <table class="hidden md:table" style="width:100%; border-collapse:collapse;">
        <thead>
          <tr style="border-bottom:1px solid #f3f4f6;">
            <th style="font-size:11px; color:#9ca3af; text-transform:uppercase;
                       letter-spacing:0.05em; padding:8px 0; text-align:left;">
              File
            </th>
            <th style="font-size:11px; color:#9ca3af; text-transform:uppercase;
                       letter-spacing:0.05em; padding:8px; text-align:left;">
              Category
            </th>
            <th style="font-size:11px; color:#9ca3af; text-transform:uppercase;
                       letter-spacing:0.05em; padding:8px; text-align:left;">
              Date
            </th>
            <th style="width:100px;"></th>
          </tr>
        </thead>
        <tbody>
          @foreach($case->documents as $document)

            @if($deletingDocumentId === $document->id)
            <tr style="background:#fef2f2; border-bottom:1px solid #f3f4f6;">
              <td colspan="3" style="padding:12px 0;">
                <p style="font-size:13px; color:#dc2626; margin:0;">
                  Delete <strong>{{ $document->file_name ?? 'Document' }}</strong>?
                </p>
              </td>
              <td style="padding:12px 0;">
                <div style="display:flex; gap:6px;">
                  <button type="button"
                          wire:click="deleteCaseDocument"
                          wire:loading.attr="disabled"
                          wire:target="deleteCaseDocument"
                    style="font-size:11px; color:#ffffff; background:#dc2626;
                           border:none; border-radius:6px;
                           padding:4px 10px; cursor:pointer;">
                    <x-loading.busy-button wire-target="deleteCaseDocument" idle-label="Delete" busy-label="Deleting…" />
                  </button>
                  <button wire:click="cancelDeleteDocument"
                    style="font-size:11px; color:#6b7280; background:none;
                           border:none; cursor:pointer;">Cancel</button>
                </div>
              </td>
            </tr>

            @else
            <tr style="border-bottom:1px solid #f9fafb;">
              <td style="padding:12px 0; font-size:13px;
                         font-weight:500; color:#111827;">
                {{ $document->file_name ?? 'Document' }}
              </td>
              <td style="padding:12px 8px; font-size:13px; color:#374151;">
                {{ $document->category ?? '—' }}
              </td>
              <td style="padding:12px 8px; font-size:13px; color:#374151;">
                {{ $document->created_at->format('M d, Y') }}
              </td>
              <td style="padding:12px 0;">
                <div style="display:flex; gap:8px;">
                  <button type="button"
                          wire:click="downloadCaseDocument('{{ \App\Core\Support\EncryptedId::encode($document->id) }}')"
                     style="font-size:11px; border:1px solid #B5D4F4; border-radius:6px;
                            padding:4px 10px; background:#ffffff; color:#185FA5;
                            cursor:pointer;">
                    Download
                  </button>
                  <button wire:click="confirmDeleteDocument({{ $document->id }})"
                    style="font-size:11px; color:#dc2626; background:none;
                           border:none; cursor:pointer;">
                    Delete
                  </button>
                </div>
              </td>
            </tr>
            @endif

          @endforeach
        </tbody>
      </table>

      {{-- Mobile card list for case documents (< md breakpoint). --}}
      <div class="block md:hidden divide-y divide-gray-100">
        @foreach($case->documents as $document)
          @if($deletingDocumentId === $document->id)
            <div class="p-4 bg-red-50 flex flex-col gap-3">
              <p class="text-sm text-red-600">Delete <strong>{{ $document->file_name ?? 'Document' }}</strong>?</p>
              <div class="flex gap-2">
                <button type="button"
                        wire:click="deleteCaseDocument"
                        wire:loading.attr="disabled"
                        wire:target="deleteCaseDocument"
                  class="flex-1 min-h-[44px] text-sm text-white rounded-lg" style="background:#dc2626; border:none;">
                  <x-loading.busy-button wire-target="deleteCaseDocument" idle-label="Delete" busy-label="Deleting…" />
                </button>
                <button wire:click="cancelDeleteDocument" class="flex-1 min-h-[44px] text-sm text-gray-600 rounded-lg border border-gray-200 bg-white">Cancel</button>
              </div>
            </div>
          @else
            <div class="p-4 flex flex-col gap-2">
              <div class="flex items-center gap-2">
                <span class="text-lg">📄</span>
                <p class="flex-1 min-w-0 text-sm font-medium text-gray-900 truncate">{{ $document->file_name ?? 'Document' }}</p>
              </div>
              <div class="flex items-center gap-2 flex-wrap">
                @if($document->category)
                  <span class="text-[11px] font-medium px-2.5 py-0.5 rounded-full bg-gray-100 text-gray-700">{{ $document->category }}</span>
                @endif
                <span class="text-xs text-gray-500 ml-auto">{{ $document->created_at->format('M d, Y') }}</span>
              </div>
              <div class="flex gap-2">
                <button type="button"
                        wire:click="downloadCaseDocument('{{ \App\Core\Support\EncryptedId::encode($document->id) }}')"
                   class="flex-1 text-center min-h-[44px] inline-flex items-center justify-center text-sm rounded-lg border bg-white" style="color:#185FA5; border-color:#B5D4F4;">
                  Download
                </button>
                <button wire:click="confirmDeleteDocument({{ $document->id }})"
                  class="flex-1 min-h-[44px] text-sm text-red-600 rounded-lg border border-red-200 bg-white">
                  Delete
                </button>
              </div>
            </div>
          @endif
        @endforeach
      </div>

      @else
        <p x-show="! $wire.showDocumentUpload"
           x-cloak
           style="font-size:13px; color:#9ca3af; font-style:italic;
                  text-align:center; padding:24px 0;">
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
                    <button type="button" class="pcd-modal-close" wire:click="closeSessionModal">✕</button>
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
                        <svg width="20" height="20" fill="none" stroke="#ef4444" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true">
                            <path d="M12 9v4m0 4h.01M10.29 3.86L1.82 18a2 2 0 001.71 3h16.94a2 2 0 001.71-3L13.71 3.86a2 2 0 00-3.42 0z"/>
                        </svg>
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

    @include('filament.physio.patients.partials.export-modal', [
        'modalTitle' => 'Export case report',
        'modalSubtitle' => $patient->fullName().' · '.($case->title ?? 'Case'),
        'showScopeToggle' => false,
        'exportAction' => 'exportCase',
    ])
</div>
</x-filament::page>
