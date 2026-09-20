<link rel="stylesheet" href="{{ asset('css/filament/shared/breadcrumb.css') }}?v={{ filemtime(public_path('css/filament/shared/breadcrumb.css')) }}">
<link rel="stylesheet" href="{{ asset('css/filament/shared/panel-page-search.css') }}?v={{ filemtime(public_path('css/filament/shared/panel-page-search.css')) }}">
<link rel="stylesheet" href="{{ asset('css/filament/shared/nationality-select.css') }}?v={{ filemtime(public_path('css/filament/shared/nationality-select.css')) }}">
<link rel="stylesheet" href="{{ asset('css/filament/shared/animated-cover.css') }}?v={{ filemtime(public_path('css/filament/shared/animated-cover.css')) }}">
<link rel="stylesheet" href="{{ asset('css/filament/shared/exercises-library.css') }}?v={{ filemtime(public_path('css/filament/shared/exercises-library.css')) }}">
@include('filament.shared.dashboard-brand-logo-styles')
@include('filament.shared.laralcn-sidebar-account-styles')
<link rel="stylesheet" href="{{ asset('css/filament/Admin/admin-panel.css') }}?v={{ filemtime(public_path('css/filament/Admin/admin-panel.css')) }}">
<link rel="stylesheet" href="{{ asset('css/filament/Admin/Pages/admin-dashboard.css') }}?v={{ filemtime(public_path('css/filament/Admin/Pages/admin-dashboard.css')) }}">
{{-- Shared across many Admin pages — keep in head chrome (Task 14) --}}
<link rel="stylesheet" href="{{ asset('css/filament/Physio/Patient/patientCaseDetail.css') }}?v={{ filemtime(public_path('css/filament/Physio/Patient/patientCaseDetail.css')) }}">
<link rel="stylesheet" href="{{ asset('css/filament/form-modal.css') }}?v={{ filemtime(public_path('css/filament/form-modal.css')) }}">
<link rel="stylesheet" href="{{ asset('css/filament/shared/pagination-footer.css') }}?v={{ filemtime(public_path('css/filament/shared/pagination-footer.css')) }}">
<link rel="stylesheet" href="{{ asset('css/filament/shared/empty-state.css') }}?v={{ filemtime(public_path('css/filament/shared/empty-state.css')) }}">
{{-- LaralCN-UI (sidebar-01): Vite Tailwind + theme tokens (no Flux) --}}
@vite(['resources/css/filament-panel.css'])
<link rel="stylesheet" href="{{ asset('css/filament/Admin/laralcn-sidebar.css') }}?v={{ filemtime(public_path('css/filament/Admin/laralcn-sidebar.css')) }}">
@include('filament.shared.scrollbar-styles')
@include('filament.shared.loading-styles')
<link rel="stylesheet" href="{{ asset('css/filament/shared/filament-toast.css') }}?v={{ filemtime(public_path('css/filament/shared/filament-toast.css')) }}">
