@include('filament.shared.dashboard-brand-logo-styles')
@include('filament.shared.laralcn-sidebar-account-styles')
<link rel="stylesheet" href="{{ asset('css/filament/shared/breadcrumb.css') }}?v={{ file_exists(public_path('css/filament/shared/breadcrumb.css')) ? filemtime(public_path('css/filament/shared/breadcrumb.css')) : 1 }}">
<link rel="stylesheet" href="{{ asset('css/filament/shared/panel-page-search.css') }}?v={{ file_exists(public_path('css/filament/shared/panel-page-search.css')) ? filemtime(public_path('css/filament/shared/panel-page-search.css')) : 1 }}">
<link rel="stylesheet" href="{{ asset('css/filament/shared/nationality-select.css') }}?v={{ file_exists(public_path('css/filament/shared/nationality-select.css')) ? filemtime(public_path('css/filament/shared/nationality-select.css')) : 1 }}">
<link rel="stylesheet" href="{{ asset('css/filament/Patient/patient-panel.css') }}?v={{ file_exists(public_path('css/filament/Patient/patient-panel.css')) ? filemtime(public_path('css/filament/Patient/patient-panel.css')) : 1 }}">
{{-- Shared modal chrome — keep in head (Task 14) --}}
<link rel="stylesheet" href="{{ asset('css/filament/form-modal.css') }}?v={{ file_exists(public_path('css/filament/form-modal.css')) ? filemtime(public_path('css/filament/form-modal.css')) : 1 }}">
<link rel="stylesheet" href="{{ asset('css/filament/shared/pagination-footer.css') }}?v={{ file_exists(public_path('css/filament/shared/pagination-footer.css')) ? filemtime(public_path('css/filament/shared/pagination-footer.css')) : 1 }}">
<link rel="stylesheet" href="{{ asset('css/filament/shared/empty-state.css') }}?v={{ file_exists(public_path('css/filament/shared/empty-state.css')) ? filemtime(public_path('css/filament/shared/empty-state.css')) : 1 }}">
{{-- LaralCN-UI (sidebar-01): Vite Tailwind + theme tokens (no Flux) --}}
@vite(['resources/css/filament-panel.css'])
<link rel="stylesheet" href="{{ asset('css/filament/Patient/laralcn-sidebar.css') }}?v={{ file_exists(public_path('css/filament/Patient/laralcn-sidebar.css')) ? filemtime(public_path('css/filament/Patient/laralcn-sidebar.css')) : 1 }}">
<link rel="stylesheet" href="{{ asset('css/filament/Patient/treatment-experience.css') }}?v={{ filemtime(public_path('css/filament/Patient/treatment-experience.css')) }}">
@include('filament.shared.scrollbar-styles')
@include('filament.shared.loading-styles', ['includePageLoaderCss' => false])
<link rel="stylesheet" href="{{ asset('css/filament/shared/filament-toast.css') }}?v={{ filemtime(public_path('css/filament/shared/filament-toast.css')) }}">
