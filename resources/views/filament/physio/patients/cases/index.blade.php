<x-filament::page>
@include('filament.physio.patients._responsive-utils')
@php
    $patient = $this->patient;
    $cases = $this->cases;
@endphp
<link rel="stylesheet"
  href="{{ asset('css/filament/Physio/Patient/patientCase.css') }}?v={{ filemtime(public_path('css/filament/Physio/Patient/patientCase.css')) }}">
<link rel="stylesheet"
  href="{{ asset('css/filament/modal-overlay.css') }}?v={{ filemtime(public_path('css/filament/modal-overlay.css')) }}">

<div class="cases-page p-4! md:px-8! md:py-4!"
     style="background:#f9fafb; min-height:100vh; padding:16px 32px;"
     x-data="{ patientInfoToast: false, patientInfoToastMsg: '' }"
     @notify.window="patientInfoToastMsg = $event.detail.message || ''; patientInfoToast = true; clearTimeout(window.__piToastT); window.__piToastT = setTimeout(() => { patientInfoToast = false }, 3000)">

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
  <div style="background:#ffffff; border:1px solid #e5e7eb;
              border-radius:12px; overflow:hidden;">

    {{-- Card header --}}
    <div style="display:flex; justify-content:space-between; align-items:center;
                padding:16px 24px; border-bottom:1px solid #f3f4f6;">
      <p style="font-size:13px; color:#6b7280;">
        {{ $cases->count() }} {{ Str::plural('case', $cases->count()) }} found
      </p>
      <button type="button"
              wire:click="openCaseModal"
              wire:loading.attr="disabled"
              wire:target="openCaseModal"
        style="font-size:13px; font-weight:500; color:#ffffff;
               background:#185FA5; border:none; border-radius:8px;
               padding:8px 16px; cursor:pointer; display:flex;
               align-items:center; gap:6px;">
        <span wire:loading.remove wire:target="openCaseModal">+ New Case</span>
        <span wire:loading wire:target="openCaseModal">Opening…</span>
      </button>
    </div>

    {{-- Table (desktop / tablet) --}}
    <table class="hidden md:table" style="width:100%; border-collapse:collapse;">
      <thead>
        <tr style="background:#f9fafb; border-bottom:1px solid #f3f4f6;">
          <th style="font-size:11px; color:#9ca3af; text-transform:uppercase;
                     letter-spacing:0.05em; padding:10px 24px; text-align:left;
                     width:40px;">#</th>
          <th style="font-size:11px; color:#9ca3af; text-transform:uppercase;
                     letter-spacing:0.05em; padding:10px 12px; text-align:left;">
            Case Title
          </th>
          <th style="font-size:11px; color:#9ca3af; text-transform:uppercase;
                     letter-spacing:0.05em; padding:10px 12px; text-align:left;">
            Body Area
          </th>
          <th style="font-size:11px; color:#9ca3af; text-transform:uppercase;
                     letter-spacing:0.05em; padding:10px 12px; text-align:left;">
            Severity
          </th>
          <th style="font-size:11px; color:#9ca3af; text-transform:uppercase;
                     letter-spacing:0.05em; padding:10px 12px; text-align:left;">
            Status
          </th>
          <th style="font-size:11px; color:#9ca3af; text-transform:uppercase;
                     letter-spacing:0.05em; padding:10px 12px; text-align:left;">
            Start Date
          </th>
          <th style="width:120px;"></th>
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
            @if($case->injury_type)
              <p style="font-size:11px; color:#9ca3af; margin-top:2px;">
                {{ $case->injury_type }}
              </p>
            @endif
          </td>

          {{-- Body Area --}}
          <td style="padding:14px 12px;">
            @if($case->body_area)
              <span style="font-size:11px; font-weight:500; padding:3px 10px;
                           border-radius:20px; background:#E6F1FB; color:#185FA5;">
                {{ $case->body_area }}
              </span>
            @else
              <span style="color:#d1d5db;">—</span>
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
              <span style="color:#d1d5db;">—</span>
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
            <a href="{{ \Filament\Facades\Filament::getUrl() }}/patients/case?patient_id=@eid($patient->id)&case_id=@eid($case->id)"
               style="font-size:12px; font-weight:500; color:#185FA5;
                      border:1px solid #B5D4F4; border-radius:8px;
                      padding:6px 14px; text-decoration:none;
                      display:inline-block; background:#ffffff;
                      transition:background 0.15s;"
               onmouseover="this.style.background='#E6F1FB'"
               onmouseout="this.style.background='#ffffff'">
              View Details
            </a>
          </td>

        </tr>
        @empty
        <tr>
          <td colspan="7"
            style="padding:48px 24px; text-align:center;">
            <p style="font-size:14px; font-weight:500; color:#6b7280;
                      margin-bottom:4px;">
              No cases yet.
            </p>
            <p style="font-size:12px; color:#9ca3af;">
              Click + New Case to create the first case for this patient.
            </p>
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
              @if($case->injury_type)
                <p class="text-xs text-gray-400 mt-0.5 truncate">{{ $case->injury_type }}</p>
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
              <span class="text-[11px] font-medium px-2.5 py-0.5 rounded-full" style="background:#E6F1FB; color:#185FA5;">{{ $case->body_area }}</span>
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

          <a href="{{ \Filament\Facades\Filament::getUrl() }}/patients/case?patient_id=@eid($patient->id)&case_id=@eid($case->id)"
             class="w-full text-center inline-flex items-center justify-center min-h-[44px] text-sm font-medium rounded-lg border bg-white"
             style="color:#185FA5; border-color:#B5D4F4;">
            View Details
          </a>
        </div>
      @empty
        <div class="p-6 text-center">
          <p class="text-sm font-medium text-gray-500 mb-1">No cases yet.</p>
          <p class="text-xs text-gray-400">Click + New Case to create the first case for this patient.</p>
        </div>
      @endforelse
    </div>

  </div>

  {{-- NEW CASE — centered dialog                                       --}}
  {{-- Centering uses .tl-modal-overlay class (display:flex !important   --}}
  {{-- when .is-open) instead of inline style + x-show, because          --}}
  {{-- Livewire morphdom can strip inline display:flex during            --}}
  {{-- re-renders and collapse the flex centering. Toggling a class via  --}}
  {{-- x-bind:class never touches inline style and survives morphs.      --}}
  {{--                                                                   --}}
  {{-- Teleported to body so position:fixed escapes any Filament parent  --}}
  {{-- with `transform` / `filter` (those break fixed positioning).      --}}
  <template x-teleport="body">
    <div
      class="tl-modal-overlay"
      x-bind:class="{ 'is-open': $wire.showCaseModal }"
      x-cloak
      wire:click.self="closeCaseModal"
    >
      <div class="mx-4 md:mx-0 p-5! md:p-8!" style="position: relative; z-index: 10000; background:#ffffff; width:100%; max-width:640px;
                  border-radius:16px; padding:32px;
                  max-height:90vh; overflow-y:auto;
                  box-shadow:0 20px 60px rgba(0,0,0,0.12);"
           wire:click.stop>

      {{-- Modal header --}}
      <div style="display:flex; justify-content:space-between;
                  align-items:flex-start; margin-bottom:24px;">
        <div>
          <p style="font-size:10px; font-weight:500; color:#185FA5;
                    text-transform:uppercase; letter-spacing:0.07em;
                    margin-bottom:4px;">New Case</p>
          <p style="font-size:20px; font-weight:500; color:#111827;">
            Create Case
          </p>
        </div>
        <button type="button" wire:click="closeCaseModal"
          style="font-size:18px; color:#9ca3af; background:none;
                 border:none; cursor:pointer; line-height:1;
                 padding:4px;">✕</button>
      </div>

      {{-- Row 1: Case title (full width) --}}
      <div style="margin-bottom:16px;">
        <label style="display:block; font-size:13px; font-weight:500;
                      color:#374151; margin-bottom:6px;">
          Case title <span style="color:#dc2626;">*</span>
        </label>
        <input type="text" wire:model="caseForm.title"
               placeholder="e.g. Left Knee Rehabilitation"
               style="width:100%; border:1px solid #e5e7eb; border-radius:8px;
                      padding:9px 12px; font-size:13px; color:#111827;
                      outline:none; box-sizing:border-box;">
        @error('caseForm.title')
          <p style="font-size:11px; color:#dc2626; margin-top:3px;">
            {{ $message }}
          </p>
        @enderror
      </div>

      {{-- Row 2: Body area + Severity (2 columns) --}}
      <div class="grid! grid-cols-1! md:grid-cols-2!" style="display:grid; grid-template-columns:1fr 1fr;
                  gap:12px; margin-bottom:16px;">
        <div>
          <label style="display:block; font-size:13px; font-weight:500;
                        color:#374151; margin-bottom:6px;">
            Body area <span style="color:#dc2626;">*</span>
          </label>
          <select wire:model="caseForm.body_area"
            style="width:100%; border:1px solid #e5e7eb; border-radius:8px;
                   padding:9px 12px; font-size:13px; color:#111827;
                   outline:none; background:#ffffff; box-sizing:border-box;">
            <option value="">Select body area</option>
            <option value="Neck">Neck</option>
            <option value="Shoulder">Shoulder</option>
            <option value="Elbow">Elbow</option>
            <option value="Wrist">Wrist</option>
            <option value="Hand">Hand</option>
            <option value="Upper Back">Upper Back</option>
            <option value="Lower Back">Lower Back</option>
            <option value="Hip">Hip</option>
            <option value="Knee">Knee</option>
            <option value="Ankle">Ankle</option>
            <option value="Foot">Foot</option>
            <option value="Other">Other</option>
          </select>
          @error('caseForm.body_area')
            <p style="font-size:11px; color:#dc2626; margin-top:3px;">
              {{ $message }}
            </p>
          @enderror
        </div>
        <div>
          <label style="display:block; font-size:13px; font-weight:500;
                        color:#374151; margin-bottom:6px;">
            Severity
          </label>
          <select wire:model="caseForm.severity"
            style="width:100%; border:1px solid #e5e7eb; border-radius:8px;
                   padding:9px 12px; font-size:13px; color:#111827;
                   outline:none; background:#ffffff; box-sizing:border-box;">
            <option value="">— None —</option>
            <option value="mild">Mild</option>
            <option value="moderate">Moderate</option>
            <option value="severe">Severe</option>
          </select>
        </div>
      </div>

      {{-- Row 3: Case type + Case date (2 columns) --}}
      <div class="grid! grid-cols-1! md:grid-cols-2!" style="display:grid; grid-template-columns:1fr 1fr;
                  gap:12px; margin-bottom:16px;">
        <div>
          <label style="display:block; font-size:13px; font-weight:500;
                        color:#374151; margin-bottom:6px;">
            Case type
          </label>
          <input type="text" wire:model="caseForm.injury_type"
                 placeholder="e.g. Sports injury"
                 style="width:100%; border:1px solid #e5e7eb; border-radius:8px;
                        padding:9px 12px; font-size:13px; color:#111827;
                        outline:none; box-sizing:border-box;">
        </div>
        <div>
          <label style="display:block; font-size:13px; font-weight:500;
                        color:#374151; margin-bottom:6px;">
            Case date
          </label>
          <input type="date" wire:model="caseForm.injury_date"
                 style="width:100%; border:1px solid #e5e7eb; border-radius:8px;
                        padding:9px 12px; font-size:13px; color:#111827;
                        outline:none; box-sizing:border-box;">
        </div>
      </div>

      {{-- Row 4: Cause (full width) --}}
      <div style="margin-bottom:16px;">
        <label style="display:block; font-size:13px; font-weight:500;
                      color:#374151; margin-bottom:6px;">
          Cause
        </label>
        <input type="text" wire:model="caseForm.cause"
               placeholder="e.g. Fall, accident, sports..."
               style="width:100%; border:1px solid #e5e7eb; border-radius:8px;
                      padding:9px 12px; font-size:13px; color:#111827;
                      outline:none; box-sizing:border-box;">
      </div>

      {{-- Row 5: Diagnosis (full width) --}}
      <div style="margin-bottom:16px;">
        <label style="display:block; font-size:13px; font-weight:500;
                      color:#374151; margin-bottom:6px;">
          Diagnosis
        </label>
        <textarea wire:model="caseForm.diagnose" rows="3"
                  placeholder="Enter diagnosis details..."
                  style="width:100%; border:1px solid #e5e7eb; border-radius:8px;
                         padding:9px 12px; font-size:13px; color:#111827;
                         outline:none; resize:vertical; box-sizing:border-box;"></textarea>
      </div>

      {{-- Row 6: Notes (full width) --}}
      <div style="margin-bottom:28px;">
        <label style="display:block; font-size:13px; font-weight:500;
                      color:#374151; margin-bottom:6px;">
          Notes
        </label>
        <textarea wire:model="caseForm.notes" rows="3"
                  placeholder="Any additional notes..."
                  style="width:100%; border:1px solid #e5e7eb; border-radius:8px;
                         padding:9px 12px; font-size:13px; color:#111827;
                         outline:none; resize:vertical; box-sizing:border-box;"></textarea>
      </div>

      {{-- Footer buttons --}}
      <div class="flex! flex-col-reverse md:flex-row md:justify-end! gap-2 md:gap-2.5" style="display:flex; justify-content:flex-end; gap:10px;
                  padding-top:20px; border-top:1px solid #f3f4f6;">
        <button type="button" wire:click="closeCaseModal"
          class="w-full! md:w-auto! min-h-[44px] md:min-h-0"
          style="font-size:13px; color:#6b7280; background:none;
                 border:none; cursor:pointer; padding:8px 16px;">
          Cancel
        </button>
        <button type="button"
                wire:click="createCase"
                wire:loading.attr="disabled"
                wire:target="createCase"
          class="w-full! md:w-auto! min-h-[44px] md:min-h-0"
          style="font-size:13px; font-weight:500; color:#ffffff;
                 background:#185FA5; border:none; border-radius:8px;
                 padding:9px 24px; cursor:pointer;">
          <span wire:loading.remove wire:target="createCase">Create Case</span>
          <span wire:loading wire:target="createCase">Creating…</span>
        </button>
      </div>

      </div>
    </div>
  </template>

</div>
</x-filament::page>
