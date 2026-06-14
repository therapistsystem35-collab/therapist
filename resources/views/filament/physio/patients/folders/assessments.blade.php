<x-filament::page>
@include('filament.physio.patients._responsive-utils')
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/@tabler/icons-webfont@3.26.0/dist/tabler-icons.min.css">
<link rel="stylesheet" href="{{ asset('css/filament/Physio/Patient/patientAssessments.css') }}?v={{ filemtime(public_path('css/filament/Physio/Patient/patientAssessments.css')) }}">
<div class="cn-page"
     x-data="{ patientInfoToast: false, patientInfoToastMsg: '' }"
     @notify.window="patientInfoToastMsg = $event.detail.message || ''; patientInfoToast = true; clearTimeout(window.__piToastT); window.__piToastT = setTimeout(() => { patientInfoToast = false }, 3000)">

  <div
    x-show="patientInfoToast"
    x-cloak
    style="position: fixed; top: 1rem; right: 1rem; z-index: 9999; background-color: #16a34a; color: #ffffff; border-radius: 0.5rem; padding: 0.75rem 1rem; font-size: 0.875rem; line-height: 1.25rem; box-shadow: 0 10px 15px -3px rgb(0 0 0 / 0.1);"
    x-text="patientInfoToastMsg"
  ></div>

  <p class="cn-breadcrumb truncate max-w-xs md:max-w-none">
    <a href="{{ \Filament\Facades\Filament::getUrl() }}/patients">Patients</a>
    ›
    <a href="{{ \Filament\Facades\Filament::getUrl() }}/patients/profile?patient_id=@eid($patient->id)">
      {{ $patient->fullName() }}
    </a>
    › Clinical Notes
  </p>

  <p class="cn-title">Clinical Notes</p>

  <div class="cn-card">
    <p class="cn-section-label" style="margin-bottom: 0;">Notes</p>

    <div class="cn-empty">
      <i class="ti ti-notes" aria-hidden="true"></i>
      <p class="cn-empty-title">No clinical notes yet.</p>
      <p class="cn-empty-sub">Add a note to record important observations about this patient.</p>
    </div>
  </div>

</div>
</x-filament::page>
