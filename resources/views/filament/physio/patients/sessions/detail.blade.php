<x-filament::page>
@include('filament.physio.patients._responsive-utils')
@php
    $patient = $this->patient;
    $case = $this->case;
    $session = $this->session;
    $exercises = $this->exercises;
    $paginatedExercises = $this->paginatedExercises;
    $exercisesTotal = $this->exercisesTotal;
    $availableExercisesForCreate = $this->availableExercisesForCreate;
    $rowOffset = ($this->effectiveExercisePage - 1) * $this->exercisePerPage;
    $isCaseClosed = $case->status === 'closed';
@endphp
@push('styles')
<link rel="stylesheet"
  href="{{ asset('css/filament/Physio/Patient/patientSessionDetail.css') }}?v={{ filemtime(public_path('css/filament/Physio/Patient/patientSessionDetail.css')) }}">
<link rel="stylesheet"
  href="{{ asset('css/filament/modal-overlay.css') }}?v={{ filemtime(public_path('css/filament/modal-overlay.css')) }}">
<link rel="stylesheet"
  href="{{ asset('css/filament/form-modal.css') }}?v={{ filemtime(public_path('css/filament/form-modal.css')) }}">
<link rel="stylesheet"
  href="{{ asset('css/filament/Physio/Patient/assigned-templates.css') }}?v={{ filemtime(public_path('css/filament/Physio/Patient/assigned-templates.css')) }}">
<link rel="stylesheet"
  href="{{ asset('css/filament/Physio/Patient/template-fillout.css') }}?v={{ filemtime(public_path('css/filament/Physio/Patient/template-fillout.css')) }}">
@endpush

@include('filament.physio.patients.partials.fill-template-modal-store')

