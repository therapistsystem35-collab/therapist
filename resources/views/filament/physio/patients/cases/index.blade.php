<x-filament::page>
@include('filament.physio.patients._responsive-utils')
@php
    $patient = $this->patient;
    $cases = $this->cases;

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

<style>
.cl-page { background: #f9fafb; min-height: 100vh; padding: 16px 32px; }
.cl-card { background: #ffffff; border: 1px solid #e5e7eb; border-radius: 12px; overflow: hidden; }
.cl-table th { font-size: 11px; font-weight: 600; text-transform: uppercase; letter-spacing: 0.05em; color: #9CA3AF; padding: 10px 12px; text-align: left; border-bottom: 1px solid #f3f4f6; background: #f9fafb; }
.cl-table td { font-size: 13px; padding: 14px 12px; border-bottom: 1px solid #f9fafb; }
.cl-table tr:hover td { background: #f9fafb; }
.cl-badge-done { font-size: 11px; font-weight: 500; background: #d1fae5; color: #065f46; border-radius: 99px; padding: 3px 10px; }
.cl-badge-pending { font-size: 11px; font-weight: 500; background: #fef3c7; color: #92400e; border-radius: 99px; padding: 3px 10px; }
.cl-btn-primary { font-size: 13px; font-weight: 500; background: #1d4ed8; color: #fff; border: none; border-radius: 8px; padding: 8px 16px; cursor: pointer; display: inline-flex; align-items: center; gap: 6px; }
@media (max-width: 768px) { .cl-page { padding: 16px; } }
</style>
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/@tabler/icons-webfont@3.26.0/dist/tabler-icons.min.css">
<link rel="stylesheet"
  href="{{ asset('css/filament/Physio/Patient/patientCase.css') }}?v={{ filemtime(public_path('css/filament/Physio/Patient/patientCase.css')) }}">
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

  {{-- Breadcrumb --}}
  <p class="truncate max-w-xs md:max-w-none" style="font-size:12px; color:#9ca3af; margin-bottom:6px;">
    <a href="{{ \Filament\Facades\Filament::getUrl() }}/patients"
       style="color:#9ca3af; text-decoration:none;">Patients</a>
    ›
    <a href="{{ \Filament\Facades\Filament::getUrl() }}/patients/profile?patient_id=@eid($patient->id)"
       style="color:#9ca3af; text-decoration:none;">
      {{ $patient->fullName() }}
    </a>
    › Cases
  </p>

  {{-- Page title --}}
  <p class="text-xl! md:text-2xl!" style="font-size:22px; font-weight:500; color:#111827; margin-bottom:20px;">
    Cases
  </p>

  {{-- Cases card --}}
  <div class="cl-card">

    {{-- Card header --}}
    <div style="display:flex; justify-content:space-between; align-items:center;
                padding:16px 24px; border-bottom:1px solid #f3f4f6;">
      <p style="font-size:13px; color:#6b7280;">
        {{ $cases->count() }} {{ Str::plural('case', $cases->count()) }} found
      </p>
      <button type="button" class="cl-btn-primary"
              x-on:click="createCaseModalOpen = true; createCaseSubmitting = false; $wire.resetCreateCaseForm()">
        + New Case
      </button>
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
          <th style="width:180px;"></th>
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
            {{ $index + 1 }}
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
            <div style="display:flex; gap:8px; flex-wrap:wrap;">
              <button type="button"
                      style="font-size:12px; font-weight:500; color:#374151;
                             border:1px solid #e5e7eb; border-radius:8px;
                             padding:6px 12px; background:#ffffff; cursor:pointer;"
                      x-on:click="editCaseModalOpen = true; $wire.openEditCase({{ $case->id }})">
                Edit
              </button>
              <a href="{{ \Filament\Facades\Filament::getUrl() }}/patients/case?patient_id=@eid($patient->id)&case_id=@eid($case->id)"
                 style="font-size:12px; font-weight:500; color:#185FA5;
                        border:1px solid #B5D4F4; border-radius:8px;
                        padding:6px 12px; text-decoration:none;
                        display:inline-block; background:#ffffff;">
                View Details
              </a>
            </div>
          </td>

        </tr>
        @empty
        <tr>
          <td colspan="8" style="padding:48px 24px; text-align:center;">
            <i class="ti ti-folder" style="font-size:40px;color:#d1d5db;display:block;margin-bottom:12px;margin-left:auto;margin-right:auto;" aria-hidden="true"></i>
            <p style="font-size:14px; font-weight:500; color:#6b7280; margin-bottom:4px;">No cases yet.</p>
            <p style="font-size:12px; color:#9ca3af;">Open a new case to start tracking this patient's injury or rehabilitation episode.</p>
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

          <div class="flex gap-2">
            <button type="button"
                    class="flex-1 text-center inline-flex items-center justify-center min-h-[44px] text-sm font-medium rounded-lg border bg-white text-gray-700 border-gray-200"
                    x-on:click="editCaseModalOpen = true; $wire.openEditCase({{ $case->id }})">
              Edit
            </button>
            <a href="{{ \Filament\Facades\Filament::getUrl() }}/patients/case?patient_id=@eid($patient->id)&case_id=@eid($case->id)"
               class="flex-1 text-center inline-flex items-center justify-center min-h-[44px] text-sm font-medium rounded-lg border bg-white"
               style="color:#185FA5; border-color:#B5D4F4;">
              View Details
            </a>
          </div>
        </div>
      @empty
        <div class="p-6 text-center">
          <p class="text-sm font-medium text-gray-500 mb-1">No cases yet.</p>
          <p class="text-xs text-gray-400">Click + New Case to create the first case for this patient.</p>
        </div>
      @endforelse
    </div>

  </div>

  @include('filament.physio.patients.partials.create-case-modal')
  @include('filament.physio.patients.partials.edit-case-modal')

</div>
</x-filament::page>
