<x-filament::page>
@include('filament.physio.patients._responsive-utils')
@php($viewingEntry = $this->viewingEntry)
<div class="p-4! md:px-8! md:py-4!" style="background:#f9fafb; min-height:100vh; padding:16px 32px;"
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
    › Assessments
  </p>

  <p class="text-xl! md:text-2xl!" style="font-size:22px; font-weight:500; color:#111827; margin-bottom:20px;">
    Assessments
  </p>

  {{-- PATIENT LEVEL --}}
  <div class="p-4! md:p-6!" style="background:#ffffff; border:1px solid #e5e7eb;
              border-radius:12px; padding:20px 24px; margin-bottom:12px;">

    <div class="flex! flex-col md:flex-row md:items-center! md:justify-between! gap-2" style="display:flex; justify-content:space-between;
                align-items:center; margin-bottom:16px;">
      <p style="font-size:11px; font-weight:500; color:#9ca3af;
                text-transform:uppercase; letter-spacing:0.07em;">
        Patient Assessments
      </p>
      <button type="button" wire:click="openTemplatePicker('patient')"
        class="w-full! md:w-auto! min-h-[44px] md:min-h-0"
        style="font-size:11px; padding:4px 12px; color:#185FA5;
               border:1px solid #B5D4F4; border-radius:8px;
               background:transparent; cursor:pointer;">
        + Fill Assessment
      </button>
    </div>

    @if($patientLevelEntries->count() > 0)
      @foreach($patientLevelEntries->groupBy('template.name') as $templateName => $entries)
      <div style="margin-bottom:16px; padding-bottom:16px;
                  border-bottom:1px solid #f3f4f6;">
        <p style="font-size:13px; font-weight:500; color:#111827; margin-bottom:8px;">
          {{ $templateName }}
        </p>
        @foreach($entries as $entry)
        <div style="display:flex; justify-content:space-between;
                    align-items:center; margin-bottom:6px;">
          <p style="font-size:12px; color:#6b7280;">
            {{ $entry->filled_at?->format('M d, Y') }}
            · {{ $entry->therapist?->fullName() ?? '—' }}
          </p>
          <button type="button" wire:click="viewEntry({{ $entry->id }})"
            style="font-size:11px; color:#185FA5; background:none;
                   border:1px solid #B5D4F4; border-radius:6px;
                   padding:3px 10px; cursor:pointer;">
            View
          </button>
        </div>
        @endforeach
      </div>
      @endforeach
    @else
      <p style="font-size:13px; color:#9ca3af; font-style:italic;">
        No patient-level assessments filled yet.
      </p>
    @endif
  </div>

  {{-- CASE LEVEL --}}
  <div class="p-4! md:p-6!" style="background:#ffffff; border:1px solid #e5e7eb;
              border-radius:12px; padding:20px 24px; margin-bottom:12px;">

    <p style="font-size:11px; font-weight:500; color:#9ca3af;
              text-transform:uppercase; letter-spacing:0.07em;
              margin-bottom:16px;">
      Case Assessments
    </p>

    @if($caseLevelEntries->count() > 0)
      @foreach($caseLevelEntries->groupBy('injury.title') as $caseName => $entries)
      <div style="margin-bottom:20px;">
        <p style="font-size:12px; font-weight:500; color:#185FA5;
                  margin-bottom:10px; padding:6px 12px;
                  background:#E6F1FB; border-radius:6px;
                  display:inline-block;">
          {{ $caseName ?? 'Unknown Case' }}
        </p>
        @foreach($entries->groupBy('template.name') as $templateName => $templateEntries)
        <div style="margin-bottom:12px; padding-left:12px;">
          <p style="font-size:13px; font-weight:500; color:#111827; margin-bottom:6px;">
            {{ $templateName }}
          </p>
          @foreach($templateEntries as $entry)
          <div style="display:flex; justify-content:space-between;
                      align-items:center; margin-bottom:6px;">
            <p style="font-size:12px; color:#6b7280;">
              {{ $entry->filled_at?->format('M d, Y') }}
              · {{ $entry->therapist?->fullName() ?? '—' }}
            </p>
            <button type="button" wire:click="viewEntry({{ $entry->id }})"
              style="font-size:11px; color:#185FA5; background:none;
                     border:1px solid #B5D4F4; border-radius:6px;
                     padding:3px 10px; cursor:pointer;">
              View
            </button>
          </div>
          @endforeach
        </div>
        @endforeach
      </div>
      @endforeach
    @else
      <p style="font-size:13px; color:#9ca3af; font-style:italic;">
        No case-level assessments filled yet.
      </p>
    @endif
  </div>

  {{-- SESSION LEVEL --}}
  <div class="p-4! md:p-6!" style="background:#ffffff; border:1px solid #e5e7eb;
              border-radius:12px; padding:20px 24px; margin-bottom:12px;">

    <p style="font-size:11px; font-weight:500; color:#9ca3af;
              text-transform:uppercase; letter-spacing:0.07em;
              margin-bottom:16px;">
      Session Assessments
    </p>

    @if($sessionLevelEntries->count() > 0)
      @foreach($sessionLevelEntries->groupBy(fn($e) => $e->session?->session_date?->format('M d, Y')) as $sessionDate => $entries)
      <div style="margin-bottom:20px;">
        <p style="font-size:12px; font-weight:500; color:#6b7280;
                  margin-bottom:10px; padding:6px 12px;
                  background:#f3f4f6; border-radius:6px;
                  display:inline-block;">
          Session: {{ $sessionDate ?? '—' }}
        </p>
        @foreach($entries as $entry)
        <div style="display:flex; justify-content:space-between;
                    align-items:center; margin-bottom:6px; padding-left:12px;">
          <p style="font-size:13px; color:#374151;">
            {{ $entry->template?->name ?? '—' }}
            <span style="font-size:11px; color:#9ca3af; margin-left:8px;">
              {{ $entry->filled_at?->format('M d, Y') }}
            </span>
          </p>
          <button type="button" wire:click="viewEntry({{ $entry->id }})"
            style="font-size:11px; color:#185FA5; background:none;
                   border:1px solid #B5D4F4; border-radius:6px;
                   padding:3px 10px; cursor:pointer;">
            View
          </button>
        </div>
        @endforeach
      </div>
      @endforeach
    @else
      <p style="font-size:13px; color:#9ca3af; font-style:italic;">
        No session-level assessments filled yet.
      </p>
    @endif
  </div>

  {{-- VIEW ENTRY MODAL --}}
  {{-- Teleported to body so the backdrop fixes to the viewport, --}}
  {{-- escaping any Filament parent transforms/overflow. --}}
  @if($viewingEntry)
  <template x-teleport="body">
  <div style="position: fixed; inset: 0; z-index: 9999; display: flex; align-items: center; justify-content: center; background: rgba(0, 0, 0, 0.45);"
       wire:click.self="closeViewEntry">
    <div class="mx-4 md:mx-0 p-5! md:p-8!" style="position: relative; z-index: 10000; background:#ffffff; width:100%; max-width:560px;
                border-radius:16px; padding:32px; max-height:90vh;
                overflow-y:auto;
                box-shadow:0 20px 60px rgba(0,0,0,0.12);">
      <div style="display:flex; justify-content:space-between;
                  align-items:flex-start; margin-bottom:24px;">
        <div>
          <p style="font-size:10px; font-weight:500; color:#185FA5;
                    text-transform:uppercase; letter-spacing:0.07em;
                    margin-bottom:4px;">Assessment Response</p>
          <p style="font-size:18px; font-weight:500; color:#111827;">
            {{ $viewingEntry->template?->name ?? 'Assessment' }}
          </p>
          <p style="font-size:12px; color:#9ca3af; margin-top:4px;">
            Filled: {{ $viewingEntry->filled_at?->format('M d, Y') ?? '—' }}
            · By: {{ $viewingEntry->therapist?->fullName() ?? '—' }}
          </p>
        </div>
        <button type="button" wire:click="closeViewEntry"
          style="font-size:18px; color:#9ca3af; background:none;
                 border:none; cursor:pointer;">✕</button>
      </div>
      @foreach($viewingEntry->answers as $answer)
      <div style="margin-bottom:16px; padding-bottom:16px;
                  border-bottom:1px solid #f3f4f6;">
        <p style="font-size:11px; color:#9ca3af; text-transform:uppercase;
                  letter-spacing:0.05em; margin-bottom:4px;">
          {{ $answer->templateField?->label ?? '—' }}
        </p>
        <p style="font-size:13px; font-weight:500; color:#111827;">
          {{ $answer->value ?: '—' }}
        </p>
      </div>
      @endforeach
      <div style="display:flex; justify-content:flex-end; margin-top:8px;">
        <button type="button" wire:click="closeViewEntry"
          style="font-size:13px; color:#6b7280; background:none;
                 border:none; cursor:pointer; padding:8px 16px;">
          Close
        </button>
      </div>
    </div>
  </div>
  </template>
  @endif

  {{-- TEMPLATE PICKER MODAL --}}
  {{-- Teleported to body so the backdrop fixes to the viewport. --}}
  @if($showTemplatePickerModal)
  <template x-teleport="body">
  <div style="position: fixed; inset: 0; z-index: 9999; display: flex; align-items: center; justify-content: center; background: rgba(0, 0, 0, 0.45);"
       wire:click.self="closeTemplatePicker">
    <div class="mx-4 md:mx-0 p-5! md:p-8!" style="position: relative; z-index: 10000; background:#ffffff; width:100%; max-width:520px;
                border-radius:16px; padding:32px; max-height:80vh;
                overflow-y:auto;
                box-shadow:0 20px 60px rgba(0,0,0,0.12);">
      <div style="display:flex; justify-content:space-between;
                  align-items:center; margin-bottom:24px;">
        <p style="font-size:18px; font-weight:500; color:#111827;">
          Choose Assessment
        </p>
        <button type="button" wire:click="closeTemplatePicker"
          style="font-size:18px; color:#9ca3af; background:none;
                 border:none; cursor:pointer;">✕</button>
      </div>
      @if(count($templateTemplates['system']) > 0)
      <p style="font-size:11px; font-weight:500; color:#9ca3af;
                text-transform:uppercase; letter-spacing:0.07em;
                margin-bottom:10px;">Standard Assessments</p>
      <div style="display:flex; flex-direction:column; gap:8px; margin-bottom:20px;">
        @foreach($templateTemplates['system'] as $template)
        <div style="display:flex; justify-content:space-between;
                    align-items:center; padding:12px 16px;
                    border:1px solid #e5e7eb; border-radius:10px;">
          <div>
            <p style="font-size:13px; font-weight:500; color:#111827;">
              {{ $template->name }}
            </p>
            @if($template->desc)
            <p style="font-size:11px; color:#9ca3af; margin-top:2px;">
              {{ $template->desc }}
            </p>
            @endif
          </div>
          <button type="button" wire:click="selectTemplate({{ $template->id }})"
            style="font-size:12px; font-weight:500; color:#ffffff;
                   background:#185FA5; border:none; border-radius:8px;
                   padding:6px 16px; cursor:pointer;">Fill</button>
        </div>
        @endforeach
      </div>
      @endif
      @if(count($templateTemplates['custom']) > 0)
      <p style="font-size:11px; font-weight:500; color:#9ca3af;
                text-transform:uppercase; letter-spacing:0.07em;
                margin-bottom:10px;">My Templates</p>
      <div style="display:flex; flex-direction:column; gap:8px;">
        @foreach($templateTemplates['custom'] as $template)
        <div style="display:flex; justify-content:space-between;
                    align-items:center; padding:12px 16px;
                    border:1px solid #e5e7eb; border-radius:10px;">
          <p style="font-size:13px; font-weight:500; color:#111827;">
            {{ $template->name }}
          </p>
          <button type="button" wire:click="selectTemplate({{ $template->id }})"
            style="font-size:12px; font-weight:500; color:#ffffff;
                   background:#185FA5; border:none; border-radius:8px;
                   padding:6px 16px; cursor:pointer;">Fill</button>
        </div>
        @endforeach
      </div>
      @endif
      @if(count($templateTemplates['system']) === 0 &&
          count($templateTemplates['custom']) === 0)
      <p style="font-size:13px; color:#9ca3af; text-align:center;
                padding:24px 0; font-style:italic;">
        No assessment templates available.
      </p>
      @endif
    </div>
  </div>
  </template>
  @endif

  {{-- FILL FORM MODAL --}}
  {{-- Teleported to body so the backdrop fixes to the viewport. --}}
  @if($showFillFormModal)
  <template x-teleport="body">
  <div style="position: fixed; inset: 0; z-index: 9999; display: flex; align-items: center; justify-content: center; background: rgba(0, 0, 0, 0.45);"
       wire:click.self="closeFillForm">
    <div class="mx-4 md:mx-0 p-5! md:p-8!" style="position: relative; z-index: 10000; background:#ffffff; width:100%; max-width:560px;
                border-radius:16px; padding:32px; max-height:90vh;
                overflow-y:auto;
                box-shadow:0 20px 60px rgba(0,0,0,0.12);">
      <div style="display:flex; justify-content:space-between;
                  align-items:center; margin-bottom:24px;">
        <p style="font-size:18px; font-weight:500; color:#111827;">
          Fill Assessment
        </p>
        <button type="button" wire:click="closeFillForm"
          style="font-size:18px; color:#9ca3af; background:none;
                 border:none; cursor:pointer;">✕</button>
      </div>
      @foreach($formFields as $field)
      <div style="margin-bottom:16px;">
        <label style="display:block; font-size:13px; font-weight:500;
                      color:#374151; margin-bottom:6px;">
          {{ $field['label'] }}
          @if($field['required'])
            <span style="color:#dc2626;">*</span>
          @endif
        </label>
        @if($field['type'] === 'text')
          <input type="text" wire:model="formAnswers.{{ $field['id'] }}"
                 style="width:100%; border:1px solid #e5e7eb; border-radius:8px;
                        padding:8px 12px; font-size:13px; outline:none;
                        box-sizing:border-box;">
        @elseif($field['type'] === 'number')
          <input type="number" wire:model="formAnswers.{{ $field['id'] }}"
                 style="width:100%; border:1px solid #e5e7eb; border-radius:8px;
                        padding:8px 12px; font-size:13px; outline:none;
                        box-sizing:border-box;">
        @elseif($field['type'] === 'textarea')
          <textarea wire:model="formAnswers.{{ $field['id'] }}" rows="3"
                    style="width:100%; border:1px solid #e5e7eb; border-radius:8px;
                           padding:8px 12px; font-size:13px; outline:none;
                           resize:vertical; box-sizing:border-box;"></textarea>
        @elseif($field['type'] === 'select')
          <select wire:model="formAnswers.{{ $field['id'] }}"
            style="width:100%; border:1px solid #e5e7eb; border-radius:8px;
                   padding:8px 12px; font-size:13px; outline:none;
                   background:#ffffff; box-sizing:border-box;">
            <option value="">— Select —</option>
            @foreach($field['option_json'] ?? [] as $option)
              <option value="{{ $option }}">{{ $option }}</option>
            @endforeach
          </select>
        @elseif($field['type'] === 'boolean')
          <div style="display:flex; gap:12px;">
            <label style="display:flex; align-items:center; gap:6px;
                          font-size:13px; cursor:pointer;">
              <input type="radio" wire:model="formAnswers.{{ $field['id'] }}"
                     value="yes"> Yes
            </label>
            <label style="display:flex; align-items:center; gap:6px;
                          font-size:13px; cursor:pointer;">
              <input type="radio" wire:model="formAnswers.{{ $field['id'] }}"
                     value="no"> No
            </label>
          </div>
        @elseif($field['type'] === 'date')
          <input type="date" wire:model="formAnswers.{{ $field['id'] }}"
                 style="width:100%; border:1px solid #e5e7eb; border-radius:8px;
                        padding:8px 12px; font-size:13px; outline:none;
                        box-sizing:border-box;">
        @endif
      </div>
      @endforeach
      <div class="flex! flex-col-reverse md:flex-row md:justify-end! gap-2 md:gap-2.5" style="display:flex; justify-content:flex-end; gap:10px;
                  padding-top:20px; border-top:1px solid #f3f4f6;">
        <button type="button" wire:click="closeFillForm"
          class="w-full! md:w-auto! min-h-[44px] md:min-h-0"
          style="font-size:13px; color:#6b7280; background:none;
                 border:none; cursor:pointer; padding:8px 16px;">
          Cancel
        </button>
        <button type="button" wire:click="submitAssessment"
          class="w-full! md:w-auto! min-h-[44px] md:min-h-0"
          style="font-size:13px; font-weight:500; color:#ffffff;
                 background:#185FA5; border:none; border-radius:8px;
                 padding:9px 24px; cursor:pointer;">
          Save Assessment
        </button>
      </div>
    </div>
  </div>
  </template>
  @endif

</div>
</x-filament::page>