<div class="case-detail-page p-4! md:px-8! md:py-4!"
     x-data="{
         createExerciseModalOpen: false,
         createExerciseSubmitting: false,
         paymentModalOpen: false,
         paymentSubmitting: false,
         saveSessionSubmitting: false,
         updateExerciseSubmitting: false,
         removeExerciseSubmitting: false,
         assignTemplateModalOpen: false,
         assignTemplateSubmitting: false,
         removeAssignedTemplateModalOpen: false,
         removeAssignedTemplateSubmitting: false,
         runWire(flag, callback) {
             return window.tlRunWire(this, flag, callback);
         },
     }"
     x-on:close-add-session-exercise-modal.window="createExerciseModalOpen = false"
     x-on:close-session-payment-modal.window="paymentModalOpen = false"
     x-on:close-assign-template-modal.window="assignTemplateModalOpen = false"
     x-on:open-remove-assigned-template-modal.window="removeAssignedTemplateModalOpen = true"
     x-on:close-remove-assigned-template-modal.window="removeAssignedTemplateModalOpen = false; removeAssignedTemplateSubmitting = false"
     x-on:open-fill-template-modal.window="$nextTick(() => { $store.fillTemplateModal.open = true })"
     x-on:close-fill-template-modal.window="$store.fillTemplateModal.open = false"
     x-effect="document.body.style.overflow = (createExerciseModalOpen || paymentModalOpen || $wire.showDeleteSessionModal || assignTemplateModalOpen || removeAssignedTemplateModalOpen || ($store.fillTemplateModal && $store.fillTemplateModal.open)) ? 'hidden' : ''">

  <x-ui.breadcrumb :items="$this->getPageBreadcrumbItems()" truncate />

  @if ($isCaseClosed)
    @include('filament.physio.patients.partials.case-closed-notice')
  @endif

  <header class="pcd-page-header">
    <h1 class="pcd-page-title text-xl! md:text-2xl!">
      Session — {{ $session->session_date->format('M d, Y') }}
    </h1>

    <div class="pcd-header-actions flex-col! md:flex-row! w-full md:w-auto">
      @unless ($isCaseClosed)
      <button
        type="button"
        x-on:click="paymentModalOpen = true; $wire.resetPaymentForm()"
        class="pcd-btn pcd-btn--secondary pcd-btn--secondary-sky pcd-btn--section-edit w-full! md:w-auto!"
      >
        <x-physio.icon name="plus" class="pcd-icon pcd-icon--sm" aria-hidden="true" />
        <span class="pcd-btn__label">Add Payment</span>
      </button>
      <button
        type="button"
        wire:click="editSession"
        class="pcd-btn pcd-btn--secondary pcd-btn--secondary-blue pcd-btn--section-edit w-full! md:w-auto!"
      >
        <x-physio.icon name="pencil" class="pcd-icon pcd-icon--sm" aria-hidden="true" />
        <span class="pcd-btn__label">Edit Session</span>
      </button>
      <button
        type="button"
        wire:click="openDeleteSessionModal"
        class="pcd-btn pcd-btn--secondary pcd-btn--secondary-red pcd-btn--section-edit w-full! md:w-auto!"
      >
        <x-physio.icon name="trash" class="pcd-icon pcd-icon--sm" aria-hidden="true" />
        <span class="pcd-btn__label">Delete Session</span>
      </button>
      @endunless
    </div>
  </header>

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

        {{-- Payment status (description-linked Session Fees sum) --}}
        @php
            $paymentSummary = $this->sessionPaymentSummary;
        @endphp
        @if ($paymentSummary['count'] > 0)
          <span class="psd-payment-badge psd-payment-badge--paid">
            Paid: {{ $this->formatSessionPaymentTotal((float) $paymentSummary['total']) }}
            ({{ $paymentSummary['count'] }} {{ $paymentSummary['count'] === 1 ? 'payment' : 'payments' }})
          </span>
        @else
          <span class="psd-payment-badge psd-payment-badge--unpaid">Not paid yet</span>
        @endif

        {{-- Therapist --}}
        <span style="font-size:12px; color:#6b7280;">
          By: {{ $session->therapist?->fullName() ?? 'Unknown' }}
        </span>

      </div>
    </div>
  </div>

  {{-- SESSION INFO CARD --}}
  <div class="p-4! md:p-6!" style="background:#ffffff; border:1px solid #e5e7eb;
              border-radius:12px; padding:20px 24px; margin-bottom:12px;">

    <div style="margin-bottom:16px;">
      <h2 class="psd-section-title">Session Info</h2>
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

    <div class="pcd-form-actions flex-col-reverse! md:flex-row!">
      <button type="button"
              wire:click="cancelSession"
              class="pcd-btn pcd-btn--ghost w-full! md:w-auto! min-h-[44px] md:min-h-0">
        Cancel
      </button>
      <button type="button"
              x-bind:disabled="saveSessionSubmitting"
              x-on:click="runWire('saveSessionSubmitting', () => $wire.saveSession())"
              class="pcd-btn pcd-btn--primary w-full! md:w-auto! min-h-[44px] md:min-h-0">
        <x-loading.busy-button alpine-busy="saveSessionSubmitting" idle-label="Save changes" busy-label="Saving…" />
      </button>
    </div>
    @endif

  </div>

  @include('filament.physio.patients.partials.assigned-templates-section')

  {{-- EXERCISES CARD --}}
  <div style="background:#ffffff; border:1px solid #e5e7eb;
              border-radius:12px; overflow:hidden; margin-bottom:12px;">

    {{-- Card header --}}
    <div style="display:flex; justify-content:space-between;
                align-items:center; padding:16px 24px;
                border-bottom:1px solid #f3f4f6;">
      <h2 class="psd-section-title">Exercises</h2>
      @unless ($isCaseClosed)
      <button type="button"
              x-on:click="createExerciseModalOpen = true; $wire.resetCreateExerciseForm()"
              class="pcd-btn pcd-btn--secondary pcd-btn--secondary-blue pcd-btn--section-edit">
        <x-physio.icon name="plus" class="pcd-icon pcd-icon--sm" aria-hidden="true" />
        <span class="pcd-btn__label">Add Exercise</span>
      </button>
      @endunless
    </div>

    @if($exercisesTotal > 0)
    <div class="psd-exercises-toolbar">
      <p class="psd-exercises-toolbar__count">
        {{ $exercisesTotal }} {{ $exercisesTotal === 1 ? 'exercise' : 'exercises' }}
      </p>
      <label class="psd-exercises-toolbar__per-page" for="session-exercises-per-page">
        <span class="psd-exercises-toolbar__per-page-label">Rows</span>
        <select id="session-exercises-per-page" wire:model.live="exercisePerPage" class="psd-exercises-toolbar__select">
          @foreach ($this->exercisePerPageOptions as $option)
            <option value="{{ $option }}">{{ $option }}</option>
          @endforeach
        </select>
      </label>
    </div>
    @endif

    <table class="pcd-table psd-exercises-table hidden md:table">
      <thead>
        <tr>
          <th class="pcd-table__th pcd-table__th--num">#</th>
          <th class="pcd-table__th">Exercise</th>
          <th class="pcd-table__th">Sets</th>
          <th class="pcd-table__th">Reps</th>
          <th class="pcd-table__th hidden xl:table-cell">Weight</th>
          <th class="pcd-table__th">Duration</th>
          <th class="pcd-table__th hidden xl:table-cell">Notes</th>
          <th class="pcd-table__th pcd-table__th--action">Actions</th>
        </tr>
      </thead>
      <tbody>

        @forelse($paginatedExercises as $index => $ex)

          @if($editingExerciseId === $ex->id)
          {{-- EDIT ROW --}}
          <tr style="background:#f9fafb; border-bottom:1px solid #f3f4f6;">
            <td style="padding:8px 24px; font-size:12px; color:#9ca3af;">
              {{ $rowOffset + $index + 1 }}
            </td>
            <td style="padding:8px 12px;">
              <select wire:model="exerciseEditForm_exercise_id"
                style="width:100%; border:1px solid #e5e7eb; border-radius:6px;
                       padding:6px 8px; font-size:12px; outline:none;
                       background:#ffffff;">
                <option value="">Select exercise</option>
                @foreach($this->availableExercisesForSelect($ex->exercise_id) as $availEx)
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
                min="1" max="20" placeholder="Sets"
                style="width:65px; border:1px solid #e5e7eb; border-radius:6px;
                       padding:6px 8px; font-size:12px; outline:none;">
            </td>
            <td style="padding:8px 12px;">
              <input type="number" wire:model="exerciseEditForm_reps"
                min="1" max="500" placeholder="Reps"
                style="width:65px; border:1px solid #e5e7eb; border-radius:6px;
                       padding:6px 8px; font-size:12px; outline:none;">
            </td>
            <td class="hidden xl:table-cell" style="padding:8px 12px;">
              <input type="number" wire:model="exerciseEditForm_weight"
                min="0" max="1000" step="0.5" placeholder="kg"
                style="width:75px; border:1px solid #e5e7eb; border-radius:6px;
                       padding:6px 8px; font-size:12px; outline:none;">
            </td>
            <td style="padding:8px 12px;">
              <input type="number" wire:model="exerciseEditForm_duration_seconds"
                min="1" max="86400" placeholder="sec"
                style="width:75px; border:1px solid #e5e7eb; border-radius:6px;
                       padding:6px 8px; font-size:12px; outline:none;">
            </td>
            <td class="hidden xl:table-cell" style="padding:8px 12px;">
              <input type="text" wire:model="exerciseEditForm_notes"
                maxlength="1000"
                placeholder="Notes..."
                style="width:100%; border:1px solid #e5e7eb; border-radius:6px;
                       padding:6px 8px; font-size:12px; outline:none;">
            </td>
            <td style="padding:8px 12px;">
              <div class="pcd-row-actions">
                <button type="button"
                        x-bind:disabled="updateExerciseSubmitting"
                        x-on:click="runWire('updateExerciseSubmitting', () => $wire.updateExercise())"
                        class="pcd-btn pcd-btn--primary-sm pcd-btn--compact">
                  <x-loading.busy-button alpine-busy="updateExerciseSubmitting" idle-label="Save" busy-label="Saving…" />
                </button>
                <button type="button"
                        wire:click="cancelEditExercise"
                        class="pcd-btn pcd-btn--ghost pcd-btn--compact">
                  Cancel
                </button>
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
              <div class="pcd-row-actions">
                <button type="button"
                        x-bind:disabled="removeExerciseSubmitting"
                        x-on:click="runWire('removeExerciseSubmitting', () => $wire.removeExercise())"
                        class="pcd-btn pcd-btn--danger-solid pcd-btn--compact">
                  <x-loading.busy-button alpine-busy="removeExerciseSubmitting" idle-label="Remove" busy-label="Removing…" />
                </button>
                <button type="button"
                        wire:click="cancelRemoveExercise"
                        class="pcd-btn pcd-btn--ghost pcd-btn--compact">
                  Cancel
                </button>
              </div>
            </td>
          </tr>

          @else
          {{-- READ ROW --}}
          <tr style="border-bottom:1px solid #f9fafb;"
              x-on:mouseenter="$el.style.background='#f9fafb'"
              x-on:mouseleave="$el.style.background='transparent'">
            <td style="padding:12px 24px; font-size:12px; color:#9ca3af;">
              {{ $rowOffset + $index + 1 }}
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
            <td class="pcd-table__td pcd-table__td--right">
              @unless ($isCaseClosed)
              <div class="pcd-row-actions">
                <button type="button"
                        wire:click="editExercise({{ $ex->id }})"
                        class="pcd-icon-btn pcd-icon-btn--edit"
                        aria-label="Edit {{ $ex->exercise?->name ?? 'exercise' }}"
                        title="Edit">
                  <x-physio.icon name="pencil" class="pcd-icon" aria-hidden="true" />
                </button>
                <button type="button"
                        wire:click="confirmRemoveExercise({{ $ex->id }})"
                        class="pcd-icon-btn pcd-icon-btn--danger"
                        aria-label="Remove {{ $ex->exercise?->name ?? 'exercise' }}"
                        title="Remove">
                  <x-physio.icon name="trash" class="pcd-icon" aria-hidden="true" />
                </button>
              </div>
              @endunless
            </td>
          </tr>
          @endif

        @empty
          <tr>
            <td colspan="8"
              style="padding:32px 24px; text-align:center;
                     font-size:12px; color:#9ca3af;">
              No exercises added yet.
            </td>
          </tr>
        @endforelse

      </tbody>
    </table>

    {{-- Mobile exercise card list — replaces table below md. --}}
    <div class="block md:hidden divide-y divide-gray-100">
      @forelse($paginatedExercises as $index => $ex)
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
            <div class="pcd-row-actions">
              @unless ($isCaseClosed)
              <button type="button"
                      wire:click="editExercise({{ $ex->id }})"
                      class="pcd-icon-btn pcd-icon-btn--edit min-h-[44px]! min-w-[44px]!"
                      aria-label="Edit {{ $ex->exercise?->name ?? 'exercise' }}"
                      title="Edit">
                <x-physio.icon name="pencil" class="pcd-icon" aria-hidden="true" />
              </button>
              <button type="button"
                      wire:click="confirmRemoveExercise({{ $ex->id }})"
                      class="pcd-icon-btn pcd-icon-btn--danger min-h-[44px]! min-w-[44px]!"
                      aria-label="Remove {{ $ex->exercise?->name ?? 'exercise' }}"
                      title="Remove">
                <x-physio.icon name="trash" class="pcd-icon" aria-hidden="true" />
              </button>
              @endunless
            </div>
          </div>
        @endif
      @empty
          <div class="p-6 text-center">
            <p class="text-sm text-gray-400">No exercises added yet.</p>
          </div>
      @endforelse
    </div>

    @if($exercisesTotal > 0)
    <div class="psd-exercises-pagination">
      <x-ui.pagination-numbered
        :total="$exercisesTotal"
        :per-page="$this->exercisePerPage"
        :current-page="$this->effectiveExercisePage"
        :last-page="$this->exercisesLastPage"
        on-page="gotoExercisePage"
        label="exercises"
      />
    </div>
    @endif
  </div>

  @include('filament.physio.patients.sessions.partials.add-session-exercise-modal')
  @include('filament.physio.patients.sessions.partials.add-session-payment-modal')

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

        <div class="pcd-modal-footer flex-col-reverse! md:flex-row!">
          <button
            type="button"
            wire:click="closeDeleteSessionModal"
            class="pcd-btn pcd-btn--ghost w-full! md:w-auto! min-h-[44px] md:min-h-0"
          >
            Cancel
          </button>
          <button
            type="button"
            x-bind:disabled="confirmText !== 'DELETE' || deleteSessionSubmitting"
            x-on:click="runWire('deleteSessionSubmitting', () => $wire.deleteSession())"
            class="pcd-btn pcd-btn--danger-solid w-full! md:w-auto! min-h-[44px] md:min-h-0"
            x-bind:class="{ 'opacity-50 cursor-not-allowed': confirmText !== 'DELETE' }"
          >
            <x-loading.busy-button alpine-busy="deleteSessionSubmitting" idle-label="Delete Session" busy-label="Deleting…" />
          </button>
        </div>
      </div>
    </div>
  </template>

  @if ($fillingEntryId)
    @include('filament.physio.patients.partials.fill-template-modal', ['case' => $case])
  @endif

</div>
</x-filament::page>
