<x-filament::page>
@include('filament.physio.patients._responsive-utils')
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/@tabler/icons-webfont@3.26.0/dist/tabler-icons.min.css">

<style>
.cn-page { background: #f9fafb; min-height: 100vh; padding: 16px 32px; }
.cn-breadcrumb { font-size: 12px; color: #9ca3af; margin-bottom: 6px; }
.cn-breadcrumb a { color: #9ca3af; text-decoration: none; }
.cn-title { font-size: 22px; font-weight: 500; color: #111827; margin-bottom: 20px; }
.cn-card { background: #ffffff; border: 1px solid #e5e7eb; border-radius: 12px; padding: 20px 24px; margin-bottom: 12px; }
.cn-section-label { font-size: 11px; font-weight: 600; letter-spacing: 0.07em; text-transform: uppercase; color: #9CA3AF; margin-bottom: 14px; }
.cn-empty { padding: 48px 24px; text-align: center; }
.cn-empty i { font-size: 40px; color: #d1d5db; display: block; margin-bottom: 12px; }
.cn-empty-title { font-size: 14px; font-weight: 500; color: #6b7280; margin: 0 0 4px; }
.cn-empty-sub { font-size: 12px; color: #9ca3af; margin: 0; max-width: 320px; margin-left: auto; margin-right: auto; }
@media (max-width: 768px) { .cn-page { padding: 16px; } }
</style>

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
