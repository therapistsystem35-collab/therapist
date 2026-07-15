<x-filament::page>
@include('filament.physio.patients._responsive-utils')
@include('filament.shared.tabler-icons-webfont')
@push('styles')
<link rel="stylesheet" href="{{ asset('css/filament/Physio/Patient/patientAssessments.css') }}?v={{ filemtime(public_path('css/filament/Physio/Patient/patientAssessments.css')) }}">
@endpush
<div class="cn-page">

  <x-ui.breadcrumb :items="$this->getPageBreadcrumbItems()" truncate />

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
