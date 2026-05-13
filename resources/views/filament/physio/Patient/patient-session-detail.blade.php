<x-filament::page>
<link rel="stylesheet"
  href="{{ asset('css/filament/Physio/Patient/patientSessionDetail.css') }}?v={{ filemtime(public_path('css/filament/Physio/Patient/patientSessionDetail.css')) }}">

<div style="background:#f9fafb; min-height:100vh; padding:16px 32px;">

  {{-- Breadcrumb --}}
  <p style="font-size:12px; color:#9ca3af; margin-bottom:6px;">
    <a href="{{ \Filament\Facades\Filament::getUrl() }}/patients"
       style="color:#9ca3af; text-decoration:none;">Patients</a>
    ›
    <a href="{{ \Filament\Facades\Filament::getUrl() }}/patients/profile?patient_id={{ $patient->id }}"
       style="color:#9ca3af; text-decoration:none;">
      {{ $patient->fullName() }}
    </a>
    ›
    <a href="{{ \Filament\Facades\Filament::getUrl() }}/patients/cases?patient_id={{ $patient->id }}"
       style="color:#9ca3af; text-decoration:none;">Cases</a>
    ›
    <a href="{{ \Filament\Facades\Filament::getUrl() }}/patients/case?patient_id={{ $patient->id }}&case_id={{ $case->id }}"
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

  {{-- EXERCISES CARD --}}
  <div style="background:#ffffff; border:1px solid #e5e7eb;
              border-radius:12px; overflow:hidden; margin-bottom:12px;">

    <div style="display:flex; justify-content:space-between; align-items:center;
                padding:16px 24px; border-bottom:1px solid #f3f4f6;">
      <p style="font-size:11px; font-weight:500; color:#9ca3af;
                text-transform:uppercase; letter-spacing:0.07em;">
        Exercises
      </p>
      <button
        style="font-size:12px; color:#9ca3af; background:none;
               border:1px solid #e5e7eb; border-radius:8px;
               padding:6px 14px; cursor:not-allowed; opacity:0.5;"
        disabled title="Exercise management coming soon">
        + Add Exercise
      </button>
    </div>

    @if($session->sessionExercises->count() > 0)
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
            Notes
          </th>
        </tr>
      </thead>
      <tbody>
        @foreach($session->sessionExercises as $index => $sessionExercise)
        <tr style="border-bottom:1px solid #f9fafb;">
          <td style="padding:12px 24px; font-size:12px; color:#9ca3af;">
            {{ $index + 1 }}
          </td>
          <td style="padding:12px; font-size:13px;
                     font-weight:500; color:#111827;">
            {{ $sessionExercise->exercise?->name ?? '—' }}
          </td>
          <td style="padding:12px; font-size:13px; color:#374151;">
            {{ $sessionExercise->sets ?? '—' }}
          </td>
          <td style="padding:12px; font-size:13px; color:#374151;">
            {{ $sessionExercise->reps ?? '—' }}
          </td>
          <td style="padding:12px; font-size:13px; color:#374151;">
            {{ $sessionExercise->weight ? $sessionExercise->weight . ' kg' : '—' }}
          </td>
          <td style="padding:12px; font-size:13px; color:#374151;">
            {{ $sessionExercise->notes ?? '—' }}
          </td>
        </tr>
        @endforeach
      </tbody>
    </table>
    @else
    <div style="padding:40px 24px; text-align:center;">
      <p style="font-size:13px; font-weight:500; color:#6b7280; margin-bottom:4px;">
        No exercises added yet.
      </p>
      <p style="font-size:12px; color:#9ca3af;">
        Exercise management will be available soon.
      </p>
    </div>
    @endif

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
