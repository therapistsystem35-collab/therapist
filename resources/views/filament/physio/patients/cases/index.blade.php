<x-filament::page>
@include('filament.physio.patients._responsive-utils')
@php
    $patient = $this->patient;
    $cases = $this->paginatedCases;
    $casesTotal = $this->casesTotal;
    $hasAnyCases = $this->cases->isNotEmpty();
    $isSearching = trim($this->search) !== '';
    $rowOffset = ($this->effectivePage - 1) * $this->perPage;

    $clBodyAreaStyle = static function (?string $area): string {
        $a = strtolower(trim((string) $area));
        if ($a === '') {
            return '';
        }
        if (str_contains($a, 'spine') || str_contains($a, 'neck') || str_contains($a, 'back')) {
            return 'background:#f3e8ff;color:#7c3aed;';
        }
        if (preg_match('/shoulder|elbow|wrist/', $a)) {
            return 'background:#dbeafe;color:#1d4ed8;';
        }
        if (preg_match('/hip|knee|ankle/', $a)) {
            return 'background:#d1fae5;color:#065f46;';
        }
        return 'background:#f3f4f6;color:#6b7280;';
    };
@endphp
<link rel="stylesheet"
  href="{{ asset('css/filament/Physio/Patient/patientCase.css') }}?v={{ filemtime(public_path('css/filament/Physio/Patient/patientCase.css')) }}">
<link href="{{ asset('css/filament/Physio/Patient/patientDetails.css') }}?v={{ filemtime(public_path('css/filament/Physio/Patient/patientDetails.css')) }}" rel="stylesheet">
<link href="{{ asset('css/filament/shared/pagination-footer.css') }}?v={{ filemtime(public_path('css/filament/shared/pagination-footer.css')) }}" rel="stylesheet">
<link href="{{ asset('css/filament/form-modal.css') }}" rel="stylesheet">

