<link rel="stylesheet" href="{{ asset('css/filament/shared/breadcrumb.css') }}?v={{ filemtime(public_path('css/filament/shared/breadcrumb.css')) }}">
<link rel="stylesheet" href="{{ asset('css/filament/shared/panel-page-search.css') }}?v={{ filemtime(public_path('css/filament/shared/panel-page-search.css')) }}">
<link rel="stylesheet" href="{{ asset('css/filament/shared/nationality-select.css') }}?v={{ filemtime(public_path('css/filament/shared/nationality-select.css')) }}">
@include('filament.shared.dashboard-brand-logo-styles')
@include('filament.shared.laralcn-sidebar-account-styles')
<link rel="stylesheet" href="{{ asset('css/filament/Physio/physio-panel.css') }}?v={{ filemtime(public_path('css/filament/Physio/physio-panel.css')) }}">
<link rel="stylesheet" href="{{ asset('css/filament/Physio/Pages/dashboard.css') }}?v={{ filemtime(public_path('css/filament/Physio/Pages/dashboard.css')) }}">
<link rel="stylesheet" href="{{ asset('css/filament/Physio/Pages/template-details.css') }}?v={{ filemtime(public_path('css/filament/Physio/Pages/template-details.css')) }}">
{{-- Shared across many Physio pages — keep in head chrome (Task 14) --}}
<link rel="stylesheet" href="{{ asset('css/filament/Physio/Patient/patientCaseDetail.css') }}?v={{ filemtime(public_path('css/filament/Physio/Patient/patientCaseDetail.css')) }}">
<link rel="stylesheet" href="{{ asset('css/filament/form-modal.css') }}?v={{ filemtime(public_path('css/filament/form-modal.css')) }}">
<link rel="stylesheet" href="{{ asset('css/filament/shared/pagination-footer.css') }}?v={{ filemtime(public_path('css/filament/shared/pagination-footer.css')) }}">
{{-- LaralCN-UI (sidebar-01 trial): Vite Tailwind + theme tokens --}}
@vite(['resources/css/app.css'])
<link rel="stylesheet" href="{{ asset('css/filament/Physio/laralcn-sidebar.css') }}?v={{ filemtime(public_path('css/filament/Physio/laralcn-sidebar.css')) }}">
@include('filament.shared.loading-styles')
@if (config('ai-assistant.enabled'))
<link rel="stylesheet" href="{{ asset('css/filament/Physio/ai-assistant-widget.css') }}?v={{ filemtime(public_path('css/filament/Physio/ai-assistant-widget.css')) }}">
@endif
