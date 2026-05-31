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
        closeCaseSubmitting: false,
        reopenCaseSubmitting: false,
        saveCaseInfoSubmitting: false,
        uploadCaseDocumentSubmitting: false,
        deleteCaseDocumentSubmitting: false,
        createSessionSubmitting: false,
        deleteCaseSubmitting: false,
        runWire(flag, callback) {
            return window.tlRunWire(this, flag, callback);
        },
        openExportModal() {
            if (this.exportSubmitting) return;
            this.exportModalOpen = true;
            $wire.resetExportForm();
        },
    }"
    x-on:close-export-modal.window="exportModalOpen = false; exportSubmitting = false"
    x-effect="document.body.style.overflow = exportModalOpen ? 'hidden' : ''"
    @notify.window="toastMsg = $event.detail.message; toastError = !!$event.detail.error; toast = true;
      clearTimeout(window.__docToast);
      window.__docToast = setTimeout(() => toast = false, 3000)"
>
    <div x-show="toast" x-cloak
         style="position:fixed; top:20px; right:20px; z-index:100;
                color:#fff; font-size:13px;
                padding:10px 16px; border-radius:8px;
                box-shadow:0 4px 12px rgba(0,0,0,0.15);"
         :style="toastError ? 'background:#dc2626;' : 'background:#16a34a;'"
         x-text="toastMsg">
    </div>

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
                        <span class="pcd-badge pcd-badge--body">{{ $case->body_area }}</span>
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
                                x-bind:disabled="closeCaseSubmitting"
                                x-on:click="runWire('closeCaseSubmitting', () => $wire.closeCase())">
                            <x-loading.busy-button alpine-busy="closeCaseSubmitting" idle-label="Yes, close" busy-label="Closing…" />
                        </button>
                        <button type="button" class="pcd-btn pcd-btn--ghost w-full! md:w-auto! min-h-[44px] md:min-h-0" wire:click="cancelCloseCase">Cancel</button>
                    @else
                        <button type="button" class="pcd-btn pcd-btn--danger-outline w-full! md:w-auto! min-h-[44px] md:min-h-0" wire:click="confirmCloseCase">Close Case</button>
                    @endif
                @else
                    <button type="button"
                            class="pcd-btn pcd-btn--success-outline w-full! md:w-auto! min-h-[44px] md:min-h-0"
                            x-bind:disabled="reopenCaseSubmitting"
                            x-on:click="runWire('reopenCaseSubmitting', () => $wire.reopenCase())">
                        <x-loading.busy-button alpine-busy="reopenCaseSubmitting" idle-label="Reopen Case" busy-label="Reopening…" />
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

    <div class="pcd-card pcd-card--table" x-data="{ sessionsView: 'table' }">
        <div class="pcd-card__toolbar">
            <p class="pcd-section-label">Sessions</p>
            <div style="display:flex;align-items:center;gap:12px;flex-wrap:wrap;justify-content:flex-end">

                {{-- Segmented control: a single light-gray track holding both --}}
                {{-- view buttons. Active state = white pill + subtle shadow.   --}}
                {{-- Calmer than solid-blue fills and leaves the brand blue    --}}
                {{-- exclusively for the primary "+ New Session" CTA next to   --}}
                {{-- it.                                                       --}}
                <div role="tablist" aria-label="Sessions view"
                     style="display:inline-flex;background:#f3f4f6;border:1px solid #e5e7eb;
                            border-radius:8px;padding:3px;gap:2px">
                    <button
                        type="button"
                        role="tab"
                        x-on:click="sessionsView = 'table'"
                        :aria-selected="sessionsView === 'table' ? 'true' : 'false'"
                        :style="sessionsView === 'table'
                            ? 'background:#ffffff;color:#111827;box-shadow:0 1px 2px rgba(0,0,0,0.06)'
                            : 'background:transparent;color:#6b7280'"
                        style="font-size:12px;font-weight:500;line-height:1;
                               padding:6px 12px;border-radius:6px;border:none;
                               display:inline-flex;align-items:center;gap:6px;cursor:pointer;
                               transition:background 0.15s ease,color 0.15s ease,box-shadow 0.15s ease">
                        <i class="ti ti-layout-list" style="font-size:14px" aria-hidden="true"></i>
                        Table view
                    </button>
                    <button
                        type="button"
                        role="tab"
                        x-on:click="sessionsView = 'timeline'"
                        :aria-selected="sessionsView === 'timeline' ? 'true' : 'false'"
                        :style="sessionsView === 'timeline'
                            ? 'background:#ffffff;color:#111827;box-shadow:0 1px 2px rgba(0,0,0,0.06)'
                            : 'background:transparent;color:#6b7280'"
                        style="font-size:12px;font-weight:500;line-height:1;
                               padding:6px 12px;border-radius:6px;border:none;
                               display:inline-flex;align-items:center;gap:6px;cursor:pointer;
                               transition:background 0.15s ease,color 0.15s ease,box-shadow 0.15s ease">
                        <i class="ti ti-timeline" style="font-size:14px" aria-hidden="true"></i>
                        Timeline view
                    </button>
                </div>

                @if ($case->status !== 'closed')
                    <button type="button" class="pcd-btn pcd-btn--primary-sm" wire:click="openSessionModal">+ New Session</button>
                @endif
            </div>
        </div>

        {{-- Table view --}}
        <div x-show="sessionsView === 'table'">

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
                            @if ($session->pain_level_before !== null && $session->pain_level_after !== null)
                                <span class="pcd-pain-values">
                                    {{ $session->pain_level_before }}
                                    <span class="pcd-pain-values__arrow">→</span>
                                    {{ $session->pain_level_after }}
                                </span>
                                @if ($session->pain_level_after < $session->pain_level_before)
                                    <span class="pcd-pain-trend pcd-pain-trend--down">↓</span>
                                @elseif ($session->pain_level_after > $session->pain_level_before)
                                    <span class="pcd-pain-trend pcd-pain-trend--up">↑</span>
                                @endif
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
                            <p class="pcd-empty-title">No sessions recorded yet.</p>
                            <p class="pcd-empty-sub">Click + New Session to log the first session.</p>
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

        {{-- Timeline view --}}
        <div x-show="sessionsView === 'timeline'" x-cloak style="padding:16px 24px">

            @php
                // Trend bar uses only sessions that carry a pain reading.
                // Sorted oldest -> newest so first/last reflect chronological
                // edges; pluck/values() gives a 0-indexed list for the inline
                // chart on the right side of the bar.
                $completedWithPain = $sessions->sortBy('session_date')
                    ->filter(fn ($s) => ! is_null($s->pain_level_before));

                $showTrend = $completedWithPain->count() >= 2;

                if ($showTrend) {
                    $first = (int) $completedWithPain->first()->pain_level_before;
                    $last = (int) $completedWithPain->last()->pain_level_before;
                    $diff = $last - $first;

                    if ($diff < 0) {
                        $trendLabel = 'Improving';
                        $trendColor = '#16a34a';
                        $trendIcon = '↓';
                        $trendBg = '#dcfce7';
                    } elseif ($diff > 0) {
                        $trendLabel = 'Worsening';
                        $trendColor = '#dc2626';
                        $trendIcon = '↑';
                        $trendBg = '#fee2e2';
                    } else {
                        $trendLabel = 'Stable';
                        $trendColor = '#d97706';
                        $trendIcon = '→';
                        $trendBg = '#fef3c7';
                    }

                    $painPoints = $completedWithPain->pluck('pain_level_before')->values();
                }
            @endphp

            @if ($showTrend)
                <div style="background:{{ $trendBg }};border-radius:10px;
                            padding:10px 14px;margin-bottom:20px;
                            display:flex;align-items:center;justify-content:space-between;
                            flex-wrap:wrap;gap:8px">

                    <div style="display:flex;align-items:center;gap:10px">
                        <span style="font-size:11px;font-weight:500;color:{{ $trendColor }}">
                            {{ $trendIcon }} {{ $trendLabel }}
                        </span>
                        <span style="font-size:11px;color:{{ $trendColor }};opacity:0.8">
                            Pain trend across {{ $completedWithPain->count() }} sessions
                        </span>
                    </div>

                    <div style="display:flex;align-items:center;gap:4px;flex-wrap:wrap">
                        @foreach ($painPoints as $point)
                            <span style="font-size:12px;font-weight:500;
                                         color:{{ $point >= 7 ? '#dc2626' : ($point >= 4 ? '#d97706' : '#16a34a') }}">
                                {{ $point }}
                            </span>
                            @if (! $loop->last)
                                <span style="font-size:11px;color:#9ca3af;margin:0 1px">→</span>
                            @endif
                        @endforeach
                    </div>

                </div>
            @endif

            @forelse ($sessions->sortByDesc('session_date') as $session)
                @php
                    $isLast = $loop->last;
                @endphp

                <div style="display:flex;gap:16px;align-items:stretch">

                    {{-- Left: dot + vertical line --}}
                    <div style="display:flex;flex-direction:column;align-items:center;
                                width:20px;flex-shrink:0;margin-top:3px">
                        <div style="width:10px;height:10px;border-radius:50%;
                                    background:#16a34a;flex-shrink:0"></div>
                        @if (! $isLast)
                            <div style="width:1px;background:#e5e7eb;flex-grow:1;
                                        min-height:48px;margin-top:4px"></div>
                        @endif
                    </div>

                    {{-- Right: content --}}
                    <div style="flex:1;padding-bottom:24px;min-width:0">

                        <div style="font-size:10px;color:var(--color-text-secondary);margin-bottom:2px">
                            {{ $session->session_date?->format('M d, Y') ?? '—' }}
                        </div>

                        <div style="display:flex;align-items:center;gap:8px;margin-bottom:4px;flex-wrap:wrap">
                            <span style="font-size:13px;font-weight:500">
                                Session {{ $loop->count - $loop->index }}
                                @if ($session->duration_minutes) — {{ $session->duration_minutes }} min @endif
                            </span>
                            <span style="font-size:10px;padding:2px 8px;border-radius:99px;background:#dcfce7;color:#166534">
                                Completed
                            </span>
                        </div>

                        @if (! is_null($session->pain_level_before) || ! is_null($session->pain_level_after))
                            <div style="background:var(--color-background-secondary);border-radius:8px;padding:8px 10px;margin-bottom:6px;max-width:480px">

                                @if (! is_null($session->pain_level_before))
                                    <div style="display:flex;align-items:center;gap:8px;font-size:11px;color:var(--color-text-secondary);margin-bottom:4px">
                                        <span style="width:60px;flex-shrink:0">Pain before</span>
                                        <div style="flex:1;height:4px;background:#e5e7eb;border-radius:99px;overflow:hidden;min-width:0">
                                            <div style="height:100%;border-radius:99px;
                                                        width:{{ ($session->pain_level_before / 10) * 100 }}%;
                                                        background:{{ $session->pain_level_before >= 7 ? '#dc2626' : ($session->pain_level_before >= 4 ? '#f59e0b' : '#16a34a') }}"></div>
                                        </div>
                                        <span style="width:28px;flex-shrink:0">{{ $session->pain_level_before }}/10</span>
                                    </div>
                                @endif

                                @if (! is_null($session->pain_level_after))
                                    <div style="display:flex;align-items:center;gap:8px;font-size:11px;color:var(--color-text-secondary)">
                                        <span style="width:60px;flex-shrink:0">Pain after</span>
                                        <div style="flex:1;height:4px;background:#e5e7eb;border-radius:99px;overflow:hidden;min-width:0">
                                            <div style="height:100%;border-radius:99px;
                                                        width:{{ ($session->pain_level_after / 10) * 100 }}%;
                                                        background:{{ $session->pain_level_after >= 7 ? '#dc2626' : ($session->pain_level_after >= 4 ? '#f59e0b' : '#16a34a') }}"></div>
                                        </div>
                                        <span style="width:28px;flex-shrink:0">{{ $session->pain_level_after }}/10</span>
                                    </div>
                                @endif

                            </div>
                        @endif

                        @if (! blank($session->notes))
                            <div style="font-size:11px;color:var(--color-text-secondary);line-height:1.5;margin-bottom:6px">
                                {{ Str::limit($session->notes, 120) }}
                            </div>
                        @endif

                        <a href="{{ \Filament\Facades\Filament::getUrl() }}/patients/session?patient_id=@eid($patient->id)&case_id=@eid($case->id)&session_id=@eid($session->id)"
                           style="font-size:11px;color:#1a56db;text-decoration:none">
                            View session →
                        </a>

                    </div>
                </div>
            @empty
                <div style="text-align:center;padding:32px;color:var(--color-text-secondary);font-size:13px">
                    No sessions recorded yet.
                </div>
            @endforelse

            {{-- Case opened marker at the bottom (only when at least 1 session) --}}
            @if ($sessions->count() > 0)
                <div style="display:flex;gap:16px;align-items:flex-start">
                    <div style="display:flex;flex-direction:column;align-items:center;
                                width:20px;flex-shrink:0;margin-top:3px">
                        <div style="width:10px;height:10px;border-radius:50%;background:#e5e7eb;flex-shrink:0"></div>
                    </div>
                    <div style="flex:1;padding-bottom:8px">
                        <div style="font-size:10px;color:var(--color-text-secondary);margin-bottom:2px">
                            {{ $case->injury_date?->format('M d, Y') ?? '—' }}
                        </div>
                        <div style="font-size:12px;color:var(--color-text-secondary)">
                            Case opened — {{ $case->title }}
                        </div>
                    </div>
                </div>
            @endif
        </div>
    </div>

    <div class="pcd-card pcd-case-info p-4! md:p-6!">
        <div class="pcd-case-info__head">
            <p class="pcd-section-label">Case Info</p>
            @if (! $editingCaseInfo)
                <button type="button" class="pcd-btn pcd-btn--link-edit" wire:click="editCaseInfo">✎ Edit</button>
            @endif
        </div>

        @if (! $editingCaseInfo)
            <div class="pcd-info-grid grid-cols-1! md:grid-cols-2!">
                <div>
                    <p class="pcd-info-k">Case type</p>
                    <p class="pcd-info-v">{{ $case->injury_type ?? '—' }}</p>
                </div>
                <div>
                    <p class="pcd-info-k">Cause</p>
                    <p class="pcd-info-v">{{ $case->cause ?? '—' }}</p>
                </div>
                <div class="pcd-info-grid__full">
                    <p class="pcd-info-k">Diagnosis</p>
                    <p class="pcd-info-v pcd-info-v--pre">{{ $case->diagnose ?? '—' }}</p>
                </div>
                <div class="pcd-info-grid__full">
                    <p class="pcd-info-k">Notes</p>
                    <p class="pcd-info-v pcd-info-v--pre">{{ $case->notes ?? '—' }}</p>
                </div>
            </div>
        @else
            <div class="pcd-form-grid grid-cols-1! md:grid-cols-2!">
                <div>
                    <label class="pcd-label" for="pcd-case-injury-type">Case type</label>
                    <input id="pcd-case-injury-type" class="pcd-input" type="text" wire:model="caseEdit_injury_type" placeholder="e.g. Sports injury">
                </div>
                <div>
                    <label class="pcd-label" for="pcd-case-cause">Cause</label>
                    <input id="pcd-case-cause" class="pcd-input" type="text" wire:model="caseEdit_cause" placeholder="e.g. Fall, accident...">
                </div>
                <div class="pcd-form-grid__full">
                    <label class="pcd-label" for="pcd-case-diagnose">Diagnosis</label>
                    <textarea id="pcd-case-diagnose" class="pcd-textarea" wire:model="caseEdit_diagnose" rows="3"></textarea>
                </div>
                <div class="pcd-form-grid__full">
                    <label class="pcd-label" for="pcd-case-notes">Notes</label>
                    <textarea id="pcd-case-notes" class="pcd-textarea" wire:model="caseEdit_notes" rows="3"></textarea>
                </div>
            </div>

            <div class="pcd-form-actions flex-col-reverse! md:flex-row!">
                <button type="button" class="pcd-btn pcd-btn--ghost w-full! md:w-auto! min-h-[44px] md:min-h-0" wire:click="cancelCaseInfo">Cancel</button>
                <button type="button"
                        class="pcd-btn pcd-btn--primary w-full! md:w-auto! min-h-[44px] md:min-h-0"
                        x-bind:disabled="saveCaseInfoSubmitting"
                        x-on:click="runWire('saveCaseInfoSubmitting', () => $wire.saveCaseInfo())">
                    <x-loading.busy-button alpine-busy="saveCaseInfoSubmitting" idle-label="Save changes" busy-label="Saving…" />
                </button>
            </div>
        @endif
    </div>

    @include('filament.physio.partials.assessments.section')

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
            <div x-data="{ progress: 0, uploading: false }"
                 x-on:livewire-upload-start="uploading = true; progress = 0"
                 x-on:livewire-upload-finish="uploading = false; progress = 100"
                 x-on:livewire-upload-error="uploading = false; progress = 0"
                 x-on:livewire-upload-progress="progress = $event.detail.progress">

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

              <div x-show="uploading" style="margin-top:8px;">
                <div style="display:flex; justify-content:space-between;
                            align-items:center; margin-bottom:4px;">
                  <p style="font-size:12px; color:#185FA5; margin:0;">
                    Uploading...
                  </p>
                  <p style="font-size:12px; color:#185FA5; margin:0;"
                     x-text="progress + '%'">
                  </p>
                </div>
                <div style="width:100%; background:#e5e7eb; border-radius:999px; height:6px;">
                  <div style="background:#185FA5; border-radius:999px; height:6px;
                              transition: width 0.3s ease;"
                       :style="'width:' + progress + '%'">
                  </div>
                </div>
              </div>

              <div x-show="!uploading && progress === 100"
                   style="margin-top:6px; font-size:12px; color:#16a34a;">
                ✓ File ready to upload
              </div>

            </div>
          </div>
          <div>
            <label style="display:block; font-size:13px; font-weight:500;
                          color:#374151; margin-bottom:6px;">Category</label>
            <select wire:model="caseUploadCategory"
              style="width:100%; border:1px solid #e5e7eb; border-radius:8px;
                     padding:9px 12px; font-size:13px; background:#ffffff;
                     outline:none; box-sizing:border-box;">
              <option value="">— Select —</option>
              <option value="MRI">MRI</option>
              <option value="X-Ray">X-Ray</option>
              <option value="Scan">Scan</option>
              <option value="Report">Report</option>
              <option value="Referral Letter">Referral Letter</option>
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
                  x-bind:disabled="uploadCaseDocumentSubmitting"
                  x-on:click="runWire('uploadCaseDocumentSubmitting', () => $wire.uploadCaseDocument())"
            class="w-full! md:w-auto! min-h-[44px] md:min-h-0"
            style="font-size:13px; font-weight:500; color:#ffffff;
                   background:#185FA5; border:none; border-radius:8px;
                   padding:8px 20px; cursor:pointer;">
            <x-loading.busy-button alpine-busy="uploadCaseDocumentSubmitting" idle-label="Upload" busy-label="Uploading…" />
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
                  Delete <strong>{{ $document->file_name ?? $document->file_url }}</strong>?
                </p>
              </td>
              <td style="padding:12px 0;">
                <div style="display:flex; gap:6px;">
                  <button type="button"
                          x-bind:disabled="deleteCaseDocumentSubmitting"
                          x-on:click="runWire('deleteCaseDocumentSubmitting', () => $wire.deleteCaseDocument())"
                    style="font-size:11px; color:#ffffff; background:#dc2626;
                           border:none; border-radius:6px;
                           padding:4px 10px; cursor:pointer;">
                    <x-loading.busy-button alpine-busy="deleteCaseDocumentSubmitting" idle-label="Delete" busy-label="Deleting…" />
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
                  <a href="{{ $document->file_url }}"
                     target="_blank"
                     download
                     x-data="{ downloading: false }"
                     @click="downloading = true; setTimeout(() => downloading = false, 3000)"
                     style="font-size:11px; border:1px solid #B5D4F4; border-radius:6px;
                            padding:4px 10px; text-decoration:none; background:#ffffff;
                            display:inline-block;"
                     :style="downloading
                       ? 'color:#9ca3af; pointer-events:none;'
                       : 'color:#185FA5;'">
                    <span x-show="!downloading">Download</span>
                    <span x-show="downloading">Downloading...</span>
                  </a>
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
              <p class="text-sm text-red-600">Delete <strong>{{ $document->file_name ?? $document->file_url }}</strong>?</p>
              <div class="flex gap-2">
                <button type="button"
                        x-bind:disabled="deleteCaseDocumentSubmitting"
                        x-on:click="runWire('deleteCaseDocumentSubmitting', () => $wire.deleteCaseDocument())"
                  class="flex-1 min-h-[44px] text-sm text-white rounded-lg" style="background:#dc2626; border:none;">
                  <x-loading.busy-button alpine-busy="deleteCaseDocumentSubmitting" idle-label="Delete" busy-label="Deleting…" />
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
                <a href="{{ $document->file_url }}" target="_blank" download
                   class="flex-1 text-center min-h-[44px] inline-flex items-center justify-center text-sm rounded-lg border bg-white" style="color:#185FA5; border-color:#B5D4F4;">
                  Download
                </a>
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

    {{-- U3: Alpine-driven visibility; Livewire keeps the property.       --}}
    {{--                                                                    --}}
    {{-- Centering uses .tl-modal-overlay class (display:flex !important    --}}
    {{-- when .is-open) instead of inline style + x-show, because Livewire  --}}
    {{-- morphdom can strip inline display:flex during re-renders, leaving  --}}
    {{-- the backdrop at default display:block and collapsing the flex      --}}
    {{-- centering. Toggling a class via x-bind:class never touches inline  --}}
    {{-- style and survives every morph cycle.                              --}}
    {{--                                                                    --}}
    {{-- Teleported to body so position:fixed escapes any Filament parent   --}}
    {{-- with `transform` / `filter` (those break fixed positioning).       --}}
    <template x-teleport="body">
        <div
            class="tl-modal-overlay"
            x-bind:class="{ 'is-open': $wire.showSessionModal }"
            x-cloak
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
                            x-bind:disabled="createSessionSubmitting"
                            x-on:click="runWire('createSessionSubmitting', () => $wire.createSession())">
                        <x-loading.busy-button alpine-busy="createSessionSubmitting" idle-label="Save Session" busy-label="Saving…" />
                    </button>
                </div>
            </div>
        </div>
    </template>

    {{-- U3 + P1: Alpine-driven visibility AND Alpine-driven confirm text. --}}
    {{-- The Livewire deleteCase() guard still runs server-side as defence- --}}
    {{-- in-depth, but the per-keystroke wire trip is gone.                 --}}
    {{--                                                                    --}}
    {{-- See New Session modal above for the rationale behind using         --}}
    {{-- .tl-modal-overlay + x-bind:class instead of inline styles+x-show.  --}}
    <template x-teleport="body">
        <div
            class="tl-modal-overlay"
            x-data="{
                confirmText: '',
                deleteCaseSubmitting: false,
                runWire(flag, callback) {
                    return window.tlRunWire(this, flag, callback);
                },
            }"
            x-bind:class="{ 'is-open': $wire.showDeleteCaseModal }"
            x-cloak
            x-on:close-delete-case-modal.window="confirmText = ''"
            x-effect="if (! $wire.showDeleteCaseModal) confirmText = ''"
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
                        x-bind:disabled="confirmText !== 'DELETE' || deleteCaseSubmitting"
                        x-on:click="runWire('deleteCaseSubmitting', () => $wire.deleteCase())"
                        x-bind:style="confirmText === 'DELETE'
                            ? 'padding:8px 20px;border-radius:8px;font-size:13px;cursor:pointer;border:none;background:#ef4444;color:#fff;transition:background 0.2s;'
                            : 'padding:8px 20px;border-radius:8px;font-size:13px;cursor:not-allowed;border:none;background:#fca5a5;color:#fff;transition:background 0.2s;'"
                    >
                        <x-loading.busy-button alpine-busy="deleteCaseSubmitting" idle-label="Delete Case" busy-label="Deleting…" />
                    </button>
                </div>
            </div>
        </div>
    </template>

    @include('filament.physio.patients.partials.export-modal', [
        'modalTitle' => 'Export case report',
        'modalSubtitle' => $patient->fullName().' · '.($case->title ?? 'Case'),
        'showScopeToggle' => false,
        'exportAction' => 'exportCase',
    ])
</div>
</x-filament::page>
