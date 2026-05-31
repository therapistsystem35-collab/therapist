<x-filament::page>
@include('filament.physio.patients._responsive-utils')
@php
    $patient = $this->patient;
    $case = $this->case;
    $session = $this->session;
    $exercises = $this->exercises;
    $availableExercises = $this->availableExercises;
@endphp
<link rel="stylesheet"
  href="{{ asset('css/filament/Physio/Patient/patientSessionDetail.css') }}?v={{ filemtime(public_path('css/filament/Physio/Patient/patientSessionDetail.css')) }}">
<link rel="stylesheet"
  href="{{ asset('css/filament/modal-overlay.css') }}?v={{ filemtime(public_path('css/filament/modal-overlay.css')) }}">

<div class="p-4! md:px-8! md:py-4!" style="background:#f9fafb; min-height:100vh; padding:16px 32px;"
     x-data="{
         patientInfoToast: false,
         patientInfoToastMsg: '',
         saveSessionSubmitting: false,
         updateExerciseSubmitting: false,
         removeExerciseSubmitting: false,
         saveExerciseSubmitting: false,
         runWire(flag, callback) {
             return window.tlRunWire(this, flag, callback);
         },
     }"
     @notify.window="patientInfoToastMsg = $event.detail.message || ''; patientInfoToast = true; clearTimeout(window.__piToastT); window.__piToastT = setTimeout(() => { patientInfoToast = false }, 3000)">
  <div x-show="patientInfoToast" x-cloak x-text="patientInfoToastMsg"
       style="position:fixed; top:20px; right:20px; z-index:100; background:#111827; color:#ffffff; font-size:13px; padding:10px 16px; border-radius:8px; box-shadow:0 4px 12px rgba(0,0,0,0.15);"></div>

  {{-- Breadcrumb --}}
  <p class="truncate max-w-xs md:max-w-none" style="font-size:12px; color:#9ca3af; margin-bottom:6px;">
    <a href="{{ \Filament\Facades\Filament::getUrl() }}/patients"
       style="color:#9ca3af; text-decoration:none;">Patients</a>
    ›
    <a href="{{ \Filament\Facades\Filament::getUrl() }}/patients/profile?patient_id=@eid($patient->id)"
       style="color:#9ca3af; text-decoration:none;">
      {{ $patient->fullName() }}
    </a>
    ›
    <a href="{{ \Filament\Facades\Filament::getUrl() }}/patients/cases?patient_id=@eid($patient->id)"
       style="color:#9ca3af; text-decoration:none;">Cases</a>
    ›
    <a href="{{ \Filament\Facades\Filament::getUrl() }}/patients/case?patient_id=@eid($patient->id)&case_id=@eid($case->id)"
       style="color:#9ca3af; text-decoration:none;">
      {{ $case->title ?? 'Case' }}
    </a>
    › Session {{ $session->session_date->format('M d, Y') }}
  </p>

  {{-- Page title --}}
  <p class="text-xl! md:text-2xl!" style="font-size:22px; font-weight:500; color:#111827; margin-bottom:20px;">
    Session — {{ $session->session_date->format('M d, Y') }}
  </p>

  {{-- HEADER CARD --}}
  <div class="p-4! md:p-6!" style="background:#ffffff; border:1px solid #e5e7eb;
              border-radius:12px; padding:20px 24px; margin-bottom:12px;">

    <div class="flex! flex-col md:flex-row items-stretch! md:items-start! md:justify-between! gap-3" style="display:flex; justify-content:space-between; align-items:flex-start;">

      {{-- Session summary pills --}}
      <div style="display:flex; gap:8px; flex-wrap:wrap; align-items:center;">

        {{-- Date --}}
        <span style="font-size:12px; font-weight:500; padding:4px 12px;
                     border-radius:20px; background:#f3f4f6; color:#374151;">
          {{ $session->session_date->format('M d, Y') }}
        </span>

        {{-- Duration --}}
        @if($session->duration_minutes)
          <span style="font-size:12px; font-weight:500; padding:4px 12px;
                       border-radius:20px; background:#E6F1FB; color:#185FA5;">
            {{ $session->duration_minutes }} min
          </span>
        @endif

        {{-- Pain --}}
        @if($session->pain_level_before !== null && $session->pain_level_after !== null)
          <span style="font-size:12px; font-weight:500; padding:4px 12px;
                       border-radius:20px;
                       background:{{ $session->pain_level_after < $session->pain_level_before ? '#EAF3DE' : '#FCEBEB' }};
                       color:{{ $session->pain_level_after < $session->pain_level_before ? '#3B6D11' : '#A32D2D' }};">
            Pain: {{ $session->pain_level_before }} → {{ $session->pain_level_after }}
            {{ $session->pain_level_after < $session->pain_level_before ? '↓' : '↑' }}
          </span>
        @endif

        {{-- Therapist --}}
        <span style="font-size:12px; color:#6b7280;">
          By: {{ $session->therapist?->fullName() ?? 'Unknown' }}
        </span>

      </div>

      {{-- Action buttons --}}
      <div class="flex! flex-col md:flex-row md:items-center! gap-2 w-full md:w-auto" style="display:flex; gap:8px; align-items:center;">

        <button wire:click="editSession"
          class="w-full! md:w-auto! min-h-[44px] md:min-h-0"
          style="font-size:12px; color:#374151; background:#ffffff;
                 border:1px solid #e5e7eb; border-radius:8px;
                 padding:7px 16px; cursor:pointer;">
          Edit Session
        </button>
        <button wire:click="openDeleteSessionModal"
          class="w-full! md:w-auto! min-h-[44px] md:min-h-0"
          style="font-size:12px; color:#A32D2D; background:#ffffff;
                 border:1px solid #F09595; border-radius:8px;
                 padding:7px 16px; cursor:pointer;">
          Delete Session
        </button>

      </div>
    </div>
  </div>

  {{-- SESSION INFO CARD --}}
  <div class="p-4! md:p-6!" style="background:#ffffff; border:1px solid #e5e7eb;
              border-radius:12px; padding:20px 24px; margin-bottom:12px;">

    <div style="display:flex; justify-content:space-between;
                align-items:center; margin-bottom:16px;">
      <p style="font-size:11px; font-weight:500; color:#9ca3af;
                text-transform:uppercase; letter-spacing:0.07em;">
        Session Info
      </p>
      @if(!$editingSession)
        <button wire:click="editSession"
          style="font-size:12px; color:#9ca3af; background:none;
                 border:none; cursor:pointer;">
          ✎ Edit
        </button>
      @endif
    </div>

    @if(!$editingSession)
    {{-- Read mode --}}
    <div class="grid! grid-cols-1! md:grid-cols-2! xl:grid-cols-3!" style="display:grid; grid-template-columns:1fr 1fr 1fr;
                gap:16px; margin-bottom:16px;">
      <div>
        <p style="font-size:11px; color:#9ca3af; text-transform:uppercase;
                  letter-spacing:0.05em; margin-bottom:4px;">Date</p>
        <p style="font-size:13px; font-weight:500; color:#111827;">
          {{ $session->session_date->format('M d, Y') }}
        </p>
      </div>
      <div>
        <p style="font-size:11px; color:#9ca3af; text-transform:uppercase;
                  letter-spacing:0.05em; margin-bottom:4px;">Duration</p>
        <p style="font-size:13px; font-weight:500; color:#111827;">
          {{ $session->duration_minutes ? $session->duration_minutes . ' min' : '—' }}
        </p>
      </div>
      <div>
        <p style="font-size:11px; color:#9ca3af; text-transform:uppercase;
                  letter-spacing:0.05em; margin-bottom:4px;">Pain before</p>
        <p style="font-size:13px; font-weight:500; color:#111827;">
          {{ $session->pain_level_before ?? '—' }}
        </p>
      </div>
      <div>
        <p style="font-size:11px; color:#9ca3af; text-transform:uppercase;
                  letter-spacing:0.05em; margin-bottom:4px;">Pain after</p>
        <p style="font-size:13px; font-weight:500; color:#111827;">
          {{ $session->pain_level_after ?? '—' }}
        </p>
      </div>
      <div>
        <p style="font-size:11px; color:#9ca3af; text-transform:uppercase;
                  letter-spacing:0.05em; margin-bottom:4px;">Progression</p>
        <p style="font-size:13px; font-weight:500; color:#111827;">
          {{ $session->progression_evaluation ?? '—' }}
        </p>
      </div>
    </div>
    <div>
      <p style="font-size:11px; color:#9ca3af; text-transform:uppercase;
                letter-spacing:0.05em; margin-bottom:4px;">Notes</p>
      <p style="font-size:13px; font-weight:500; color:#111827;
                white-space:pre-wrap;">
        {{ $session->notes ?? '—' }}
      </p>
    </div>

    @else
    {{-- Edit mode --}}
    <div class="grid! grid-cols-1! md:grid-cols-2! xl:grid-cols-3!" style="display:grid; grid-template-columns:1fr 1fr 1fr;
                gap:16px; margin-bottom:16px;">
      <div>
        <label style="display:block; font-size:13px; font-weight:500;
                      color:#374151; margin-bottom:6px;">
          Date <span style="color:#dc2626;">*</span>
        </label>
        <input type="date" wire:model="sessionEdit_date"
               style="width:100%; border:1px solid #e5e7eb; border-radius:8px;
                      padding:8px 12px; font-size:13px; outline:none;
                      box-sizing:border-box;">
        @error('sessionEdit_date')
          <p style="font-size:11px; color:#dc2626; margin-top:3px;">{{ $message }}</p>
        @enderror
      </div>
      <div>
        <label style="display:block; font-size:13px; font-weight:500;
                      color:#374151; margin-bottom:6px;">
          Duration (minutes)
        </label>
        <input type="number" wire:model="sessionEdit_duration"
               min="1" max="480" placeholder="e.g. 45"
               style="width:100%; border:1px solid #e5e7eb; border-radius:8px;
                      padding:8px 12px; font-size:13px; outline:none;
                      box-sizing:border-box;">
      </div>
      <div>
        <label style="display:block; font-size:13px; font-weight:500;
                      color:#374151; margin-bottom:6px;">
          Pain before (0-10)
        </label>
        <input type="number" wire:model="sessionEdit_pain_before"
               min="0" max="10"
               style="width:100%; border:1px solid #e5e7eb; border-radius:8px;
                      padding:8px 12px; font-size:13px; outline:none;
                      box-sizing:border-box;">
      </div>
      <div>
        <label style="display:block; font-size:13px; font-weight:500;
                      color:#374151; margin-bottom:6px;">
          Pain after (0-10)
        </label>
        <input type="number" wire:model="sessionEdit_pain_after"
               min="0" max="10"
               style="width:100%; border:1px solid #e5e7eb; border-radius:8px;
                      padding:8px 12px; font-size:13px; outline:none;
                      box-sizing:border-box;">
      </div>
      <div>
        <label style="display:block; font-size:13px; font-weight:500;
                      color:#374151; margin-bottom:6px;">
          Progression evaluation
        </label>
        <input type="text" wire:model="sessionEdit_progression"
               placeholder="e.g. Improving..."
               style="width:100%; border:1px solid #e5e7eb; border-radius:8px;
                      padding:8px 12px; font-size:13px; outline:none;
                      box-sizing:border-box;">
      </div>
    </div>
    <div style="margin-bottom:16px;">
      <label style="display:block; font-size:13px; font-weight:500;
                    color:#374151; margin-bottom:6px;">Notes</label>
      <textarea wire:model="sessionEdit_notes" rows="4"
                style="width:100%; border:1px solid #e5e7eb; border-radius:8px;
                       padding:8px 12px; font-size:13px; outline:none;
                       resize:vertical; box-sizing:border-box;"></textarea>
    </div>

    <div class="flex! flex-col-reverse md:flex-row md:justify-end! gap-2 md:gap-2.5" style="display:flex; justify-content:flex-end; gap:10px;">
      <button wire:click="cancelSession"
        class="w-full! md:w-auto! min-h-[44px] md:min-h-0"
        style="font-size:13px; color:#6b7280; background:none;
               border:none; cursor:pointer; padding:6px 12px;">
        Cancel
      </button>
      <button type="button"
              x-bind:disabled="saveSessionSubmitting"
              x-on:click="runWire('saveSessionSubmitting', () => $wire.saveSession())"
        class="w-full! md:w-auto! min-h-[44px] md:min-h-0"
        style="font-size:13px; font-weight:500; color:#ffffff;
               background:#185FA5; border:none; border-radius:8px;
               padding:8px 20px; cursor:pointer;">
        <x-loading.busy-button alpine-busy="saveSessionSubmitting" idle-label="Save changes" busy-label="Saving…" />
      </button>
    </div>
    @endif

  </div>

  @include('filament.physio.partials.assessments.section')

  {{-- EXERCISES CARD --}}
  <div style="background:#ffffff; border:1px solid #e5e7eb;
              border-radius:12px; overflow:hidden; margin-bottom:12px;">

    {{-- Card header --}}
    <div style="display:flex; justify-content:space-between;
                align-items:center; padding:16px 24px;
                border-bottom:1px solid #f3f4f6;">
      <p style="font-size:11px; font-weight:500; color:#9ca3af;
                text-transform:uppercase; letter-spacing:0.07em;">
        Exercises
      </p>
      @if(!$showAddExercise)
      <button wire:click="showAddExerciseForm"
        style="font-size:11px; padding:4px 12px; color:#185FA5;
               border:1px solid #B5D4F4; border-radius:8px;
               background:transparent; cursor:pointer;">
        + Add Exercise
      </button>
      @endif
    </div>

    <table class="hidden md:table" style="width:100%; border-collapse:collapse;">
      <thead>
        <tr style="background:#f9fafb; border-bottom:1px solid #f3f4f6;">
          <th style="font-size:11px; color:#9ca3af; text-transform:uppercase;
                     letter-spacing:0.05em; padding:10px 24px;
                     text-align:left; width:40px;">#</th>
          <th style="font-size:11px; color:#9ca3af; text-transform:uppercase;
                     letter-spacing:0.05em; padding:10px 12px; text-align:left;">
            Exercise
          </th>
          <th style="font-size:11px; color:#9ca3af; text-transform:uppercase;
                     letter-spacing:0.05em; padding:10px 12px; text-align:left;">
            Sets
          </th>
          <th style="font-size:11px; color:#9ca3af; text-transform:uppercase;
                     letter-spacing:0.05em; padding:10px 12px; text-align:left;">
            Reps
          </th>
          <th class="hidden xl:table-cell" style="font-size:11px; color:#9ca3af; text-transform:uppercase;
                     letter-spacing:0.05em; padding:10px 12px; text-align:left;">
            Weight
          </th>
          <th style="font-size:11px; color:#9ca3af; text-transform:uppercase;
                     letter-spacing:0.05em; padding:10px 12px; text-align:left;">
            Duration
          </th>
          <th class="hidden xl:table-cell" style="font-size:11px; color:#9ca3af; text-transform:uppercase;
                     letter-spacing:0.05em; padding:10px 12px; text-align:left;">
            Notes
          </th>
          <th style="width:120px;"></th>
        </tr>
      </thead>
      <tbody>

        @forelse($exercises as $index => $ex)

          @if($editingExerciseId === $ex->id)
          {{-- EDIT ROW --}}
          <tr style="background:#f9fafb; border-bottom:1px solid #f3f4f6;">
            <td style="padding:8px 24px; font-size:12px; color:#9ca3af;">
              {{ $index + 1 }}
            </td>
            <td style="padding:8px 12px;">
              <select wire:model="exerciseEditForm_exercise_id"
                style="width:100%; border:1px solid #e5e7eb; border-radius:6px;
                       padding:6px 8px; font-size:12px; outline:none;
                       background:#ffffff;">
                <option value="">Select exercise</option>
                @foreach($availableExercises as $availEx)
                  <option value="{{ $availEx->id }}">
                    {{ $availEx->name }}
                  </option>
                @endforeach
              </select>
              @error('exerciseEditForm_exercise_id')
                <p style="font-size:10px; color:#dc2626;">{{ $message }}</p>
              @enderror
            </td>
            <td style="padding:8px 12px;">
              <input type="number" wire:model="exerciseEditForm_sets"
                min="1" placeholder="Sets"
                style="width:65px; border:1px solid #e5e7eb; border-radius:6px;
                       padding:6px 8px; font-size:12px; outline:none;">
            </td>
            <td style="padding:8px 12px;">
              <input type="number" wire:model="exerciseEditForm_reps"
                min="1" placeholder="Reps"
                style="width:65px; border:1px solid #e5e7eb; border-radius:6px;
                       padding:6px 8px; font-size:12px; outline:none;">
            </td>
            <td class="hidden xl:table-cell" style="padding:8px 12px;">
              <input type="number" wire:model="exerciseEditForm_weight"
                min="0" step="0.5" placeholder="kg"
                style="width:75px; border:1px solid #e5e7eb; border-radius:6px;
                       padding:6px 8px; font-size:12px; outline:none;">
            </td>
            <td style="padding:8px 12px;">
              <input type="number" wire:model="exerciseEditForm_duration_seconds"
                min="1" placeholder="sec"
                style="width:75px; border:1px solid #e5e7eb; border-radius:6px;
                       padding:6px 8px; font-size:12px; outline:none;">
            </td>
            <td class="hidden xl:table-cell" style="padding:8px 12px;">
              <input type="text" wire:model="exerciseEditForm_notes"
                placeholder="Notes..."
                style="width:100%; border:1px solid #e5e7eb; border-radius:6px;
                       padding:6px 8px; font-size:12px; outline:none;">
            </td>
            <td style="padding:8px 12px;">
              <div style="display:flex; gap:6px;">
                <button type="button"
                        x-bind:disabled="updateExerciseSubmitting"
                        x-on:click="runWire('updateExerciseSubmitting', () => $wire.updateExercise())"
                  style="font-size:11px; color:#ffffff; background:#185FA5;
                         border:none; border-radius:6px;
                         padding:4px 10px; cursor:pointer;">
                  <x-loading.busy-button alpine-busy="updateExerciseSubmitting" idle-label="Save" busy-label="Saving…" />
                </button>
                <button wire:click="cancelEditExercise"
                  style="font-size:11px; color:#6b7280; background:none;
                         border:none; cursor:pointer;">Cancel</button>
              </div>
            </td>
          </tr>

          @elseif($deletingExerciseId === $ex->id)
          {{-- DELETE CONFIRMATION ROW --}}
          <tr style="background:#fef2f2; border-bottom:1px solid #f3f4f6;">
            <td colspan="7" style="padding:12px 24px;">
              <p style="font-size:13px; color:#dc2626;">
                Remove <strong>{{ $ex->exercise?->name }}</strong>
                from this session?
              </p>
            </td>
            <td style="padding:12px;">
              <div style="display:flex; gap:6px;">
                <button type="button"
                        x-bind:disabled="removeExerciseSubmitting"
                        x-on:click="runWire('removeExerciseSubmitting', () => $wire.removeExercise())"
                  style="font-size:11px; color:#ffffff; background:#dc2626;
                         border:none; border-radius:6px;
                         padding:4px 10px; cursor:pointer;">
                  <x-loading.busy-button alpine-busy="removeExerciseSubmitting" idle-label="Remove" busy-label="Removing…" />
                </button>
                <button wire:click="cancelRemoveExercise"
                  style="font-size:11px; color:#6b7280; background:none;
                         border:none; cursor:pointer;">Cancel</button>
              </div>
            </td>
          </tr>

          @else
          {{-- READ ROW --}}
          <tr style="border-bottom:1px solid #f9fafb;"
              onmouseover="this.style.background='#f9fafb'"
              onmouseout="this.style.background='transparent'">
            <td style="padding:12px 24px; font-size:12px; color:#9ca3af;">
              {{ $index + 1 }}
            </td>
            <td style="padding:12px; font-size:13px;
                       font-weight:500; color:#111827;">
              {{ $ex->exercise?->name ?? '—' }}
              @if($ex->exercise?->body_area)
                <span style="font-size:11px; color:#9ca3af; margin-left:6px;">
                  {{ $ex->exercise->body_area }}
                </span>
              @endif
            </td>
            <td style="padding:12px; font-size:13px; color:#374151;">
              {{ $ex->sets ?? '—' }}
            </td>
            <td style="padding:12px; font-size:13px; color:#374151;">
              {{ $ex->reps ?? '—' }}
            </td>
            <td class="hidden xl:table-cell" style="padding:12px; font-size:13px; color:#374151;">
              {{ $ex->weight ? $ex->weight . ' kg' : '—' }}
            </td>
            <td style="padding:12px; font-size:13px; color:#374151;">
              {{ $ex->duration_seconds ? $ex->duration_seconds . ' sec' : '—' }}
            </td>
            <td class="hidden xl:table-cell" style="padding:12px; font-size:13px; color:#374151;">
              {{ $ex->notes
                 ? \Illuminate\Support\Str::limit($ex->notes, 30)
                 : '—' }}
            </td>
            <td style="padding:12px;">
              <div style="display:flex; gap:8px;">
                <button wire:click="editExercise({{ $ex->id }})"
                  style="font-size:11px; color:#185FA5; background:none;
                         border:none; cursor:pointer;">Edit</button>
                <button wire:click="confirmRemoveExercise({{ $ex->id }})"
                  style="font-size:11px; color:#dc2626; background:none;
                         border:none; cursor:pointer;">Remove</button>
              </div>
            </td>
          </tr>
          @endif

        @empty
          @if(!$showAddExercise)
          <tr>
            <td colspan="8"
              style="padding:32px 24px; text-align:center;
                     font-size:12px; color:#9ca3af;">
              No exercises added yet.
            </td>
          </tr>
          @endif
        @endforelse

        {{-- ADD NEW ROW --}}
        @if($showAddExercise)
        <tr style="background:#f0f9ff; border-bottom:1px solid #f3f4f6;">
          <td style="padding:8px 24px; font-size:12px; color:#9ca3af;">
            {{ $exercises->count() + 1 }}
          </td>
          <td style="padding:8px 12px;">
            <select wire:model="exerciseForm_exercise_id"
              style="width:100%; border:1px solid #e5e7eb; border-radius:6px;
                     padding:6px 8px; font-size:12px; outline:none;
                     background:#ffffff;">
              <option value="">Select exercise *</option>
              @foreach($availableExercises as $availEx)
                <option value="{{ $availEx->id }}">
                  {{ $availEx->name }}
                </option>
              @endforeach
            </select>
            @error('exerciseForm_exercise_id')
              <p style="font-size:10px; color:#dc2626;">{{ $message }}</p>
            @enderror
          </td>
          <td style="padding:8px 12px;">
            <input type="number" wire:model="exerciseForm_sets"
              min="1" placeholder="Sets"
              style="width:65px; border:1px solid #e5e7eb; border-radius:6px;
                     padding:6px 8px; font-size:12px; outline:none;">
          </td>
          <td style="padding:8px 12px;">
            <input type="number" wire:model="exerciseForm_reps"
              min="1" placeholder="Reps"
              style="width:65px; border:1px solid #e5e7eb; border-radius:6px;
                     padding:6px 8px; font-size:12px; outline:none;">
          </td>
          <td class="hidden xl:table-cell" style="padding:8px 12px;">
            <input type="number" wire:model="exerciseForm_weight"
              min="0" step="0.5" placeholder="kg"
              style="width:75px; border:1px solid #e5e7eb; border-radius:6px;
                     padding:6px 8px; font-size:12px; outline:none;">
          </td>
          <td style="padding:8px 12px;">
            <input type="number" wire:model="exerciseForm_duration_seconds"
              min="1" placeholder="sec"
              style="width:75px; border:1px solid #e5e7eb; border-radius:6px;
                     padding:6px 8px; font-size:12px; outline:none;">
          </td>
          <td class="hidden xl:table-cell" style="padding:8px 12px;">
            <input type="text" wire:model="exerciseForm_notes"
              placeholder="Notes..."
              style="width:100%; border:1px solid #e5e7eb; border-radius:6px;
                     padding:6px 8px; font-size:12px; outline:none;">
          </td>
          <td style="padding:8px 12px;">
            <div style="display:flex; gap:6px;">
              <button type="button"
                      x-bind:disabled="saveExerciseSubmitting"
                      x-on:click="runWire('saveExerciseSubmitting', () => $wire.saveExercise())"
                style="font-size:11px; color:#ffffff; background:#185FA5;
                       border:none; border-radius:6px;
                       padding:4px 10px; cursor:pointer;">
                <x-loading.busy-button alpine-busy="saveExerciseSubmitting" idle-label="Save" busy-label="Saving…" />
              </button>
              <button wire:click="cancelAddExercise"
                style="font-size:11px; color:#6b7280; background:none;
                       border:none; cursor:pointer;">Cancel</button>
            </div>
          </td>
        </tr>
        @endif

      </tbody>
    </table>

    {{-- Mobile exercise card list — replaces table below md. --}}
    <div class="block md:hidden divide-y divide-gray-100">
      @forelse($exercises as $index => $ex)
        @if($editingExerciseId === $ex->id || $deletingExerciseId === $ex->id)
          {{-- Skip on mobile when editing/deleting; user must use desktop for inline editing.
               Avoids broken table-row layout on mobile. --}}
        @else
          <div wire:key="exercise-card-{{ $ex->id }}" class="p-4 flex flex-col gap-2">
            <div class="flex items-start justify-between gap-3">
              <div class="flex-1 min-w-0">
                <p class="text-sm font-medium text-gray-900">
                  {{ $ex->exercise?->name ?? '—' }}
                </p>
                @if($ex->exercise?->body_area)
                  <p class="text-xs text-gray-500 mt-0.5">{{ $ex->exercise->body_area }}</p>
                @endif
              </div>
              <span class="text-xs font-medium text-gray-700 whitespace-nowrap">
                {{ $ex->sets ?? '—' }} × {{ $ex->reps ?? '—' }}
              </span>
            </div>
            <div class="flex items-center gap-3 text-xs text-gray-600">
              @if($ex->weight)
                <span>{{ $ex->weight }} kg</span>
              @endif
              @if($ex->duration_seconds)
                <span>{{ $ex->duration_seconds }} sec</span>
              @endif
            </div>
            <div class="flex gap-2">
              <button wire:click="editExercise({{ $ex->id }})"
                class="flex-1 min-h-[44px] text-sm rounded-lg border border-blue-200 bg-white" style="color:#185FA5;">
                Edit
              </button>
              <button wire:click="confirmRemoveExercise({{ $ex->id }})"
                class="flex-1 min-h-[44px] text-sm rounded-lg border border-red-200 bg-white text-red-600">
                Remove
              </button>
            </div>
          </div>
        @endif
      @empty
        @if(!$showAddExercise)
          <div class="p-6 text-center">
            <p class="text-sm text-gray-400">No exercises added yet.</p>
          </div>
        @endif
      @endforelse
    </div>
  </div>

  {{-- U3 + P1: Alpine-driven visibility AND Alpine-driven confirm text. --}}
  {{-- Server-side guard in deleteSession() still validates as defence- --}}
  {{-- in-depth; the per-keystroke wire trip is gone.                   --}}
  {{--                                                                  --}}
  {{-- Centering uses .tl-modal-overlay class (display:flex !important  --}}
  {{-- when .is-open) instead of inline style + x-show, because         --}}
  {{-- Livewire morphdom can strip inline display:flex during           --}}
  {{-- re-renders and collapse the flex centering. Toggling a class via --}}
  {{-- x-bind:class never touches inline style and survives morphs.     --}}
  {{--                                                                  --}}
  {{-- Teleported to body so position:fixed escapes any Filament parent --}}
  {{-- with `transform` / `filter` (those break fixed positioning).     --}}
  <template x-teleport="body">
    <div
      class="tl-modal-overlay"
      x-data="{
          confirmText: '',
          deleteSessionSubmitting: false,
          runWire(flag, callback) {
              return window.tlRunWire(this, flag, callback);
          },
      }"
      x-bind:class="{ 'is-open': $wire.showDeleteSessionModal }"
      x-cloak
      x-on:close-delete-session-modal.window="confirmText = ''"
      x-effect="if (! $wire.showDeleteSessionModal) confirmText = ''"
      wire:click.self="closeDeleteSessionModal"
    >
      <div
        class="mx-4 md:mx-0"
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
            <div style="font-size:16px;font-weight:600;color:#111827;">Delete Session</div>
            <div style="font-size:13px;color:#6b7280;">This action cannot be undone</div>
          </div>
        </div>

        <p style="font-size:13px;color:#374151;margin-bottom:20px;line-height:1.6;">
          This will permanently delete the session and all its exercises.
          Type <strong style="color:#ef4444;">DELETE</strong> to confirm.
        </p>

        <input
          type="text"
          x-model="confirmText"
          wire:model="deleteSessionConfirmText"
          placeholder="Type DELETE here"
          style="width:100%;border:1px solid #e5e7eb;border-radius:8px;padding:10px 14px;font-size:14px;margin-bottom:20px;outline:none;box-sizing:border-box;font-family:monospace;letter-spacing:0.05em;"
        >

        <div class="flex! flex-col-reverse md:flex-row md:justify-end! gap-2 md:gap-3" style="display:flex;gap:12px;justify-content:flex-end;">
          <button
            type="button"
            wire:click="closeDeleteSessionModal"
            class="w-full! md:w-auto! min-h-[44px] md:min-h-0"
            style="padding:8px 20px;border:1px solid #e5e7eb;border-radius:8px;background:#fff;color:#374151;font-size:13px;cursor:pointer;"
          >
            Cancel
          </button>
          <button
            type="button"
            x-bind:disabled="confirmText !== 'DELETE' || deleteSessionSubmitting"
            x-on:click="runWire('deleteSessionSubmitting', () => $wire.deleteSession())"
            class="w-full! md:w-auto! min-h-[44px] md:min-h-0"
            x-bind:style="confirmText === 'DELETE'
                ? 'padding:8px 20px;border-radius:8px;font-size:13px;cursor:pointer;border:none;background:#ef4444;color:#fff;transition:background 0.2s;'
                : 'padding:8px 20px;border-radius:8px;font-size:13px;cursor:not-allowed;border:none;background:#fca5a5;color:#fff;transition:background 0.2s;'"
          >
            <x-loading.busy-button alpine-busy="deleteSessionSubmitting" idle-label="Delete Session" busy-label="Deleting…" />
          </button>
        </div>
      </div>
    </div>
  </template>

</div>
</x-filament::page>
