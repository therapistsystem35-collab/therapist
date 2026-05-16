<x-filament::page>
<link rel="stylesheet"
  href="{{ asset('css/filament/Physio/Patient/patientSessionDetail.css') }}?v={{ filemtime(public_path('css/filament/Physio/Patient/patientSessionDetail.css')) }}">

<div style="background:#f9fafb; min-height:100vh; padding:16px 32px;"
     x-data="{ patientInfoToast: false, patientInfoToastMsg: '' }"
     @notify.window="patientInfoToastMsg = $event.detail.message || ''; patientInfoToast = true; clearTimeout(window.__piToastT); window.__piToastT = setTimeout(() => { patientInfoToast = false }, 3000)">
  <div x-show="patientInfoToast" x-cloak x-text="patientInfoToastMsg"
       style="position:fixed; top:20px; right:20px; z-index:100; background:#111827; color:#ffffff; font-size:13px; padding:10px 16px; border-radius:8px; box-shadow:0 4px 12px rgba(0,0,0,0.15);"></div>

  {{-- Breadcrumb --}}
  <p style="font-size:12px; color:#9ca3af; margin-bottom:6px;">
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
  <p style="font-size:22px; font-weight:500; color:#111827; margin-bottom:20px;">
    Session — {{ $session->session_date->format('M d, Y') }}
  </p>

  {{-- HEADER CARD --}}
  <div style="background:#ffffff; border:1px solid #e5e7eb;
              border-radius:12px; padding:20px 24px; margin-bottom:12px;">

    <div style="display:flex; justify-content:space-between; align-items:flex-start;">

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
      <div style="display:flex; gap:8px; align-items:center;">

        @if($showDeleteConfirm)
          <span style="font-size:12px; color:#6b7280;">Are you sure?</span>
          <button wire:click="deleteSession"
            style="font-size:12px; color:#ffffff; background:#dc2626;
                   border:none; border-radius:8px;
                   padding:7px 16px; cursor:pointer;">
            Yes, delete
          </button>
          <button wire:click="cancelDeleteSession"
            style="font-size:12px; color:#6b7280; background:none;
                   border:none; cursor:pointer; padding:7px 12px;">
            Cancel
          </button>
        @else
          <button wire:click="editSession"
            style="font-size:12px; color:#374151; background:#ffffff;
                   border:1px solid #e5e7eb; border-radius:8px;
                   padding:7px 16px; cursor:pointer;">
            Edit Session
          </button>
          <button wire:click="confirmDeleteSession"
            style="font-size:12px; color:#A32D2D; background:#ffffff;
                   border:1px solid #F09595; border-radius:8px;
                   padding:7px 16px; cursor:pointer;">
            Delete Session
          </button>
        @endif

      </div>
    </div>
  </div>

  {{-- SESSION INFO CARD --}}
  <div style="background:#ffffff; border:1px solid #e5e7eb;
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
    <div style="display:grid; grid-template-columns:1fr 1fr 1fr;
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
    <div style="display:grid; grid-template-columns:1fr 1fr 1fr;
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

    <div style="display:flex; justify-content:flex-end; gap:10px;">
      <button wire:click="cancelSession"
        style="font-size:13px; color:#6b7280; background:none;
               border:none; cursor:pointer; padding:6px 12px;">
        Cancel
      </button>
      <button wire:click="saveSession"
        style="font-size:13px; font-weight:500; color:#ffffff;
               background:#185FA5; border:none; border-radius:8px;
               padding:8px 20px; cursor:pointer;">
        Save changes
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

    <table style="width:100%; border-collapse:collapse;">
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
          <th style="font-size:11px; color:#9ca3af; text-transform:uppercase;
                     letter-spacing:0.05em; padding:10px 12px; text-align:left;">
            Weight
          </th>
          <th style="font-size:11px; color:#9ca3af; text-transform:uppercase;
                     letter-spacing:0.05em; padding:10px 12px; text-align:left;">
            Duration
          </th>
          <th style="font-size:11px; color:#9ca3af; text-transform:uppercase;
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
            <td style="padding:8px 12px;">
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
            <td style="padding:8px 12px;">
              <input type="text" wire:model="exerciseEditForm_notes"
                placeholder="Notes..."
                style="width:100%; border:1px solid #e5e7eb; border-radius:6px;
                       padding:6px 8px; font-size:12px; outline:none;">
            </td>
            <td style="padding:8px 12px;">
              <div style="display:flex; gap:6px;">
                <button wire:click="updateExercise"
                  style="font-size:11px; color:#ffffff; background:#185FA5;
                         border:none; border-radius:6px;
                         padding:4px 10px; cursor:pointer;">Save</button>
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
                <button wire:click="removeExercise"
                  style="font-size:11px; color:#ffffff; background:#dc2626;
                         border:none; border-radius:6px;
                         padding:4px 10px; cursor:pointer;">Remove</button>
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
            <td style="padding:12px; font-size:13px; color:#374151;">
              {{ $ex->weight ? $ex->weight . ' kg' : '—' }}
            </td>
            <td style="padding:12px; font-size:13px; color:#374151;">
              {{ $ex->duration_seconds ? $ex->duration_seconds . ' sec' : '—' }}
            </td>
            <td style="padding:12px; font-size:13px; color:#374151;">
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
          <td style="padding:8px 12px;">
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
          <td style="padding:8px 12px;">
            <input type="text" wire:model="exerciseForm_notes"
              placeholder="Notes..."
              style="width:100%; border:1px solid #e5e7eb; border-radius:6px;
                     padding:6px 8px; font-size:12px; outline:none;">
          </td>
          <td style="padding:8px 12px;">
            <div style="display:flex; gap:6px;">
              <button wire:click="saveExercise"
                style="font-size:11px; color:#ffffff; background:#185FA5;
                       border:none; border-radius:6px;
                       padding:4px 10px; cursor:pointer;">Save</button>
              <button wire:click="cancelAddExercise"
                style="font-size:11px; color:#6b7280; background:none;
                       border:none; cursor:pointer;">Cancel</button>
            </div>
          </td>
        </tr>
        @endif

      </tbody>
    </table>
  </div>

  {{-- DOCUMENTS CARD --}}
  <div style="background:#ffffff; border:1px solid #e5e7eb;
              border-radius:12px; padding:20px 24px; margin-bottom:12px;">

    <div style="display:flex; justify-content:space-between;
                align-items:center; margin-bottom:16px;">
      <p style="font-size:11px; font-weight:500; color:#9ca3af;
                text-transform:uppercase; letter-spacing:0.07em;">
        Documents
      </p>
      <button
        style="font-size:12px; color:#9ca3af; background:none;
               border:1px solid #e5e7eb; border-radius:8px;
               padding:6px 14px; cursor:not-allowed; opacity:0.5;"
        disabled title="Document upload coming soon">
        Upload Document
      </button>
    </div>

    @if($session->documents->count() > 0)
      <table style="width:100%; border-collapse:collapse;">
        <thead>
          <tr style="border-bottom:1px solid #f3f4f6;">
            <th style="font-size:11px; color:#9ca3af; text-transform:uppercase;
                       letter-spacing:0.05em; padding:8px 0; text-align:left;">
              File
            </th>
            <th style="font-size:11px; color:#9ca3af; text-transform:uppercase;
                       letter-spacing:0.05em; padding:8px; text-align:left;">
              Type
            </th>
            <th style="font-size:11px; color:#9ca3af; text-transform:uppercase;
                       letter-spacing:0.05em; padding:8px; text-align:left;">
              Date
            </th>
            <th style="width:80px;"></th>
          </tr>
        </thead>
        <tbody>
          @foreach($session->documents as $document)
          <tr style="border-bottom:1px solid #f9fafb;">
            <td style="padding:12px 0; font-size:13px;
                       font-weight:500; color:#111827;">
              {{ $document->file_url }}
            </td>
            <td style="padding:12px 8px; font-size:13px; color:#374151;">
              {{ $document->file_type ?? '—' }}
            </td>
            <td style="padding:12px 8px; font-size:13px; color:#374151;">
              {{ $document->created_at->format('M d, Y') }}
            </td>
            <td style="padding:12px 0;">
              <a href="{{ $document->file_url }}" target="_blank"
                 style="font-size:12px; color:#185FA5; text-decoration:none;">
                Download
              </a>
            </td>
          </tr>
          @endforeach
        </tbody>
      </table>
    @else
      <p style="font-size:13px; color:#9ca3af; font-style:italic;
                text-align:center; padding:24px 0;">
        No documents uploaded yet.
      </p>
    @endif

  </div>

</div>
</x-filament::page>