<div class="cases-page cl-page p-4! md:px-8! md:py-4!"
     x-data="{
         patientInfoToast: false,
         patientInfoToastMsg: '',
         createCaseModalOpen: false,
         createCaseSubmitting: false,
         editCaseModalOpen: false,
         editCaseSubmitting: false,
     }"
     @notify.window="patientInfoToastMsg = $event.detail.message || ''; patientInfoToast = true; clearTimeout(window.__piToastT); window.__piToastT = setTimeout(() => { patientInfoToast = false }, 3000)"
     x-on:close-create-case-modal.window="createCaseModalOpen = false; createCaseSubmitting = false"
     x-on:close-edit-case-modal.window="editCaseModalOpen = false; editCaseSubmitting = false"
     x-effect="document.body.style.overflow = (createCaseModalOpen || editCaseModalOpen) ? 'hidden' : ''">

  <div
    x-show="patientInfoToast"
    x-cloak
    style="position: fixed; top: 1rem; right: 1rem; z-index: 9999; background-color: #16a34a; color: #ffffff; border-radius: 0.5rem; padding: 0.75rem 1rem; font-size: 0.875rem; line-height: 1.25rem; box-shadow: 0 10px 15px -3px rgb(0 0 0 / 0.1);"
    x-text="patientInfoToastMsg"
  ></div>

  <x-ui.breadcrumb :items="$this->getPageBreadcrumbItems()" truncate />

  <header class="cases-page__header">
    <div>
      <h1 class="cases-page__title">Cases</h1>
    </div>
    <div class="cases-page__header-actions">
      <button type="button" class="cl-btn-primary"
              x-on:click="createCaseModalOpen = true; createCaseSubmitting = false; $wire.resetCreateCaseForm()">
        <x-physio.icon name="plus" class="pp-icon pp-icon--sm" aria-hidden="true" />
        New case
      </button>
    </div>
  </header>

  {{-- Cases card --}}
  <div class="cl-card">

    <div class="cl-toolbar">
      <div class="cl-search">
        <x-heroicon-o-magnifying-glass class="cl-search__icon" aria-hidden="true" />
        <input
          type="search"
          wire:model.live.debounce.300ms="search"
          placeholder="Search by case title…"
          autocomplete="off"
          aria-label="Search cases by title"
        />
      </div>

      <div class="cl-toolbar__meta">
        <label class="cl-per-page" for="cases-per-page">
          <span class="cl-per-page__label">Rows</span>
          <select id="cases-per-page" wire:model.live="perPage" class="cl-per-page__select">
            @foreach ($this->perPageOptions as $option)
              <option value="{{ $option }}">{{ $option }}</option>
            @endforeach
          </select>
        </label>
      </div>
    </div>

    {{-- Table (desktop / tablet) --}}
    <table class="cl-table hidden md:table" style="width:100%; border-collapse:collapse;">
      <thead>
        <tr>
          <th style="padding-left:24px;width:40px;">#</th>
          <th>Case title</th>
          <th>Body area</th>
          <th>Severity</th>
          <th>Assessment</th>
          <th>Status</th>
          <th>Start date</th>
          <th style="width:88px;"></th>
        </tr>
      </thead>
      <tbody>
        @forelse($cases as $index => $case)
        <tr style="border-bottom:1px solid #f9fafb;
                   {{ $case->status !== 'active' ? 'opacity:0.65;' : '' }}"
            onmouseover="this.style.background='#f9fafb'"
            onmouseout="this.style.background='transparent'">

          {{-- # --}}
          <td style="padding:14px 24px; font-size:12px; color:#9ca3af;">
            {{ $rowOffset + $index + 1 }}
          </td>

          {{-- Title --}}
          <td style="padding:14px 12px;">
            <p style="font-size:13px; font-weight:500; color:#111827;">
              {{ $case->title ?? '—' }}
            </p>
            @if($case->cause)
              <p style="font-size:12px; color:#9ca3af; margin-top:2px;">
                {{ $case->cause }}
              </p>
            @endif
          </td>

          {{-- Body Area --}}
          <td style="padding:14px 12px;">
            @if($case->body_area)
              <span style="font-size:11px; font-weight:500; padding:3px 10px; border-radius:20px; {{ $clBodyAreaStyle($case->body_area) }}">
                {{ $case->body_area }}
              </span>
            @else
              <span style="color:#9ca3af;">—</span>
            @endif
          </td>

          {{-- Severity --}}
          <td style="padding:14px 12px;">
            @if($case->severity === 'severe')
              <span style="font-size:11px; font-weight:500; padding:3px 10px;
                           border-radius:20px; background:#FCEBEB; color:#A32D2D;">
                Severe
              </span>
            @elseif($case->severity === 'moderate')
              <span style="font-size:11px; font-weight:500; padding:3px 10px;
                           border-radius:20px; background:#FAEEDA; color:#854F0B;">
                Moderate
              </span>
            @elseif($case->severity === 'mild')
              <span style="font-size:11px; font-weight:500; padding:3px 10px;
                           border-radius:20px; background:#EAF3DE; color:#3B6D11;">
                Mild
              </span>
            @else
              <span style="color:#9ca3af;">—</span>
            @endif
          </td>

          {{-- Assessment --}}
          <td style="padding:14px 12px;">
            @if($case->physicalAssessments->first()?->isFilled())
              <span class="cl-badge-done">&#10003; Done</span>
            @else
              <span class="cl-badge-pending">Pending</span>
            @endif
          </td>

          {{-- Status --}}
          <td style="padding:14px 12px;">
            @if($case->status === 'active')
              <span style="display:inline-flex; align-items:center; gap:6px;
                           font-size:12px; font-weight:500; color:#3B6D11;">
                <span style="width:7px; height:7px; border-radius:50%;
                             background:#639922; display:inline-block;"></span>
                Active
              </span>
            @elseif($case->status === 'on_hold')
              <span style="display:inline-flex; align-items:center; gap:6px;
                           font-size:12px; font-weight:500; color:#854F0B;">
                <span style="width:7px; height:7px; border-radius:50%;
                             background:#EF9F27; display:inline-block;"></span>
                On Hold
              </span>
            @else
              <span style="display:inline-flex; align-items:center; gap:6px;
                           font-size:12px; font-weight:500; color:#6b7280;">
                <span style="width:7px; height:7px; border-radius:50%;
                             background:#9ca3af; display:inline-block;"></span>
                Closed
              </span>
            @endif
          </td>

          {{-- Start Date --}}
          <td style="padding:14px 12px; font-size:13px; color:#374151;">
            {{ $case->injury_date?->format('M d, Y') ?? '—' }}
          </td>

          {{-- Actions --}}
          <td style="padding:14px 24px 14px 12px;">
            <div class="cl-row-actions">
              <button type="button"
                      class="cl-icon-btn"
                      aria-label="Edit case"
                      title="Edit case"
                      x-on:click="editCaseModalOpen = true; $wire.openEditCase({{ $case->id }})">
                <x-physio.icon name="pencil" class="pp-icon" aria-hidden="true" />
              </button>
              <a href="{{ \Filament\Facades\Filament::getUrl() }}/patients/case?patient_id=@eid($patient->id)&case_id=@eid($case->id)"
                 class="cl-icon-btn cl-icon-btn--view"
                 aria-label="View case details"
                 title="View case details">
                <x-physio.icon name="eye" class="pp-icon" aria-hidden="true" />
              </a>
            </div>
          </td>

        </tr>
        @empty
        <tr>
          <td colspan="8" style="padding:48px 24px; text-align:center;">
            <x-physio.icon name="folder" class="pp-icon pp-icon--empty mx-auto!" aria-hidden="true" />
            @if ($isSearching && $hasAnyCases)
              <p style="font-size:14px; font-weight:500; color:#6b7280; margin-bottom:4px;">No cases match your search.</p>
              <p style="font-size:12px; color:#9ca3af;">Try a different title or clear the search field.</p>
            @else
              <p style="font-size:14px; font-weight:500; color:#6b7280; margin-bottom:4px;">No cases yet.</p>
              <p style="font-size:12px; color:#9ca3af;">Open a new case to start tracking this patient's injury or rehabilitation episode.</p>
            @endif
          </td>
        </tr>
        @endforelse
      </tbody>
    </table>

    {{-- Mobile card list — shown below md breakpoint instead of the table. --}}
    <div class="block md:hidden divide-y divide-gray-100">
      @forelse($cases as $index => $case)
        <div wire:key="case-card-{{ $case->id }}" class="p-4 flex flex-col gap-2 {{ $case->status !== 'active' ? 'opacity-65' : '' }}">
          <div class="flex items-start justify-between gap-3">
            <div class="flex-1 min-w-0">
              <p class="text-sm font-medium text-gray-900 truncate">{{ $case->title ?? '—' }}</p>
              @if($case->cause)
                <p class="text-xs text-gray-400 mt-0.5 truncate">{{ $case->cause }}</p>
              @endif
            </div>
            @if($case->status === 'active')
              <span class="flex-shrink-0 inline-flex items-center gap-1.5 text-xs font-medium text-green-700">
                <span class="w-2 h-2 rounded-full bg-green-600 inline-block"></span>
                Active
              </span>
            @elseif($case->status === 'on_hold')
              <span class="flex-shrink-0 inline-flex items-center gap-1.5 text-xs font-medium text-amber-700">
                <span class="w-2 h-2 rounded-full bg-amber-500 inline-block"></span>
                On Hold
              </span>
            @else
              <span class="flex-shrink-0 inline-flex items-center gap-1.5 text-xs font-medium text-gray-500">
                <span class="w-2 h-2 rounded-full bg-gray-400 inline-block"></span>
                Closed
              </span>
            @endif
          </div>

          <div class="flex flex-wrap gap-2 items-center">
            @if($case->body_area)
              <span class="text-[11px] font-medium px-2.5 py-0.5 rounded-full" style="{{ $clBodyAreaStyle($case->body_area) }}">{{ $case->body_area }}</span>
            @endif
            @if($case->severity === 'severe')
              <span class="text-[11px] font-medium px-2.5 py-0.5 rounded-full" style="background:#FCEBEB; color:#A32D2D;">Severe</span>
            @elseif($case->severity === 'moderate')
              <span class="text-[11px] font-medium px-2.5 py-0.5 rounded-full" style="background:#FAEEDA; color:#854F0B;">Moderate</span>
            @elseif($case->severity === 'mild')
              <span class="text-[11px] font-medium px-2.5 py-0.5 rounded-full" style="background:#EAF3DE; color:#3B6D11;">Mild</span>
            @endif
            <span class="text-xs text-gray-500 ml-auto">
              {{ $case->injury_date?->format('M d, Y') ?? '—' }}
            </span>
          </div>

          <div class="cl-row-actions justify-end!">
            <button type="button"
                    class="cl-icon-btn min-h-[44px]! min-w-[44px]!"
                    aria-label="Edit case"
                    title="Edit case"
                    x-on:click="editCaseModalOpen = true; $wire.openEditCase({{ $case->id }})">
              <x-physio.icon name="pencil" class="pp-icon" aria-hidden="true" />
            </button>
            <a href="{{ \Filament\Facades\Filament::getUrl() }}/patients/case?patient_id=@eid($patient->id)&case_id=@eid($case->id)"
               class="cl-icon-btn cl-icon-btn--view min-h-[44px]! min-w-[44px]!"
               aria-label="View case details"
               title="View case details">
              <x-physio.icon name="eye" class="pp-icon" aria-hidden="true" />
            </a>
          </div>
        </div>
      @empty
        <div class="p-6 text-center">
          @if ($isSearching && $hasAnyCases)
            <p class="text-sm font-medium text-gray-500 mb-1">No cases match your search.</p>
            <p class="text-xs text-gray-400">Try a different title or clear the search field.</p>
          @else
            <p class="text-sm font-medium text-gray-500 mb-1">No cases yet.</p>
            <p class="text-xs text-gray-400">Click + New Case to create the first case for this patient.</p>
          @endif
        </div>
      @endforelse
    </div>

    <div class="cl-pagination">
      <x-ui.pagination-numbered
        :total="$casesTotal"
        :per-page="$this->perPage"
        :current-page="$this->effectivePage"
        :last-page="$this->casesLastPage"
        label="cases"
      />
    </div>

  </div>

  @include('filament.physio.patients.partials.create-case-modal')
  @include('filament.physio.patients.partials.edit-case-modal')

</div>
</x-filament::page>
