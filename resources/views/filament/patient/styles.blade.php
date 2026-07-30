@include('filament.shared.dashboard-brand-logo-styles')
<link rel="stylesheet" href="{{ asset('css/filament/shared/nationality-select.css') }}?v={{ file_exists(public_path('css/filament/shared/nationality-select.css')) ? filemtime(public_path('css/filament/shared/nationality-select.css')) : 1 }}">
<link rel="stylesheet" href="{{ asset('css/filament/Patient/patient-panel.css') }}?v={{ file_exists(public_path('css/filament/Patient/patient-panel.css')) ? filemtime(public_path('css/filament/Patient/patient-panel.css')) : 1 }}">
{{-- Shared modal chrome — keep in head (Task 14) --}}
<link rel="stylesheet" href="{{ asset('css/filament/form-modal.css') }}?v={{ file_exists(public_path('css/filament/form-modal.css')) ? filemtime(public_path('css/filament/form-modal.css')) : 1 }}">
<link rel="stylesheet" href="{{ asset('css/filament/shared/pagination-footer.css') }}?v={{ file_exists(public_path('css/filament/shared/pagination-footer.css')) ? filemtime(public_path('css/filament/shared/pagination-footer.css')) : 1 }}">
